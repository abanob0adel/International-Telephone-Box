<?php
/**
 * Uninstall: remove all stored data.
 *
 * @package International_Telephone_Box
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

/**
 * Delete the plugin options on the current site.
 */
function intelebox_uninstall_delete_option() {
    delete_option( 'intelebox_settings' );
    delete_option( 'intelebox_appearance' );
    delete_option( 'intelebox_installed_at' );
    delete_option( 'intelebox_otp' );
    delete_option( 'intelebox_otp_api_key' );
    delete_option( 'intelebox_otp_last_error' );
}

if ( is_multisite() ) {
    // Delete on every site in the network.
    $intelebox_site_ids = get_sites( array( 'fields' => 'ids', 'number' => 0 ) );

    foreach ( $intelebox_site_ids as $intelebox_site_id ) {
        switch_to_blog( (int) $intelebox_site_id );
        intelebox_uninstall_delete_option();
        restore_current_blog();
    }

    delete_site_option( 'intelebox_settings' );
    delete_site_option( 'intelebox_appearance' );
    delete_site_option( 'intelebox_installed_at' );
    delete_site_option( 'intelebox_otp' );
    delete_site_option( 'intelebox_otp_api_key' );
    delete_site_option( 'intelebox_otp_last_error' );
} else {
    intelebox_uninstall_delete_option();
}

// Review notice state, for every user (user meta is shared by the whole network).
delete_metadata( 'user', 0, 'intelebox_review_notice', '', true );

// Verified phone numbers, for every user.
delete_metadata( 'user', 0, 'intelebox_verified_phones', '', true );
