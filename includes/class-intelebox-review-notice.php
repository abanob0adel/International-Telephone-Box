<?php
/**
 * A one-time, dismissible request for a WordPress.org review.
 *
 * @package International_Telephone_Box
 */

namespace International_Telephone_Box;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Class Intelebox_Review_Notice
 *
 * Shown only on the Phone Box pages, only to users who can manage options,
 * at least 14 days after the plugin was installed, until that user leaves a
 * review, snoozes it or turns it off. Each admin decides for themselves.
 */
class Intelebox_Review_Notice
{

    /**
     * Option holding the install time (Unix timestamp).
     */
    const INSTALLED_OPTION = 'intelebox_installed_at';

    /**
     * User meta holding the state: `dismissed`, or a snooze-until timestamp.
     */
    const USER_META = 'intelebox_review_notice';

    /**
     * admin-post action and nonce action.
     */
    const ACTION = 'intelebox_review_notice';

    /**
     * Value of USER_META once the user has reviewed or said no.
     */
    const DISMISSED = 'dismissed';

    /**
     * Days after install before the notice is shown.
     */
    const DELAY = 14 * 86400;

    /**
     * How long "Maybe later" hides the notice.
     */
    const SNOOZE = 30 * 86400;

    /**
     * Where "Leave a review" goes.
     */
    const REVIEW_URL = 'https://wordpress.org/support/plugin/international-telephone-box/reviews/#new-post';

    /**
     * Register hooks. Only ever instantiated when `is_admin()`.
     */
    public function __construct()
    {
        add_action( 'admin_init', array( __CLASS__, 'record_install_time' ) );
        add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
        // Fired inside the Phone Box pages only (Intelebox_Admin::render_settings_page()).
        add_action( 'intelebox_admin_notices', array( $this, 'render' ) );
    }

    /**
     * Store the install time once: on activation, or on the first admin load
     * of a site that installed the plugin before this notice existed.
     */
    public static function record_install_time()
    {
        if ( false === get_option( self::INSTALLED_OPTION ) ) {
            add_option( self::INSTALLED_OPTION, time() );
        }
    }

    /**
     * Whether the notice is due. Pure, so it can be unit tested.
     *
     * @param mixed $installed_at Install timestamp, or false when unknown.
     * @param mixed $state        The user's USER_META value ('' when unset).
     * @param int   $now          Current timestamp.
     * @return bool
     */
    public static function should_show( $installed_at, $state, $now ): bool
    {
        $installed_at = is_numeric( $installed_at ) ? (int) $installed_at : 0;
        if ( $installed_at <= 0 || $now - $installed_at < self::DELAY ) {
            return false;
        }

        if ( self::DISMISSED === $state ) {
            return false;
        }

        // A snooze timestamp hides the notice until it passes.
        return ! ( is_numeric( $state ) && $now < (int) $state );
    }

    /**
     * Print the notice when it is due for the current user.
     */
    public function render()
    {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $state = get_user_meta( get_current_user_id(), self::USER_META, true );
        if ( ! self::should_show( get_option( self::INSTALLED_OPTION ), $state, time() ) ) {
            return;
        }
        ?>
<div class="intelebox-review" data-intelebox-review>
    <p class="intelebox-review__text"><?php esc_html_e( 'Is International Telephone Box useful on your site? A short, honest review on WordPress.org helps other site owners find it.', 'international-telephone-box' ); ?></p>
    <p class="intelebox-review__actions">
        <a class="intelebox-button intelebox-button--primary" href="<?php echo esc_url( self::action_url( 'review' ) ); ?>" target="_blank" rel="noopener noreferrer" data-intelebox-review-link><?php esc_html_e( 'Leave a review', 'international-telephone-box' ); ?></a>
        <a class="intelebox-button intelebox-button--secondary" href="<?php echo esc_url( self::action_url( 'later' ) ); ?>"><?php esc_html_e( 'Maybe later', 'international-telephone-box' ); ?></a>
        <a class="intelebox-text-button" href="<?php echo esc_url( self::action_url( 'never' ) ); ?>"><?php esc_html_e( "Don't ask again", 'international-telephone-box' ); ?></a>
    </p>
</div>
        <?php
    }

    /**
     * Save the user's choice, then go to the review form or back to the page.
     */
    public function handle()
    {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'international-telephone-box' ), 403 );
        }
        check_admin_referer( self::ACTION );

        $choice = isset( $_GET['choice'] ) ? sanitize_key( wp_unslash( $_GET['choice'] ) ) : '';
        if ( ! in_array( $choice, array( 'review', 'later', 'never' ), true ) ) {
            wp_die( esc_html__( 'Unknown choice.', 'international-telephone-box' ), 400 );
        }

        update_user_meta(
            get_current_user_id(),
            self::USER_META,
            'later' === $choice ? (string) ( time() + self::SNOOZE ) : self::DISMISSED
        );

        if ( 'review' === $choice ) {
            // A fixed WordPress.org URL, so wp_safe_redirect()'s host check isn't needed.
            wp_redirect( self::REVIEW_URL ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
            exit;
        }

        wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=' . Intelebox_Admin::MENU_SLUG ) );
        exit;
    }

    /**
     * Nonced admin-post URL for one of the buttons.
     *
     * @param string $choice review, later or never.
     * @return string
     */
    private static function action_url( string $choice ): string
    {
        return wp_nonce_url(
            add_query_arg(
                array(
                    'action' => self::ACTION,
                    'choice' => $choice,
                ),
                admin_url( 'admin-post.php' )
            ),
            self::ACTION
        );
    }
}
