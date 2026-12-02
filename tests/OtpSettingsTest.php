<?php
/**
 * Tests for International_Telephone_Box\Intelebox_OTP.
 *
 * @package International_Telephone_Box
 */

namespace International_Telephone_Box;

use PHPUnit\Framework\TestCase;

final class OtpSettingsTest extends TestCase
{

    /**
     * Reset the in-memory options store before each test.
     */
    protected function setUp(): void
    {
        $GLOBALS['intelebox_test_options']         = array();
        $GLOBALS['intelebox_test_settings_errors'] = array();
        $_POST                                     = array();
    }

    // ------------------------------------------------------------- defaults

    public function testDefaults(): void
    {
        $this->assertSame(
            array(
                'enabled'        => false,
                'provider'       => 'otp_com',
                'woocommerce'    => true,
                'cf7'            => true,
                'other_forms'    => false,
                'if_unavailable' => 'allow',
            ),
            Intelebox_OTP::defaults()
        );
    }

    public function testSanitizeEmptyReturnsDefaults(): void
    {
        $this->assertSame( Intelebox_OTP::defaults(), Intelebox_OTP::sanitize( array(), false ) );
        $this->assertSame( Intelebox_OTP::defaults(), Intelebox_OTP::sanitize( null, false ) );
        $this->assertSame( Intelebox_OTP::defaults(), Intelebox_OTP::sanitize( 'nope', false ) );
    }

    public function testGetMergesDefaults(): void
    {
        $this->assertSame( Intelebox_OTP::defaults(), Intelebox_OTP::get() );

        $GLOBALS['intelebox_test_options'][ Intelebox_OTP::OPTION_NAME ] = array(
            'enabled' => true,
        );

        $settings = Intelebox_OTP::get();

        $this->assertTrue( $settings['enabled'] );
        $this->assertSame( 'otp_com', $settings['provider'] );
        $this->assertTrue( $settings['woocommerce'] );
        $this->assertSame( 'allow', $settings['if_unavailable'] );
    }

    // -------------------------------------------------------------- choices

    public function testProviderKeptWhenRegistered(): void
    {
        $settings = Intelebox_OTP::sanitize( array( 'provider' => 'otp_com' ), false );

        $this->assertSame( 'otp_com', $settings['provider'] );
    }

    public function testInvalidProviderFallsBack(): void
    {
        $this->assertSame(
            'otp_com',
            Intelebox_OTP::sanitize( array( 'provider' => 'nope' ), false )['provider']
        );
        $this->assertSame(
            'otp_com',
            Intelebox_OTP::sanitize( array( 'provider' => array( 'otp_com' ) ), false )['provider']
        );
    }

    public function testIfUnavailableValidValues(): void
    {
        $this->assertSame(
            'allow',
            Intelebox_OTP::sanitize( array( 'if_unavailable' => 'allow' ), false )['if_unavailable']
        );
        $this->assertSame(
            'block',
            Intelebox_OTP::sanitize( array( 'if_unavailable' => 'block' ), false )['if_unavailable']
        );
    }

    public function testIfUnavailableInvalidFallsBack(): void
    {
        $this->assertSame(
            'allow',
            Intelebox_OTP::sanitize( array( 'if_unavailable' => 'maybe' ), false )['if_unavailable']
        );
    }

    // -------------------------------------------------------------- toggles

    public function testTogglesAreSanitized(): void
    {
        $settings = Intelebox_OTP::sanitize(
            array(
                'enabled'     => '1',
                'woocommerce' => '0',
                'cf7'         => 'yes',
                'other_forms' => true,
            ),
            false
        );

        $this->assertTrue( $settings['enabled'] );
        $this->assertFalse( $settings['woocommerce'] );
        $this->assertTrue( $settings['cf7'] );
        $this->assertTrue( $settings['other_forms'] );
    }

    public function testAbsentTogglePreservesStoredValue(): void
    {
        $GLOBALS['intelebox_test_options'][ Intelebox_OTP::OPTION_NAME ] = array(
            'enabled'     => true,
            'woocommerce' => false,
            'cf7'         => false,
            'other_forms' => true,
        );

        // Input omits every toggle (e.g. WooCommerce and CF7 inactive).
        $settings = Intelebox_OTP::sanitize( array( 'provider' => 'otp_com' ), false );

        $this->assertTrue( $settings['enabled'] );
        $this->assertFalse( $settings['woocommerce'] );
        $this->assertFalse( $settings['cf7'] );
        $this->assertTrue( $settings['other_forms'] );
    }

    // ------------------------------------------------------------ activation

    public function testIsActiveRequiresToggleAndKey(): void
    {
        $this->assertFalse( Intelebox_OTP::is_active() );

        $GLOBALS['intelebox_test_options'][ Intelebox_OTP::OPTION_NAME ] = array( 'enabled' => true );
        $this->assertFalse( Intelebox_OTP::is_active() );

        $GLOBALS['intelebox_test_options'][ Intelebox_OTP::API_KEY_OPTION ] = 'otp_test_abc123';
        $this->assertTrue( Intelebox_OTP::is_active() );

        $GLOBALS['intelebox_test_options'][ Intelebox_OTP::OPTION_NAME ] = array( 'enabled' => false );
        $this->assertFalse( Intelebox_OTP::is_active() );
    }

    public function testIsSandbox(): void
    {
        $this->assertFalse( Intelebox_OTP::is_sandbox() );

        $GLOBALS['intelebox_test_options'][ Intelebox_OTP::API_KEY_OPTION ] = 'otp_test_abc123';
        $this->assertTrue( Intelebox_OTP::is_sandbox() );

        $GLOBALS['intelebox_test_options'][ Intelebox_OTP::API_KEY_OPTION ] = 'otp_live_abc123';
        $this->assertFalse( Intelebox_OTP::is_sandbox() );
    }

    public function testMaskedKeyNeverShowsTheWholeKey(): void
    {
        $this->assertSame( '', Intelebox_OTP::masked_key() );

        $GLOBALS['intelebox_test_options'][ Intelebox_OTP::API_KEY_OPTION ] = 'otp_live_abcd1234';
        $this->assertSame( 'otp_live_••••1234', Intelebox_OTP::masked_key() );

        $GLOBALS['intelebox_test_options'][ Intelebox_OTP::API_KEY_OPTION ] = 'otp_test_zzzz9876';
        $this->assertSame( 'otp_test_••••9876', Intelebox_OTP::masked_key() );
    }

    // ------------------------------------------------------------- api key

    public function testSanitizeApiKeySavesValidKey(): void
    {
        $this->assertSame( 'otp_test_abc123', Intelebox_OTP::sanitize_api_key( 'otp_test_abc123' ) );
    }

    public function testSanitizeApiKeyKeepsStoredKeyWhenFieldIsEmpty(): void
    {
        $GLOBALS['intelebox_test_options'][ Intelebox_OTP::API_KEY_OPTION ] = 'otp_live_stored';

        $this->assertSame( 'otp_live_stored', Intelebox_OTP::sanitize_api_key( '' ) );
    }

    public function testSanitizeApiKeyRejectsInvalidKeyAndKeepsStoredOne(): void
    {
        $GLOBALS['intelebox_test_options'][ Intelebox_OTP::API_KEY_OPTION ] = 'otp_live_stored';

        $this->assertSame( 'otp_live_stored', Intelebox_OTP::sanitize_api_key( 'junk' ) );
        $this->assertNotEmpty( $GLOBALS['intelebox_test_settings_errors'] );
    }

    public function testSanitizeApiKeyRemoveCheckboxDeletesTheKey(): void
    {
        $GLOBALS['intelebox_test_options'][ Intelebox_OTP::API_KEY_OPTION ] = 'otp_live_stored';
        $_POST['intelebox_otp_remove_key'] = '1';

        $this->assertSame( '', Intelebox_OTP::sanitize_api_key( 'otp_live_new' ) );
    }

    // ------------------------------------------------------------- registry

    public function testProvidersContainOtpCom(): void
    {
        $providers = Intelebox_OTP::providers();

        $this->assertArrayHasKey( 'otp_com', $providers );
        $this->assertInstanceOf( Intelebox_OTP_Com::class, $providers['otp_com'] );
    }

    public function testProviderReturnsSelectedProvider(): void
    {
        $this->assertInstanceOf( Intelebox_OTP_Provider::class, Intelebox_OTP::provider() );
        $this->assertSame( 'otp_com', Intelebox_OTP::provider()->id() );
    }

    // ---------------------------------------------------------- last error

    public function testRecordErrorIgnoresNonLoggedCodes(): void
    {
        Intelebox_OTP::record_error( Intelebox_OTP_Result::failure( 'wrong_code' ) );
        Intelebox_OTP::record_error( Intelebox_OTP_Result::failure( 'rate_limited' ) );
        Intelebox_OTP::record_error( Intelebox_OTP_Result::failure( 'expired' ) );

        $this->assertArrayNotHasKey( Intelebox_OTP::LAST_ERROR_OPTION, $GLOBALS['intelebox_test_options'] );
    }

    public function testRecordErrorStoresLoggedCodes(): void
    {
        Intelebox_OTP::record_error( Intelebox_OTP_Result::failure( 'no_balance', 0, 'InsufficientFundsError' ) );

        $stored = Intelebox_OTP::last_error();

        $this->assertGreaterThan( 0, $stored['time'] );
        $this->assertSame( 'no_balance', $stored['type'] );
        $this->assertStringContainsString( 'InsufficientFundsError', $stored['message'] );

        $this->assertSame( $stored, Intelebox_OTP::last_error() );
    }

    public function testLastErrorDefaultsToEmpty(): void
    {
        $this->assertSame(
            array(
                'time'    => 0,
                'type'    => '',
                'message' => '',
            ),
            Intelebox_OTP::last_error()
        );
    }

    public function testErrorLabels(): void
    {
        $this->assertSame( '', Intelebox_OTP::error_label( '' ) );
        $this->assertSame( '', Intelebox_OTP::error_label( 'not-a-code' ) );

        foreach ( Intelebox_OTP::ERROR_CODES as $code ) {
            if ( '' === $code ) {
                continue;
            }
            $this->assertNotSame( '', Intelebox_OTP::error_label( $code ), $code );
        }
    }
}
