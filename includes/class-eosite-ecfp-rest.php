<?php
/**
 * REST API endpoints for EOSITE EdgePurge Cache for Cloudflare.
 *
 * @package Eosite_EdgePurge_For_Cloudflare
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Eosite_Ecfp_Rest
 */
class Eosite_Ecfp_Rest {

	/**
	 * Hook into rest_api_init.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Admin-only permission check.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Register endpoints under eosite-ecfp/v1.
	 */
	public static function register_routes() {
		register_rest_route(
			'eosite-ecfp/v1',
			'/settings',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'get_state' ),
					'permission_callback' => array( __CLASS__, 'can_manage' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'save_settings' ),
					'permission_callback' => array( __CLASS__, 'can_manage' ),
				),
			)
		);

		register_rest_route(
			'eosite-ecfp/v1',
			'/verify',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'verify_token' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			)
		);

		register_rest_route(
			'eosite-ecfp/v1',
			'/purge',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'run_purge' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			)
		);

		register_rest_route(
			'eosite-ecfp/v1',
			'/flush-queue',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'flush_queue' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			)
		);

		register_rest_route(
			'eosite-ecfp/v1',
			'/probe',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'probe_headers' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			)
		);
	}

	/**
	 * GET /settings
	 *
	 * @return WP_REST_Response
	 */
	public static function get_state() {
		return rest_ensure_response(
			array(
				'settings' => Eosite_Ecfp_Client::get_public_settings(),
				'queue'    => get_option( EOSITE_ECFP_OPT_QUEUE, array() ),
				'log'      => get_option( EOSITE_ECFP_OPT_LOG, array() ),
			)
		);
	}

	/**
	 * POST /settings
	 *
	 * @param WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response
	 */
	public static function save_settings( WP_REST_Request $request ) {
		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			$params = $request->get_params();
		}
		$clean = Eosite_Ecfp_Client::sanitize_settings( is_array( $params ) ? $params : array() );
		update_option( EOSITE_ECFP_OPT_CFG, $clean, false );

		return rest_ensure_response(
			array(
				'saved'    => true,
				'settings' => Eosite_Ecfp_Client::get_public_settings(),
			)
		);
	}

	/**
	 * POST /verify
	 *
	 * @return WP_REST_Response
	 */
	public static function verify_token() {
		return rest_ensure_response( Eosite_Ecfp_Client::verify_connection() );
	}

	/**
	 * POST /purge
	 *
	 * @param WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response
	 */
	public static function run_purge( WP_REST_Request $request ) {
		$params = $request->get_json_params();
		$mode   = isset( $params['mode'] ) ? sanitize_key( (string) $params['mode'] ) : 'urls';

		if ( 'all' === $mode ) {
			$res = Eosite_Ecfp_Client::purge_everything( 'studio_purge_all' );
		} else {
			$raw  = isset( $params['urls'] ) ? $params['urls'] : array();
			$urls = is_string( $raw ) ? preg_split( '/[\r\n]+/', $raw ) : (array) $raw;
			$res  = Eosite_Ecfp_Client::purge_urls_now( $urls, 'studio_manual_urls' );
		}

		$res['log'] = get_option( EOSITE_ECFP_OPT_LOG, array() );
		return rest_ensure_response( $res );
	}

	/**
	 * POST /flush-queue
	 *
	 * @return WP_REST_Response
	 */
	public static function flush_queue() {
		$res        = Eosite_Ecfp_Client::process_purge_queue();
		$res['log'] = get_option( EOSITE_ECFP_OPT_LOG, array() );
		return rest_ensure_response( $res );
	}

	/**
	 * POST /probe
	 *
	 * @return WP_REST_Response
	 */
	public static function probe_headers() {
		return rest_ensure_response( Eosite_Ecfp_Client::probe_live_headers() );
	}
}
