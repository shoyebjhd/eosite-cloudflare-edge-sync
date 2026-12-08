<?php
/**
 * Plugin Name:       EOSITE EdgePurge Cache for Cloudflare
 * Plugin URI:        https://eosite.com/open-source/
 * Description:       Non-blocking Cloudflare edge cache purge engine with async WP-Cron URL batching, masked API token storage, live token & CF-Cache-Status header diagnostics, smart CDN-Cache-Control headers, WooCommerce/logged-in bypass rules, and WP-CLI support.
 * Version:           2.6.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Abdullah Al Shoyeb
 * Author URI:        https://eosite.com/about/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       eosite-edgepurge-for-cloudflare
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'EOSITE_ECFP_VERSION', '2.6.0' );
define( 'EOSITE_ECFP_PATH', plugin_dir_path( __FILE__ ) );
define( 'EOSITE_ECFP_URL', plugin_dir_url( __FILE__ ) );
define( 'EOSITE_ECFP_BASENAME', plugin_basename( __FILE__ ) );
define( 'EOSITE_ECFP_OPT_CFG', 'eosite_ecfp_settings' );
define( 'EOSITE_ECFP_OPT_QUEUE', 'eosite_ecfp_purge_queue' );
define( 'EOSITE_ECFP_OPT_LOG', 'eosite_ecfp_purge_log' );
define( 'EOSITE_ECFP_OPT_HISTORY', 'eosite_ecfp_purge_history' );

require_once EOSITE_ECFP_PATH . 'includes/class-eosite-ecfp-client.php';
require_once EOSITE_ECFP_PATH . 'includes/class-eosite-ecfp-rest.php';
require_once EOSITE_ECFP_PATH . 'includes/class-eosite-ecfp-admin.php';
require_once EOSITE_ECFP_PATH . 'includes/class-eosite-ecfp-cli.php';

/**
 * Retrieve EdgePurge settings merged with safe defaults.
 *
 * @return array<string, mixed>
 */
function eosite_ecfp_get_settings() {
	return Eosite_Ecfp_Client::get_settings();
}

/**
 * Activation hook: seed non-autoloaded configuration safely.
 */
function eosite_ecfp_activate() {
	if ( false === get_option( EOSITE_ECFP_OPT_CFG, false ) ) {
		add_option( EOSITE_ECFP_OPT_CFG, Eosite_Ecfp_Client::get_default_settings(), '', false );
	}
}
register_activation_hook( __FILE__, 'eosite_ecfp_activate' );

/**
 * Deactivation hook: clear scheduled async queue flushes cleanly.
 */
function eosite_ecfp_deactivate() {
	wp_clear_scheduled_hook( 'eosite_ecfp_flush_queue' );
}
register_deactivation_hook( __FILE__, 'eosite_ecfp_deactivate' );

/**
 * Boot EdgePurge modules.
 */
function eosite_ecfp_boot() {
	Eosite_Ecfp_Client::init();
	Eosite_Ecfp_Rest::init();
	if ( is_admin() ) {
		Eosite_Ecfp_Admin::init();
	}
	Eosite_Ecfp_Cli::init();
}
add_action( 'plugins_loaded', 'eosite_ecfp_boot' );
