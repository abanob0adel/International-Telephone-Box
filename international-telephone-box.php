<?php

/**
 * Plugin Name: International Telephone Box
 * Plugin URI: https://itb.abanob.co/
 * Description: Country flags, dial codes and real validation for every phone field, including WooCommerce checkout, Contact Form 7, Gravity Forms and Elementor forms.
 * Version: 1.6.1
 * Requires at least: 5.0
 * Requires PHP: 7.4
 * WC requires at least: 9.9
 * WC tested up to: 11.3
 * Author: Abanob Adel
 * Author URI: https://abanob.co
 * Text Domain: international-telephone-box
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package International_Telephone_Box
 */

if (! defined('WPINC')) {
    die;
}

// Define plugin constants
define('INTELEBOX_VERSION', '1.6.1');
define('INTELEBOX_INTL_TEL_INPUT_VERSION', '29.5.12');
define('INTELEBOX_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('INTELEBOX_PLUGIN_URL', plugin_dir_url(__FILE__));
define('INTELEBOX_PLUGIN_FILE', __FILE__);
define('INTELEBOX_DOCS_URL', 'https://itb.abanob.co/');

// Include main class
require_once INTELEBOX_PLUGIN_DIR . 'includes/class-intelebox-main.php';
require_once INTELEBOX_PLUGIN_DIR . 'includes/class-intelebox-settings.php';
require_once INTELEBOX_PLUGIN_DIR . 'includes/class-intelebox-appearance.php';
require_once INTELEBOX_PLUGIN_DIR . 'includes/class-intelebox-validator.php';
require_once INTELEBOX_PLUGIN_DIR . 'includes/otp/interface-intelebox-otp-provider.php';
require_once INTELEBOX_PLUGIN_DIR . 'includes/otp/class-intelebox-otp-result.php';
require_once INTELEBOX_PLUGIN_DIR . 'includes/otp/class-intelebox-otp-com.php';
require_once INTELEBOX_PLUGIN_DIR . 'includes/otp/class-intelebox-otp.php';

function intelebox_run_plugin()
{
    $plugin = new \International_Telephone_Box\Intelebox_Main();
    $plugin->run();
}
intelebox_run_plugin();

/**
 * Record the install time for the review notice.
 */
function intelebox_activate()
{
    require_once INTELEBOX_PLUGIN_DIR . 'includes/class-intelebox-review-notice.php';
    \International_Telephone_Box\Intelebox_Review_Notice::record_install_time();
}
register_activation_hook(__FILE__, 'intelebox_activate');
