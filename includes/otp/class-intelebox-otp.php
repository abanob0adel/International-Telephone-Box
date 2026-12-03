<?php
/**
 * OTP settings, provider registry and status for International Telephone Box.
 *
 * @package International_Telephone_Box
 */

namespace International_Telephone_Box;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Class Intelebox_OTP
 *
 * Owns three options:
 *
 * - `intelebox_otp` (autoload yes): the public settings.
 * - `intelebox_otp_api_key` (autoload no): the provider secret. Never printed.
 * - `intelebox_otp_last_error` (autoload no): the last serious provider error.
 *
 * Every value is sanitised on save and re-validated on read, like
 * `Intelebox_Settings` and `Intelebox_Appearance`.
 */
class Intelebox_OTP
{

    /**
     * Settings option name.
     */
    const OPTION_NAME = 'intelebox_otp';

    /**
     * Settings API group for the OTP page.
     */
    const OPTION_GROUP = 'intelebox_otp_group';

    /**
     * API key option name (autoload no).
     */
    const API_KEY_OPTION = 'intelebox_otp_api_key';

    /**
     * Last provider error option name (autoload no).
     */
    const LAST_ERROR_OPTION = 'intelebox_otp_last_error';

    /**
     * Provider used when none is stored or the stored one is gone.
     */
    const PROVIDER_DEFAULT = 'otp_com';

    /**
     * Allowed values for `if_unavailable`.
     */
    const IF_UNAVAILABLE = array( 'allow', 'block' );

    /**
     * Every error code a provider result may carry.
     */
    const ERROR_CODES = array(
        '',
        'bad_key',
        'no_balance',
        'blocked',
        'no_channel',
        'invalid_number',
        'rate_limited',
        'wrong_code',
        'expired',
        'too_many_attempts',
        'unavailable',
    );

    /**
     * Errors worth showing on the OTP page and keeping for 10 minutes.
     */
    const LOGGED_ERRORS = array( 'bad_key', 'no_balance', 'blocked', 'unavailable' );

    /**
     * Cookie that remembers a verified visitor.
     */
    const COOKIE_NAME = 'intelebox_otp';

    /**
     * User meta key holding verified numbers for a logged-in user.
     */
    const VERIFIED_META = 'intelebox_verified_phones';

    /**
     * Transient prefix for a visitor's verified numbers.
     */
    const VERIFIED_TRANSIENT_PREFIX = 'intelebox_otp_v_';

    /**
     * Most verified numbers kept per visitor / user.
     */
    const MAX_VERIFIED = 5;

    /**
     * Verified-number lifetime, in seconds (1 day).
     */
    const VERIFIED_TTL = 86400;

    /**
     * How long a logged provider error makes the service "unavailable".
     */
    const UNAVAILABLE_TTL = 600;

    /**
     * Register the settings and the private options.
     *
     * Hooked on `admin_init`.
     */
    public static function register_settings()
    {
        register_setting(
            self::OPTION_GROUP,
            self::OPTION_NAME,
            array(
                'type'              => 'array',
                'sanitize_callback' => array( self::class, 'sanitize' ),
                'default'           => self::defaults(),
                'show_in_rest'      => false,
            )
        );

        register_setting(
            self::OPTION_GROUP,
            self::API_KEY_OPTION,
            array(
                'type'              => 'string',
                'sanitize_callback' => array( self::class, 'sanitize_api_key' ),
                'show_in_rest'      => false,
                'autoload'          => false,
            )
        );

        // WordPress versions before 6.6 ignore the `autoload` argument above.
        // Creating the options with autoload "no" now means later updates keep it.
        if ( false === get_option( self::API_KEY_OPTION, false ) ) {
            add_option( self::API_KEY_OPTION, '', '', 'no' );
        }
        if ( false === get_option( self::LAST_ERROR_OPTION, false ) ) {
            add_option( self::LAST_ERROR_OPTION, array(), '', 'no' );
        }
    }

    /**
     * Defaults for every public key.
     *
     * @return array
     */
    public static function defaults(): array
    {
        return array(
            'enabled'        => false,
            'provider'       => self::PROVIDER_DEFAULT,
            // Server-side checks.
            'woocommerce'    => true,
            'cf7'            => true,
            // Browser-only check.
            'other_forms'    => false,
            'if_unavailable' => 'allow',
        );
    }

    /**
     * Read the stored settings, merged over defaults and re-validated.
     *
     * @return array
     */
    public static function get(): array
    {
        $stored = get_option( self::OPTION_NAME, array() );

        if ( ! is_array( $stored ) ) {
            $stored = array();
        }

        return self::sanitize( array_merge( self::defaults(), $stored ), false );
    }

    /**
     * Sanitize callback for `register_setting`, and the single source of truth
     * for validation. Unknown keys are dropped; bad values fall back to defaults.
     *
     * @param mixed $input         Raw value.
     * @param bool  $report_errors Whether to raise `add_settings_error` notices.
     * @return array
     */
    public static function sanitize( $input, bool $report_errors = true ): array
    {
        $defaults = self::defaults();
        $input    = is_array( $input ) ? $input : array();

        $current = get_option( self::OPTION_NAME, array() );
        $current = is_array( $current ) ? $current : array();

        $providers = self::providers();
        $provider  = isset( $input['provider'] ) && is_string( $input['provider'] )
            ? strtolower( trim( $input['provider'] ) )
            : '';
        if ( '' === $provider || ! isset( $providers[ $provider ] ) ) {
            $provider = isset( $providers[ self::PROVIDER_DEFAULT ] )
                ? self::PROVIDER_DEFAULT
                : (string) array_key_first( $providers );
        }

        $if_unavailable = isset( $input['if_unavailable'] ) && is_string( $input['if_unavailable'] )
            ? strtolower( trim( $input['if_unavailable'] ) )
            : '';
        if ( ! in_array( $if_unavailable, self::IF_UNAVAILABLE, true ) ) {
            $if_unavailable = $defaults['if_unavailable'];
        }

        return array(
            'enabled'        => self::sanitize_toggle( $input, 'enabled', $current, $defaults ),
            'provider'       => $provider,
            'woocommerce'    => self::sanitize_toggle( $input, 'woocommerce', $current, $defaults ),
            'cf7'            => self::sanitize_toggle( $input, 'cf7', $current, $defaults ),
            'other_forms'    => self::sanitize_toggle( $input, 'other_forms', $current, $defaults ),
            'if_unavailable' => $if_unavailable,
        );
    }

    /**
     * Sanitize the API key field.
     *
     * An empty field keeps the stored key. The Remove key checkbox deletes it.
     * A malformed key is rejected with a notice and never replaces a good one.
     *
     * @param mixed $value Submitted value.
     * @return string
     */
    public static function sanitize_api_key( $value ): string
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- options.php checked the nonce and capability.
        $remove = isset( $_POST['intelebox_otp_remove_key'] ) && '1' === (string) $_POST['intelebox_otp_remove_key'];

        if ( $remove ) {
            return '';
        }

        $value = is_string( $value ) ? trim( wp_unslash( $value ) ) : '';
        $stored = self::api_key();

        if ( '' === $value ) {
            return $stored;
        }

        $provider = self::provider();
        $error    = $provider ? $provider->validate_key( $value ) : '';

        if ( '' !== $error ) {
            if ( function_exists( 'add_settings_error' ) ) {
                add_settings_error( self::API_KEY_OPTION, 'intelebox_otp_invalid_key', $error, 'error' );
            }
            return $stored;
        }

        // An error logged with the old key says nothing about the new one.
        if ( $value !== $stored ) {
            update_option( self::LAST_ERROR_OPTION, array(), false );
        }

        return $value;
    }

    /**
     * All registered providers, keyed by id.
     *
     * @return array<string, Intelebox_OTP_Provider>
     */
    public static function providers(): array
    {
        $providers = array(
            self::PROVIDER_DEFAULT => new Intelebox_OTP_Com(),
        );

        /**
         * Filters the available OTP providers.
         *
         * @param array<string, Intelebox_OTP_Provider> $providers Provider objects keyed by id.
         */
        $filtered = apply_filters( 'intelebox_otp_providers', $providers );

        if ( ! is_array( $filtered ) ) {
            return $providers;
        }

        $clean = array();
        foreach ( $filtered as $id => $provider ) {
            if ( is_string( $id ) && '' !== $id && $provider instanceof Intelebox_OTP_Provider ) {
                $clean[ $id ] = $provider;
            }
        }

        return ! empty( $clean ) ? $clean : $providers;
    }

    /**
     * The provider selected in the settings.
     *
     * @return Intelebox_OTP_Provider|null
     */
    public static function provider(): ?Intelebox_OTP_Provider
    {
        $providers = self::providers();
        $settings  = self::get();
        $id        = $settings['provider'];

        if ( isset( $providers[ $id ] ) ) {
            return $providers[ $id ];
        }

        $first = reset( $providers );

        return ( $first instanceof Intelebox_OTP_Provider ) ? $first : null;
    }

    /**
     * Whether verification is on and a key is saved.
     *
     * @return bool
     */
    public static function is_active(): bool
    {
        $settings = self::get();

        return ! empty( $settings['enabled'] ) && '' !== self::api_key();
    }

    /**
     * Whether the saved key is an otp.com sandbox key.
     *
     * @return bool
     */
    public static function is_sandbox(): bool
    {
        return 0 === strpos( self::api_key(), 'otp_test_' );
    }

    /**
     * The saved API key, or ''.
     *
     * @return string
     */
    public static function api_key(): string
    {
        $key = get_option( self::API_KEY_OPTION, '' );

        return is_string( $key ) ? trim( $key ) : '';
    }

    /**
     * The API key as shown in the admin placeholder: prefix, dots, last 4.
     *
     * @return string '' when no key is saved.
     */
    public static function masked_key(): string
    {
        $key = self::api_key();

        if ( '' === $key ) {
            return '';
        }

        $prefix = '';
        if ( 0 === strpos( $key, 'otp_test_' ) ) {
            $prefix = 'otp_test_';
        } elseif ( 0 === strpos( $key, 'otp_live_' ) ) {
            $prefix = 'otp_live_';
        }

        return $prefix . '••••' . substr( $key, -4 );
    }

    /**
     * Remember a serious provider error for the OTP page.
     *
     * @param Intelebox_OTP_Result $result Provider result.
     */
    public static function record_error( Intelebox_OTP_Result $result ): void
    {
        if ( ! in_array( $result->error, self::LOGGED_ERRORS, true ) ) {
            return;
        }

        $message = self::error_label( $result->error );
        if ( '' !== $result->raw_type ) {
            $message .= ' (' . $result->raw_type . ')';
        }

        update_option(
            self::LAST_ERROR_OPTION,
            array(
                'time'    => time(),
                'type'    => $result->error,
                'message' => $message,
            ),
            false
        );
    }

    /**
     * The last recorded provider error.
     *
     * @return array{time: int, type: string, message: string}
     */
    public static function last_error(): array
    {
        $stored = get_option( self::LAST_ERROR_OPTION, array() );

        if ( ! is_array( $stored ) ) {
            $stored = array();
        }

        return array(
            'time'    => isset( $stored['time'] ) ? (int) $stored['time'] : 0,
            'type'    => isset( $stored['type'] ) ? (string) $stored['type'] : '',
            'message' => isset( $stored['message'] ) ? (string) $stored['message'] : '',
        );
    }

    /**
     * Translated label for an error code.
     *
     * @param string $code One of `ERROR_CODES`.
     * @return string '' for '' or an unknown code.
     */
    public static function error_label( string $code ): string
    {
        switch ( $code ) {
            case 'bad_key':
                return __( 'The otp.com API key is not valid. Check it on this page.', 'international-telephone-box' );
            case 'no_balance':
                return __( 'Your otp.com account has no balance.', 'international-telephone-box' );
            case 'blocked':
                return __( 'otp.com blocked this message (country, IP address or sending policy).', 'international-telephone-box' );
            case 'no_channel':
                return __( 'otp.com has no enabled channel for this number.', 'international-telephone-box' );
            case 'invalid_number':
                return __( 'otp.com rejected the phone number.', 'international-telephone-box' );
            case 'rate_limited':
                return __( 'Too many codes were requested. Wait a moment and try again.', 'international-telephone-box' );
            case 'wrong_code':
                return __( 'The code is not correct.', 'international-telephone-box' );
            case 'expired':
                return __( 'The code has expired. Ask for a new one.', 'international-telephone-box' );
            case 'too_many_attempts':
                return __( 'Too many wrong codes. Ask for a new code.', 'international-telephone-box' );
            case 'unavailable':
                return __( 'otp.com could not be reached. Try again later.', 'international-telephone-box' );
            default:
                return '';
        }
    }

    /**
     * Front-end settings for public/js/intelebox-otp.js (window.inteleboxConfig.otp).
     *
     * Per-visitor data (REST nonce, verified numbers) is only added for
     * logged-in users: guest pages may be cached and shown to other visitors.
     *
     * @return array
     */
    public static function public_config(): array
    {
        $settings = self::get();

        $config = array(
            'restUrl'    => esc_url_raw( rest_url( 'intelebox/v1/' ) ),
            'locations'  => array(
                'woocommerce' => self::enforcement_enabled( 'woocommerce' ),
                'cf7'         => self::enforcement_enabled( 'cf7' ),
                'other'       => self::enforcement_enabled( 'other_forms' ),
            ),
            'isCheckout' => function_exists( 'is_checkout' ) && is_checkout(),
            'failOpen'   => 'allow' === $settings['if_unavailable'],
            'sandbox'    => self::is_sandbox(),
            'nonce'      => '',
            'verified'   => array(),
            'strings'    => array(
                'send'        => __( 'Send code', 'international-telephone-box' ),
                'sending'     => __( 'Sending…', 'international-telephone-box' ),
                /* translators: 1: masked phone number, 2: channel, e.g. SMS or WhatsApp. */
                'codeLabel'   => __( 'Enter the code sent to %1$s by %2$s', 'international-telephone-box' ),
                'channels'    => array(
                    'sms'      => __( 'SMS', 'international-telephone-box' ),
                    'whatsapp' => __( 'WhatsApp', 'international-telephone-box' ),
                    'email'    => __( 'email', 'international-telephone-box' ),
                    'telegram' => __( 'Telegram', 'international-telephone-box' ),
                ),
                'verify'      => __( 'Verify', 'international-telephone-box' ),
                'verifying'   => __( 'Checking…', 'international-telephone-box' ),
                'change'      => __( 'Change number', 'international-telephone-box' ),
                'resend'      => __( 'Resend code', 'international-telephone-box' ),
                /* translators: %d: seconds until a new code can be requested. */
                'resendIn'    => __( 'Resend in %d s', 'international-telephone-box' ),
                'verified'    => __( 'Verified', 'international-telephone-box' ),
                'sandbox'     => __( 'Sandbox: use the code 123456.', 'international-telephone-box' ),
                'required'    => __( 'Please verify your phone number first.', 'international-telephone-box' ),
                'unavailable' => __( 'Phone verification is unavailable right now. You can still send the form.', 'international-telephone-box' ),
                'network'     => __( 'Could not connect. Please try again.', 'international-telephone-box' ),
            ),
        );

        if ( is_user_logged_in() ) {
            $config['nonce'] = wp_create_nonce( 'wp_rest' );
            $stored          = get_user_meta( get_current_user_id(), self::VERIFIED_META, true );
            $config['verified'] = is_array( $stored ) ? self::clean_phone_list( $stored ) : array();
        }

        return $config;
    }

    /**
     * The message shown when a phone number has not been verified yet.
     *
     * @return string
     */
    public static function verify_message(): string
    {
        return __( 'Please verify your phone number with the code we sent you.', 'international-telephone-box' );
    }

    /**
     * Whether enforcement should run for a location.
     *
     * Enforcement needs an active provider, the location toggle, and a
     * provider that is not currently failing when `if_unavailable` is
     * `allow`.
     *
     * @param string $location One of `woocommerce`, `cf7`, `other_forms`.
     * @return bool
     */
    public static function enforcement_enabled( string $location ): bool
    {
        if ( ! in_array( $location, array( 'woocommerce', 'cf7', 'other_forms' ), true ) ) {
            return false;
        }

        if ( ! self::is_active() ) {
            return false;
        }

        $settings = self::get();
        if ( empty( $settings[ $location ] ) ) {
            return false;
        }

        if ( 'allow' === $settings['if_unavailable'] && self::provider_unavailable() ) {
            return false;
        }

        return true;
    }

    /**
     * Whether the provider logged a service-level failure in the last 10 minutes.
     *
     * @return bool
     */
    public static function provider_unavailable(): bool
    {
        $last = self::last_error();
        if ( empty( $last['time'] ) || (int) $last['time'] <= 0 ) {
            return false;
        }

        if ( time() - (int) $last['time'] > self::UNAVAILABLE_TTL ) {
            return false;
        }

        return in_array( (string) $last['type'], array( 'bad_key', 'no_balance', 'unavailable' ), true );
    }

    /**
     * Whether a phone number has been verified for this visitor.
     *
     * Compares normalised E.164 numbers only.
     *
     * @param string $e164 Phone number in E.164 form.
     * @return bool
     */
    public static function is_verified( string $e164 ): bool
    {
        $phone = self::normalize_phone( $e164 );
        if ( '' === $phone ) {
            return false;
        }

        $token = self::session_token();
        if ( '' !== $token ) {
            $phones = get_transient( self::VERIFIED_TRANSIENT_PREFIX . wp_hash( $token ) );
            if ( is_array( $phones ) && in_array( $phone, self::clean_phone_list( $phones ), true ) ) {
                return true;
            }
        }

        if ( is_user_logged_in() ) {
            $user_id = (int) get_current_user_id();
            if ( $user_id > 0 ) {
                $stored = get_user_meta( $user_id, self::VERIFIED_META, true );
                if ( is_array( $stored ) && in_array( $phone, self::clean_phone_list( $stored ), true ) ) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Remember a verified phone number for the visitor and the current user.
     *
     * @param string $e164 Phone number in E.164 form.
     * @return void
     */
    public static function mark_verified( string $e164 ): void
    {
        $phone = self::normalize_phone( $e164 );
        if ( '' === $phone ) {
            return;
        }

        $token = self::ensure_session_token();
        if ( '' === $token ) {
            return;
        }

        $key    = self::VERIFIED_TRANSIENT_PREFIX . wp_hash( $token );
        $phones = get_transient( $key );
        $phones = is_array( $phones ) ? self::clean_phone_list( $phones ) : array();
        if ( ! in_array( $phone, $phones, true ) ) {
            array_unshift( $phones, $phone );
        }
        set_transient( $key, array_slice( $phones, 0, self::MAX_VERIFIED ), self::VERIFIED_TTL );

        if ( ! is_user_logged_in() ) {
            return;
        }

        $user_id = (int) get_current_user_id();
        if ( $user_id <= 0 ) {
            return;
        }

        $stored = get_user_meta( $user_id, self::VERIFIED_META, true );
        $stored = is_array( $stored ) ? self::clean_phone_list( $stored ) : array();
        if ( ! in_array( $phone, $stored, true ) ) {
            array_unshift( $stored, $phone );
        }
        update_user_meta( $user_id, self::VERIFIED_META, array_slice( $stored, 0, self::MAX_VERIFIED ) );
    }

    /**
     * Read the verification cookie token.
     *
     * @return string '' when missing or malformed.
     */
    private static function session_token(): string
    {
        if ( ! isset( $_COOKIE[ self::COOKIE_NAME ] ) || ! is_string( $_COOKIE[ self::COOKIE_NAME ] ) ) {
            return '';
        }

        $token = trim( $_COOKIE[ self::COOKIE_NAME ] );

        return 1 === preg_match( '/^[A-Za-z0-9]{32}$/', $token ) ? $token : '';
    }

    /**
     * Return the existing verification cookie token, or create one.
     *
     * @return string '' when a token cannot be created.
     */
    private static function ensure_session_token(): string
    {
        $token = self::session_token();
        if ( '' !== $token ) {
            return $token;
        }

        $token = wp_generate_password( 32, false );
        if ( ! is_string( $token ) || 1 !== preg_match( '/^[A-Za-z0-9]{32}$/', $token ) ) {
            return '';
        }

        self::set_session_cookie( $token );
        $_COOKIE[ self::COOKIE_NAME ] = $token;

        return $token;
    }

    /**
     * Set the HttpOnly, SameSite=Lax verification cookie.
     *
     * @param string $token Random session token.
     * @return void
     */
    private static function set_session_cookie( string $token ): void
    {
        $path   = defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/';
        $domain = defined( 'COOKIE_DOMAIN' ) && COOKIE_DOMAIN ? COOKIE_DOMAIN : '';

        setcookie(
            self::COOKIE_NAME,
            $token,
            array(
                'expires'  => time() + self::VERIFIED_TTL,
                'path'     => $path,
                'domain'   => $domain,
                'secure'   => function_exists( 'is_ssl' ) ? is_ssl() : false,
                'httponly' => true,
                'samesite' => 'Lax',
            )
        );
    }

    /**
     * Normalise a phone number to E.164 for comparison.
     *
     * @param string $phone Raw phone number.
     * @return string '' when the number cannot be normalised.
     */
    private static function normalize_phone( string $phone ): string
    {
        $phone = trim( $phone );
        if ( '' === $phone ) {
            return '';
        }

        $result = Intelebox_Validator::check( $phone );
        if ( ! empty( $result['e164'] ) ) {
            return (string) $result['e164'];
        }

        if ( 'unavailable' === $result['code'] && 1 === preg_match( '/^\+[1-9]\d{6,14}$/', $phone ) ) {
            return $phone;
        }

        return '';
    }

    /**
     * Keep a clean, unique, reindexed list of phone strings.
     *
     * @param array $phones Raw list.
     * @return string[]
     */
    private static function clean_phone_list( array $phones ): array
    {
        $clean = array();
        foreach ( $phones as $phone ) {
            if ( ! is_string( $phone ) ) {
                continue;
            }
            $phone = trim( $phone );
            if ( '' !== $phone && ! in_array( $phone, $clean, true ) ) {
                $clean[] = $phone;
            }
        }

        return $clean;
    }

    /**
     * Sanitize a boolean toggle that may not have been submitted.
     *
     * Priority: submitted value, then currently stored value, then the
     * default. Keeps stored values intact when the control is not rendered.
     *
     * @param array  $input    Sanitizer input.
     * @param string $key      Settings key.
     * @param array  $current  Currently stored option value.
     * @param array  $defaults Defaults for every key.
     * @return bool
     */
    private static function sanitize_toggle( array $input, string $key, array $current, array $defaults ): bool
    {
        if ( array_key_exists( $key, $input ) ) {
            return self::sanitize_bool( $input[ $key ] );
        }
        if ( array_key_exists( $key, $current ) ) {
            return self::sanitize_bool( $current[ $key ] );
        }
        return ! empty( $defaults[ $key ] );
    }

    /**
     * Sanitize a boolean coming from a checkbox or stored value.
     *
     * @param mixed $value Raw value.
     * @return bool
     */
    private static function sanitize_bool( $value ): bool
    {
        if ( is_bool( $value ) ) {
            return $value;
        }

        return filter_var( $value, FILTER_VALIDATE_BOOLEAN );
    }
}
