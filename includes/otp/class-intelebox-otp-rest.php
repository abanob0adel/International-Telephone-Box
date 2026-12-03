<?php
/**
 * Public OTP REST endpoints.
 *
 * Three routes under `intelebox/v1`:
 *
 * - `POST /otp/send`   ask for a code
 * - `POST /otp/verify` check a code
 * - `POST /otp/resend` send the same request again
 *
 * They are public by design: a visitor has no account yet. The `otp_id` the
 * provider returns stays in a transient and is never sent to the browser.
 *
 * @package International_Telephone_Box
 */

namespace International_Telephone_Box;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Class Intelebox_OTP_Rest
 *
 * The `handle_*` methods contain the state machine and return plain arrays so
 * they can be unit-tested without WordPress. The REST callbacks only parse
 * parameters and translate the arrays to `WP_REST_Response` / `WP_Error`.
 */
class Intelebox_OTP_Rest
{

    /**
     * REST namespace.
     */
    const REST_NAMESPACE = 'intelebox/v1';

    /**
     * Transient prefix for a pending request.
     */
    const REQUEST_TRANSIENT_PREFIX = 'intelebox_otp_r_';

    /**
     * Transient prefix for the rate-limit buckets.
     */
    const RATE_TRANSIENT_PREFIX = 'intelebox_otp_l_';

    /**
     * How long a request token stays valid, in seconds (10 minutes).
     */
    const REQUEST_TTL = 600;

    /**
     * How many wrong codes a request allows.
     */
    const MAX_ATTEMPTS = 5;

    /**
     * Seconds before the visitor may ask for the code again.
     */
    const RESEND_IN = 30;

    /**
     * Provider used by this instance, or null for the active provider.
     *
     * @var Intelebox_OTP_Provider|null
     */
    private $provider;

    /**
     * Constructor.
     *
     * @param Intelebox_OTP_Provider|null $provider Optional provider, used by tests.
     */
    public function __construct( ?Intelebox_OTP_Provider $provider = null )
    {
        $this->provider = $provider;
    }

    /**
     * Register the three routes.
     *
     * @return void
     */
    public function register_routes(): void
    {
        if ( ! Intelebox_OTP::is_active() ) {
            return;
        }

        register_rest_route(
            self::REST_NAMESPACE,
            '/otp/send',
            array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'send' ),
                'permission_callback' => '__return_true',
            )
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/otp/verify',
            array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'verify' ),
                'permission_callback' => '__return_true',
            )
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/otp/resend',
            array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'resend' ),
                'permission_callback' => '__return_true',
            )
        );
    }

    /**
     * `POST /otp/send`.
     *
     * @param \WP_REST_Request $request REST request.
     * @return \WP_REST_Response|\WP_Error
     */
    public function send( $request )
    {
        return $this->respond( $this->handle_send( $this->string_param( $request, 'phone' ), $this->client_ip() ) );
    }

    /**
     * `POST /otp/verify`.
     *
     * @param \WP_REST_Request $request REST request.
     * @return \WP_REST_Response|\WP_Error
     */
    public function verify( $request )
    {
        return $this->respond( $this->handle_verify( $this->string_param( $request, 'request' ), $this->string_param( $request, 'code' ) ) );
    }

    /**
     * `POST /otp/resend`.
     *
     * @param \WP_REST_Request $request REST request.
     * @return \WP_REST_Response|\WP_Error
     */
    public function resend( $request )
    {
        return $this->respond( $this->handle_resend( $this->string_param( $request, 'request' ), $this->client_ip() ) );
    }

    /**
     * Ask the provider to send a code.
     *
     * @param string $phone     What the visitor typed.
     * @param string $client_ip Visitor IP address, or ''.
     * @return array
     */
    public function handle_send( string $phone, string $client_ip ): array
    {
        if ( ! Intelebox_OTP::is_active() ) {
            return $this->error( 'unavailable', 503 );
        }

        $checked = $this->validate_phone( $phone );
        if ( isset( $checked['error'] ) ) {
            return $checked;
        }
        $e164 = $checked['e164'];

        $now   = $this->now();
        $limit = $this->check_rate_limits( $this->send_rules( $e164, $client_ip ), $now );
        if ( ! $limit['allowed'] ) {
            return $this->error( 'rate_limited', 429, array( 'retry_after' => $limit['retry_after'] ) );
        }

        $provider = $this->provider();
        if ( ! $provider ) {
            return $this->error( 'unavailable', 503 );
        }

        $result = $provider->send( $e164, $client_ip, $this->locale() );
        if ( ! $result->ok ) {
            Intelebox_OTP::record_error( $result );

            return $this->provider_error( $result );
        }

        if ( '' === $result->otp_id ) {
            return $this->error( 'unavailable', 503 );
        }

        $token = wp_generate_password( 32, false );
        if ( ! is_string( $token ) || 1 !== preg_match( '/^[A-Za-z0-9]{32}$/', $token ) ) {
            return $this->error( 'unavailable', 503 );
        }

        set_transient(
            $this->request_name( $token ),
            array(
                'otp_id'   => $result->otp_id,
                'phone'    => $e164,
                'attempts' => 0,
                'expires'  => $now + self::REQUEST_TTL,
            ),
            self::REQUEST_TTL
        );

        return array(
            'status' => 200,
            'body'   => array(
                'request'   => $token,
                'masked'    => $result->masked,
                'channel'   => $result->channel,
                'resend_in' => self::RESEND_IN,
            ),
        );
    }

    /**
     * Check a code against a pending request.
     *
     * @param string $token Request token from `/otp/send`.
     * @param string $code  Code the visitor typed.
     * @return array
     */
    public function handle_verify( string $token, string $code ): array
    {
        if ( ! Intelebox_OTP::is_active() ) {
            return $this->error( 'unavailable', 503 );
        }

        $token = $this->clean_token( $token );
        if ( '' === $token ) {
            return $this->error( 'expired', 410 );
        }

        $name = $this->request_name( $token );
        $data = get_transient( $name );
        if ( ! is_array( $data ) || empty( $data['otp_id'] ) || empty( $data['phone'] ) ) {
            return $this->error( 'expired', 410 );
        }

        if ( isset( $data['expires'] ) && (int) $data['expires'] <= $this->now() ) {
            delete_transient( $name );

            return $this->error( 'expired', 410 );
        }

        $attempts = isset( $data['attempts'] ) ? (int) $data['attempts'] : 0;
        if ( $attempts >= self::MAX_ATTEMPTS ) {
            return $this->error( 'too_many_attempts', 429 );
        }

        $code = preg_replace( '/\D/', '', $code );
        if ( '' === $code ) {
            return $this->wrong_code( $name, $data, $attempts );
        }

        $provider = $this->provider();
        if ( ! $provider ) {
            return $this->error( 'unavailable', 503 );
        }

        $result = $provider->verify( (string) $data['otp_id'], $code );
        if ( $result->ok && $result->matched ) {
            $phone = (string) $data['phone'];
            delete_transient( $name );
            $this->mark_verified( $phone );

            return array(
                'status' => 200,
                'body'   => array(
                    'verified' => true,
                    'phone'    => $phone,
                ),
            );
        }

        if ( 'wrong_code' === $result->error ) {
            return $this->wrong_code( $name, $data, $attempts );
        }

        if ( 'too_many_attempts' === $result->error || 'expired' === $result->error ) {
            delete_transient( $name );

            return 'too_many_attempts' === $result->error
                ? $this->error( 'too_many_attempts', 429 )
                : $this->error( 'expired', 410 );
        }

        Intelebox_OTP::record_error( $result );

        return $this->provider_error( $result );
    }

    /**
     * Send the same provider request again.
     *
     * @param string $token     Request token from `/otp/send`.
     * @param string $client_ip Visitor IP address, or ''.
     * @return array
     */
    public function handle_resend( string $token, string $client_ip = '' ): array
    {
        if ( ! Intelebox_OTP::is_active() ) {
            return $this->error( 'unavailable', 503 );
        }

        $token = $this->clean_token( $token );
        if ( '' === $token ) {
            return $this->error( 'expired', 410 );
        }

        $name = $this->request_name( $token );
        $data = get_transient( $name );
        if ( ! is_array( $data ) || empty( $data['otp_id'] ) || empty( $data['phone'] ) ) {
            return $this->error( 'expired', 410 );
        }

        $now = $this->now();
        if ( isset( $data['expires'] ) && (int) $data['expires'] <= $now ) {
            delete_transient( $name );

            return $this->error( 'expired', 410 );
        }

        $limit = $this->check_rate_limits( $this->send_rules( (string) $data['phone'], $client_ip ), $now );
        if ( ! $limit['allowed'] ) {
            return $this->error( 'rate_limited', 429, array( 'retry_after' => $limit['retry_after'] ) );
        }

        $provider = $this->provider();
        if ( ! $provider ) {
            return $this->error( 'unavailable', 503 );
        }

        $result = $provider->resend( (string) $data['otp_id'] );
        if ( ! $result->ok ) {
            if ( 'expired' === $result->error ) {
                delete_transient( $name );

                return $this->error( 'expired', 410 );
            }

            Intelebox_OTP::record_error( $result );

            return $this->provider_error( $result );
        }

        if ( '' !== $result->otp_id ) {
            $data['otp_id'] = $result->otp_id;
            $ttl            = isset( $data['expires'] ) ? max( 1, (int) $data['expires'] - $now ) : self::REQUEST_TTL;
            set_transient( $name, $data, $ttl );
        }

        return array(
            'status' => 200,
            'body'   => array(
                'request'   => $token,
                'masked'    => $result->masked,
                'channel'   => $result->channel,
                'resend_in' => self::RESEND_IN,
            ),
        );
    }

    /**
     * Check a set of rate-limit windows without recording anything.
     *
     * Pure function: timestamps in, allowed / retry_after out.
     *
     * @param int[] $timestamps Previous event timestamps.
     * @param int   $now        Current timestamp.
     * @param int   $window     Window length in seconds.
     * @param int   $max        Maximum events allowed in the window.
     * @return array{allowed: bool, retry_after: int}
     */
    public static function window_check( array $timestamps, int $now, int $window, int $max ): array
    {
        $window = max( 1, $window );
        $max    = max( 0, $max );

        $kept = array();
        foreach ( $timestamps as $timestamp ) {
            $timestamp = (int) $timestamp;
            if ( $timestamp > ( $now - $window ) && $timestamp <= $now ) {
                $kept[] = $timestamp;
            }
        }

        if ( count( $kept ) >= $max ) {
            sort( $kept );
            $retry = max( 1, (int) $kept[0] + $window - $now );

            return array(
                'allowed'     => false,
                'retry_after' => $retry,
            );
        }

        return array(
            'allowed'     => true,
            'retry_after' => 0,
        );
    }

    /**
     * Check and record the send limits.
     *
     * @param array $rules Map of key => list of [ window, max ].
     * @param int   $now   Current timestamp.
     * @return array{allowed: bool, retry_after: int}
     */
    private function check_rate_limits( array $rules, int $now ): array
    {
        foreach ( $rules as $key => $windows ) {
            $timestamps = $this->get_events( $key );
            foreach ( $windows as $window ) {
                $check = self::window_check( $timestamps, $now, (int) $window[0], (int) $window[1] );
                if ( ! $check['allowed'] ) {
                    return $check;
                }
            }
        }

        foreach ( $rules as $key => $windows ) {
            $longest    = 0;
            foreach ( $windows as $window ) {
                $longest = max( $longest, (int) $window[0] );
            }
            $timestamps   = $this->get_events( $key );
            $timestamps[] = $now;
            $this->save_events( $key, $timestamps, max( 1, $longest ) );
        }

        return array(
            'allowed'     => true,
            'retry_after' => 0,
        );
    }

    /**
     * Build the send/resend limit rules.
     *
     * @param string $e164      Normalised phone number.
     * @param string $client_ip Visitor IP address, or ''.
     * @return array
     */
    private function send_rules( string $e164, string $client_ip ): array
    {
        $rules = array(
            'phone:' . $e164 => array(
                array( 30, 1 ),
                array( 600, 3 ),
            ),
        );

        if ( '' !== $client_ip ) {
            $rules[ 'ip:' . $client_ip ] = array(
                array( 600, 5 ),
                array( 86400, 20 ),
            );
        }

        $site_limit            = (int) apply_filters( 'intelebox_otp_site_hourly_limit', 100 );
        $rules['site'] = array(
            array( 3600, max( 1, $site_limit ) ),
        );

        return $rules;
    }

    /**
     * Read one rate-limit bucket.
     *
     * @param string $key Bucket key.
     * @return int[]
     */
    private function get_events( string $key ): array
    {
        $events = get_transient( self::RATE_TRANSIENT_PREFIX . wp_hash( $key ) );
        if ( ! is_array( $events ) ) {
            return array();
        }

        $clean = array();
        foreach ( $events as $event ) {
            $event = (int) $event;
            if ( $event > 0 ) {
                $clean[] = $event;
            }
        }

        return $clean;
    }

    /**
     * Write one rate-limit bucket.
     *
     * @param string $key Bucket key.
     * @param int[]  $timestamps Event timestamps.
     * @param int    $ttl Transient lifetime.
     * @return void
     */
    private function save_events( string $key, array $timestamps, int $ttl ): void
    {
        set_transient( self::RATE_TRANSIENT_PREFIX . wp_hash( $key ), array_values( $timestamps ), max( 1, $ttl ) );
    }

    /**
     * Validate and normalise the submitted phone number.
     *
     * @param string $phone Raw phone number.
     * @return array{ e164: string }|array{ error: string, message: string, status: int, retry_after: int, attempts_left: null }
     */
    private function validate_phone( string $phone ): array
    {
        $phone = trim( $phone );
        if ( '' === $phone ) {
            return $this->error( 'invalid_number', 422 );
        }

        $check = Intelebox_Validator::check( $phone );

        if ( 'unavailable' === $check['code'] ) {
            if ( 1 !== preg_match( '/^\+[1-9]\d{6,14}$/', $phone ) ) {
                return $this->error( 'invalid_number', 422 );
            }

            return array( 'e164' => $phone );
        }

        if ( 'not_allowed' === $check['code'] ) {
            return $this->error( 'not_allowed', 422 );
        }

        if ( empty( $check['ok'] ) || empty( $check['e164'] ) ) {
            return $this->error( 'invalid_number', 422 );
        }

        return array( 'e164' => (string) $check['e164'] );
    }

    /**
     * Count a wrong code and return the 422 response.
     *
     * @param string $name     Request transient name.
     * @param array  $data     Request data.
     * @param int    $attempts Attempts already used.
     * @return array
     */
    private function wrong_code( string $name, array $data, int $attempts ): array
    {
        ++$attempts;
        $left = max( 0, self::MAX_ATTEMPTS - $attempts );

        $data['attempts'] = $attempts;
        $ttl              = isset( $data['expires'] ) ? max( 1, (int) $data['expires'] - $this->now() ) : self::REQUEST_TTL;
        set_transient( $name, $data, $ttl );

        return $this->error( 'wrong_code', 422, array( 'attempts_left' => $left ) );
    }

    /**
     * Translate a failed provider call to a visitor response.
     *
     * @param Intelebox_OTP_Result $result Provider result.
     * @return array
     */
    private function provider_error( Intelebox_OTP_Result $result ): array
    {
        switch ( $result->error ) {
            case 'invalid_number':
                return $this->error( 'invalid_number', 422 );
            case 'no_channel':
                return $this->error( 'no_channel', 422 );
            case 'blocked':
                // A refusal for this number (country, IP, policy), not an outage.
                return $this->error( 'no_channel', 403 );
            case 'rate_limited':
                return $this->error( 'rate_limited', 429, array( 'retry_after' => max( 1, (int) $result->retry_after ) ) );
            case 'expired':
                return $this->error( 'expired', 410 );
            case 'too_many_attempts':
                return $this->error( 'too_many_attempts', 429 );
            case 'wrong_code':
                return $this->error( 'wrong_code', 422, array( 'attempts_left' => 0 ) );
            default:
                return $this->error( 'unavailable', 503 );
        }
    }

    /**
     * Build an error result array.
     *
     * @param string $code       Error code.
     * @param int    $status     HTTP status.
     * @param array  $extra      Extra fields, e.g. retry_after.
     * @return array
     */
    private function error( string $code, int $status, array $extra = array() ): array
    {
        return array(
            'error'         => $code,
            'message'       => $this->message( $code, $extra ),
            'status'        => $status,
            'retry_after'   => isset( $extra['retry_after'] ) ? max( 0, (int) $extra['retry_after'] ) : 0,
            'attempts_left' => isset( $extra['attempts_left'] ) ? (int) $extra['attempts_left'] : null,
        );
    }

    /**
     * Visitor-facing error message.
     *
     * @param string $code  Error code.
     * @param array  $extra Extra fields used by the message.
     * @return string
     */
    private function message( string $code, array $extra = array() ): string
    {
        switch ( $code ) {
            case 'invalid_number':
                return __( 'Please enter a valid phone number.', 'international-telephone-box' );
            case 'not_allowed':
                return __( 'Phone numbers from this country are not accepted.', 'international-telephone-box' );
            case 'no_channel':
                return __( 'We cannot send a code to this number. Please try another number.', 'international-telephone-box' );
            case 'rate_limited':
                return sprintf(
                    /* translators: %d: seconds to wait before trying again. */
                    __( 'Too many requests. Please try again in %d seconds.', 'international-telephone-box' ),
                    isset( $extra['retry_after'] ) ? max( 1, (int) $extra['retry_after'] ) : 60
                );
            case 'wrong_code':
                return sprintf(
                    /* translators: %d: attempts left for this code request. */
                    __( 'The code is not correct. You have %d attempts left.', 'international-telephone-box' ),
                    isset( $extra['attempts_left'] ) ? max( 0, (int) $extra['attempts_left'] ) : 0
                );
            case 'expired':
                return __( 'This code request has expired. Please ask for a new code.', 'international-telephone-box' );
            case 'too_many_attempts':
                return __( 'Too many wrong codes. Please ask for a new code.', 'international-telephone-box' );
            default:
                return __( 'Phone verification is temporarily unavailable. Please try again later.', 'international-telephone-box' );
        }
    }

    /**
     * Translate a handler result to a REST response.
     *
     * @param array $result Handler result.
     * @return \WP_REST_Response|\WP_Error
     */
    private function respond( array $result )
    {
        if ( isset( $result['error'] ) ) {
            $data = array( 'status' => (int) $result['status'] );
            if ( ! empty( $result['retry_after'] ) ) {
                $data['retry_after'] = (int) $result['retry_after'];
            }
            if ( null !== $result['attempts_left'] ) {
                $data['attempts_left'] = (int) $result['attempts_left'];
            }

            return new \WP_Error( $result['error'], $result['message'], $data );
        }

        return rest_ensure_response( $result['body'] );
    }

    /**
     * Read a string parameter.
     *
     * @param \WP_REST_Request $request REST request.
     * @param string           $key     Parameter name.
     * @return string
     */
    private function string_param( $request, string $key ): string
    {
        if ( ! is_object( $request ) || ! method_exists( $request, 'get_param' ) ) {
            return '';
        }

        $value = $request->get_param( $key );

        return is_string( $value ) ? trim( $value ) : '';
    }

    /**
     * The visitor IP, as WordPress sees it.
     *
     * `X-Forwarded-For` is not trusted by default. Sites behind a proxy can
     * replace the value with the `intelebox_otp_client_ip` filter.
     *
     * @return string '' when there is no valid IP.
     */
    private function client_ip(): string
    {
        $ip = isset( $_SERVER['REMOTE_ADDR'] ) && is_string( $_SERVER['REMOTE_ADDR'] ) ? $_SERVER['REMOTE_ADDR'] : '';
        $ip = (string) apply_filters( 'intelebox_otp_client_ip', $ip );

        return false === filter_var( $ip, FILTER_VALIDATE_IP ) ? '' : $ip;
    }

    /**
     * Two-letter site language.
     *
     * @return string
     */
    private function locale(): string
    {
        $locale = function_exists( 'determine_locale' ) ? determine_locale() : '';
        $locale = is_string( $locale ) ? strtolower( substr( $locale, 0, 2 ) ) : '';

        return 1 === preg_match( '/^[a-z]{2}$/', $locale ) ? $locale : '';
    }

    /**
     * Validate the request token shape.
     *
     * @param string $token Raw token.
     * @return string '' when malformed.
     */
    private function clean_token( string $token ): string
    {
        $token = trim( $token );

        return 1 === preg_match( '/^[A-Za-z0-9]{32}$/', $token ) ? $token : '';
    }

    /**
     * Transient name for a request token.
     *
     * @param string $token Request token.
     * @return string
     */
    private function request_name( string $token ): string
    {
        return self::REQUEST_TRANSIENT_PREFIX . wp_hash( $token );
    }

    /**
     * The active provider, or the injected one.
     *
     * @return Intelebox_OTP_Provider|null
     */
    private function provider(): ?Intelebox_OTP_Provider
    {
        return $this->provider ? $this->provider : Intelebox_OTP::provider();
    }

    /**
     * Current timestamp. Tests override this.
     *
     * @return int
     */
    protected function now(): int
    {
        return time();
    }

    /**
     * Remember a verified number. Tests override this.
     *
     * @param string $phone Verified phone number.
     * @return void
     */
    protected function mark_verified( string $phone ): void
    {
        Intelebox_OTP::mark_verified( $phone );
    }
}
