<?php
/**
 * Cloudflare API client, non-blocking async purge queue, and CDN-Cache-Control header manager.
 *
 * @package Eosite_EdgePurge_For_Cloudflare
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Eosite_Ecfp_Client
 */
class Eosite_Ecfp_Client {

	/**
	 * Cloudflare API v4 base URL.
	 */
	const API_BASE = 'https://api.cloudflare.com/client/v4/';

	/**
	 * Default plugin settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_default_settings() {
		return array(
			'zone_id'            => '',
			'api_token'          => '',
			'auto_purge_posts'   => true,
			'auto_purge_woo'     => true,
			'auto_purge_menus'   => true,
			'auto_purge_builder' => true,
			'purge_on_upgrader'  => false,
			'emit_cdn_headers'   => true,
			'edge_ttl'           => 3600,
			'swr_ttl'            => 600,
			'extra_purge_urls'   => array(),
			'last_verify'        => array(),
		);
	}

	/**
	 * Retrieve merged settings (never reveals wp-config secrets to UI directly).
	 *
	 * @return array<string, mixed>
	 */
	public static function get_settings() {
		$saved = get_option( EOSITE_ECFP_OPT_CFG, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return wp_parse_args( $saved, self::get_default_settings() );
	}

	/**
	 * Resolve active Zone ID (prefers EOSITE_ECFP_ZONE_ID constant if defined).
	 *
	 * @return string
	 */
	public static function get_zone_id() {
		if ( defined( 'EOSITE_ECFP_ZONE_ID' ) && '' !== trim( (string) EOSITE_ECFP_ZONE_ID ) ) {
			return preg_replace( '/[^a-f0-9]/i', '', trim( (string) EOSITE_ECFP_ZONE_ID ) );
		}
		$cfg = self::get_settings();
		return preg_replace( '/[^a-f0-9]/i', '', trim( (string) $cfg['zone_id'] ) );
	}

	/**
	 * Resolve active Cloudflare API Token (prefers EOSITE_ECFP_API_TOKEN constant if defined).
	 *
	 * @return string
	 */
	public static function get_api_token() {
		if ( defined( 'EOSITE_ECFP_API_TOKEN' ) && '' !== trim( (string) EOSITE_ECFP_API_TOKEN ) ) {
			return trim( (string) EOSITE_ECFP_API_TOKEN );
		}
		$cfg = self::get_settings();
		return trim( (string) $cfg['api_token'] );
	}

	/**
	 * Whether credentials are defined via wp-config.php constants.
	 *
	 * @return array<string, bool>
	 */
	public static function get_constant_locks() {
		return array(
			'zone_id'   => defined( 'EOSITE_ECFP_ZONE_ID' ) && '' !== trim( (string) EOSITE_ECFP_ZONE_ID ),
			'api_token' => defined( 'EOSITE_ECFP_API_TOKEN' ) && '' !== trim( (string) EOSITE_ECFP_API_TOKEN ),
		);
	}

	/**
	 * Return UI-safe settings with API token strictly masked (never echoed in plaintext).
	 *
	 * @return array<string, mixed>
	 */
	public static function get_public_settings() {
		$cfg             = self::get_settings();
		$has_saved_token = '' !== self::get_api_token();
		$locks           = self::get_constant_locks();

		return array(
			'zone_id'            => self::get_zone_id(),
			'has_token'          => $has_saved_token,
			'token_masked'       => $has_saved_token ? '••••••••••••' : '',
			'locks'              => $locks,
			'auto_purge_posts'   => ! empty( $cfg['auto_purge_posts'] ),
			'auto_purge_woo'     => ! empty( $cfg['auto_purge_woo'] ),
			'auto_purge_menus'   => ! empty( $cfg['auto_purge_menus'] ),
			'auto_purge_builder' => ! empty( $cfg['auto_purge_builder'] ),
			'purge_on_upgrader'  => ! empty( $cfg['purge_on_upgrader'] ),
			'emit_cdn_headers'   => ! empty( $cfg['emit_cdn_headers'] ),
			'edge_ttl'           => max( 60, min( 2592000, absint( $cfg['edge_ttl'] ) ) ),
			'swr_ttl'            => max( 0, min( 86400, absint( $cfg['swr_ttl'] ) ) ),
			'extra_purge_urls'   => is_array( $cfg['extra_purge_urls'] ) ? array_values( $cfg['extra_purge_urls'] ) : array(),
			'last_verify'        => is_array( $cfg['last_verify'] ) ? $cfg['last_verify'] : array(),
		);
	}

	/**
	 * Sanitize incoming settings while preserving existing token when submitted blank.
	 *
	 * @param array<string, mixed> $input Raw payload.
	 * @return array<string, mixed>
	 */
	public static function sanitize_settings( $input ) {
		$current = self::get_settings();
		$in      = is_array( $input ) ? $input : array();
		$out     = $current;

		if ( isset( $in['zone_id'] ) ) {
			$out['zone_id'] = preg_replace( '/[^a-f0-9]/i', '', trim( (string) $in['zone_id'] ) );
		}

		if ( ! empty( $in['clear_token'] ) ) {
			$out['api_token'] = '';
		} elseif ( isset( $in['api_token'] ) && '' !== trim( (string) $in['api_token'] ) ) {
			$candidate = trim( (string) $in['api_token'] );
			if ( false === strpos( $candidate, '••' ) ) {
				$out['api_token'] = sanitize_text_field( $candidate );
			}
		}

		foreach ( array( 'auto_purge_posts', 'auto_purge_woo', 'auto_purge_menus', 'auto_purge_builder', 'purge_on_upgrader', 'emit_cdn_headers' ) as $k ) {
			if ( array_key_exists( $k, $in ) ) {
				$out[ $k ] = ! empty( $in[ $k ] );
			}
		}

		if ( isset( $in['edge_ttl'] ) ) {
			$out['edge_ttl'] = max( 60, min( 2592000, absint( $in['edge_ttl'] ) ) );
		}
		if ( isset( $in['swr_ttl'] ) ) {
			$out['swr_ttl'] = max( 0, min( 86400, absint( $in['swr_ttl'] ) ) );
		}

		if ( isset( $in['extra_purge_urls'] ) ) {
			$raw = $in['extra_purge_urls'];
			if ( is_string( $raw ) ) {
				$raw = preg_split( '/[\r\n]+/', $raw );
			}
			$urls = array();
			if ( is_array( $raw ) ) {
				foreach ( $raw as $line ) {
					$u = esc_url_raw( trim( (string) $line ) );
					if ( '' !== $u && wp_http_validate_url( $u ) ) {
						$urls[] = $u;
					}
				}
			}
			$out['extra_purge_urls'] = array_slice( array_values( array_unique( $urls ) ), 0, 20 );
		}

		return $out;
	}

	/**
	 * Register runtime cache invalidation hooks, async queue processor, and edge headers.
	 */
	public static function init() {
		$cfg = self::get_settings();

		add_action( 'eosite_ecfp_flush_queue', array( __CLASS__, 'process_purge_queue' ) );

		if ( ! empty( $cfg['auto_purge_posts'] ) ) {
			add_action( 'transition_post_status', array( __CLASS__, 'on_post_status_change' ), 10, 3 );
			add_action( 'comment_post', array( __CLASS__, 'on_comment_change' ), 10, 2 );
			add_action( 'transition_comment_status', array( __CLASS__, 'on_comment_status_change' ), 10, 3 );
		}
		if ( ! empty( $cfg['auto_purge_woo'] ) ) {
			add_action( 'woocommerce_product_set_stock_status', array( __CLASS__, 'on_woo_stock_change' ), 10, 1 );
			add_action( 'woocommerce_update_product', array( __CLASS__, 'on_woo_stock_change' ), 10, 1 );
		}
		if ( ! empty( $cfg['auto_purge_menus'] ) ) {
			add_action( 'wp_update_nav_menu', array( __CLASS__, 'on_menu_change' ) );
		}
		if ( ! empty( $cfg['auto_purge_builder'] ) ) {
			add_action( 'elementor/core/files/clear_cache', array( __CLASS__, 'on_builder_clear_cache' ) );
		}
		if ( ! empty( $cfg['purge_on_upgrader'] ) ) {
			add_action( 'upgrader_process_complete', array( __CLASS__, 'on_upgrader_complete' ), 10, 2 );
		}
		if ( ! empty( $cfg['emit_cdn_headers'] ) ) {
			add_action( 'send_headers', array( __CLASS__, 'send_cdn_cache_headers' ) );
		}

		add_action( 'admin_bar_menu', array( __CLASS__, 'add_admin_bar_menu' ), 96 );
	}

	/**
	 * Determine whether the current frontend request should bypass edge HTML caching.
	 *
	 * @return bool
	 */
	public static function should_bypass_cache() {
		if ( is_admin() || is_user_logged_in() || is_preview() || is_customize_preview() || is_search() ) {
			return true;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		if ( 'GET' !== $method && 'HEAD' !== $method ) {
			return true;
		}
		if ( function_exists( 'is_cart' ) && is_cart() ) {
			return true;
		}
		if ( function_exists( 'is_checkout' ) && is_checkout() ) {
			return true;
		}
		if ( function_exists( 'is_account_page' ) && is_account_page() ) {
			return true;
		}
		if ( ! empty( $_COOKIE ) && is_array( $_COOKIE ) ) {
			foreach ( array_keys( $_COOKIE ) as $cookie_name ) {
				if (
					0 === strpos( (string) $cookie_name, 'wordpress_logged_in_' ) ||
					0 === strpos( (string) $cookie_name, 'wp-postpass_' ) ||
					0 === strpos( (string) $cookie_name, 'woocommerce_items_in_cart' ) ||
					0 === strpos( (string) $cookie_name, 'woocommerce_cart_hash' ) ||
					0 === strpos( (string) $cookie_name, 'comment_author_' )
				) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Send smart CDN-Cache-Control and Cloudflare-CDN-Cache-Control headers on public requests.
	 */
	public static function send_cdn_cache_headers() {
		if ( headers_sent() ) {
			return;
		}
		$cfg = self::get_settings();
		if ( self::should_bypass_cache() ) {
			header( 'CDN-Cache-Control: no-store' );
			header( 'Cloudflare-CDN-Cache-Control: no-store' );
			header( 'X-EOSITE-EdgePurge: bypass' );
			return;
		}

		$ttl = max( 60, min( 2592000, absint( $cfg['edge_ttl'] ) ) );
		$swr = max( 0, min( 86400, absint( $cfg['swr_ttl'] ) ) );
		$val = 'public, max-age=' . $ttl . ( $swr > 0 ? ', stale-while-revalidate=' . $swr : '' );

		header( 'CDN-Cache-Control: ' . $val );
		header( 'Cloudflare-CDN-Cache-Control: ' . $val );
		header( 'X-EOSITE-EdgePurge: cacheable' );
	}

	/**
	 * Queue URLs for non-blocking asynchronous Cloudflare purge via WP-Cron.
	 *
	 * @param array<int, string> $urls   Target URLs (empty + $purge_all = true queues full zone purge).
	 * @param string             $reason Human-readable trigger source.
	 * @param bool               $purge_all Whether to queue a full-zone purge.
	 * @return array<string, mixed>
	 */
	public static function queue_purge( $urls = array(), $reason = 'auto', $purge_all = false ) {
		if ( '' === self::get_zone_id() || '' === self::get_api_token() ) {
			return array(
				'queued' => false,
				'reason' => 'unconfigured',
			);
		}

		$queue = get_option( EOSITE_ECFP_OPT_QUEUE, array() );
		if ( ! is_array( $queue ) ) {
			$queue = array();
		}
		$existing_urls = isset( $queue['urls'] ) && is_array( $queue['urls'] ) ? $queue['urls'] : array();
		$existing_all  = ! empty( $queue['purge_all'] );

		if ( $purge_all ) {
			$existing_all = true;
		} else {
			$cfg   = self::get_settings();
			$extra = isset( $cfg['extra_purge_urls'] ) && is_array( $cfg['extra_purge_urls'] ) ? $cfg['extra_purge_urls'] : array();
			foreach ( array_merge( (array) $urls, $extra ) as $u ) {
				$clean = esc_url_raw( trim( (string) $u ) );
				if ( '' !== $clean && wp_http_validate_url( $clean ) ) {
					$existing_urls[] = $clean;
				}
			}
			$existing_urls = array_slice( array_values( array_unique( $existing_urls ) ), 0, 120 );
		}

		$new_queue = array(
			'purge_all'  => $existing_all,
			'urls'       => $existing_urls,
			'reason'     => sanitize_text_field( (string) $reason ),
			'updated_at' => gmdate( 'Y-m-d H:i:s' ),
		);
		update_option( EOSITE_ECFP_OPT_QUEUE, $new_queue, false );

		if ( ! wp_next_scheduled( 'eosite_ecfp_flush_queue' ) ) {
			wp_schedule_single_event( time() + 2, 'eosite_ecfp_flush_queue' );
		}

		return array(
			'queued'    => true,
			'purge_all' => $existing_all,
			'count'     => count( $existing_urls ),
		);
	}

	/**
	 * Process queued URLs in Cloudflare-compliant chunks of 30 URLs per API call.
	 *
	 * @return array<string, mixed>
	 */
	public static function process_purge_queue() {
		$queue = get_option( EOSITE_ECFP_OPT_QUEUE, array() );
		if ( ! is_array( $queue ) || ( empty( $queue['purge_all'] ) && empty( $queue['urls'] ) ) ) {
			return array(
				'ok'      => true,
				'flushed' => 0,
				'message' => __( 'Purge queue was already empty.', 'eosite-edgepurge-for-cloudflare' ),
			);
		}

		delete_option( EOSITE_ECFP_OPT_QUEUE );
		$reason = isset( $queue['reason'] ) ? (string) $queue['reason'] : 'async_queue';

		if ( ! empty( $queue['purge_all'] ) ) {
			return self::purge_everything( $reason );
		}

		$urls    = isset( $queue['urls'] ) && is_array( $queue['urls'] ) ? array_values( array_unique( $queue['urls'] ) ) : array();
		$chunks  = array_chunk( $urls, 30 );
		$flushed = 0;
		$errors  = array();

		foreach ( $chunks as $batch ) {
			$res = self::purge_urls_now( $batch, $reason );
			if ( ! empty( $res['ok'] ) ) {
				$flushed += count( $batch );
			} else {
				$errors[] = isset( $res['message'] ) ? (string) $res['message'] : 'Cloudflare API error';
			}
		}

		return array(
			'ok'      => empty( $errors ),
			'flushed' => $flushed,
			'errors'  => $errors,
		);
	}

	/**
	 * Execute a Cloudflare API request using wp_safe_remote_post / wp_safe_remote_get.
	 *
	 * @param string               $path   Relative API v4 path.
	 * @param string               $method HTTP method (GET or POST).
	 * @param array<string, mixed> $body   JSON request payload for POST.
	 * @return array<string, mixed>
	 */
	public static function api_request( $path, $method = 'GET', $body = array() ) {
		$token = self::get_api_token();
		if ( '' === $token ) {
			return array(
				'ok'      => false,
				'status'  => 0,
				'message' => __( 'Cloudflare API Token is not configured.', 'eosite-edgepurge-for-cloudflare' ),
			);
		}

		$url  = self::API_BASE . ltrim( $path, '/' );
		$args = array(
			'timeout' => 10,
			'headers' => array(
				'Authorization' => 'Bearer ' . $token,
				'Content-Type'  => 'application/json',
			),
		);

		if ( 'POST' === strtoupper( $method ) ) {
			$args['body'] = wp_json_encode( $body );
			$resp         = wp_safe_remote_post( $url, $args );
		} else {
			$resp = wp_safe_remote_get( $url, $args );
		}

		if ( is_wp_error( $resp ) ) {
			return array(
				'ok'      => false,
				'status'  => 0,
				'message' => $resp->get_error_message(),
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $resp );
		$json = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
		$ok   = ( $code >= 200 && $code < 300 ) && is_array( $json ) && ! empty( $json['success'] );

		$msg = __( 'Cloudflare request succeeded.', 'eosite-edgepurge-for-cloudflare' );
		if ( ! $ok ) {
			if ( is_array( $json ) && ! empty( $json['errors'][0]['message'] ) ) {
				$msg = sanitize_text_field( (string) $json['errors'][0]['message'] );
			} else {
				/* translators: %d: HTTP status code */
				$msg = sprintf( __( 'Cloudflare returned HTTP %d.', 'eosite-edgepurge-for-cloudflare' ), $code );
			}
		}

		return array(
			'ok'      => $ok,
			'status'  => $code,
			'message' => $msg,
			'result'  => is_array( $json ) && isset( $json['result'] ) ? $json['result'] : null,
		);
	}

	/**
	 * Verify configured API token and Zone ID permissions against Cloudflare API v4.
	 *
	 * @return array<string, mixed>
	 */
	public static function verify_connection() {
		$zone = self::get_zone_id();
		if ( '' === $zone ) {
			return array(
				'ok'      => false,
				'message' => __( 'Zone ID is required before testing connection.', 'eosite-edgepurge-for-cloudflare' ),
			);
		}

		$token_res = self::api_request( 'user/tokens/verify', 'GET' );
		if ( empty( $token_res['ok'] ) ) {
			return $token_res;
		}

		$zone_res = self::api_request( 'zones/' . rawurlencode( $zone ), 'GET' );
		$summary  = array(
			'ok'          => ! empty( $zone_res['ok'] ),
			'zone_name'   => isset( $zone_res['result']['name'] ) ? sanitize_text_field( (string) $zone_res['result']['name'] ) : '',
			'zone_status' => isset( $zone_res['result']['status'] ) ? sanitize_text_field( (string) $zone_res['result']['status'] ) : '',
			'checked_at'  => gmdate( 'Y-m-d H:i:s' ),
			'message'     => ! empty( $zone_res['ok'] )
				? __( 'API token verified and zone access confirmed.', 'eosite-edgepurge-for-cloudflare' )
				: (string) $zone_res['message'],
		);

		$cfg                = self::get_settings();
		$cfg['last_verify'] = $summary;
		update_option( EOSITE_ECFP_OPT_CFG, $cfg, false );

		return $summary;
	}

	/**
	 * Purge specific URLs immediately (max 30 per batch) and log the outcome.
	 *
	 * @param array<int, string> $urls   Target URLs.
	 * @param string             $reason Trigger label.
	 * @return array<string, mixed>
	 */
	public static function purge_urls_now( $urls, $reason = 'manual' ) {
		$zone  = self::get_zone_id();
		$clean = array();
		foreach ( (array) $urls as $u ) {
			$valid = esc_url_raw( trim( (string) $u ) );
			if ( '' !== $valid && wp_http_validate_url( $valid ) ) {
				$clean[] = $valid;
			}
		}
		$clean = array_slice( array_values( array_unique( $clean ) ), 0, 30 );

		if ( '' === $zone || empty( $clean ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'Zone ID and at least one valid URL are required.', 'eosite-edgepurge-for-cloudflare' ),
			);
		}

		$res = self::api_request( 'zones/' . rawurlencode( $zone ) . '/purge_cache', 'POST', array( 'files' => $clean ) );
		self::append_log( 'urls', $reason, count( $clean ), ! empty( $res['ok'] ), (string) $res['message'], $clean );
		return $res;
	}

	/**
	 * Purge the entire Cloudflare zone cache immediately and log the outcome.
	 *
	 * @param string $reason Trigger label.
	 * @return array<string, mixed>
	 */
	public static function purge_everything( $reason = 'manual_all' ) {
		$zone = self::get_zone_id();
		if ( '' === $zone ) {
			return array(
				'ok'      => false,
				'message' => __( 'Cloudflare Zone ID is not configured.', 'eosite-edgepurge-for-cloudflare' ),
			);
		}

		$res = self::api_request( 'zones/' . rawurlencode( $zone ) . '/purge_cache', 'POST', array( 'purge_everything' => true ) );
		self::append_log( 'all', $reason, 0, ! empty( $res['ok'] ), (string) $res['message'], array( home_url( '/*' ) ) );
		return $res;
	}

	/**
	 * Probe homepage response headers to inspect live Cloudflare CF-Cache-Status & CDN-Cache-Control.
	 *
	 * @return array<string, mixed>
	 */
	public static function probe_live_headers() {
		$target = home_url( '/' );
		$resp   = wp_safe_remote_get(
			$target,
			array(
				'timeout'     => 8,
				'redirection' => 2,
				'headers'     => array( 'User-Agent' => 'EOSITE-EdgePurge-Probe/' . EOSITE_ECFP_VERSION ),
			)
		);

		if ( is_wp_error( $resp ) ) {
			return array(
				'ok'      => false,
				'url'     => $target,
				'message' => $resp->get_error_message(),
			);
		}

		$headers = wp_remote_retrieve_headers( $resp );
		$read    = function ( $name ) use ( $headers ) {
			if ( is_array( $headers ) ) {
				foreach ( $headers as $k => $v ) {
					if ( 0 === strcasecmp( (string) $k, $name ) ) {
						return is_array( $v ) ? implode( ', ', $v ) : (string) $v;
					}
				}
				return '';
			}
			if ( is_object( $headers ) && method_exists( $headers, 'offsetGet' ) ) {
				$val = $headers->offsetGet( strtolower( $name ) );
				return is_array( $val ) ? implode( ', ', $val ) : (string) $val;
			}
			return '';
		};

		return array(
			'ok'                  => true,
			'url'                 => $target,
			'status'              => (int) wp_remote_retrieve_response_code( $resp ),
			'cf_cache_status'     => $read( 'cf-cache-status' ) ? $read( 'cf-cache-status' ) : 'NOT_DETECTED',
			'cf_ray'              => $read( 'cf-ray' ),
			'cdn_cache_control'   => $read( 'cdn-cache-control' ),
			'cache_control'       => $read( 'cache-control' ),
			'eosite_edgepurge'    => $read( 'x-eosite-edgepurge' ),
			'probed_at'           => gmdate( 'Y-m-d H:i:s' ),
		);
	}

	/**
	 * Build a ready-to-paste Cloudflare Cache Rule bypass expression for WordPress + WooCommerce.
	 *
	 * @return string
	 */
	public static function get_cf_bypass_expression() {
		return '(starts_with(http.request.uri.path, "/wp-admin")) or '
			. '(starts_with(http.request.uri.path, "/wp-login.php")) or '
			. '(starts_with(http.request.uri.path, "/wp-json")) or '
			. '(starts_with(http.request.uri.path, "/cart")) or '
			. '(starts_with(http.request.uri.path, "/checkout")) or '
			. '(starts_with(http.request.uri.path, "/my-account")) or '
			. '(http.cookie contains "wordpress_logged_in_") or '
			. '(http.cookie contains "woocommerce_items_in_cart") or '
			. '(http.cookie contains "wp-postpass_")';
	}

	/**
	 * Append an entry to the ring-buffered purge audit log and 25-entry history ring.
	 *
	 * @param string             $scope       urls or all.
	 * @param string             $reason      Trigger name.
	 * @param int                $count       URL count.
	 * @param bool               $ok          Success flag.
	 * @param string             $message     Summary message.
	 * @param array<int, string> $sample_urls Sample URLs purged.
	 */
	public static function append_log( $scope, $reason, $count, $ok, $message, $sample_urls = array() ) {
		$log = get_option( EOSITE_ECFP_OPT_LOG, array() );
		if ( ! is_array( $log ) ) {
			$log = array();
		}
		$clean_reason = sanitize_text_field( (string) $reason );
		$clean_count  = absint( $count );
		$clean_ok     = (bool) $ok;
		$now_utc      = gmdate( 'Y-m-d H:i:s' );

		array_unshift(
			$log,
			array(
				'time'    => $now_utc,
				'scope'   => sanitize_key( (string) $scope ),
				'reason'  => $clean_reason,
				'count'   => $clean_count,
				'ok'      => $clean_ok,
				'message' => sanitize_text_field( (string) $message ),
			)
		);
		update_option( EOSITE_ECFP_OPT_LOG, array_slice( $log, 0, 40 ), false );

		$history = get_option( EOSITE_ECFP_OPT_HISTORY, array() );
		if ( ! is_array( $history ) ) {
			$history = array();
		}
		$samples = array();
		foreach ( array_slice( (array) $sample_urls, 0, 5 ) as $u ) {
			$su = esc_url_raw( (string) $u );
			if ( '' !== $su ) {
				$samples[] = $su;
			}
		}
		array_unshift(
			$history,
			array(
				'ts'          => gmdate( 'c' ),
				'reason'      => $clean_reason,
				'url_count'   => $clean_count,
				'ok'          => $clean_ok,
				'sample_urls' => $samples,
			)
		);
		update_option( EOSITE_ECFP_OPT_HISTORY, array_slice( $history, 0, 25 ), false );
	}

	/**
	 * Retrieve the 25-entry non-autoloaded purge audit history ring.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_purge_history() {
		$history = get_option( EOSITE_ECFP_OPT_HISTORY, array() );
		return is_array( $history ) ? array_slice( $history, 0, 25 ) : array();
	}

	/**
	 * Build a strictly credential-safe settings export payload (omitting raw api_token).
	 *
	 * @return array<string, mixed>
	 */
	public static function get_exportable_settings() {
		$cfg = self::get_settings();
		unset( $cfg['api_token'], $cfg['last_verify'] );
		return array(
			'plugin'         => 'eosite-edgepurge-for-cloudflare',
			'version'        => EOSITE_ECFP_VERSION,
			'exported_at'    => gmdate( 'c' ),
			'token_redacted' => true,
			'settings'       => array(
				'zone_id'            => preg_replace( '/[^a-f0-9]/i', '', trim( (string) ( $cfg['zone_id'] ?? '' ) ) ),
				'auto_purge_posts'   => ! empty( $cfg['auto_purge_posts'] ),
				'auto_purge_woo'     => ! empty( $cfg['auto_purge_woo'] ),
				'auto_purge_menus'   => ! empty( $cfg['auto_purge_menus'] ),
				'auto_purge_builder' => ! empty( $cfg['auto_purge_builder'] ),
				'purge_on_upgrader'  => ! empty( $cfg['purge_on_upgrader'] ),
				'emit_cdn_headers'   => ! empty( $cfg['emit_cdn_headers'] ),
				'edge_ttl'           => max( 60, min( 2592000, absint( $cfg['edge_ttl'] ?? 3600 ) ) ),
				'swr_ttl'            => max( 0, min( 86400, absint( $cfg['swr_ttl'] ?? 600 ) ) ),
				'extra_purge_urls'   => is_array( $cfg['extra_purge_urls'] ?? null ) ? array_values( $cfg['extra_purge_urls'] ) : array(),
			),
		);
	}

	/**
	 * Queue post permalink + home + archive URLs when a published post updates.
	 *
	 * @param string  $new_status New status.
	 * @param string  $old_status Previous status.
	 * @param WP_Post $post       Post object.
	 */
	public static function on_post_status_change( $new_status, $old_status, $post ) {
		if ( ! $post instanceof WP_Post ) {
			return;
		}
		if ( 'publish' !== $new_status && 'publish' !== $old_status ) {
			return;
		}
		if ( wp_is_post_revision( $post->ID ) || wp_is_post_autosave( $post->ID ) ) {
			return;
		}
		$urls = array( home_url( '/' ) );
		$link = get_permalink( $post->ID );
		if ( $link ) {
			$urls[] = $link;
		}
		$blog_id = (int) get_option( 'page_for_posts' );
		if ( $blog_id > 0 ) {
			$blog_url = get_permalink( $blog_id );
			if ( $blog_url ) {
				$urls[] = $blog_url;
			}
		}
		$cats = get_the_category( $post->ID );
		if ( is_array( $cats ) ) {
			foreach ( array_slice( $cats, 0, 4 ) as $cat ) {
				$cat_link = get_category_link( $cat->term_id );
				if ( is_string( $cat_link ) ) {
					$urls[] = $cat_link;
				}
			}
		}
		self::queue_purge( $urls, 'post_update:' . $post->post_type, false );
	}

	/**
	 * Queue post URL when an approved comment is posted.
	 *
	 * @param int        $comment_id       Comment ID.
	 * @param int|string $comment_approved Approval state.
	 */
	public static function on_comment_change( $comment_id, $comment_approved ) {
		if ( 1 !== (int) $comment_approved && 'approve' !== $comment_approved ) {
			return;
		}
		$comment = get_comment( $comment_id );
		if ( $comment && ! empty( $comment->comment_post_ID ) ) {
			$link = get_permalink( (int) $comment->comment_post_ID );
			if ( $link ) {
				self::queue_purge( array( $link ), 'comment_approved', false );
			}
		}
	}

	/**
	 * Queue post URL when a comment transitions into or out of approved state.
	 *
	 * @param string     $new_status New status.
	 * @param string     $old_status Old status.
	 * @param WP_Comment $comment    Comment object.
	 */
	public static function on_comment_status_change( $new_status, $old_status, $comment ) {
		if ( 'approved' !== $new_status && 'approved' !== $old_status ) {
			return;
		}
		if ( ! empty( $comment->comment_post_ID ) ) {
			$link = get_permalink( (int) $comment->comment_post_ID );
			if ( $link ) {
				self::queue_purge( array( $link ), 'comment_status', false );
			}
		}
	}

	/**
	 * Queue product & shop page URLs asynchronously on WooCommerce stock/product update.
	 *
	 * @param int $product_id WooCommerce product ID.
	 */
	public static function on_woo_stock_change( $product_id ) {
		$urls = array( home_url( '/' ) );
		$link = get_permalink( absint( $product_id ) );
		if ( $link ) {
			$urls[] = $link;
		}
		if ( function_exists( 'wc_get_page_permalink' ) ) {
			$shop = wc_get_page_permalink( 'shop' );
			if ( is_string( $shop ) && '' !== $shop ) {
				$urls[] = $shop;
			}
		}
		self::queue_purge( $urls, 'woo_product_sync', false );
	}

	/**
	 * Queue full zone purge asynchronously when navigation menus change.
	 */
	public static function on_menu_change() {
		self::queue_purge( array(), 'nav_menu_update', true );
	}

	/**
	 * Queue full zone purge asynchronously when Elementor flushes CSS cache.
	 */
	public static function on_builder_clear_cache() {
		self::queue_purge( array(), 'elementor_clear_cache', true );
	}

	/**
	 * Queue homepage/root cache purge after plugin or theme updates complete.
	 *
	 * @param WP_Upgrader          $upgrader   Upgrader instance.
	 * @param array<string, mixed> $hook_extra Upgrade metadata.
	 */
	public static function on_upgrader_complete( $upgrader, $hook_extra ) {
		unset( $upgrader );
		if ( ! is_array( $hook_extra ) ) {
			return;
		}
		$type = isset( $hook_extra['type'] ) ? sanitize_key( (string) $hook_extra['type'] ) : '';
		if ( ! in_array( $type, array( 'plugin', 'theme' ), true ) ) {
			return;
		}
		self::queue_purge( array( home_url( '/' ) ), 'upgrader:' . $type, false );
	}

	/**
	 * Add quick EdgePurge node to WP Admin Bar.
	 *
	 * @param WP_Admin_Bar $wp_admin_bar Admin bar object.
	 */
	public static function add_admin_bar_menu( $wp_admin_bar ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$wp_admin_bar->add_node(
			array(
				'id'    => 'eosite-ecfp-studio',
				'title' => __( 'EdgePurge CF', 'eosite-edgepurge-for-cloudflare' ),
				'href'  => esc_url( admin_url( 'tools.php?page=eosite-edgepurge-for-cloudflare' ) ),
			)
		);
	}
}
