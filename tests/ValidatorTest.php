<?php
/**
 * Tests for International_Telephone_Box\Intelebox_Validator.
 *
 * @package International_Telephone_Box
 */

namespace International_Telephone_Box;

use PHPUnit\Framework\TestCase;

final class ValidatorTest extends TestCase
{

    /**
     * Reset the in-memory options store before each test.
     */
    protected function setUp(): void
    {
        $GLOBALS['intelebox_test_options'] = array();
    }

    /**
     * `+201012345678` -> ok, e164 `+201012345678`, country `eg`.
     */
    public function testEgyptianInternationalNumberIsValid(): void
    {
        $result = Intelebox_Validator::check( '+201012345678' );

        $this->assertTrue( $result['ok'] );
        $this->assertSame( '+201012345678', $result['e164'] );
        $this->assertSame( 'eg', $result['country'] );
        $this->assertSame( '', $result['code'] );
    }

    /**
     * `01012345678` with hint `eg` -> `+201012345678`.
     */
    public function testNationalNumberWithCountryHint(): void
    {
        $result = Intelebox_Validator::check( '01012345678', 'eg' );

        $this->assertTrue( $result['ok'] );
        $this->assertSame( '+201012345678', $result['e164'] );
        $this->assertSame( 'eg', $result['country'] );
        $this->assertSame( '', $result['code'] );
    }

    /**
     * `00` international prefix, no hint (e.g. a form without a country field).
     */
    public function testDoubleZeroPrefixWithoutHint(): void
    {
        $result = Intelebox_Validator::check( '00201012345678' );

        $this->assertTrue( $result['ok'] );
        $this->assertSame( '+201012345678', $result['e164'] );
    }

    /**
     * Arabic-Indic digits, as typed on an Arabic keyboard.
     */
    public function testArabicIndicDigits(): void
    {
        $result = Intelebox_Validator::check( '٠١٠١٢٣٤٥٦٧٨', 'eg' );

        $this->assertTrue( $result['ok'] );
        $this->assertSame( '+201012345678', $result['e164'] );
    }

    /**
     * `+1 202-555-0143` -> ok, country `us`.
     */
    public function testUsNumberWithSpacesAndDashes(): void
    {
        $result = Intelebox_Validator::check( '+1 202-555-0143' );

        $this->assertTrue( $result['ok'] );
        $this->assertSame( 'us', $result['country'] );
        $this->assertSame( '', $result['code'] );
    }

    /**
     * `+2010` -> invalid.
     */
    public function testTooShortNumberIsInvalid(): void
    {
        $result = Intelebox_Validator::check( '+2010' );

        $this->assertFalse( $result['ok'] );
        $this->assertSame( 'invalid', $result['code'] );
    }

    /**
     * A `+972...` number -> not_allowed.
     */
    public function testIsraeliNumberIsNotAllowed(): void
    {
        $result = Intelebox_Validator::check( '+97221234567' );

        $this->assertFalse( $result['ok'] );
        $this->assertSame( 'not_allowed', $result['code'] );
    }

    /**
     * include mode `['sa']` with an Egyptian number -> not_allowed.
     */
    public function testIncludeModeExcludesOtherCountries(): void
    {
        $GLOBALS['intelebox_test_options']['intelebox_settings'] = array(
            'country_mode' => 'include',
            'countries'    => array( 'sa' ),
        );

        $result = Intelebox_Validator::check( '+201012345678' );

        $this->assertFalse( $result['ok'] );
        $this->assertSame( 'not_allowed', $result['code'] );
    }

    /**
     * exclude mode `['us']` with a US number -> not_allowed.
     */
    public function testExcludeModeExcludesListedCountry(): void
    {
        $GLOBALS['intelebox_test_options']['intelebox_settings'] = array(
            'country_mode' => 'exclude',
            'countries'    => array( 'us' ),
        );

        $result = Intelebox_Validator::check( '+1 202-555-0143' );

        $this->assertFalse( $result['ok'] );
        $this->assertSame( 'not_allowed', $result['code'] );
    }

    /**
     * Empty input -> ok, `empty`.
     */
    public function testEmptyInputIsOk(): void
    {
        $result = Intelebox_Validator::check( '   ' );

        $this->assertTrue( $result['ok'] );
        $this->assertSame( 'empty', $result['code'] );
        $this->assertSame( '', $result['e164'] );
        $this->assertSame( '', $result['country'] );
    }

    /**
     * `message()` returns translatable text and never names a country.
     */
    public function testMessages(): void
    {
        $this->assertSame( 'Please enter a valid phone number.', Intelebox_Validator::message( 'invalid' ) );
        $this->assertSame( 'Phone numbers from this country are not accepted.', Intelebox_Validator::message( 'not_allowed' ) );
        $this->assertSame( '', Intelebox_Validator::message( 'empty' ) );
        $this->assertSame( '', Intelebox_Validator::message( 'unavailable' ) );
        $this->assertSame( '', Intelebox_Validator::message( '' ) );
    }

    /**
     * `is_available()` reflects a PHP >= 8.1 environment with the bundled library.
     */
    public function testIsAvailable(): void
    {
        $expected = version_compare( PHP_VERSION, '8.1', '>=' )
            && is_file( dirname( __DIR__ ) . '/includes/vendor-prefixed/autoload.php' );

        $this->assertSame( $expected, Intelebox_Validator::is_available() );
    }
}
