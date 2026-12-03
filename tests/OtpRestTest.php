<?php
/**
 * Tests for the OTP request / verify flow, the rate limiter and verified numbers.
 *
 * The provider is a fake; time is controlled through a subclass.
 *
 * @package International_Telephone_Box
 */

namespace International_Telephone_Box;

use PHPUnit\Framework\TestCase;

/**
 * Provider double: records calls and returns queued results.
 */
final class FakeOtpProvider implements Intelebox_OTP_Provider
{
    /** @var array<int, array> */
    public $calls = array();

    /** @var Intelebox_OTP_Result[] */
    public $queue = array();

    public function id(): string { return 'fake'; }
    public function label(): string { return 'Fake'; }
    public function signup_url(): string { return 'https://example.com'; }
    public function validate_key( string $key ): string { return ''; }

    public function send( string $e164, string $client_ip, string $locale ): Intelebox_OTP_Result
    {
        $this->calls[] = array( 'send', $e164, $client_ip, $locale );
        return $this->next( Intelebox_OTP_Result::success( array( 'otp_id' => 'otp-1', 'channel' => 'sms', 'masked' => '+20****78' ) ) );
    }

    public function verify( string $otp_id, string $code ): Intelebox_OTP_Result
    {
        $this->calls[] = array( 'verify', $otp_id, $code );
        return $this->next(
            '123456' === $code
                ? Intelebox_OTP_Result::success( array( 'otp_id' => $otp_id, 'status' => 'approved', 'matched' => true ) )
                : Intelebox_OTP_Result::failure( 'wrong_code' )
        );
    }

    public function resend( string $otp_id, string $channel = '' ): Intelebox_OTP_Result
    {
        $this->calls[] = array( 'resend', $otp_id, $channel );
        return $this->next( Intelebox_OTP_Result::success( array( 'otp_id' => 'otp-2', 'channel' => 'sms', 'masked' => '+20****78' ) ) );
    }

    private function next( Intelebox_OTP_Result $default ): Intelebox_OTP_Result
    {
        return $this->queue ? array_shift( $this->queue ) : $default;
    }
}

/**
 * REST handler with a settable clock and recorded verifications.
 */
final class TestableOtpRest extends Intelebox_OTP_Rest
{
    /** @var int */
    public $time = 1800000000;

    /** @var string[] */
    public $verified = array();

    protected function now(): int
    {
        return $this->time;
    }

    protected function mark_verified( string $phone ): void
    {
        $this->verified[] = $phone;
    }
}

final class OtpRestTest extends TestCase
{
    const PHONE = '+201012345678';
    const IP    = '203.0.113.7';

    /** @var FakeOtpProvider */
    private $provider;

    /** @var TestableOtpRest */
    private $rest;

    protected function setUp(): void
    {
        $GLOBALS['intelebox_test_options']    = array(
            Intelebox_OTP::OPTION_NAME    => array( 'enabled' => true ),
            Intelebox_OTP::API_KEY_OPTION => 'otp_test_abc123',
        );
        $GLOBALS['intelebox_test_transients'] = array();
        $GLOBALS['intelebox_test_user_meta']  = array();
        $GLOBALS['intelebox_test_logged_in']  = false;
        $GLOBALS['intelebox_test_user_id']    = 0;
        unset( $_COOKIE[ Intelebox_OTP::COOKIE_NAME ] );

        $this->provider = new FakeOtpProvider();
        $this->rest     = new TestableOtpRest( $this->provider );
    }

    // ------------------------------------------------------------ rate limiter

    public function testWindowCheckAllowsUnderTheLimit(): void
    {
        $this->assertSame(
            array( 'allowed' => true, 'retry_after' => 0 ),
            Intelebox_OTP_Rest::window_check( array( 100, 200 ), 300, 600, 3 )
        );
    }

    public function testWindowCheckBlocksAtTheLimitUntilTheOldestEventLeaves(): void
    {
        $check = Intelebox_OTP_Rest::window_check( array( 100, 200, 250 ), 300, 600, 3 );
        $this->assertFalse( $check['allowed'] );
        $this->assertSame( 400, $check['retry_after'] ); // 100 + 600 - 300.
    }

    public function testWindowCheckIgnoresEventsOutsideTheWindow(): void
    {
        $this->assertTrue( Intelebox_OTP_Rest::window_check( array( 1, 2, 3 ), 1000, 600, 3 )['allowed'] );
    }

    // -------------------------------------------------------------------- send

    public function testSendReturnsARequestTokenAndNeverTheOtpId(): void
    {
        $out = $this->rest->handle_send( self::PHONE, self::IP );

        $this->assertSame( 200, $out['status'] );
        $this->assertMatchesRegularExpression( '/^[A-Za-z0-9]{32}$/', $out['body']['request'] );
        $this->assertSame( '+20****78', $out['body']['masked'] );
        $this->assertSame( 30, $out['body']['resend_in'] );
        $this->assertStringNotContainsString( 'otp-1', (string) json_encode( $out ) );
        $this->assertSame( array( 'send', self::PHONE, self::IP, 'en' ), $this->provider->calls[0] );
    }

    public function testSendRefusesAnInvalidNumberWithoutCallingTheProvider(): void
    {
        $out = $this->rest->handle_send( '+20123', self::IP );

        $this->assertSame( 'invalid_number', $out['error'] );
        $this->assertSame( 422, $out['status'] );
        $this->assertSame( array(), $this->provider->calls );
    }

    public function testSendRefusesWhenOtpIsOff(): void
    {
        $GLOBALS['intelebox_test_options'][ Intelebox_OTP::OPTION_NAME ] = array( 'enabled' => false );

        $out = $this->rest->handle_send( self::PHONE, self::IP );

        $this->assertSame( 503, $out['status'] );
        $this->assertSame( array(), $this->provider->calls );
    }

    public function testSamePhoneWaitsThirtySecondsBetweenSends(): void
    {
        $this->rest->handle_send( self::PHONE, self::IP );

        $this->rest->time += 10;
        $out = $this->rest->handle_send( self::PHONE, self::IP );
        $this->assertSame( 'rate_limited', $out['error'] );
        $this->assertSame( 429, $out['status'] );
        $this->assertSame( 20, $out['retry_after'] );

        $this->rest->time += 20;
        $this->assertSame( 200, $this->rest->handle_send( self::PHONE, self::IP )['status'] );
    }

    public function testSamePhoneAtMostThreeSendsInTenMinutes(): void
    {
        for ( $i = 0; $i < 3; $i++ ) {
            $this->assertSame( 200, $this->rest->handle_send( self::PHONE, self::IP )['status'] );
            $this->rest->time += 31;
        }

        $this->assertSame( 'rate_limited', $this->rest->handle_send( self::PHONE, self::IP )['error'] );
    }

    public function testSameIpAtMostFiveSendsInTenMinutes(): void
    {
        for ( $i = 0; $i < 5; $i++ ) {
            $this->assertSame( 200, $this->rest->handle_send( '+20101234567' . $i, self::IP )['status'] );
        }

        $this->assertSame( 'rate_limited', $this->rest->handle_send( '+201012345679', self::IP )['error'] );
        // Another visitor is not affected.
        $this->assertSame( 200, $this->rest->handle_send( '+201012345679', '198.51.100.1' )['status'] );
    }

    public function testProviderErrorsAreLoggedAndShownWithoutTheProviderMessage(): void
    {
        $this->provider->queue[] = Intelebox_OTP_Result::failure( 'no_balance', 0, 'InsufficientFundsError' );

        $out = $this->rest->handle_send( self::PHONE, self::IP );

        $this->assertSame( 'unavailable', $out['error'] );
        $this->assertSame( 503, $out['status'] );
        $this->assertStringNotContainsString( 'InsufficientFunds', $out['message'] );
        $this->assertSame( 'no_balance', Intelebox_OTP::last_error()['type'] );
    }

    // ------------------------------------------------------------------ verify

    public function testCorrectCodeVerifiesTheNumberOnce(): void
    {
        $token = $this->rest->handle_send( self::PHONE, self::IP )['body']['request'];

        $out = $this->rest->handle_verify( $token, '123456' );
        $this->assertSame( 200, $out['status'] );
        $this->assertTrue( $out['body']['verified'] );
        $this->assertSame( array( self::PHONE ), $this->rest->verified );

        // The request is used up.
        $this->assertSame( 410, $this->rest->handle_verify( $token, '123456' )['status'] );
    }

    public function testWrongCodesCountDownThenStop(): void
    {
        $token = $this->rest->handle_send( self::PHONE, self::IP )['body']['request'];

        for ( $left = 4; $left >= 0; $left-- ) {
            $out = $this->rest->handle_verify( $token, '000000' );
            $this->assertSame( 'wrong_code', $out['error'] );
            $this->assertSame( $left, $out['attempts_left'] );
        }

        $out = $this->rest->handle_verify( $token, '123456' );
        $this->assertSame( 'too_many_attempts', $out['error'] );
        $this->assertSame( array(), $this->rest->verified );
    }

    public function testUnknownOrExpiredRequestIsGone(): void
    {
        $this->assertSame( 410, $this->rest->handle_verify( 'nope', '123456' )['status'] );

        $token = $this->rest->handle_send( self::PHONE, self::IP )['body']['request'];
        $this->rest->time += 601;
        $this->assertSame( 'expired', $this->rest->handle_verify( $token, '123456' )['error'] );
    }

    public function testResendKeepsTheRequestAndUsesTheNewOtpId(): void
    {
        $token = $this->rest->handle_send( self::PHONE, self::IP )['body']['request'];

        $this->rest->time += 31;
        $out = $this->rest->handle_resend( $token, self::IP );
        $this->assertSame( 200, $out['status'] );
        $this->assertSame( $token, $out['body']['request'] );

        $this->rest->handle_verify( $token, '123456' );
        $this->assertSame( array( 'verify', 'otp-2', '123456' ), end( $this->provider->calls ) );
    }

    // --------------------------------------------------------- verified numbers

    public function testIsVerifiedReadsTheVisitorCookie(): void
    {
        $token                                = str_repeat( 'a', 32 );
        $_COOKIE[ Intelebox_OTP::COOKIE_NAME ] = $token;
        set_transient( Intelebox_OTP::VERIFIED_TRANSIENT_PREFIX . wp_hash( $token ), array( self::PHONE ), 86400 );

        $this->assertTrue( Intelebox_OTP::is_verified( self::PHONE ) );
        $this->assertTrue( Intelebox_OTP::is_verified( '+20 101 234 5678' ) );
        $this->assertFalse( Intelebox_OTP::is_verified( '+201012345679' ) );
    }

    public function testIsVerifiedReadsTheLoggedInUsersNumbers(): void
    {
        $GLOBALS['intelebox_test_logged_in'] = true;
        $GLOBALS['intelebox_test_user_id']   = 7;
        update_user_meta( 7, Intelebox_OTP::VERIFIED_META, array( self::PHONE ) );

        $this->assertTrue( Intelebox_OTP::is_verified( self::PHONE ) );

        $GLOBALS['intelebox_test_user_id'] = 8;
        $this->assertFalse( Intelebox_OTP::is_verified( self::PHONE ) );
    }

    public function testNothingIsVerifiedWithoutCookieOrUser(): void
    {
        $this->assertFalse( Intelebox_OTP::is_verified( self::PHONE ) );
        $this->assertFalse( Intelebox_OTP::is_verified( '' ) );
    }
}
