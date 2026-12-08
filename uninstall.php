<?php
/**
 * Uninstall cleanup for EOSITE EdgePurge Cache for Cloudflare.
 *
 * @package Eosite_EdgePurge_For_Cloudflare
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

wp_clear_scheduled_hook( 'eosite_ecfp_flush_queue' );
delete_option( 'eosite_ecfp_settings' );
delete_option( 'eosite_ecfp_purge_queue' );
delete_option( 'eosite_ecfp_purge_log' );
delete_option( 'eosite_ecfp_purge_history' );
