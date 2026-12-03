<?php
/**
 * Settings page for International Telephone Box.
 *
 * @package International_Telephone_Box
 */

namespace International_Telephone_Box;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Class Intelebox_Admin
 *
 * Settings → International Telephone Box.
 */
class Intelebox_Admin
{

    /**
     * Menu slug.
     */
    const MENU_SLUG = 'intelebox-settings';

    /**
     * Slug of the Appearance submenu page.
     */
    const APPEARANCE_SLUG = 'intelebox-appearance';

    /**
     * Slug of the OTP submenu page.
     */
    const OTP_SLUG = 'intelebox-otp';

    /**
     * Hook suffixes of the plugin's admin pages.
     *
     * @var string[]
     */
    private $hook_suffixes = array();

    /**
     * Register hooks. Only ever instantiated when `is_admin()`.
     */
    public function __construct()
    {
        add_action( 'admin_menu', array( $this, 'add_menu' ) );
        add_action( 'admin_init', array( $this, 'redirect_old_page' ) );
        add_action( 'admin_init', array( $this, 'register_settings' ) );
        add_filter( 'admin_body_class', array( $this, 'add_body_class' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
        add_filter(
            'plugin_action_links_' . plugin_basename( INTELEBOX_PLUGIN_FILE ),
            array( $this, 'add_action_link' )
        );
        add_filter( 'plugin_row_meta', array( $this, 'add_row_meta' ), 10, 2 );
    }

    /**
     * Add the plugin's own top-level menu, "Phone Box", with one submenu per
     * settings page. New sections are added here as submenus.
     */
    public function add_menu()
    {
        $this->hook_suffixes[] = add_menu_page(
            __( 'International Telephone Box', 'international-telephone-box' ),
            __( 'Phone Box', 'international-telephone-box' ),
            'manage_options',
            self::MENU_SLUG,
            array( $this, 'render_settings_page' ),
            'dashicons-phone',
            58
        );

        // The first submenu repeats the parent slug, so it replaces the default
        // "Phone Box" entry with "Countries".
        $this->hook_suffixes[] = add_submenu_page(
            self::MENU_SLUG,
            __( 'Countries', 'international-telephone-box' ),
            __( 'Countries', 'international-telephone-box' ),
            'manage_options',
            self::MENU_SLUG,
            array( $this, 'render_settings_page' )
        );

        $this->hook_suffixes[] = add_submenu_page(
            self::MENU_SLUG,
            __( 'Appearance', 'international-telephone-box' ),
            __( 'Appearance', 'international-telephone-box' ),
            'manage_options',
            self::APPEARANCE_SLUG,
            array( $this, 'render_settings_page' )
        );

        $this->hook_suffixes[] = add_submenu_page(
            self::MENU_SLUG,
            __( 'OTP', 'international-telephone-box' ),
            __( 'OTP', 'international-telephone-box' ),
            'manage_options',
            self::OTP_SLUG,
            array( $this, 'render_settings_page' )
        );
    }

    /**
     * Up to 1.5.0 the page lived under Settings. Send old links and bookmarks
     * (options-general.php?page=intelebox-settings[&tab=appearance]) to the new menu.
     */
    public function redirect_old_page()
    {
        global $pagenow;

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only redirect, no data is written.
        if ( 'options-general.php' !== $pagenow || ! isset( $_GET['page'] ) || self::MENU_SLUG !== $_GET['page'] ) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only redirect, no data is written.
        $is_appearance = isset( $_GET['tab'] ) && 'appearance' === $_GET['tab'];
        wp_safe_redirect( admin_url( 'admin.php?page=' . ( $is_appearance ? self::APPEARANCE_SLUG : self::MENU_SLUG ) ) );
        exit;
    }

    /**
     * Mark the plugin's admin pages with a stable body class for admin.css.
     * WordPress's own class for menu pages includes the translated menu title.
     *
     * @param string $classes Space-separated body classes.
     * @return string
     */
    public function add_body_class( $classes )
    {
        $screen = get_current_screen();
        if ( $screen && in_array( $screen->id, $this->hook_suffixes, true ) ) {
            $classes .= ' intelebox-admin-page';
        }
        return $classes;
    }

    /**
     * Register both options, each with its own settings group, so saving
     * one tab never resets the other.
     */
    public function register_settings()
    {
        register_setting(
            Intelebox_Settings::OPTION_GROUP,
            Intelebox_Settings::OPTION_NAME,
            array(
                'type'              => 'array',
                'sanitize_callback' => array( Intelebox_Settings::class, 'sanitize' ),
                'default'           => Intelebox_Settings::defaults(),
                'show_in_rest'      => false,
            )
        );

        Intelebox_Appearance::register_settings();
        Intelebox_OTP::register_settings();
    }

    /**
     * Add a "Settings" link on the Plugins screen.
     *
     * @param array $links Existing action links.
     * @return array
     */
    public function add_action_link( $links ): array
    {
        $settings_link = sprintf(
            '<a href="%s">%s</a>',
            esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG ) ),
            esc_html__( 'Settings', 'international-telephone-box' )
        );

        array_unshift( $links, $settings_link );

        return $links;
    }

    /**
     * Add a Documentation link next to "View details" on the Plugins screen.
     *
     * @param string[] $links Row meta links.
     * @param string   $file  Plugin basename of the row.
     * @return string[]
     */
    public function add_row_meta( $links, $file ): array
    {
        $links = (array) $links;
        if ( plugin_basename( INTELEBOX_PLUGIN_FILE ) !== $file ) {
            return $links;
        }

        $links[] = sprintf(
            '<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
            esc_url( INTELEBOX_DOCS_URL ),
            esc_html__( 'Documentation', 'international-telephone-box' )
        );

        return $links;
    }

    /**
     * Enqueue admin CSS/JS only on our screen.
     *
     * @param string $hook_suffix Current admin page hook suffix.
     */
    public function enqueue_assets( $hook_suffix )
    {
        if ( ! in_array( $hook_suffix, $this->hook_suffixes, true ) ) {
            return;
        }

        wp_enqueue_style(
            'intl-tel-input',
            INTELEBOX_PLUGIN_URL . 'public/css/intlTelInput.css',
            array(),
            INTELEBOX_INTL_TEL_INPUT_VERSION
        );

        // The front-end stylesheet, so the preview looks like the real field. It
        // also points the 2x flag sprite at flags-2x.webp (WordPress.org does not
        // allow "@" in file names).
        wp_enqueue_style(
            'international-telephone-box',
            INTELEBOX_PLUGIN_URL . 'public/css/international-tel-box.css',
            array( 'intl-tel-input' ),
            INTELEBOX_VERSION
        );

        wp_enqueue_style(
            'intelebox-admin',
            INTELEBOX_PLUGIN_URL . 'public/admin/css/admin.css',
            array( 'intl-tel-input' ),
            INTELEBOX_VERSION
        );

        wp_enqueue_script(
            'intl-tel-input',
            INTELEBOX_PLUGIN_URL . 'public/js/intlTelInputWithUtils.min.js',
            array(),
            INTELEBOX_INTL_TEL_INPUT_VERSION,
            true
        );

        Intelebox_Main::register_layout_script();

        wp_enqueue_script(
            'intelebox-admin',
            INTELEBOX_PLUGIN_URL . 'public/admin/js/admin.js',
            array( 'intl-tel-input', 'intelebox-layout' ),
            INTELEBOX_VERSION,
            true
        );

        // Keep JSON types (bool, numbers); wp_localize_script would stringify everything.
        wp_add_inline_script(
            'intelebox-admin',
            'window.inteleboxAdmin = ' . wp_json_encode( $this->localized_data() ) . ';',
            'before'
        );
    }

    /**
     * Data passed to admin.js.
     *
     * @return array
     */
    private function localized_data(): array
    {
        $countries_data = array();
        foreach ( Intelebox_Settings::countries() as $code => $data ) {
            $countries_data[ $code ] = array(
                'name' => isset( $data['name'] ) ? (string) $data['name'] : $code,
                'dial' => isset( $data['dial'] ) ? (string) $data['dial'] : '',
            );
        }

        return array(
            'countries'   => $countries_data,
            'defaults'    => Intelebox_Settings::defaults(),
            // Saved country settings, for previews on tabs whose form has no country fields.
            'settings'    => Intelebox_Settings::get(),
            // Saved appearance, for previews and for reading unsaved values.
            'appearance'  => Intelebox_Appearance::get(),
            'appearanceDefaults' => Intelebox_Appearance::defaults(),
            'maxPreferred' => Intelebox_Settings::MAX_PREFERRED,
            'strings'     => array(
                /* translators: %s: country name. */
                'removeCountry'  => __( 'Remove %s', 'international-telephone-box' ),
                'noResults'      => __( 'No countries found', 'international-telephone-box' ),
                /* translators: %d: number of selected countries. */
                'selectedCount'  => _n( '%d selected', '%d selected', 1, 'international-telephone-box' ),
                /* translators: 1: current number of preferred countries, 2: maximum number. */
                'preferredCount' => _n( '%1$d of %2$d selected', '%1$d of %2$d selected', 1, 'international-telephone-box' ),
                'selectAll'      => __( 'Select all visible', 'international-telephone-box' ),
                'clear'          => __( 'Clear', 'international-telephone-box' ),
                'previewLabel'   => __( 'Preview', 'international-telephone-box' ),
                'modeHelpAll'     => __( 'Visitors can pick any country.', 'international-telephone-box' ),
                'modeHelpInclude' => __( 'Visitors can only pick these countries.', 'international-telephone-box' ),
                'modeHelpExclude' => __( 'These countries are removed from the list.', 'international-telephone-box' ),
            ),
        );
    }

    /**
     * Render the settings page.
     */
    public function render_settings_page()
    {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        // Each submenu page shows its own section.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only page switch, no data is written.
        $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : self::MENU_SLUG;
        if ( self::APPEARANCE_SLUG === $page ) {
            $tab = 'appearance';
        } elseif ( self::OTP_SLUG === $page ) {
            $tab = 'otp';
        } else {
            $tab = 'countries';
        }

        $titles = array(
            'countries'  => __( 'countries', 'international-telephone-box' ),
            'appearance' => __( 'appearance', 'international-telephone-box' ),
            'otp'        => __( 'verification', 'international-telephone-box' ),
        );
        $intros = array(
            'countries'  => __( 'Choose which countries the phone field offers and how it looks.', 'international-telephone-box' ),
            'appearance' => __( 'Choose which countries the phone field offers and how it looks.', 'international-telephone-box' ),
            'otp'        => __( 'Verify phone numbers with a one-time code from otp.com.', 'international-telephone-box' ),
        );

        $countries_url  = admin_url( 'admin.php?page=' . self::MENU_SLUG );
        $appearance_url = admin_url( 'admin.php?page=' . self::APPEARANCE_SLUG );
        $otp_url        = admin_url( 'admin.php?page=' . self::OTP_SLUG );
        ?>
<div class="wrap intelebox-admin">
    <header class="intelebox-header">
        <p class="intelebox-eyebrow"><?php esc_html_e( 'International Telephone Box · Settings', 'international-telephone-box' ); ?></p>
        <h1 class="intelebox-title"><?php esc_html_e( 'Phone field', 'international-telephone-box' ); ?> <em><?php echo esc_html( $titles[ $tab ] ); ?></em></h1>
        <p class="intelebox-intro"><?php echo esc_html( $intros[ $tab ] ); ?> <a class="intelebox-text-button" href="<?php echo esc_url( INTELEBOX_DOCS_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Documentation', 'international-telephone-box' ); ?></a></p>
    </header>

    <?php
    // WordPress prints "Settings saved" by itself only on pages under Settings.
    settings_errors();

    /**
     * Fires under the title of every Phone Box page, for the plugin's own notices.
     */
    do_action( 'intelebox_admin_notices' );
    ?>

    <nav class="intelebox-tabs" aria-label="<?php esc_attr_e( 'Settings sections', 'international-telephone-box' ); ?>">
        <a class="intelebox-tabs__link" href="<?php echo esc_url( $countries_url ); ?>"<?php echo 'countries' === $tab ? ' aria-current="page"' : ''; ?>><?php esc_html_e( 'Countries', 'international-telephone-box' ); ?></a>
        <a class="intelebox-tabs__link" href="<?php echo esc_url( $appearance_url ); ?>"<?php echo 'appearance' === $tab ? ' aria-current="page"' : ''; ?>><?php esc_html_e( 'Appearance', 'international-telephone-box' ); ?></a>
        <a class="intelebox-tabs__link" href="<?php echo esc_url( $otp_url ); ?>"<?php echo 'otp' === $tab ? ' aria-current="page"' : ''; ?>><?php esc_html_e( 'OTP', 'international-telephone-box' ); ?></a>
    </nav>

    <?php
    if ( 'appearance' === $tab ) {
        $this->render_appearance_tab();
    } elseif ( 'otp' === $tab ) {
        $this->render_otp_tab();
    } else {
        $this->render_countries_tab();
    }
    ?>
</div>
        <?php
    }

    /**
     * Countries tab: which countries are offered and how the default is picked.
     */
    public function render_countries_tab()
    {
        $settings  = Intelebox_Settings::get();
        $countries = Intelebox_Settings::countries();
        $mode      = $settings['country_mode'];
        $selected  = $settings['countries'];
        $preferred = $settings['preferred_countries'];
        $initial   = $settings['initial_country'];
        $fallback  = $settings['fallback_country'];
        $geo       = $settings['geo_lookup'];

        $mode_help = array(
            'all'     => __( 'Visitors can pick any country.', 'international-telephone-box' ),
            'include' => __( 'Visitors can only pick these countries.', 'international-telephone-box' ),
            'exclude' => __( 'These countries are removed from the list.', 'international-telephone-box' ),
        );
        ?>
    <form class="intelebox-form" method="post" action="options.php" novalidate>
        <?php settings_fields( Intelebox_Settings::OPTION_GROUP ); ?>

        <!-- ============================ Countries ============================ -->
        <section class="intelebox-section" aria-labelledby="intelebox-heading-countries">
            <div class="intelebox-section__aside">
                <h2 id="intelebox-heading-countries" class="intelebox-heading"><?php esc_html_e( 'Countries', 'international-telephone-box' ); ?></h2>
                <p class="intelebox-help"><?php esc_html_e( 'Pick which countries the phone field offers.', 'international-telephone-box' ); ?></p>
            </div>
            <div class="intelebox-section__main">
                <fieldset class="intelebox-fieldset">
                    <legend class="intelebox-label"><?php esc_html_e( 'Countries to offer', 'international-telephone-box' ); ?></legend>

                    <div class="intelebox-segmented" role="radiogroup" aria-label="<?php esc_attr_e( 'Countries to offer', 'international-telephone-box' ); ?>">
                        <input type="radio" class="intelebox-segmented__input" name="intelebox_settings[country_mode]" id="intelebox-mode-all" value="all" <?php checked( $mode, 'all' ); ?> data-mode>
                        <label class="intelebox-segmented__label" for="intelebox-mode-all"><?php esc_html_e( 'All countries', 'international-telephone-box' ); ?></label>

                        <input type="radio" class="intelebox-segmented__input" name="intelebox_settings[country_mode]" id="intelebox-mode-include" value="include" <?php checked( $mode, 'include' ); ?> data-mode>
                        <label class="intelebox-segmented__label" for="intelebox-mode-include"><?php esc_html_e( 'Only selected', 'international-telephone-box' ); ?></label>

                        <input type="radio" class="intelebox-segmented__input" name="intelebox_settings[country_mode]" id="intelebox-mode-exclude" value="exclude" <?php checked( $mode, 'exclude' ); ?> data-mode>
                        <label class="intelebox-segmented__label" for="intelebox-mode-exclude"><?php esc_html_e( 'All except selected', 'international-telephone-box' ); ?></label>
                    </div>

                    <p class="intelebox-help" data-mode-help><?php echo esc_html( $mode_help[ $mode ] ); ?></p>

                    <div class="intelebox-picker" data-picker="countries">
                        <label class="intelebox-label" for="intelebox-country-search"><?php esc_html_e( 'Search countries', 'international-telephone-box' ); ?></label>
                        <input type="search" class="intelebox-input intelebox-search" id="intelebox-country-search" data-search placeholder="<?php esc_attr_e( 'Search by name or dial code', 'international-telephone-box' ); ?>" autocomplete="off">

                        <div class="intelebox-chips" data-chips aria-label="<?php esc_attr_e( 'Selected countries', 'international-telephone-box' ); ?>"></div>

                        <div class="intelebox-picker__toolbar">
                            <p class="intelebox-counter" data-counter aria-live="polite"><?php
                            $n = count( $selected );
                            /* translators: %d: number of selected countries. */
                            echo esc_html( sprintf( _n( '%d selected', '%d selected', $n, 'international-telephone-box' ), $n ) );
                            ?></p>
                            <button type="button" class="intelebox-text-button" data-select-all><?php esc_html_e( 'Select all visible', 'international-telephone-box' ); ?></button>
                            <button type="button" class="intelebox-text-button" data-clear><?php esc_html_e( 'Clear', 'international-telephone-box' ); ?></button>
                        </div>

                        <div class="intelebox-country-list" data-list role="group" aria-label="<?php esc_attr_e( 'Countries', 'international-telephone-box' ); ?>">
                            <?php
                            foreach ( $countries as $code => $data ) {
                                $name  = isset( $data['name'] ) ? (string) $data['name'] : $code;
                                $dial  = isset( $data['dial'] ) ? (string) $data['dial'] : '';
                                $check = in_array( $code, $selected, true );
                                ?>
                                <label class="intelebox-country-row" data-iso="<?php echo esc_attr( $code ); ?>" data-name="<?php echo esc_attr( $name ); ?>" data-dial="<?php echo esc_attr( $dial ); ?>">
                                    <input type="checkbox" name="intelebox_settings[countries][]" value="<?php echo esc_attr( $code ); ?>" <?php checked( $check ); ?>>
                                    <span class="iti__flag iti__<?php echo esc_attr( $code ); ?>" aria-hidden="true"></span>
                                    <span class="intelebox-country-name"><?php echo esc_html( $name ); ?></span>
                                    <span class="intelebox-country-dial">+<?php echo esc_html( $dial ); ?></span>
                                </label>
                                <?php
                            }
                            ?>
                        </div>
                    </div>
                </fieldset>
            </div>
        </section>

        <!-- ========================= Default country ========================= -->
        <section class="intelebox-section" aria-labelledby="intelebox-heading-default">
            <div class="intelebox-section__aside">
                <h2 id="intelebox-heading-default" class="intelebox-heading"><?php esc_html_e( 'Default country', 'international-telephone-box' ); ?></h2>
                <p class="intelebox-help"><?php esc_html_e( 'Which country the field starts on, and which is used when detection fails.', 'international-telephone-box' ); ?></p>
            </div>
            <div class="intelebox-section__main">
                <div class="intelebox-field">
                    <label class="intelebox-label" for="intelebox-initial-country"><?php esc_html_e( 'Initial country', 'international-telephone-box' ); ?></label>
                    <select class="intelebox-select" id="intelebox-initial-country" name="intelebox_settings[initial_country]" data-initial-country>
                        <option value="auto" <?php selected( $initial, 'auto' ); ?>><?php esc_html_e( "Detect from visitor's location", 'international-telephone-box' ); ?></option>
                        <?php foreach ( $countries as $code => $data ) : ?>
                            <option value="<?php echo esc_attr( $code ); ?>" data-name="<?php echo esc_attr( isset( $data['name'] ) ? $data['name'] : $code ); ?>" <?php selected( $initial, $code ); ?>><?php echo esc_html( isset( $data['name'] ) ? $data['name'] : $code ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="intelebox-field">
                    <label class="intelebox-label" for="intelebox-fallback-country"><?php esc_html_e( 'Fallback country', 'international-telephone-box' ); ?></label>
                    <select class="intelebox-select" id="intelebox-fallback-country" name="intelebox_settings[fallback_country]" data-fallback-country>
                        <?php foreach ( $countries as $code => $data ) : ?>
                            <option value="<?php echo esc_attr( $code ); ?>" data-name="<?php echo esc_attr( isset( $data['name'] ) ? $data['name'] : $code ); ?>" <?php selected( $fallback, $code ); ?>><?php echo esc_html( isset( $data['name'] ) ? $data['name'] : $code ); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p class="intelebox-help"><?php esc_html_e( "Used when detection is off or doesn't find an allowed country.", 'international-telephone-box' ); ?></p>
                </div>

                <fieldset class="intelebox-fieldset intelebox-picker" data-picker="preferred" data-preferred="<?php echo esc_attr( wp_json_encode( $preferred ) ); ?>">
                    <legend class="intelebox-label"><?php esc_html_e( 'Preferred countries', 'international-telephone-box' ); ?></legend>
                    <p class="intelebox-help"><?php
                        /* translators: %d: maximum number of preferred countries. */
                        printf( esc_html__( 'Shown at the top of the dropdown, in this order. At most %d.', 'international-telephone-box' ), (int) Intelebox_Settings::MAX_PREFERRED );
                    ?></p>

                    <label class="intelebox-label" for="intelebox-preferred-search"><?php esc_html_e( 'Search countries', 'international-telephone-box' ); ?></label>
                    <input type="search" class="intelebox-input intelebox-search" id="intelebox-preferred-search" data-search placeholder="<?php esc_attr_e( 'Search by name or dial code', 'international-telephone-box' ); ?>" autocomplete="off">

                    <div class="intelebox-chips" data-chips aria-label="<?php esc_attr_e( 'Preferred countries', 'international-telephone-box' ); ?>"></div>

                    <div class="intelebox-picker__toolbar">
                        <p class="intelebox-counter" data-counter aria-live="polite"></p>
                    </div>

                    <div class="intelebox-country-list intelebox-country-list--preferred" data-list role="group" aria-label="<?php esc_attr_e( 'Preferred countries', 'international-telephone-box' ); ?>">
                        <?php
                        foreach ( $countries as $code => $data ) {
                            $name  = isset( $data['name'] ) ? (string) $data['name'] : $code;
                            $dial  = isset( $data['dial'] ) ? (string) $data['dial'] : '';
                            $check = in_array( $code, $preferred, true );
                            ?>
                            <label class="intelebox-country-row" data-iso="<?php echo esc_attr( $code ); ?>" data-name="<?php echo esc_attr( $name ); ?>" data-dial="<?php echo esc_attr( $dial ); ?>">
                                <input type="checkbox" name="intelebox_settings[preferred_countries][]" value="<?php echo esc_attr( $code ); ?>" <?php checked( $check ); ?>>
                                <span class="iti__flag iti__<?php echo esc_attr( $code ); ?>" aria-hidden="true"></span>
                                <span class="intelebox-country-name"><?php echo esc_html( $name ); ?></span>
                                <span class="intelebox-country-dial">+<?php echo esc_html( $dial ); ?></span>
                            </label>
                            <?php
                        }
                        ?>
                    </div>
                </fieldset>
            </div>
        </section>

        <!-- ============================= Privacy ============================= -->
        <section class="intelebox-section" aria-labelledby="intelebox-heading-privacy">
            <div class="intelebox-section__aside">
                <h2 id="intelebox-heading-privacy" class="intelebox-heading"><?php esc_html_e( 'Privacy', 'international-telephone-box' ); ?></h2>
                <p class="intelebox-help"><?php esc_html_e( 'How the visitor\'s country is detected.', 'international-telephone-box' ); ?></p>
            </div>
            <div class="intelebox-section__main">
                <label class="intelebox-toggle" for="intelebox-geo-lookup">
                    <input type="checkbox" role="switch" class="intelebox-toggle__input" id="intelebox-geo-lookup" name="intelebox_settings[geo_lookup]" value="1" <?php checked( $geo, true ); ?> data-geo-lookup>
                    <span class="intelebox-toggle__track" aria-hidden="true"></span>
                    <span class="intelebox-toggle__label"><?php esc_html_e( "Detect the visitor's country with ipapi.co", 'international-telephone-box' ); ?></span>
                </label>
                <p class="intelebox-help">
                    <?php esc_html_e( "When enabled, this sends the visitor's IP address to ipapi.co to guess their country.", 'international-telephone-box' ); ?>
                    <a href="<?php echo esc_url( 'https://ipapi.co/privacy/' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'ipapi.co privacy policy', 'international-telephone-box' ); ?></a>.
                    <?php esc_html_e( 'When it is off, the fallback country is used.', 'international-telephone-box' ); ?>
                </p>
            </div>
        </section>

        <?php
        /**
         * Settings sections added by integrations (e.g. WooCommerce). Each one
         * hooks in only when its plugin is active.
         */
        do_action( 'intelebox_settings_sections' );
        ?>

        <?php $this->render_preview_section(); ?>

        <footer class="intelebox-footer">
            <button type="submit" class="intelebox-button intelebox-button--primary"><?php esc_html_e( 'Save changes', 'international-telephone-box' ); ?></button>
            <button type="button" class="intelebox-button intelebox-button--secondary" data-reset><?php esc_html_e( 'Reset to defaults', 'international-telephone-box' ); ?></button>
        </footer>
    </form>
        <?php
    }

    /**
     * Appearance tab: how the phone field looks.
     */
    public function render_appearance_tab()
    {
        $appearance = Intelebox_Appearance::get();
        $display    = $appearance['display'];
        $position   = $appearance['position'];
        $gap        = $appearance['gap'];
        $arrow      = $appearance['arrow'];
        $list_width = $appearance['list_width'];
        $search     = $appearance['search'];
        $mobile     = $appearance['mobile'];
        ?>
    <form class="intelebox-form" method="post" action="options.php" novalidate>
        <?php settings_fields( Intelebox_Appearance::OPTION_GROUP ); ?>

        <!-- =========================== Country box =========================== -->
        <section class="intelebox-section" aria-labelledby="intelebox-heading-country-box">
            <div class="intelebox-section__aside">
                <h2 id="intelebox-heading-country-box" class="intelebox-heading"><?php esc_html_e( 'Country box', 'international-telephone-box' ); ?></h2>
                <p class="intelebox-help"><?php esc_html_e( 'What the country box shows, and which side it sits on.', 'international-telephone-box' ); ?></p>
            </div>
            <div class="intelebox-section__main">
                <fieldset class="intelebox-fieldset">
                    <legend class="intelebox-label"><?php esc_html_e( 'Display', 'international-telephone-box' ); ?></legend>
                    <div class="intelebox-segmented" role="radiogroup" aria-label="<?php esc_attr_e( 'Display', 'international-telephone-box' ); ?>">
                        <input type="radio" class="intelebox-segmented__input" name="intelebox_appearance[display]" id="intelebox-display-flag-code" value="flag_code" <?php checked( $display, 'flag_code' ); ?>>
                        <label class="intelebox-segmented__label" for="intelebox-display-flag-code"><?php esc_html_e( 'Flag + code', 'international-telephone-box' ); ?></label>

                        <input type="radio" class="intelebox-segmented__input" name="intelebox_appearance[display]" id="intelebox-display-flag" value="flag" <?php checked( $display, 'flag' ); ?>>
                        <label class="intelebox-segmented__label" for="intelebox-display-flag"><?php esc_html_e( 'Flag only', 'international-telephone-box' ); ?></label>

                        <input type="radio" class="intelebox-segmented__input" name="intelebox_appearance[display]" id="intelebox-display-code" value="code" <?php checked( $display, 'code' ); ?>>
                        <label class="intelebox-segmented__label" for="intelebox-display-code"><?php esc_html_e( 'Dial code only', 'international-telephone-box' ); ?></label>
                    </div>
                </fieldset>

                <fieldset class="intelebox-fieldset">
                    <legend class="intelebox-label"><?php esc_html_e( 'Position', 'international-telephone-box' ); ?></legend>
                    <div class="intelebox-segmented" role="radiogroup" aria-label="<?php esc_attr_e( 'Position', 'international-telephone-box' ); ?>">
                        <input type="radio" class="intelebox-segmented__input" name="intelebox_appearance[position]" id="intelebox-position-left" value="left" <?php checked( $position, 'left' ); ?>>
                        <label class="intelebox-segmented__label" for="intelebox-position-left"><?php esc_html_e( 'Left', 'international-telephone-box' ); ?></label>

                        <input type="radio" class="intelebox-segmented__input" name="intelebox_appearance[position]" id="intelebox-position-right" value="right" <?php checked( $position, 'right' ); ?>>
                        <label class="intelebox-segmented__label" for="intelebox-position-right"><?php esc_html_e( 'Right', 'international-telephone-box' ); ?></label>
                    </div>
                    <p class="intelebox-help"><?php esc_html_e( 'On every site, left-to-right or right-to-left. The number never overlaps the box.', 'international-telephone-box' ); ?></p>
                </fieldset>
            </div>
        </section>

        <!-- ============================= Spacing ============================= -->
        <section class="intelebox-section" aria-labelledby="intelebox-heading-spacing">
            <div class="intelebox-section__aside">
                <h2 id="intelebox-heading-spacing" class="intelebox-heading"><?php esc_html_e( 'Spacing', 'international-telephone-box' ); ?></h2>
                <p class="intelebox-help"><?php esc_html_e( 'Extra space between the country box and the number, on top of what is already reserved.', 'international-telephone-box' ); ?></p>
            </div>
            <div class="intelebox-section__main">
                <div class="intelebox-field">
                    <label class="intelebox-label" for="intelebox-gap"><?php esc_html_e( 'Gap', 'international-telephone-box' ); ?></label>
                    <div class="intelebox-input-suffix">
                        <input type="number" class="intelebox-input" id="intelebox-gap" name="intelebox_appearance[gap]" min="0" max="40" step="1" value="<?php echo esc_attr( $gap ); ?>" inputmode="numeric">
                        <span class="intelebox-input-suffix__unit" aria-hidden="true"><?php esc_html_e( 'px', 'international-telephone-box' ); ?></span>
                    </div>
                    <p class="intelebox-help"><?php esc_html_e( '0 to 40 pixels.', 'international-telephone-box' ); ?></p>
                </div>
            </div>
        </section>

        <!-- ================================ List ============================= -->
        <section class="intelebox-section" aria-labelledby="intelebox-heading-list">
            <div class="intelebox-section__aside">
                <h2 id="intelebox-heading-list" class="intelebox-heading"><?php esc_html_e( 'List', 'international-telephone-box' ); ?></h2>
                <p class="intelebox-help"><?php esc_html_e( 'The country dropdown list.', 'international-telephone-box' ); ?></p>
            </div>
            <div class="intelebox-section__main">
                <fieldset class="intelebox-fieldset">
                    <legend class="intelebox-label"><?php esc_html_e( 'List width', 'international-telephone-box' ); ?></legend>
                    <div class="intelebox-segmented" role="radiogroup" aria-label="<?php esc_attr_e( 'List width', 'international-telephone-box' ); ?>">
                        <input type="radio" class="intelebox-segmented__input" name="intelebox_appearance[list_width]" id="intelebox-list-auto" value="auto" <?php checked( $list_width, 'auto' ); ?>>
                        <label class="intelebox-segmented__label" for="intelebox-list-auto"><?php esc_html_e( 'Fit country names', 'international-telephone-box' ); ?></label>

                        <input type="radio" class="intelebox-segmented__input" name="intelebox_appearance[list_width]" id="intelebox-list-field" value="field" <?php checked( $list_width, 'field' ); ?>>
                        <label class="intelebox-segmented__label" for="intelebox-list-field"><?php esc_html_e( 'Same as field', 'international-telephone-box' ); ?></label>
                    </div>
                </fieldset>

                <div class="intelebox-field">
                    <input type="hidden" name="intelebox_appearance[search]" value="0">
                    <label class="intelebox-toggle" for="intelebox-search">
                        <input type="checkbox" role="switch" class="intelebox-toggle__input" id="intelebox-search" name="intelebox_appearance[search]" value="1" <?php checked( $search, true ); ?>>
                        <span class="intelebox-toggle__track" aria-hidden="true"></span>
                        <span class="intelebox-toggle__label"><?php esc_html_e( 'Show search box', 'international-telephone-box' ); ?></span>
                    </label>
                    <p class="intelebox-help"><?php esc_html_e( 'Let visitors search countries by name or dial code.', 'international-telephone-box' ); ?></p>
                </div>

                <fieldset class="intelebox-fieldset">
                    <legend class="intelebox-label"><?php esc_html_e( 'On small screens', 'international-telephone-box' ); ?></legend>
                    <div class="intelebox-segmented" role="radiogroup" aria-label="<?php esc_attr_e( 'On small screens', 'international-telephone-box' ); ?>">
                        <input type="radio" class="intelebox-segmented__input" name="intelebox_appearance[mobile]" id="intelebox-mobile-dropdown" value="dropdown" <?php checked( $mobile, 'dropdown' ); ?>>
                        <label class="intelebox-segmented__label" for="intelebox-mobile-dropdown"><?php esc_html_e( 'Dropdown', 'international-telephone-box' ); ?></label>

                        <input type="radio" class="intelebox-segmented__input" name="intelebox_appearance[mobile]" id="intelebox-mobile-fullscreen" value="fullscreen" <?php checked( $mobile, 'fullscreen' ); ?>>
                        <label class="intelebox-segmented__label" for="intelebox-mobile-fullscreen"><?php esc_html_e( 'Full screen', 'international-telephone-box' ); ?></label>
                    </div>
                </fieldset>
            </div>
        </section>

        <!-- ================================ Arrow ============================ -->
        <section class="intelebox-section" aria-labelledby="intelebox-heading-arrow">
            <div class="intelebox-section__aside">
                <h2 id="intelebox-heading-arrow" class="intelebox-heading"><?php esc_html_e( 'Arrow', 'international-telephone-box' ); ?></h2>
                <p class="intelebox-help"><?php esc_html_e( 'The dropdown arrow on the country box.', 'international-telephone-box' ); ?></p>
            </div>
            <div class="intelebox-section__main">
                <input type="hidden" name="intelebox_appearance[arrow]" value="0">
                <label class="intelebox-toggle" for="intelebox-arrow">
                    <input type="checkbox" role="switch" class="intelebox-toggle__input" id="intelebox-arrow" name="intelebox_appearance[arrow]" value="1" <?php checked( $arrow, true ); ?>>
                    <span class="intelebox-toggle__track" aria-hidden="true"></span>
                    <span class="intelebox-toggle__label"><?php esc_html_e( 'Show dropdown arrow', 'international-telephone-box' ); ?></span>
                </label>
            </div>
        </section>

        <?php $this->render_preview_section(); ?>

        <footer class="intelebox-footer">
            <button type="submit" class="intelebox-button intelebox-button--primary"><?php esc_html_e( 'Save changes', 'international-telephone-box' ); ?></button>
            <button type="button" class="intelebox-button intelebox-button--secondary" data-reset><?php esc_html_e( 'Reset to defaults', 'international-telephone-box' ); ?></button>
        </footer>
    </form>
        <?php
    }

    /**
     * OTP tab: verification provider, API key, where it applies and the last error.
     */
    public function render_otp_tab()
    {
        $settings    = Intelebox_OTP::get();
        $providers   = Intelebox_OTP::providers();
        $provider    = Intelebox_OTP::provider();
        $has_key     = '' !== Intelebox_OTP::api_key();
        $masked_key  = Intelebox_OTP::masked_key();
        $sandbox     = Intelebox_OTP::is_sandbox();
        $last_error  = Intelebox_OTP::last_error();

        // Hide integrations that are not installed, but keep their saved values:
        // the sanitizer falls back to the stored value when a key is absent.
        $woocommerce_active = class_exists( 'WooCommerce' );
        $cf7_active         = defined( 'WPCF7_VERSION' );
        ?>
    <form class="intelebox-form" method="post" action="options.php" novalidate>
        <?php settings_fields( Intelebox_OTP::OPTION_GROUP ); ?>

        <!-- ========================== Verification =========================== -->
        <section class="intelebox-section" aria-labelledby="intelebox-heading-otp-verification">
            <div class="intelebox-section__aside">
                <h2 id="intelebox-heading-otp-verification" class="intelebox-heading"><?php esc_html_e( 'Verification', 'international-telephone-box' ); ?></h2>
                <p class="intelebox-help"><?php esc_html_e( 'Visitors get a code by SMS or WhatsApp and must enter it before the form is sent.', 'international-telephone-box' ); ?></p>
            </div>
            <div class="intelebox-section__main">
                <input type="hidden" name="intelebox_otp[enabled]" value="0">
                <label class="intelebox-toggle" for="intelebox-otp-enabled">
                    <input type="checkbox" role="switch" class="intelebox-toggle__input" id="intelebox-otp-enabled" name="intelebox_otp[enabled]" value="1" <?php checked( $settings['enabled'], true ); ?>>
                    <span class="intelebox-toggle__track" aria-hidden="true"></span>
                    <span class="intelebox-toggle__label"><?php esc_html_e( 'Verify phone numbers with a one-time code', 'international-telephone-box' ); ?></span>
                </label>
            </div>
        </section>

        <!-- ============================ Provider ============================= -->
        <section class="intelebox-section" aria-labelledby="intelebox-heading-otp-provider">
            <div class="intelebox-section__aside">
                <h2 id="intelebox-heading-otp-provider" class="intelebox-heading"><?php esc_html_e( 'Provider', 'international-telephone-box' ); ?></h2>
                <p class="intelebox-help"><?php esc_html_e( 'Which service sends the codes, and the key it uses.', 'international-telephone-box' ); ?></p>
            </div>
            <div class="intelebox-section__main">
                <div class="intelebox-field">
                    <label class="intelebox-label" for="intelebox-otp-provider"><?php esc_html_e( 'Service', 'international-telephone-box' ); ?></label>
                    <select class="intelebox-select" id="intelebox-otp-provider" name="intelebox_otp[provider]">
                        <?php foreach ( $providers as $id => $item ) : ?>
                            <option value="<?php echo esc_attr( $id ); ?>" <?php selected( $settings['provider'], $id ); ?>><?php echo esc_html( $item->label() ); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if ( $provider ) : ?>
                        <p class="intelebox-help">
                            <a href="<?php echo esc_url( $provider->signup_url() ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Get an API key', 'international-telephone-box' ); ?></a>
                        </p>
                    <?php endif; ?>
                </div>

                <div class="intelebox-field">
                    <label class="intelebox-label" for="intelebox-otp-api-key"><?php esc_html_e( 'API key', 'international-telephone-box' ); ?></label>
                    <input type="password" class="intelebox-input" id="intelebox-otp-api-key" name="intelebox_otp_api_key" autocomplete="off" spellcheck="false" placeholder="<?php echo esc_attr( $has_key ? $masked_key : __( 'Paste your API key', 'international-telephone-box' ) ); ?>">
                    <p class="intelebox-help"><?php esc_html_e( 'Stored separately and never shown on this page. Leave the field empty to keep the saved key.', 'international-telephone-box' ); ?></p>

                    <?php if ( $has_key ) : ?>
                        <label class="intelebox-toggle" for="intelebox-otp-remove-key">
                            <input type="checkbox" class="intelebox-toggle__input" id="intelebox-otp-remove-key" name="intelebox_otp_remove_key" value="1">
                            <span class="intelebox-toggle__track" aria-hidden="true"></span>
                            <span class="intelebox-toggle__label"><?php esc_html_e( 'Remove key', 'international-telephone-box' ); ?></span>
                        </label>
                    <?php endif; ?>

                    <?php if ( $sandbox ) : ?>
                        <p class="intelebox-status"><?php esc_html_e( 'Sandbox key: no messages are sent. Use the code 123456.', 'international-telephone-box' ); ?></p>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <!-- ============================== Where ============================== -->
        <section class="intelebox-section" aria-labelledby="intelebox-heading-otp-where">
            <div class="intelebox-section__aside">
                <h2 id="intelebox-heading-otp-where" class="intelebox-heading"><?php esc_html_e( 'Where', 'international-telephone-box' ); ?></h2>
                <p class="intelebox-help"><?php esc_html_e( 'Which forms ask for a code.', 'international-telephone-box' ); ?></p>
            </div>
            <div class="intelebox-section__main">
                <?php if ( $woocommerce_active ) : ?>
                    <div class="intelebox-field">
                        <input type="hidden" name="intelebox_otp[woocommerce]" value="0">
                        <label class="intelebox-toggle" for="intelebox-otp-woocommerce">
                            <input type="checkbox" role="switch" class="intelebox-toggle__input" id="intelebox-otp-woocommerce" name="intelebox_otp[woocommerce]" value="1" <?php checked( $settings['woocommerce'], true ); ?>>
                            <span class="intelebox-toggle__track" aria-hidden="true"></span>
                            <span class="intelebox-toggle__label"><?php esc_html_e( 'WooCommerce checkout (billing phone)', 'international-telephone-box' ); ?></span>
                        </label>
                    </div>
                <?php endif; ?>

                <?php if ( $cf7_active ) : ?>
                    <div class="intelebox-field">
                        <input type="hidden" name="intelebox_otp[cf7]" value="0">
                        <label class="intelebox-toggle" for="intelebox-otp-cf7">
                            <input type="checkbox" role="switch" class="intelebox-toggle__input" id="intelebox-otp-cf7" name="intelebox_otp[cf7]" value="1" <?php checked( $settings['cf7'], true ); ?>>
                            <span class="intelebox-toggle__track" aria-hidden="true"></span>
                            <span class="intelebox-toggle__label"><?php esc_html_e( 'Contact Form 7', 'international-telephone-box' ); ?></span>
                        </label>
                    </div>
                <?php endif; ?>

                <div class="intelebox-field">
                    <input type="hidden" name="intelebox_otp[other_forms]" value="0">
                    <label class="intelebox-toggle" for="intelebox-otp-other-forms">
                        <input type="checkbox" role="switch" class="intelebox-toggle__input" id="intelebox-otp-other-forms" name="intelebox_otp[other_forms]" value="1" <?php checked( $settings['other_forms'], true ); ?>>
                        <span class="intelebox-toggle__track" aria-hidden="true"></span>
                        <span class="intelebox-toggle__label"><?php esc_html_e( 'Other forms', 'international-telephone-box' ); ?></span>
                    </label>
                    <p class="intelebox-help"><?php esc_html_e( 'Checked in the browser only. A bot can skip it; use it only with forms that have no server check.', 'international-telephone-box' ); ?></p>
                </div>
            </div>
        </section>

        <!-- ======================= If the service is down ==================== -->
        <section class="intelebox-section" aria-labelledby="intelebox-heading-otp-unavailable">
            <div class="intelebox-section__aside">
                <h2 id="intelebox-heading-otp-unavailable" class="intelebox-heading"><?php esc_html_e( 'If the service is unavailable', 'international-telephone-box' ); ?></h2>
                <p class="intelebox-help"><?php esc_html_e( 'For example when your otp.com balance runs out. Letting it through keeps orders coming in.', 'international-telephone-box' ); ?></p>
            </div>
            <div class="intelebox-section__main">
                <fieldset class="intelebox-fieldset">
                    <legend class="intelebox-label"><?php esc_html_e( 'When otp.com cannot check a number', 'international-telephone-box' ); ?></legend>
                    <div class="intelebox-segmented" role="radiogroup" aria-label="<?php esc_attr_e( 'When otp.com cannot check a number', 'international-telephone-box' ); ?>">
                        <input type="radio" class="intelebox-segmented__input" name="intelebox_otp[if_unavailable]" id="intelebox-otp-allow" value="allow" <?php checked( $settings['if_unavailable'], 'allow' ); ?>>
                        <label class="intelebox-segmented__label" for="intelebox-otp-allow"><?php esc_html_e( 'Let the form through', 'international-telephone-box' ); ?></label>

                        <input type="radio" class="intelebox-segmented__input" name="intelebox_otp[if_unavailable]" id="intelebox-otp-block" value="block" <?php checked( $settings['if_unavailable'], 'block' ); ?>>
                        <label class="intelebox-segmented__label" for="intelebox-otp-block"><?php esc_html_e( 'Block the form', 'international-telephone-box' ); ?></label>
                    </div>
                </fieldset>
            </div>
        </section>

        <!-- ============================== Status ============================= -->
        <section class="intelebox-section" aria-labelledby="intelebox-heading-otp-status">
            <div class="intelebox-section__aside">
                <h2 id="intelebox-heading-otp-status" class="intelebox-heading"><?php esc_html_e( 'Status', 'international-telephone-box' ); ?></h2>
                <p class="intelebox-help"><?php esc_html_e( 'The last time otp.com could not be used.', 'international-telephone-box' ); ?></p>
            </div>
            <div class="intelebox-section__main">
                <?php if ( $last_error['time'] > 0 && '' !== $last_error['message'] ) : ?>
                    <p class="intelebox-status intelebox-status--error">
                        <?php echo esc_html( $last_error['message'] ); ?>
                        <span class="intelebox-status__time"><?php
                            printf(
                                /* translators: %s: human-readable time difference, e.g. "5 mins". */
                                esc_html__( '%s ago', 'international-telephone-box' ),
                                esc_html( human_time_diff( $last_error['time'], time() ) )
                            );
                        ?></span>
                    </p>
                <?php else : ?>
                    <p class="intelebox-status intelebox-status--ok"><?php esc_html_e( 'No errors.', 'international-telephone-box' ); ?></p>
                <?php endif; ?>
            </div>
        </section>

        <footer class="intelebox-footer">
            <button type="submit" class="intelebox-button intelebox-button--primary"><?php esc_html_e( 'Save changes', 'international-telephone-box' ); ?></button>
        </footer>
    </form>
        <?php
    }

    /**
     * The shared live-preview section (same component on both tabs).
     */
    public function render_preview_section()
    {
        ?>
        <section class="intelebox-section" aria-labelledby="intelebox-heading-preview">
            <div class="intelebox-section__aside">
                <h2 id="intelebox-heading-preview" class="intelebox-heading"><?php esc_html_e( 'Preview', 'international-telephone-box' ); ?></h2>
                <p class="intelebox-help"><?php esc_html_e( 'Live preview of the current, unsaved settings. Never contacts ipapi.co.', 'international-telephone-box' ); ?></p>
            </div>
            <div class="intelebox-section__main">
                <label class="intelebox-label" for="intelebox-preview-input"><?php esc_html_e( 'Phone number', 'international-telephone-box' ); ?></label>
                <div class="intelebox-preview">
                    <input type="tel" class="intelebox-input" id="intelebox-preview-input" data-preview placeholder="<?php esc_attr_e( 'Enter phone number', 'international-telephone-box' ); ?>" autocomplete="off">
                </div>
            </div>
        </section>
        <?php
    }
}
