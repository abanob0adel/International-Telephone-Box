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

require_once dirname( __DIR__ ) . '/includes/class-intelebox-settings.php';
require_once dirname( __DIR__ ) . '/includes/class-intelebox-appearance.php';
require_once dirname( __DIR__ ) . '/includes/class-intelebox-validator.php';
require_once dirname( __DIR__ ) . '/includes/class-intelebox-review-notice.php';
