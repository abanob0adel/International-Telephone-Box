<?php

namespace International_Telephone_Box;

if (! defined('ABSPATH')) {
    exit;
}

class Intelebox_Main
{

    /**
     * Initialize the class and set its properties.
     *
     * @since 1.1.1
     */
    public function __construct()
    {
        $this->define_public_hooks();

        if ( is_admin() ) {
            require_once INTELEBOX_PLUGIN_DIR . 'includes/class-intelebox-admin.php';
            new Intelebox_Admin();

            require_once INTELEBOX_PLUGIN_DIR . 'includes/class-intelebox-review-notice.php';
            new Intelebox_Review_Notice();
        }
    }

    /**
     * Register all of the hooks related to the public-facing functionality.
     *
     * @since 1.1.1
     */
    private function define_public_hooks()
    {
        add_action('wp_enqueue_scripts', array($this, 'enqueue_public_scripts'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue_public_styles'));
        add_shortcode('intelebox_input', array($this, 'render_tel_box'));
        add_action('plugins_loaded', array($this, 'maybe_load_woocommerce'), 20);
        add_action('plugins_loaded', array($this, 'maybe_load_cf7'), 20);
        add_action('rest_api_init', array($this, 'maybe_register_otp_rest'));
    }

    /**
     * Register the OTP REST routes only when OTP verification is active.
     */
    public function maybe_register_otp_rest()
    {
        if ( ! Intelebox_OTP::is_active() ) {
            return;
        }

        require_once INTELEBOX_PLUGIN_DIR . 'includes/otp/class-intelebox-otp-rest.php';

        $rest = new Intelebox_OTP_Rest();
        $rest->register_routes();
    }

    /**
     * Load the Contact Form 7 integration only when Contact Form 7 is active.
     */
    public function maybe_load_cf7()
    {
        if ( ! defined( 'WPCF7_VERSION' ) ) {
            return;
        }

        require_once INTELEBOX_PLUGIN_DIR . 'includes/integrations/class-intelebox-cf7.php';

        new \International_Telephone_Box\Integrations\Intelebox_CF7();
    }

    /**
     * Load the WooCommerce integration only when WooCommerce is active.
     *
     * The integration file is not even required otherwise.
     */
    public function maybe_load_woocommerce()
    {
        if ( ! class_exists( 'WooCommerce' ) ) {
            return;
        }

        require_once INTELEBOX_PLUGIN_DIR . 'includes/integrations/class-intelebox-woocommerce.php';

        new \International_Telephone_Box\Integrations\Intelebox_WooCommerce();
    }

    /**
     * Enqueue public styles.
     *
     * @since 1.1.1
     */
    public function enqueue_public_styles()
    {
        wp_enqueue_style(
            'intl-tel-input',
            INTELEBOX_PLUGIN_URL . 'public/css/intlTelInput.css',
            array(),
            INTELEBOX_INTL_TEL_INPUT_VERSION
        );
        wp_enqueue_style(
            'international-telephone-box',
            INTELEBOX_PLUGIN_URL . 'public/css/international-tel-box.css',
            array('intl-tel-input'),
            INTELEBOX_VERSION
        );
    }

    /**
     * Enqueue public scripts.
     *
     * @since 1.1.1
     */
    public function enqueue_public_scripts()
    {
        // intl-tel-input v29 has no jQuery build and loads its utils script
        // with a dynamic import(), so use the bundle that has utils built in.
        wp_enqueue_script(
            'intl-tel-input',
            INTELEBOX_PLUGIN_URL . 'public/js/intlTelInputWithUtils.min.js',
            array(),
            INTELEBOX_INTL_TEL_INPUT_VERSION,
            true
        );

        self::register_layout_script();

        wp_enqueue_script(
            'international-telephone-box',
            INTELEBOX_PLUGIN_URL . 'public/js/international-tel-box.js',
            array('intl-tel-input', 'intelebox-layout'),
            INTELEBOX_VERSION,
            true
        );

        // Keep JSON types (bool, arrays); wp_localize_script would stringify everything.
        wp_add_inline_script(
            'international-telephone-box',
            'window.inteleboxConfig = ' . wp_json_encode( self::public_config() ) . ';',
            'before'
        );

        // Phone verification: only while it is on and a key is saved.
        if ( Intelebox_OTP::is_active() ) {
            wp_enqueue_script(
                'intelebox-otp',
                INTELEBOX_PLUGIN_URL . 'public/js/intelebox-otp.js',
                array( 'international-telephone-box' ),
                INTELEBOX_VERSION,
                true
            );
            wp_add_inline_script(
                'intelebox-otp',
                'window.inteleboxConfig = window.inteleboxConfig || {}; window.inteleboxConfig.otp = ' . wp_json_encode( Intelebox_OTP::public_config() ) . ';',
                'before'
            );
        }
    }

    /**
     * Register the layout helper shared by the front end and the settings preview.
     */
    public static function register_layout_script()
    {
        wp_register_script(
            'intelebox-layout',
            INTELEBOX_PLUGIN_URL . 'public/js/intelebox-layout.js',
            array(),
            INTELEBOX_VERSION,
            true
        );
    }

    /**
     * Build the config passed to the front-end script.
     *
     * @return array
     */
    public static function public_config()
    {
        $settings = Intelebox_Settings::get();

        $mode     = $settings['country_mode'];
        $selected = $settings['countries'];

        return array(
            // include mode → countries; otherwise [].
            'onlyCountries'   => ( 'include' === $mode ) ? array_values( $selected ) : array(),
            // exclude mode → countries; otherwise [] (the JS always adds "il").
            'excludeCountries' => ( 'exclude' === $mode ) ? array_values( $selected ) : array(),
            'countryOrder'    => array_values( $settings['preferred_countries'] ),
            'initialCountry'  => $settings['initial_country'],
            'fallbackCountry' => $settings['fallback_country'],
            'geoLookup'       => (bool) $settings['geo_lookup'],
            // Appearance (display, position, gap, arrow, list_width, search, mobile).
            'appearance'      => Intelebox_Appearance::get(),
        );
    }

    /**
     * Render the telephone input box (shortcode).
     *
     * @since 1.1.1
     * @param array $atts
     * @return string
     */
    public function render_tel_box($atts)
    {
        $atts = shortcode_atts(array(
            'name'        => 'phone',
            'id'          => '',
            'required'    => '',
            'placeholder' => __( 'Enter phone number', 'international-telephone-box' ),
            'class'       => '',
        ), $atts);

        $required = in_array(
            strtolower( trim( (string) $atts['required'] ) ),
            array( 'true', '1', 'yes' ),
            true
        );

        ob_start();
?>
        <div class="intelebox-container <?php echo esc_attr($atts['class']); ?>">
            <input type="tel"
                name="<?php echo esc_attr( $atts['name'] ); ?>"
                <?php if ( ! empty( $atts['id'] ) ) { ?>id="<?php echo esc_attr( $atts['id'] ); ?>"<?php } ?>
                class="intelebox-phone-input"
                placeholder="<?php echo esc_attr($atts['placeholder']); ?>"
                <?php if ( $required ) { ?>required<?php } ?>
                data-validate="true">
        </div>
<?php
        return ob_get_clean();
    }

    /**
     * Run the plugin.
     *
     * @since 1.1.1
     */
    public function run() {}
}
