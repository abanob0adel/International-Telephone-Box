<?php
/**
 * Minimal PHPUnit bootstrap: no WordPress install needed.
 *
 * Stubs `get_option`, `__`, and `ABSPATH`. `INTELEBOX_PLUGIN_DIR` points at the
 * plugin root so `Intelebox_Settings::countries()` can load `countries.php`.
 *
 * @package International_Telephone_Box
 */

define( 'ABSPATH', __DIR__ . '/' );

if ( ! defined( 'INTELEBOX_PLUGIN_DIR' ) ) {
    define( 'INTELEBOX_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
}

// In-memory options store for the `get_option` stub.
$GLOBALS['intelebox_test_options'] = array();

if ( ! function_exists( 'get_option' ) ) {
    /**
     * Stub of WordPress `get_option`.
     *
     * @param string $name    Option name.
     * @param mixed  $default Default value.
     * @return mixed
     */
    function get_option( $name, $default = false ) {
        $options = isset( $GLOBALS['intelebox_test_options'] ) && is_array( $GLOBALS['intelebox_test_options'] )
            ? $GLOBALS['intelebox_test_options']
            : array();

        if ( array_key_exists( $name, $options ) ) {
            return $options[ $name ];
        }

        return $default;
    }
}

if ( ! function_exists( '__' ) ) {
    /**
     * Stub of WordPress `__`.
     *
     * @param string $text   Text.
     * @param string $domain Text domain.
     * @return string
     */
    function __( $text, $domain = 'default' ) {
        return $text;
    }
}

if ( ! function_exists( 'update_option' ) ) {
    /**
     * Stub of WordPress `update_option`.
     *
     * @param string $name     Option name.
     * @param mixed  $value    Option value.
     * @param mixed  $autoload Autoload flag.
     * @return bool
     */
    function update_option( $name, $value, $autoload = null ) {
        $GLOBALS['intelebox_test_options'][ $name ] = $value;
        return true;
    }
}

if ( ! function_exists( 'apply_filters' ) ) {
    /**
     * Stub of WordPress `apply_filters`.
     *
     * @param string $tag   Filter name.
     * @param mixed  $value Value.
     * @return mixed
     */
    function apply_filters( $tag, $value ) {
        return $value;
    }
}

if ( ! function_exists( 'wp_unslash' ) ) {
    /**
     * Stub of WordPress `wp_unslash`.
     *
     * @param mixed $value Value.
     * @return mixed
     */
    function wp_unslash( $value ) {
        return is_string( $value ) ? stripslashes( $value ) : $value;
    }
}

if ( ! function_exists( 'add_settings_error' ) ) {
    /**
     * Stub of WordPress `add_settings_error`.
     *
     * @param string $setting Setting slug.
     * @param string $code    Error code.
     * @param string $message Message.
     * @param string $type    Notice type.
     */
    function add_settings_error( $setting, $code, $message, $type = 'error' ) {
        $GLOBALS['intelebox_test_settings_errors'][] = array(
            'setting' => $setting,
            'code'    => $code,
            'message' => $message,
            'type'    => $type,
        );
    }
}

// In-memory stores for the WordPress stubs used by the OTP classes.
$GLOBALS['intelebox_test_transients']  = array();
$GLOBALS['intelebox_test_user_meta']   = array();
$GLOBALS['intelebox_test_logged_in']   = false;
$GLOBALS['intelebox_test_user_id']     = 0;

if ( ! function_exists( 'wp_hash' ) ) {
    /**
     * Stub of WordPress `wp_hash` (deterministic for tests).
     *
     * @param string $data Data to hash.
     * @return string
     */
    function wp_hash( $data ) {
        return md5( (string) $data );
    }
}

if ( ! function_exists( 'get_transient' ) ) {
    /**
     * Stub of WordPress `get_transient`.
     *
     * @param string $name Transient name.
     * @return mixed
     */
    function get_transient( $name ) {
        return array_key_exists( $name, $GLOBALS['intelebox_test_transients'] )
            ? $GLOBALS['intelebox_test_transients'][ $name ]
            : false;
    }
}

if ( ! function_exists( 'set_transient' ) ) {
    /**
     * Stub of WordPress `set_transient`.
     *
     * @param string $name       Transient name.
     * @param mixed  $value      Value.
     * @param int    $expiration Lifetime.
     * @return bool
     */
    function set_transient( $name, $value, $expiration = 0 ) {
        $GLOBALS['intelebox_test_transients'][ $name ] = $value;
        return true;
    }
}

if ( ! function_exists( 'delete_transient' ) ) {
    /**
     * Stub of WordPress `delete_transient`.
     *
     * @param string $name Transient name.
     * @return bool
     */
    function delete_transient( $name ) {
        unset( $GLOBALS['intelebox_test_transients'][ $name ] );
        return true;
    }
}

if ( ! function_exists( 'wp_generate_password' ) ) {
    /**
     * Stub of WordPress `wp_generate_password`.
     *
     * @param int  $length         Length.
     * @param bool $special_chars  Include special characters.
     * @param bool $extra_special  Include extra characters.
     * @return string
     */
    function wp_generate_password( $length = 12, $special_chars = true, $extra_special = false ) {
        return substr( md5( uniqid( '', true ) ), 0, (int) $length );
    }
}

if ( ! function_exists( 'determine_locale' ) ) {
    /**
     * Stub of WordPress `determine_locale`.
     *
     * @return string
     */
    function determine_locale() {
        return 'en_US';
    }
}

if ( ! function_exists( 'is_user_logged_in' ) ) {
    /**
     * Stub of WordPress `is_user_logged_in`.
     *
     * @return bool
     */
    function is_user_logged_in() {
        return ! empty( $GLOBALS['intelebox_test_logged_in'] );
    }
}

if ( ! function_exists( 'get_current_user_id' ) ) {
    /**
     * Stub of WordPress `get_current_user_id`.
     *
     * @return int
     */
    function get_current_user_id() {
        return (int) $GLOBALS['intelebox_test_user_id'];
    }
}

if ( ! function_exists( 'get_user_meta' ) ) {
    /**
     * Stub of WordPress `get_user_meta`.
     *
     * @param int    $user_id User id.
     * @param string $key     Meta key.
     * @param bool   $single  Return a single value.
     * @return mixed
     */
    function get_user_meta( $user_id, $key, $single = false ) {
        $user_id = (int) $user_id;
        if ( ! isset( $GLOBALS['intelebox_test_user_meta'][ $user_id ][ $key ] ) ) {
            return $single ? '' : array();
        }

        $value = $GLOBALS['intelebox_test_user_meta'][ $user_id ][ $key ];

        return $single ? $value : array( $value );
    }
}

if ( ! function_exists( 'update_user_meta' ) ) {
    /**
     * Stub of WordPress `update_user_meta`.
     *
     * @param int    $user_id User id.
     * @param string $key     Meta key.
     * @param mixed  $value   Value.
     * @param mixed  $prev    Previous value.
     * @return bool
     */
    function update_user_meta( $user_id, $key, $value, $prev = '' ) {
        $GLOBALS['intelebox_test_user_meta'][ (int) $user_id ][ $key ] = $value;
        return true;
    }
}

if ( ! function_exists( 'is_ssl' ) ) {
    /**
     * Stub of WordPress `is_ssl`.
     *
     * @return bool
     */
    function is_ssl() {
        return false;
    }
}

require_once dirname( __DIR__ ) . '/includes/class-intelebox-settings.php';
require_once dirname( __DIR__ ) . '/includes/class-intelebox-appearance.php';
require_once dirname( __DIR__ ) . '/includes/class-intelebox-validator.php';
require_once dirname( __DIR__ ) . '/includes/class-intelebox-review-notice.php';
require_once dirname( __DIR__ ) . '/includes/otp/interface-intelebox-otp-provider.php';
require_once dirname( __DIR__ ) . '/includes/otp/class-intelebox-otp-result.php';
require_once dirname( __DIR__ ) . '/includes/otp/class-intelebox-otp-com.php';
require_once dirname( __DIR__ ) . '/includes/otp/class-intelebox-otp.php';
require_once dirname( __DIR__ ) . '/includes/otp/class-intelebox-otp-rest.php';
