<?php
/**
 * otp.com provider for International Telephone Box.
 *
 * API: https://api.otp.com/api/v1. Every request is authenticated with a
 * bearer key. Keys starting `otp_test_` are sandbox keys: nothing is sent or
 * charged, and the code is always `123456`.
 *
 * The HTTP call lives in the protected `request()` method so unit tests can
 * subclass the provider and feed it canned responses without WordPress HTTP.
 *
 * @package International_Telephone_Box
 */

namespace International_Telephone_Box;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Class Intelebox_OTP_Com
 */
class Intelebox_OTP_Com implements Intelebox_OTP_Provider
{

    /**
     * API base URL, without a trailing slash.
     */
    const API_BASE = 'https://api.otp.com/api/v1';

    /**
     * Provider id stored in the `provider` setting.
     */
    const ID = 'otp_com';

    /**
     * Request timeout, in seconds.
     */
    const TIMEOUT = 15;

    /**
     * API key used for this instance.
     *
     * @var string
     */
    private $api_key;

    /**
     * Constructor.
     *
     * @param string $api_key Key to use; defaults to the saved option.
     */
    public function __construct( string $api_key = '' )
    {
        $this->api_key = '' !== $api_key ? $api_key : Intelebox_OTP::api_key();
    }

    /**
     * Provider id.
     *
     * @return string
     */
    public function id(): string
    {
        return self::ID;
    }

    /**
     * Provider name.
     *
     * @return string
     */
    public function label(): string
    {
        return 'otp.com';
    }

    /**
     * Signup page for an API key.
     *
     * @return string
     */
    public function signup_url(): string
    {
        return 'https://panel.otp.com/signup';
    }

    /**
     * Check the shape of an otp.com API key.
     *
     * @param string $key Raw key.
     * @return string '' when fine, a translated error otherwise.
     */
    public function validate_key( string $key ): string
    {
        $key = trim( $key );

        if ( '' === $key ) {
            return __( 'Enter your otp.com API key.', 'international-telephone-box' );
        }

        if ( 0 === strpos( $key, 'otp_pk_' ) ) {
            return __( 'That is a publishable key. Paste the secret key from your otp.com dashboard instead.', 'international-telephone-box' );
        }

        if ( ! preg_match( '/^otp_(test|live)_[A-Za-z0-9_-]+$/', $key ) ) {
            return __( 'This does not look like an otp.com API key. It should start with otp_test_ or otp_live_.', 'international-telephone-box' );
        }

        return '';
    }

    /**
     * Send a code.
     *
     * @param string $e164      Number in E.164 form.
     * @param string $client_ip Visitor IP address.
     * @param string $locale    Two-letter site language.
     * @return Intelebox_OTP_Result
     */
    public function send( string $e164, string $client_ip, string $locale ): Intelebox_OTP_Result
    {
        $body = array( 'recipient' => $e164 );

        // Without client_ip otp.com applies a much tighter shared rate limit.
        if ( '' !== $client_ip ) {
            $body['client_ip'] = $client_ip;
        }
        if ( '' !== $locale ) {
            $body['locale'] = $locale;
        }

        $response = $this->request( 'POST', '/otp/send', $body );
        list( $result, $needs_resend ) = $this->parse_send_response( $response );

        if ( ! $result->ok ) {
            return $result;
        }

        if ( $needs_resend ) {
            // Only code-based completion is supported. Ask for SMS once.
            return $this->resend( $result->otp_id, 'sms' );
        }

        return $result;
    }

    /**
     * Verify a code.
     *
     * @param string $otp_id Provider request id.
     * @param string $code   Code the visitor typed.
     * @return Intelebox_OTP_Result
     */
    public function verify( string $otp_id, string $code ): Intelebox_OTP_Result
    {
        $response = $this->request(
            'POST',
            '/otp/verify',
            array(
                'otp_id' => $otp_id,
                'code'   => $code,
            )
        );

        if ( ! empty( $response['transport_error'] ) ) {
            return Intelebox_OTP_Result::failure( 'unavailable' );
        }

        // A code otp.com can't parse (e.g. too long) is just a wrong code.
        if ( 422 === (int) $response['code'] ) {
            return Intelebox_OTP_Result::failure( 'wrong_code' );
        }

        if ( 200 !== (int) $response['code'] ) {
            return $this->error_result( $response );
        }

        $data    = is_array( $response['body'] ) ? $response['body'] : array();
        $status  = isset( $data['status'] ) ? (string) $data['status'] : '';
        $matched = ! empty( $data['matched'] );
        $id      = isset( $data['otp_id'] ) ? (string) $data['otp_id'] : $otp_id;

        if ( $matched ) {
            return Intelebox_OTP_Result::success(
                array(
                    'otp_id'  => $id,
                    'status'  => $status,
                    'matched' => true,
                )
            );
        }

        if ( 'pending' === $status ) {
            return Intelebox_OTP_Result::failure( 'wrong_code' );
        }
        if ( 'failed' === $status ) {
            return Intelebox_OTP_Result::failure( 'too_many_attempts' );
        }
        if ( 'expired' === $status ) {
            return Intelebox_OTP_Result::failure( 'expired' );
        }

        return Intelebox_OTP_Result::failure( 'unavailable' );
    }

    /**
     * Send the same request again.
     *
     * @param string $otp_id  Provider request id.
     * @param string $channel Optional channel, e.g. `sms`.
     * @return Intelebox_OTP_Result
     */
    public function resend( string $otp_id, string $channel = '' ): Intelebox_OTP_Result
    {
        $body = array( 'otp_id' => $otp_id );
        if ( '' !== $channel ) {
            $body['channel'] = $channel;
        }

        $response = $this->request( 'POST', '/otp/resend', $body );
        list( $result, $needs_resend ) = $this->parse_send_response( $response );

        if ( ! $result->ok ) {
            return $result;
        }

        if ( $needs_resend ) {
            // We already asked for SMS; stop instead of looping.
            if ( 'sms' === $channel ) {
                return Intelebox_OTP_Result::failure( 'unavailable' );
            }

            return $this->resend( $otp_id, 'sms' );
        }

        return $result;
    }

    /**
     * Parse a send / resend response.
     *
     * @param array $response Normalised response from `request()`.
     * @return array{0: Intelebox_OTP_Result, 1: bool} Result and whether it
     *                                                is not code-based.
     */
    private function parse_send_response( array $response ): array
    {
        if ( ! empty( $response['transport_error'] ) ) {
            return array( Intelebox_OTP_Result::failure( 'unavailable' ), false );
        }

        $code = (int) $response['code'];

        if ( 200 !== $code && 201 !== $code ) {
            return array( $this->error_result( $response ), false );
        }

        $data   = is_array( $response['body'] ) ? $response['body'] : array();
        $otp_id = isset( $data['otp_id'] ) ? (string) $data['otp_id'] : '';

        if ( '' === $otp_id ) {
            return array( Intelebox_OTP_Result::failure( 'unavailable' ), false );
        }

        $result = Intelebox_OTP_Result::success(
            array(
                'otp_id'  => $otp_id,
                'status'  => isset( $data['status'] ) ? (string) $data['status'] : '',
                'channel' => isset( $data['channel'] ) ? (string) $data['channel'] : '',
                'masked'  => isset( $data['masked_recipient'] ) ? (string) $data['masked_recipient'] : '',
            )
        );

        $completion = isset( $data['completion'] ) ? (string) $data['completion'] : '';
        $action_url = isset( $data['action_url'] ) ? $data['action_url'] : null;
        $needs_resend = ( 'code' !== $completion || ! empty( $action_url ) );

        return array( $result, $needs_resend );
    }

    /**
     * Turn a non-2xx response into one of the plugin's error codes.
     *
     * @param array $response Normalised response from `request()`.
     * @return Intelebox_OTP_Result
     */
    private function error_result( array $response ): Intelebox_OTP_Result
    {
        $http  = (int) $response['code'];
        $retry = isset( $response['retry_after'] ) ? (int) $response['retry_after'] : 0;
        $body  = is_array( $response['body'] ) ? $response['body'] : array();
        $type  = isset( $body['error']['type'] ) ? (string) $body['error']['type'] : '';

        switch ( $http ) {
            case 401:
                $error = 'bad_key';
                break;
            case 402:
                $error = 'no_balance';
                break;
            case 403:
                $error = 'blocked';
                break;
            case 404:
                $error = 'expired';
                break;
            case 409:
                $error = ( 'ResendNotAllowedError' === $type ) ? 'rate_limited' : 'no_channel';
                break;
            case 422:
                $error = 'invalid_number';
                break;
            case 429:
                $error = 'rate_limited';
                break;
            default:
                $error = 'unavailable';
                break;
        }

        return Intelebox_OTP_Result::failure( $error, $retry, $type );
    }

    /**
     * Perform one API call. Overridden in tests to fake responses.
     *
     * @param string $method HTTP method.
     * @param string $path   Path after the API base, e.g. `/otp/send`.
     * @param array  $body   JSON body for POST requests.
     * @return array{code: int, body: array, retry_after: int, transport_error: bool}
     */
    protected function request( string $method, string $path, array $body = array() ): array
    {
        $args = array(
            'method'  => $method,
            'timeout' => self::TIMEOUT,
            'headers' => array(
                'Authorization' => 'Bearer ' . $this->api_key,
                'Accept'        => 'application/json',
            ),
        );

        if ( 'POST' === $method ) {
            $args['headers']['Content-Type'] = 'application/json';
            $args['body']                    = wp_json_encode( $body );
        }

        $response = wp_remote_request( self::API_BASE . $path, $args );

        if ( is_wp_error( $response ) ) {
            return array(
                'code'            => 0,
                'body'            => array(),
                'retry_after'     => 0,
                'transport_error' => true,
            );
        }

        $decoded = json_decode( (string) wp_remote_retrieve_body( $response ), true );

        return array(
            'code'            => (int) wp_remote_retrieve_response_code( $response ),
            'body'            => is_array( $decoded ) ? $decoded : array(),
            'retry_after'     => self::parse_retry_after( wp_remote_retrieve_header( $response, 'retry-after' ) ),
            'transport_error' => false,
        );
    }

    /**
     * Read a `Retry-After` header: seconds, or an HTTP date.
     *
     * @param mixed $value Raw header value.
     * @return int Seconds, 0 when absent or unreadable.
     */
    public static function parse_retry_after( $value ): int
    {
        if ( is_array( $value ) ) {
            $value = reset( $value );
        }

        $value = trim( (string) $value );

        if ( '' === $value ) {
            return 0;
        }

        if ( ctype_digit( $value ) ) {
            return (int) $value;
        }

        $time = strtotime( $value );
        if ( false === $time ) {
            return 0;
        }

        return max( 0, $time - time() );
    }
}
