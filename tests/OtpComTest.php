<?php
/**
 * Tests for International_Telephone_Box\Intelebox_OTP_Com.
 *
 * The provider's HTTP call is faked by subclassing it, so no WordPress HTTP
 * and no network access are needed.
 *
 * @package International_Telephone_Box
 */

namespace International_Telephone_Box;

use PHPUnit\Framework\TestCase;

/**
 * Provider with a scripted list of responses.
 */
final class FakeOtpCom extends Intelebox_OTP_Com
{

    /**
     * Responses returned in order.
     *
     * @var array
     */
    public $responses = array();

    /**
     * Calls made, for assertions.
     *
     * @var array
     */
    public $calls = array();

    /**
     * Constructor with a key that never touches WordPress.
     */
    public function __construct()
    {
        parent::__construct( 'otp_test_fake' );
    }

    /**
     * Return the next scripted response.
     *
     * @param string $method HTTP method.
     * @param string $path   Path after the API base.
     * @param array  $body   JSON body.
     * @return array
     */
    protected function request( string $method, string $path, array $body = array() ): array
    {
        $this->calls[] = array(
            'method' => $method,
            'path'   => $path,
            'body'   => $body,
        );

        $next = array_shift( $this->responses );

        return is_array( $next ) ? $next : array(
            'code'            => 0,
            'body'            => array(),
            'retry_after'     => 0,
            'transport_error' => true,
        );
    }
}

final class OtpComTest extends TestCase
{

    /**
     * Build a normalised response.
     *
     * @param int   $code      HTTP status.
     * @param array $body      Decoded body.
     * @param int   $retry     Retry-After seconds.
     * @param bool  $transport Whether this is a transport error.
     * @return array
     */
    private function response( int $code, array $body = array(), int $retry = 0, bool $transport = false ): array
    {
        return array(
            'code'            => $code,
            'body'            => $body,
            'retry_after'     => $retry,
            'transport_error' => $transport,
        );
    }

    /**
     * A send response body.
     *
     * @param string $completion `code` or `inbound`.
     * @param mixed  $action_url Action URL, if any.
     * @return array
     */
    private function send_body( string $completion = 'code', $action_url = null ): array
    {
        return array(
            'otp_id'           => 'uuid-1',
            'status'           => 'pending',
            'channel'          => 'sms',
            'masked_recipient' => '+20****78',
            'completion'       => $completion,
            'action_url'       => $action_url,
        );
    }

    // ------------------------------------------------------------- identity

    public function testIdentity(): void
    {
        $provider = new FakeOtpCom();

        $this->assertSame( 'otp_com', $provider->id() );
        $this->assertSame( 'otp.com', $provider->label() );
        $this->assertStringStartsWith( 'https://panel.otp.com/', $provider->signup_url() );
    }

    // --------------------------------------------------------- key format

    public function testValidateKeyAcceptsSandboxAndLiveKeys(): void
    {
        $provider = new FakeOtpCom();

        $this->assertSame( '', $provider->validate_key( 'otp_test_abc123' ) );
        $this->assertSame( '', $provider->validate_key( 'otp_live_abc-123_x' ) );
    }

    public function testValidateKeyRejectsPublishableKey(): void
    {
        $provider = new FakeOtpCom();

        $this->assertStringContainsString( 'publishable', $provider->validate_key( 'otp_pk_abc123' ) );
    }

    public function testValidateKeyRejectsEmptyAndJunk(): void
    {
        $provider = new FakeOtpCom();

        $this->assertNotSame( '', $provider->validate_key( '' ) );
        $this->assertNotSame( '', $provider->validate_key( 'not-a-key' ) );
        $this->assertNotSame( '', $provider->validate_key( 'otp_test_' ) );
        $this->assertNotSame( '', $provider->validate_key( 'otp_live_key with spaces' ) );
    }

    // ----------------------------------------------------------------- send

    public function testSendSuccess(): void
    {
        $provider = new FakeOtpCom();
        $provider->responses = array( $this->response( 201, $this->send_body() ) );

        $result = $provider->send( '+201012345678', '203.0.113.7', 'ar' );

        $this->assertTrue( $result->ok );
        $this->assertSame( 'uuid-1', $result->otp_id );
        $this->assertSame( 'sms', $result->channel );
        $this->assertSame( '+20****78', $result->masked );
        $this->assertSame( 'pending', $result->status );
        $this->assertSame( '', $result->error );

        $this->assertCount( 1, $provider->calls );
        $this->assertSame( '/otp/send', $provider->calls[0]['path'] );
        $this->assertSame( 'POST', $provider->calls[0]['method'] );
        $this->assertSame(
            array(
                'recipient' => '+201012345678',
                'client_ip' => '203.0.113.7',
                'locale'    => 'ar',
            ),
            $provider->calls[0]['body']
        );
    }

    public function testSendWithoutClientIpOmitsIt(): void
    {
        $provider = new FakeOtpCom();
        $provider->responses = array( $this->response( 201, $this->send_body() ) );

        $provider->send( '+201012345678', '', '' );

        $this->assertSame( array( 'recipient' => '+201012345678' ), $provider->calls[0]['body'] );
    }

    public function testSendInboundFallsBackToSmsResend(): void
    {
        $provider = new FakeOtpCom();
        $provider->responses = array(
            $this->response( 201, $this->send_body( 'inbound' ) ),
            $this->response( 200, $this->send_body( 'code' ) ),
        );

        $result = $provider->send( '+201012345678', '203.0.113.7', 'ar' );

        $this->assertTrue( $result->ok );
        $this->assertSame( 'uuid-1', $result->otp_id );
        $this->assertCount( 2, $provider->calls );
        $this->assertSame( '/otp/resend', $provider->calls[1]['path'] );
        $this->assertSame( 'sms', $provider->calls[1]['body']['channel'] );
    }

    public function testSendActionUrlFallsBackToSmsResend(): void
    {
        $provider = new FakeOtpCom();
        $provider->responses = array(
            $this->response( 201, $this->send_body( 'code', 'https://otp.com/a' ) ),
            $this->response( 200, $this->send_body( 'code' ) ),
        );

        $result = $provider->send( '+201012345678', '203.0.113.7', 'ar' );

        $this->assertTrue( $result->ok );
        $this->assertCount( 2, $provider->calls );
    }

    public function testSendInboundTwiceIsUnavailable(): void
    {
        $provider = new FakeOtpCom();
        $provider->responses = array(
            $this->response( 201, $this->send_body( 'inbound' ) ),
            $this->response( 200, $this->send_body( 'inbound' ) ),
        );

        $result = $provider->send( '+201012345678', '203.0.113.7', 'ar' );

        $this->assertFalse( $result->ok );
        $this->assertSame( 'unavailable', $result->error );
        $this->assertCount( 2, $provider->calls );
    }

    public function testSendTransportErrorIsUnavailable(): void
    {
        $provider = new FakeOtpCom();
        $provider->responses = array( $this->response( 0, array(), 0, true ) );

        $result = $provider->send( '+201012345678', '203.0.113.7', 'ar' );

        $this->assertFalse( $result->ok );
        $this->assertSame( 'unavailable', $result->error );
    }

    public function testSendMissingOtpIdIsUnavailable(): void
    {
        $provider = new FakeOtpCom();
        $provider->responses = array( $this->response( 201, array( 'status' => 'pending' ) ) );

        $result = $provider->send( '+201012345678', '203.0.113.7', 'ar' );

        $this->assertFalse( $result->ok );
        $this->assertSame( 'unavailable', $result->error );
    }

    // -------------------------------------------------------- error mapping

    public function testErrorStatusesMapToErrorCodes(): void
    {
        $cases = array(
            array( 401, '', 'bad_key', 0 ),
            array( 402, 'InsufficientFundsError', 'no_balance', 0 ),
            array( 403, 'GeoBlockedError', 'blocked', 0 ),
            array( 403, 'IpReputationBlockedError', 'blocked', 0 ),
            array( 403, 'SendPolicyBlockedError', 'blocked', 0 ),
            array( 404, '', 'expired', 0 ),
            array( 409, 'NoEnabledChannelError', 'no_channel', 0 ),
            array( 409, 'ResendNotAllowedError', 'rate_limited', 20 ),
            array( 422, 'InvalidRecipientError', 'invalid_number', 0 ),
            array( 422, 'ValidationError', 'invalid_number', 0 ),
            array( 429, 'RateLimitExceededError', 'rate_limited', 42 ),
            array( 429, 'ResendCooldownError', 'rate_limited', 30 ),
            array( 503, '', 'unavailable', 15 ),
            array( 500, '', 'unavailable', 0 ),
        );

        foreach ( $cases as $case ) {
            list( $status, $type, $expected, $retry ) = $case;

            $body = '' === $type ? array() : array( 'error' => array( 'type' => $type ) );

            $provider = new FakeOtpCom();
            $provider->responses = array( $this->response( $status, $body, $retry ) );

            $result = $provider->send( '+201012345678', '203.0.113.7', 'ar' );

            $this->assertFalse( $result->ok, "status $status" );
            $this->assertSame( $expected, $result->error, "status $status type $type" );
            $this->assertSame( $retry, $result->retry_after, "retry for status $status" );
            $this->assertSame( $type, $result->raw_type, "raw type for status $status" );
        }
    }

    // --------------------------------------------------------------- verify

    public function testVerifyMatched(): void
    {
        $provider = new FakeOtpCom();
        $provider->responses = array(
            $this->response(
                200,
                array(
                    'otp_id'  => 'uuid-1',
                    'status'  => 'approved',
                    'matched' => true,
                )
            ),
        );

        $result = $provider->verify( 'uuid-1', '123456' );

        $this->assertTrue( $result->ok );
        $this->assertTrue( $result->matched );
        $this->assertSame( 'approved', $result->status );
        $this->assertSame( 'uuid-1', $result->otp_id );
        $this->assertSame(
            array(
                'otp_id' => 'uuid-1',
                'code'   => '123456',
            ),
            $provider->calls[0]['body']
        );
    }

    public function testVerifyWrongCode(): void
    {
        $provider = new FakeOtpCom();
        $provider->responses = array(
            $this->response(
                200,
                array(
                    'otp_id'  => 'uuid-1',
                    'status'  => 'pending',
                    'matched' => false,
                )
            ),
        );

        $result = $provider->verify( 'uuid-1', '000000' );

        $this->assertFalse( $result->ok );
        $this->assertSame( 'wrong_code', $result->error );
    }

    public function testVerifyFailedMeansTooManyAttempts(): void
    {
        $provider = new FakeOtpCom();
        $provider->responses = array(
            $this->response(
                200,
                array(
                    'status'  => 'failed',
                    'matched' => false,
                )
            ),
        );

        $result = $provider->verify( 'uuid-1', '000000' );

        $this->assertFalse( $result->ok );
        $this->assertSame( 'too_many_attempts', $result->error );
    }

    public function testVerifyExpired(): void
    {
        $provider = new FakeOtpCom();
        $provider->responses = array(
            $this->response(
                200,
                array(
                    'status'  => 'expired',
                    'matched' => false,
                )
            ),
        );

        $result = $provider->verify( 'uuid-1', '123456' );

        $this->assertFalse( $result->ok );
        $this->assertSame( 'expired', $result->error );
    }

    public function testVerifyUnknownStatusIsUnavailable(): void
    {
        $provider = new FakeOtpCom();
        $provider->responses = array(
            $this->response(
                200,
                array(
                    'status'  => 'something-else',
                    'matched' => false,
                )
            ),
        );

        $result = $provider->verify( 'uuid-1', '123456' );

        $this->assertFalse( $result->ok );
        $this->assertSame( 'unavailable', $result->error );
    }

    public function testVerifyUnknownOtpIdExpires(): void
    {
        $provider = new FakeOtpCom();
        $provider->responses = array( $this->response( 404, array( 'error' => array( 'type' => 'NotFound' ) ) ) );

        $result = $provider->verify( 'missing', '123456' );

        $this->assertFalse( $result->ok );
        $this->assertSame( 'expired', $result->error );
    }

    // --------------------------------------------------------------- resend

    public function testResendSuccess(): void
    {
        $provider = new FakeOtpCom();
        $provider->responses = array( $this->response( 200, $this->send_body() ) );

        $result = $provider->resend( 'uuid-1' );

        $this->assertTrue( $result->ok );
        $this->assertSame( 'uuid-1', $result->otp_id );
        $this->assertSame( array( 'otp_id' => 'uuid-1' ), $provider->calls[0]['body'] );
    }

    public function testResendInboundFallsBackToSmsOnce(): void
    {
        $provider = new FakeOtpCom();
        $provider->responses = array(
            $this->response( 200, $this->send_body( 'inbound' ) ),
            $this->response( 200, $this->send_body( 'code' ) ),
        );

        $result = $provider->resend( 'uuid-1' );

        $this->assertTrue( $result->ok );
        $this->assertCount( 2, $provider->calls );
        $this->assertSame( 'sms', $provider->calls[1]['body']['channel'] );
    }

    // -------------------------------------------------------- Retry-After

    public function testParseRetryAfterSeconds(): void
    {
        $this->assertSame( 42, Intelebox_OTP_Com::parse_retry_after( '42' ) );
        $this->assertSame( 0, Intelebox_OTP_Com::parse_retry_after( '' ) );
        $this->assertSame( 0, Intelebox_OTP_Com::parse_retry_after( 'not-a-date' ) );
        $this->assertSame( 7, Intelebox_OTP_Com::parse_retry_after( array( '7' ) ) );
    }

    public function testParseRetryAfterHttpDate(): void
    {
        $date = gmdate( 'D, d M Y H:i:s', time() + 60 ) . ' GMT';
        $seconds = Intelebox_OTP_Com::parse_retry_after( $date );

        $this->assertGreaterThanOrEqual( 55, $seconds );
        $this->assertLessThanOrEqual( 65, $seconds );
    }
}
