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

require_once dirname( __DIR__ ) . '/includes/class-intelebox-settings.php';
require_once dirname( __DIR__ ) . '/includes/class-intelebox-appearance.php';
require_once dirname( __DIR__ ) . '/includes/class-intelebox-validator.php';
require_once dirname( __DIR__ ) . '/includes/class-intelebox-review-notice.php';
require_once dirname( __DIR__ ) . '/includes/otp/interface-intelebox-otp-provider.php';
require_once dirname( __DIR__ ) . '/includes/otp/class-intelebox-otp-result.php';
require_once dirname( __DIR__ ) . '/includes/otp/class-intelebox-otp-com.php';
require_once dirname( __DIR__ ) . '/includes/otp/class-intelebox-otp.php';
