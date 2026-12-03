<?php
/**
 * Contact Form 7 integration for International Telephone Box.
 *
 * Loaded only when Contact Form 7 is active. When OTP enforcement is on for
 * Contact Form 7, a non-empty `tel` field must hold a verified number.
 *
 * @package International_Telephone_Box
 */

namespace International_Telephone_Box\Integrations;

use International_Telephone_Box\Intelebox_OTP;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Class Intelebox_CF7
 */
class Intelebox_CF7
{

    /**
     * Register the validation filters.
     */
    public function __construct()
    {
        add_filter( 'wpcf7_validate_tel', array( $this, 'validate_tel' ), 20, 2 );
        add_filter( 'wpcf7_validate_tel*', array( $this, 'validate_tel' ), 20, 2 );
    }

    /**
     * Require a verified number on a `tel` field.
     *
     * @param mixed $result CF7 validation result.
     * @param mixed $tag    CF7 form tag.
     * @return mixed
     */
    public function validate_tel( $result, $tag )
    {
        if ( ! Intelebox_OTP::enforcement_enabled( 'cf7' ) ) {
            return $result;
        }

        if ( ! is_object( $result ) || ! method_exists( $result, 'invalidate' ) ) {
            return $result;
        }

        $name = is_object( $tag ) && isset( $tag->name ) ? (string) $tag->name : '';
        if ( '' === $name ) {
            return $result;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- CF7 verifies its own nonce before validation runs.
        if ( ! isset( $_POST[ $name ] ) || is_array( $_POST[ $name ] ) ) {
            return $result;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- see above.
        $value = sanitize_text_field( wp_unslash( (string) $_POST[ $name ] ) );
        if ( '' === trim( $value ) ) {
            return $result;
        }

        if ( Intelebox_OTP::is_verified( $value ) ) {
            return $result;
        }

        $result->invalidate( $tag, Intelebox_OTP::verify_message() );

        return $result;
    }
}
