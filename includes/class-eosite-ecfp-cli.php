<?php
/**
 * WP-CLI commands for EOSITE EdgePurge Cache for Cloudflare.
 *
 * @package Eosite_EdgePurge_For_Cloudflare
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Eosite_Ecfp_Cli
 */
class Eosite_Ecfp_Cli {

	/**
	 * Register WP-CLI commands.
	 */
	public static function init() {
		if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( 'WP_CLI' ) ) {
			WP_CLI::add_command( 'eosite-ecfp', __CLASS__ );
		}
	}

	/**
	 * Print connection status, queue depth, and CDN header config.
	 *
	 * ## EXAMPLES
	 *     wp eosite-ecfp status
	 */
	public function status() {
		$pub   = Eosite_Ecfp_Client::get_public_settings();
		$queue = get_option( EOSITE_ECFP_OPT_QUEUE, array() );
		$q_cnt = isset( $queue['urls'] ) && is_array( $queue['urls'] ) ? count( $queue['urls'] ) : 0;

		WP_CLI::log( sprintf( 'EOSITE EdgePurge v%s | Zone: %s | Token Configured: %s | Queued URLs: %d | Edge TTL: %ds', EOSITE_ECFP_VERSION, $pub['zone_id'] ? $pub['zone_id'] : '(none)', $pub['has_token'] ? 'yes' : 'no', $q_cnt, $pub['edge_ttl'] ) );
	}

	/**
	 * Verify API token and zone permissions against Cloudflare API v4.
	 *
	 * ## EXAMPLES
	 *     wp eosite-ecfp verify
	 */
	public function verify() {
		$res = Eosite_Ecfp_Client::verify_connection();
		if ( ! empty( $res['ok'] ) ) {
			WP_CLI::success( sprintf( 'Verified zone %s (%s).', $res['zone_name'], $res['zone_status'] ) );
		} else {
			WP_CLI::error( (string) $res['message'] );
		}
	}

	/**
	 * Purge the entire Cloudflare zone immediately.
	 *
	 * ## EXAMPLES
	 *     wp eosite-ecfp purge-all
	 */
	public function purge_all() {
		$res = Eosite_Ecfp_Client::purge_everything( 'wp_cli' );
		if ( ! empty( $res['ok'] ) ) {
			WP_CLI::success( 'Cloudflare zone cache purged.' );
		} else {
			WP_CLI::error( (string) $res['message'] );
		}
	}

	/**
	 * Flush any pending async queued URLs immediately.
	 *
	 * ## EXAMPLES
	 *     wp eosite-ecfp flush-queue
	 */
	public function flush_queue() {
		$res = Eosite_Ecfp_Client::process_purge_queue();
		if ( ! empty( $res['ok'] ) ) {
			WP_CLI::success( sprintf( 'Flushed %d queued URLs.', absint( $res['flushed'] ?? 0 ) ) );
		} else {
			WP_CLI::error( implode( '; ', (array) ( $res['errors'] ?? array( 'Queue flush failed.' ) ) ) );
		}
	}
}
