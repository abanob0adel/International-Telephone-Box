<?php
/**
 * WooCommerce integration for International Telephone Box.
 *
 * Classic checkout (shortcode), My Account → Addresses, and the classic
 * phone fields. Loaded only when WooCommerce is active.
 *
 * Server-side validation uses `Intelebox_Validator`; on PHP < 8.1 the
 * validator reports `unavailable` and every hook here does nothing, so
 * checkout behaves exactly like 1.3.1. WooCommerce Blocks (Store API) are
 * task 04c and are not handled here.
 *
 * @package International_Telephone_Box
 */

namespace International_Telephone_Box\Integrations;

use International_Telephone_Box\Intelebox_Settings;
use International_Telephone_Box\Intelebox_Validator;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Class Intelebox_WooCommerce
 *
 * Namespace `International_Telephone_Box\Integrations`. Instantiated on
 * `plugins_loaded` only when `class_exists( 'WooCommerce' )`.
 */
class Intelebox_WooCommerce
{

    /**
     * Action fired by `Intelebox_Admin` to render the WooCommerce settings section.
     */
    const SETTINGS_ACTION = 'intelebox_settings_section_woocommerce';

    /**
     * `$errors->add()` code used for checkout validation errors.
     */
    const ERROR_CODE = 'validation';

    /**
     * Register hooks.
     */
    public function __construct()
    {
        // Classic checkout (shortcode) server side.
        add_action( 'woocommerce_after_checkout_validation', array( $this, 'validate_checkout' ), 10, 2 );
        add_filter( 'woocommerce_checkout_posted_data', array( $this, 'normalize_checkout_posted_data' ) );

        // My Account → Addresses.
        add_action( 'woocommerce_after_save_address_validation', array( $this, 'validate_myaccount_address' ), 10, 2 );
        add_filter( 'woocommerce_process_myaccount_field_billing_phone', array( $this, 'normalize_myaccount_billing_phone' ) );
        add_filter( 'woocommerce_process_myaccount_field_shipping_phone', array( $this, 'normalize_myaccount_shipping_phone' ) );

        // Front end: classic checkout and My Account only, never blocks.
        add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend' ) );

        // Settings page section (rendered only because WooCommerce is active).
        add_action( self::SETTINGS_ACTION, array( $this, 'render_settings_section' ) );
    }

    /* --------------------------------------------------------------------- */
    /* Classic checkout                                                      */
    /* --------------------------------------------------------------------- */

    /**
     * `woocommerce_after_checkout_validation`: validate billing (and shipping)
     * phone numbers and add WooCommerce notices on failure.
     *
     * @param array    $data   Posted checkout data.
     * @param \WP_Error $errors WooCommerce error collector.
     */
    public function validate_checkout( $data, $errors )
    {
        if ( ! $this->wc_validate_enabled() ) {
            return;
        }
        if ( ! is_array( $data ) || ! is_object( $errors ) || ! method_exists( $errors, 'add' ) ) {
            return;
        }

        $this->validate_checkout_field( $errors, $data, 'billing_phone', 'billing_country', $this->billing_label() );

        if ( $this->wc_shipping_phone_enabled() && $this->field_present( $data, 'shipping_phone' ) ) {
            $this->validate_checkout_field( $errors, $data, 'shipping_phone', 'shipping_country', $this->shipping_label() );
        }
    }

    /**
     * Validate one posted checkout field; add a notice on failure.
     *
     * @param \WP_Error $errors   WooCommerce error collector.
     * @param array     $data     Posted checkout data.
     * @param string    $phone_key   Posted phone field key.
     * @param string    $country_key Posted country field key.
     * @param string    $label    Translated field label for the notice.
     */
    private function validate_checkout_field( $errors, array $data, string $phone_key, string $country_key, string $label )
    {
        $value   = $this->posted_value( $data, $phone_key );
        $country = $this->posted_value( $data, $country_key );

        $result = Intelebox_Validator::check( $value, $country );

        // On PHP < 8.1 server-side validation is unavailable: do nothing.
        if ( 'unavailable' === $result['code'] ) {
            return;
        }

        if ( ! $result['ok'] ) {
            $errors->add( self::ERROR_CODE, $label . ': ' . Intelebox_Validator::message( $result['code'] ) );
        }
    }

    /**
     * `woocommerce_checkout_posted_data`: replace phone values with E.164
     * when the check passes; leave them as entered otherwise.
     *
     * @param mixed $data Posted checkout data.
     * @return mixed
     */
    public function normalize_checkout_posted_data( $data )
    {
        if ( ! is_array( $data ) ) {
            return $data;
        }

        $data = $this->normalize_phone_field( $data, 'billing_phone', 'billing_country' );

        if ( $this->wc_shipping_phone_enabled() ) {
            $data = $this->normalize_phone_field( $data, 'shipping_phone', 'shipping_country' );
        }

        return $data;
    }

    /**
     * Normalise one phone field inside a data array to E.164 when valid.
     *
     * @param array  $data       Data array.
     * @param string $phone_key  Phone field key.
     * @param string $country_key Country field key.
     * @return array
     */
    private function normalize_phone_field( array $data, string $phone_key, string $country_key ): array
    {
        if ( ! array_key_exists( $phone_key, $data ) || ! is_string( $data[ $phone_key ] ) ) {
            return $data;
        }

        $value = sanitize_text_field( wp_unslash( (string) $data[ $phone_key ] ) );
        if ( '' === trim( $value ) ) {
            return $data;
        }

        $country = $this->posted_value( $data, $country_key );
        $result  = Intelebox_Validator::check( $value, $country );

        // On PHP < 8.1 the value stays as entered.
        if ( $result['ok'] && 'unavailable' !== $result['code'] && '' !== $result['e164'] ) {
            $data[ $phone_key ] = $result['e164'];
        }

        return $data;
    }

    /* --------------------------------------------------------------------- */
    /* My Account → Addresses                                                */
    /* --------------------------------------------------------------------- */

    /**
     * `woocommerce_after_save_address_validation`: validate the phone for the
     * saved address type; `wc_add_notice( ..., 'error' )` on failure.
     *
     * WooCommerce has already verified its own nonce and capabilities before
     * this hook fires; we only read sanitized form data.
     *
     * @param int    $user_id      Customer ID.
     * @param string $address_type `billing` or `shipping`.
     */
    public function validate_myaccount_address( $user_id, $address_type )
    {
        if ( ! $this->wc_validate_enabled() ) {
            return;
        }

        $address_type = 'shipping' === $address_type ? 'shipping' : 'billing';

        if ( 'shipping' === $address_type && ! $this->wc_shipping_phone_enabled() ) {
            return;
        }

        $phone_key   = $address_type . '_phone';
        $country_key = $address_type . '_country';

        $value   = $this->posted_request( $phone_key );
        $country = $this->posted_request( $country_key );

        $result = Intelebox_Validator::check( $value, $country );

        // On PHP < 8.1 server-side validation is unavailable: do nothing.
        if ( 'unavailable' === $result['code'] ) {
            return;
        }

        if ( ! $result['ok'] && function_exists( 'wc_add_notice' ) ) {
            $label = 'shipping' === $address_type ? $this->shipping_label() : $this->billing_label();
            wc_add_notice( $label . ': ' . Intelebox_Validator::message( $result['code'] ), 'error' );
        }
    }

    /**
     * `woocommerce_process_myaccount_field_billing_phone`: return E.164 when
     * the check passes.
     *
     * @param mixed $value Posted billing phone.
     * @return mixed
     */
    public function normalize_myaccount_billing_phone( $value )
    {
        return $this->normalize_myaccount_phone( $value, 'billing' );
    }

    /**
     * `woocommerce_process_myaccount_field_shipping_phone`: return E.164 when
     * the check passes and shipping phone handling is enabled.
     *
     * @param mixed $value Posted shipping phone.
     * @return mixed
     */
    public function normalize_myaccount_shipping_phone( $value )
    {
        if ( ! $this->wc_shipping_phone_enabled() ) {
            return $value;
        }

        return $this->normalize_myaccount_phone( $value, 'shipping' );
    }

    /**
     * Normalise a My Account phone value to E.164 when valid.
     *
     * WooCommerce has already verified its own nonce and capabilities before
     * this filter fires; we only read sanitized form data for the country.
     *
     * @param mixed  $value        Posted phone value.
     * @param string $address_type `billing` or `shipping`.
     * @return mixed
     */
    private function normalize_myaccount_phone( $value, string $address_type )
    {
        if ( ! is_string( $value ) ) {
            return $value;
        }

        $raw = sanitize_text_field( wp_unslash( $value ) );
        if ( '' === trim( $raw ) ) {
            return $value;
        }

        $country = $this->posted_request( $address_type . '_country' );
        $result  = Intelebox_Validator::check( $raw, $country );

        // On PHP < 8.1 the value stays as entered.
        if ( $result['ok'] && 'unavailable' !== $result['code'] && '' !== $result['e164'] ) {
            return $result['e164'];
        }

        return $value;
    }

    /* --------------------------------------------------------------------- */
    /* Front end                                                             */
    /* --------------------------------------------------------------------- */

    /**
     * Enqueue `woocommerce-classic.js` on classic checkout / My Account only.
     */
    public function enqueue_frontend()
    {
        if ( ! $this->is_classic_target_page() ) {
            return;
        }

        wp_enqueue_script(
            'intelebox-woocommerce-classic',
            INTELEBOX_PLUGIN_URL . 'public/js/integrations/woocommerce-classic.js',
            array( 'intl-tel-input', 'international-telephone-box' ),
            INTELEBOX_VERSION,
            true
        );

        // Keep JSON types; wp_localize_script would stringify everything.
        wp_add_inline_script(
            'intelebox-woocommerce-classic',
            'window.inteleboxWooCommerce = ' . wp_json_encode( $this->frontend_config() ) . ';',
            'before'
        );
    }

    /**
     * Whether this is a classic (non-blocks) checkout or My Account page.
     *
     * @return bool
     */
    private function is_classic_target_page(): bool
    {
        $is_target = ( function_exists( 'is_checkout' ) && is_checkout() )
            || ( function_exists( 'is_account_page' ) && is_account_page() );

        if ( ! $is_target ) {
            return false;
        }

        // Classic only: never on a blocks page.
        return ! $this->is_blocks_page();
    }

    /**
     * Whether the current page uses WooCommerce blocks (e.g. Checkout block).
     *
     * @return bool
     */
    private function is_blocks_page(): bool
    {
        if ( function_exists( 'has_block' ) && has_block( 'woocommerce/checkout' ) ) {
            return true;
        }

        // WooCommerce can render the Checkout block on a shortcode/classic page;
        // use its own detection when available.
        $cart_checkout_utils = '\Automattic\WooCommerce\Blocks\Utils\CartCheckoutUtils';
        if ( class_exists( $cart_checkout_utils ) ) {
            if ( method_exists( $cart_checkout_utils, 'is_checkout_block' ) && $cart_checkout_utils::is_checkout_block() ) {
                return true;
            }
            if ( method_exists( $cart_checkout_utils, 'is_checkout_block_default' ) && $cart_checkout_utils::is_checkout_block_default() ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Data passed to `woocommerce-classic.js`.
     *
     * @return array
     */
    private function frontend_config(): array
    {
        $settings = Intelebox_Settings::get();

        return array(
            'syncCountry'      => ! empty( $settings['wc_sync_country'] ),
            'shippingPhone'    => ! empty( $settings['wc_shipping_phone'] ),
            // Single source of truth for which countries may be selected.
            'offeredCountries' => array_values(
                Intelebox_Settings::offered( $settings['country_mode'], $settings['countries'] )
            ),
        );
    }

    /* --------------------------------------------------------------------- */
    /* Settings section                                                      */
    /* --------------------------------------------------------------------- */

    /**
     * Render the "WooCommerce" section on the settings page.
     */
    public function render_settings_section()
    {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $settings = Intelebox_Settings::get();
        ?>
        <!-- =========================== WooCommerce =========================== -->
        <section class="intelebox-section" aria-labelledby="intelebox-heading-woocommerce">
            <div class="intelebox-section__aside">
                <h2 id="intelebox-heading-woocommerce" class="intelebox-heading"><?php esc_html_e( 'WooCommerce', 'international-telephone-box' ); ?></h2>
                <p class="intelebox-help"><?php esc_html_e( 'Phone handling on classic checkout and My Account.', 'international-telephone-box' ); ?></p>
            </div>
            <div class="intelebox-section__main">
                <label class="intelebox-toggle" for="intelebox-wc-validate">
                    <input type="hidden" name="intelebox_settings[wc_validate]" value="0">
                    <input type="checkbox" role="switch" class="intelebox-toggle__input" id="intelebox-wc-validate" name="intelebox_settings[wc_validate]" value="1" <?php checked( $settings['wc_validate'], true ); ?>>
                    <span class="intelebox-toggle__track" aria-hidden="true"></span>
                    <span class="intelebox-toggle__label"><?php esc_html_e( 'Validate phone numbers at checkout', 'international-telephone-box' ); ?></span>
                </label>

                <label class="intelebox-toggle" for="intelebox-wc-sync-country">
                    <input type="hidden" name="intelebox_settings[wc_sync_country]" value="0">
                    <input type="checkbox" role="switch" class="intelebox-toggle__input" id="intelebox-wc-sync-country" name="intelebox_settings[wc_sync_country]" value="1" <?php checked( $settings['wc_sync_country'], true ); ?>>
                    <span class="intelebox-toggle__track" aria-hidden="true"></span>
                    <span class="intelebox-toggle__label"><?php esc_html_e( 'Match the phone country to the billing country', 'international-telephone-box' ); ?></span>
                </label>

                <label class="intelebox-toggle" for="intelebox-wc-shipping-phone">
                    <input type="hidden" name="intelebox_settings[wc_shipping_phone]" value="0">
                    <input type="checkbox" role="switch" class="intelebox-toggle__input" id="intelebox-wc-shipping-phone" name="intelebox_settings[wc_shipping_phone]" value="1" <?php checked( $settings['wc_shipping_phone'], true ); ?>>
                    <span class="intelebox-toggle__track" aria-hidden="true"></span>
                    <span class="intelebox-toggle__label"><?php esc_html_e( 'Also apply to the shipping phone', 'international-telephone-box' ); ?></span>
                </label>
            </div>
        </section>
        <?php
    }

    /* --------------------------------------------------------------------- */
    /* Helpers                                                               */
    /* --------------------------------------------------------------------- */

    /**
     * `wc_validate` setting.
     *
     * @return bool
     */
    private function wc_validate_enabled(): bool
    {
        $settings = Intelebox_Settings::get();
        return ! empty( $settings['wc_validate'] );
    }

    /**
     * `wc_shipping_phone` setting.
     *
     * @return bool
     */
    private function wc_shipping_phone_enabled(): bool
    {
        $settings = Intelebox_Settings::get();
        return ! empty( $settings['wc_shipping_phone'] );
    }

    /**
     * Label for the billing phone field in notices.
     *
     * @return string
     */
    private function billing_label(): string
    {
        return __( 'Billing Phone', 'international-telephone-box' );
    }

    /**
     * Label for the shipping phone field in notices.
     *
     * @return string
     */
    private function shipping_label(): string
    {
        return __( 'Shipping Phone', 'international-telephone-box' );
    }

    /**
     * Whether a key exists and holds a non-empty string in a data array.
     *
     * @param array  $data Data array.
     * @param string $key  Key.
     * @return bool
     */
    private function field_present( array $data, string $key ): bool
    {
        return array_key_exists( $key, $data )
            && is_string( $data[ $key ] )
            && '' !== trim( $data[ $key ] );
    }

    /**
     * Sanitized string value for a key in a data array.
     *
     * @param array  $data Data array.
     * @param string $key  Key.
     * @return string
     */
    private function posted_value( array $data, string $key ): string
    {
        if ( ! array_key_exists( $key, $data ) ) {
            return '';
        }
        $value = $data[ $key ];
        if ( is_array( $value ) ) {
            return '';
        }
        return sanitize_text_field( wp_unslash( (string) $value ) );
    }

    /**
     * Sanitized string value for a key in `$_POST`.
     *
     * Callers (WooCommerce hooks) have already verified nonces/capabilities.
     *
     * @param string $key Request key.
     * @return string
     */
    private function posted_request( string $key ): string
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies nonces before this hook.
        if ( ! isset( $_POST[ $key ] ) || is_array( $_POST[ $key ] ) ) {
            return '';
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies nonces before this hook.
        return sanitize_text_field( wp_unslash( (string) $_POST[ $key ] ) );
    }
}
