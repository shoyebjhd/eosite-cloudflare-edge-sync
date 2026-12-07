<?php
/**
 * Plugin Name:       EdgeSync Cache for Cloudflare
 * Plugin URI:        https://eosite.com/open-source/
 * Description:       Modern Cloudflare WordPress edge cache sync: scoped API v4 Bearer token authentication, surgical URL purge on post/product/Elementor/stock updates, live CF-Cache-Status header probe inside wp-admin, WooCommerce cart/login CDN bypass headers & copyable Cloudflare Cache Rule presets.
 * Version:           2.3.1
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Abdullah Al Shoyeb
 * Author URI:        https://eosite.com/about/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       edgesync-cache-for-cloudflare
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'EOSITE_CF_VERSION', '2.3.1' );
define( 'ESYNC_URL', plugin_dir_url( __FILE__ ) );
define( 'EOSITE_CF_OPT_CFG', 'eosite_cf_edgesync_settings' );
define( 'EOSITE_CF_OPT_LOG', 'eosite_cf_edgesync_log' );

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	static function ( $links ) {
		array_unshift(
			$links,
			sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'options-general.php?page=eosite-cloudflare-edgesync' ) ),
				esc_html__( 'EdgeSync Studio', 'edgesync-cache-for-cloudflare' )
			)
		);
		return $links;
	}
);

/**
 * Retrieve EdgeSync settings safely.
 *
 * @return array<string, mixed>
 */
function eosite_cf_get_settings() {
	$defaults = array(
		'zone_id'          => defined( 'EOSITE_CF_ZONE_ID' ) ? (string) EOSITE_CF_ZONE_ID : '',
		'api_token'        => defined( 'EOSITE_CF_API_TOKEN' ) ? (string) EOSITE_CF_API_TOKEN : '',
		'auto_purge_post'  => 1,
		'auto_purge_woo'   => 1,
		'emit_cdn_headers' => 1,
	);
	$saved = get_option( EOSITE_CF_OPT_CFG, array() );
	$cfg   = wp_parse_args( is_array( $saved ) ? $saved : array(), $defaults );
	if ( defined( 'EOSITE_CF_API_TOKEN' ) && '' !== EOSITE_CF_API_TOKEN ) {
		$cfg['api_token'] = (string) EOSITE_CF_API_TOKEN;
	}
	if ( defined( 'EOSITE_CF_ZONE_ID' ) && '' !== EOSITE_CF_ZONE_ID ) {
		$cfg['zone_id'] = (string) EOSITE_CF_ZONE_ID;
	}
	return $cfg;
}

/**
 * Append purge telemetry event cleanly.
 *
 * @param string $detail Event description.
 */
function eosite_cf_log_event( $detail ) {
	$log = get_option( EOSITE_CF_OPT_LOG, array() );
	if ( ! is_array( $log ) ) {
		$log = array();
	}
	array_unshift(
		$log,
		array(
			'ts'     => gmdate( 'Y-m-d H:i:s' ) . ' UTC',
			'detail' => sanitize_text_field( $detail ),
		)
	);
	update_option( EOSITE_CF_OPT_LOG, array_slice( $log, 0, 25 ), false );
}

/**
 * Call Cloudflare API v4 purge_cache endpoint for specific URLs or full zone.
 *
 * @param array<int, string> $urls URLs to purge cleanly.
 * @param bool $purge_all Whether to purge entire zone.
 * @return true|WP_Error
 */
function eosite_cf_purge_urls( $urls = array(), $purge_all = false ) {
	$cfg   = eosite_cf_get_settings();
	$zone  = preg_replace( '/[^a-zA-Z0-9]/', '', (string) $cfg['zone_id'] );
	$token = trim( (string) $cfg['api_token'] );

	if ( '' === $zone || '' === $token ) {
		return new WP_Error( 'cf_missing_creds', __( 'Cloudflare Zone ID or API Token not configured.', 'edgesync-cache-for-cloudflare' ) );
	}

	$payload = $purge_all
		? array( 'purge_everything' => true )
		: array( 'files' => array_values( array_slice( array_unique( array_filter( array_map( 'esc_url_raw', $urls ) ) ), 0, 30 ) ) );

	if ( ! $purge_all && empty( $payload['files'] ) ) {
		return true;
	}

	$res = wp_remote_post(
		'https://api.cloudflare.com/client/v4/zones/' . $zone . '/purge_cache',
		array(
			'timeout' => 10,
			'headers' => array(
				'Authorization' => 'Bearer ' . $token,
				'Content-Type'  => 'application/json',
			),
			'body'    => wp_json_encode( $payload ),
		)
	);

	if ( is_wp_error( $res ) ) {
		eosite_cf_log_event( 'ERROR: ' . $res->get_error_message() );
		return $res;
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
	if ( 200 !== $code || empty( $data['success'] ) ) {
		$err_msg = $data['errors'][0]['message'] ?? ( 'HTTP ' . $code );
		eosite_cf_log_event( 'CF API FAIL: ' . $err_msg );
		return new WP_Error( 'cf_api_error', (string) $err_msg );
	}

	eosite_cf_log_event( $purge_all ? 'Purged ENTIRE zone cleanly.' : sprintf( 'Purged %d edge URL(s): %s', count( $payload['files'] ), implode( ', ', array_slice( $payload['files'], 0, 3 ) ) ) );
	return true;
}

add_action(
	'save_post',
	static function ( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || 'publish' !== ( $post->post_status ?? '' ) ) {
			return;
		}
		$cfg = eosite_cf_get_settings();
		if ( empty( $cfg['auto_purge_post'] ) ) {
			return;
		}
		$urls = array( home_url( '/' ), get_permalink( $post_id ) );
		if ( 'post' === $post->post_type ) {
			$blog_page = get_option( 'page_for_posts' );
			if ( $blog_page ) {
				$urls[] = get_permalink( (int) $blog_page );
			}
		}
		eosite_cf_purge_urls( $urls, false );
	},
	20,
	2
);

add_action(
	'woocommerce_product_set_stock_status',
	static function ( $product_id ) {
		$cfg = eosite_cf_get_settings();
		if ( ! empty( $cfg['auto_purge_woo'] ) ) {
			eosite_cf_purge_urls( array( get_permalink( (int) $product_id ), home_url( '/' ) ), false );
		}
	}
);

add_action(
	'elementor/core/files/clear_cache',
	static function () {
		$cfg = eosite_cf_get_settings();
		if ( ! empty( $cfg['auto_purge_post'] ) ) {
			eosite_cf_purge_urls( array(), true );
		}
	}
);

add_action(
	'send_headers',
	static function () {
		if ( is_admin() || headers_sent() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return;
		}
		$cfg = eosite_cf_get_settings();
		if ( empty( $cfg['emit_cdn_headers'] ) ) {
			return;
		}
		$has_woo_cart = ! empty( $_COOKIE['woocommerce_items_in_cart'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( is_user_logged_in() || $has_woo_cart ) {
			header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0', true );
			header( 'CDN-Cache-Control: no-store', true );
		} else {
			header( 'CDN-Cache-Control: public, max-age=3600, stale-while-revalidate=60', false );
		}
	},
	15
);

add_action(
	'admin_bar_menu',
	static function ( $bar ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$bar->add_node(
			array(
				'id'    => 'eosite-cf-purge-all',
				'title' => __( 'Cloudflare: Purge Edge', 'edgesync-cache-for-cloudflare' ),
				'href'  => wp_nonce_url( admin_url( 'options-general.php?page=eosite-cloudflare-edgesync&eosite_cf_quick_purge=1' ), 'eosite_cf_quick' ),
			)
		);
	},
	96
);

add_action(
	'wp_update_nav_menu',
	static function () {
		$cfg = eosite_cf_get_settings();
		if ( ! empty( $cfg['auto_purge_post'] ) ) {
			eosite_cf_purge_urls( array( home_url( '/' ) ), false );
		}
	}
);

add_action(
	'admin_menu',
	static function () {
		add_options_page(
			__( 'EdgeSync Studio', 'edgesync-cache-for-cloudflare' ),
			__( 'EdgeSync Cache', 'edgesync-cache-for-cloudflare' ),
			'manage_options',
			'eosite-cloudflare-edgesync',
			'eosite_cf_render_admin_page'
		);
	}
);

add_action(
	'admin_enqueue_scripts',
	static function ( $hook ) {
		if ( 'settings_page_eosite-cloudflare-edgesync' !== $hook ) {
			return;
		}
		wp_enqueue_style( 'esync-admin', ESYNC_URL . 'assets/admin.css', array(), EOSITE_CF_VERSION );
		wp_enqueue_script( 'esync-admin', ESYNC_URL . 'assets/admin.js', array(), EOSITE_CF_VERSION, true );
		wp_localize_script(
			'esync-admin',
			'ESYNC_DATA',
			array(
				'copied' => __( 'Cloudflare Cache Rule expression copied!', 'edgesync-cache-for-cloudflare' ),
			)
		);
	}
);

/**
 * Render Settings -> EdgeSync Visual Studio.
 */
function eosite_cf_render_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$notice_msg = '';
	$probe_data = null;

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( isset( $_GET['eosite_cf_quick_purge'] ) && check_admin_referer( 'eosite_cf_quick' ) ) {
		$res        = eosite_cf_purge_urls( array(), true );
		$notice_msg = is_wp_error( $res ) ? $res->get_error_message() : __( 'Purged entire Cloudflare edge cache cleanly.', 'edgesync-cache-for-cloudflare' );
	}
	if ( isset( $_POST['eosite_cf_save'] ) && check_admin_referer( 'eosite_cf_save_nonce' ) ) {
		update_option(
			EOSITE_CF_OPT_CFG,
			array(
				'zone_id'          => isset( $_POST['zone_id'] ) ? sanitize_text_field( wp_unslash( $_POST['zone_id'] ) ) : '',
				'api_token'        => isset( $_POST['api_token'] ) ? sanitize_text_field( wp_unslash( $_POST['api_token'] ) ) : '',
				'auto_purge_post'  => isset( $_POST['auto_purge_post'] ) ? 1 : 0,
				'auto_purge_woo'   => isset( $_POST['auto_purge_woo'] ) ? 1 : 0,
				'emit_cdn_headers' => isset( $_POST['emit_cdn_headers'] ) ? 1 : 0,
			),
			false
		);
		$notice_msg = __( 'Cloudflare EdgeSync settings updated.', 'edgesync-cache-for-cloudflare' );
	}
	if ( isset( $_POST['eosite_cf_purge_url'] ) && check_admin_referer( 'eosite_cf_url_nonce' ) ) {
		$raw_urls   = isset( $_POST['single_url'] ) ? sanitize_textarea_field( wp_unslash( $_POST['single_url'] ) ) : home_url( '/' );
		$url_list   = array_values( array_filter( array_map( 'esc_url_raw', preg_split( '/[\r\n,]+/', $raw_urls ) ) ) );
		$url_list   = array_slice( $url_list ? $url_list : array( home_url( '/' ) ), 0, 30 );
		$res        = eosite_cf_purge_urls( $url_list, false );
		/* translators: %d: number of edge URLs purged cleanly via Cloudflare API. */
		$notice_msg = is_wp_error( $res ) ? $res->get_error_message() : sprintf( __( 'Purged %d edge URL(s) on Cloudflare.', 'edgesync-cache-for-cloudflare' ), count( $url_list ) );
	}
	if ( isset( $_POST['esync_probe_url'] ) && check_admin_referer( 'eosite_cf_url_nonce' ) ) {
		$u   = isset( $_POST['single_url'] ) ? esc_url_raw( wp_unslash( $_POST['single_url'] ) ) : home_url( '/' );
		$t0  = microtime( true );
		$rsp = wp_http_validate_url( $u ) ? wp_safe_remote_head( $u, array( 'timeout' => 8, 'redirection' => 2 ) ) : new WP_Error( 'invalid_url', __( 'Blocked invalid or internal target URL.', 'edgesync-cache-for-cloudflare' ) );
		$ms  = (int) round( ( microtime( true ) - $t0 ) * 1000 );
		if ( ! is_wp_error( $rsp ) ) {
			$probe_data = array(
				'url'           => $u,
				'code'          => (int) wp_remote_retrieve_response_code( $rsp ),
				'ms'            => $ms,
				'cf_cache'      => (string) ( wp_remote_retrieve_header( $rsp, 'cf-cache-status' ) ?: 'Not proxied' ),
				'cf_ray'        => (string) ( wp_remote_retrieve_header( $rsp, 'cf-ray' ) ?: '—' ),
				'cache_control' => (string) ( wp_remote_retrieve_header( $rsp, 'cache-control' ) ?: '—' ),
				'litespeed'     => (string) ( wp_remote_retrieve_header( $rsp, 'x-litespeed-cache' ) ?: '—' ),
			);
		}
	}

	$cfg        = eosite_cf_get_settings();
	$log        = get_option( EOSITE_CF_OPT_LOG, array() );
	if ( ! is_array( $log ) ) {
		$log = array();
	}
	$connected  = ( '' !== trim( (string) $cfg['zone_id'] ) && '' !== trim( (string) $cfg['api_token'] ) );
	$rule_expr  = '(http.request.uri.path starts_with "/wp-admin") or (http.request.uri.path starts_with "/wp-login.php") or (http.request.uri.path starts_with "/cart") or (http.request.uri.path starts_with "/checkout") or (http.cookie contains "wordpress_logged_in_") or (http.cookie contains "woocommerce_items_in_cart")';
	?>
	<div class="wrap es-studio">
		<div class="es-toast <?php echo '' !== $notice_msg ? 'is-visible' : ''; ?>" id="es-toast" role="status"><?php echo esc_html( $notice_msg ); ?></div>

		<div class="es-hero">
			<div>
				<div class="es-kicker">
					<span class="es-dot"></span>
					<?php esc_html_e( 'SURGICAL CLOUDFLARE EDGE CACHE & HEADER DIAGNOSTICS', 'edgesync-cache-for-cloudflare' ); ?>
					<span class="es-ver">v<?php echo esc_html( EOSITE_CF_VERSION ); ?></span>
				</div>
				<h1><?php esc_html_e( 'EdgeSync Cloudflare Studio', 'edgesync-cache-for-cloudflare' ); ?></h1>
				<p><?php esc_html_e( 'Auto-purges updated URLs via scoped API v4 tokens, inspects live CF-Cache-Status & LiteSpeed edge headers, and protects WooCommerce carts with CDN bypass headers.', 'edgesync-cache-for-cloudflare' ); ?></p>
			</div>
			<div class="es-hero-actions">
				<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'options-general.php?page=eosite-cloudflare-edgesync&eosite_cf_quick_purge=1' ), 'eosite_cf_quick' ) ); ?>" class="es-btn es-btn-primary"><?php esc_html_e( 'Purge Entire Edge', 'edgesync-cache-for-cloudflare' ); ?></a>
			</div>
		</div>

		<div class="es-kpi-grid">
			<div class="es-card">
				<div class="es-kpi-lbl"><?php esc_html_e( 'API Connection', 'edgesync-cache-for-cloudflare' ); ?></div>
				<div class="es-kpi-val"><?php echo $connected ? esc_html__( 'CONFIGURED', 'edgesync-cache-for-cloudflare' ) : esc_html__( 'HEADERS ONLY', 'edgesync-cache-for-cloudflare' ); ?></div>
				<div class="es-kpi-sub"><?php echo $connected ? esc_html__( 'Scoped Bearer token active', 'edgesync-cache-for-cloudflare' ) : esc_html__( 'Add Zone ID & API Token below', 'edgesync-cache-for-cloudflare' ); ?></div>
			</div>
			<div class="es-card">
				<div class="es-kpi-lbl"><?php esc_html_e( 'Post / Elementor Sync', 'edgesync-cache-for-cloudflare' ); ?></div>
				<div class="es-kpi-val"><?php echo ! empty( $cfg['auto_purge_post'] ) ? esc_html__( 'AUTO', 'edgesync-cache-for-cloudflare' ) : esc_html__( 'MANUAL', 'edgesync-cache-for-cloudflare' ); ?></div>
				<div class="es-kpi-sub"><?php esc_html_e( 'Surgical post + home URL invalidation', 'edgesync-cache-for-cloudflare' ); ?></div>
			</div>
			<div class="es-card">
				<div class="es-kpi-lbl"><?php esc_html_e( 'CDN-Cache-Control', 'edgesync-cache-for-cloudflare' ); ?></div>
				<div class="es-kpi-val"><?php echo ! empty( $cfg['emit_cdn_headers'] ) ? esc_html__( 'EMITTING', 'edgesync-cache-for-cloudflare' ) : esc_html__( 'OFF', 'edgesync-cache-for-cloudflare' ); ?></div>
				<div class="es-kpi-sub"><?php esc_html_e( 'Bypassed on logged-in & cart cookies', 'edgesync-cache-for-cloudflare' ); ?></div>
			</div>
			<div class="es-card">
				<div class="es-kpi-lbl"><?php esc_html_e( 'Purge Events Logged', 'edgesync-cache-for-cloudflare' ); ?></div>
				<div class="es-kpi-val"><?php echo esc_html( (string) count( $log ) ); ?></div>
				<div class="es-kpi-sub"><?php esc_html_e( 'Recent edge sync executions', 'edgesync-cache-for-cloudflare' ); ?></div>
			</div>
		</div>

		<div class="es-panel">
			<h2><?php esc_html_e( 'Live Edge Cache-Status Tester & Batch URL Purge (Max 30 URLs)', 'edgesync-cache-for-cloudflare' ); ?></h2>
			<form method="post" action="" class="es-url-form">
				<?php wp_nonce_field( 'eosite_cf_url_nonce' ); ?>
				<textarea name="single_url" rows="2" class="regular-text" required><?php echo esc_textarea( home_url( '/' ) ); ?></textarea>
				<button type="submit" name="esync_probe_url" class="es-btn es-btn-dark"><?php esc_html_e( 'Probe First URL', 'edgesync-cache-for-cloudflare' ); ?></button>
				<button type="submit" name="eosite_cf_purge_url" class="es-btn es-btn-primary"><?php esc_html_e( 'Purge URL(s) on Cloudflare', 'edgesync-cache-for-cloudflare' ); ?></button>
			</form>
			<?php if ( is_array( $probe_data ) ) : ?>
				<div class="es-probe-grid">
					<div><span>HTTP / TTFB</span><strong>HTTP <?php echo esc_html( $probe_data['code'] . ' (' . $probe_data['ms'] . 'ms)' ); ?></strong></div>
					<div><span>CF-Cache-Status</span><strong><?php echo esc_html( $probe_data['cf_cache'] ); ?></strong></div>
					<div><span>CF-RAY Edge</span><strong><?php echo esc_html( $probe_data['cf_ray'] ); ?></strong></div>
					<div><span>X-LiteSpeed-Cache</span><strong><?php echo esc_html( $probe_data['litespeed'] ); ?></strong></div>
					<div><span>Cache-Control</span><code><?php echo esc_html( $probe_data['cache_control'] ); ?></code></div>
				</div>
			<?php endif; ?>
		</div>

		<div class="es-two-col">
			<div class="es-panel">
				<h2><?php esc_html_e( 'Cloudflare Zone & Sync Settings', 'edgesync-cache-for-cloudflare' ); ?></h2>
				<form method="post" action="">
					<?php wp_nonce_field( 'eosite_cf_save_nonce' ); ?>
					<p><label for="zone_id"><strong><?php esc_html_e( 'Zone ID', 'edgesync-cache-for-cloudflare' ); ?></strong></label><br>
					<input type="text" id="zone_id" name="zone_id" class="regular-text" value="<?php echo esc_attr( (string) $cfg['zone_id'] ); ?>"></p>
					<p><label for="api_token"><strong><?php esc_html_e( 'Scoped Cache Purge API Token', 'edgesync-cache-for-cloudflare' ); ?></strong></label><br>
					<input type="password" id="api_token" name="api_token" class="regular-text" value="<?php echo esc_attr( (string) $cfg['api_token'] ); ?>"></p>
					<p>
						<label><input type="checkbox" name="auto_purge_post" value="1" <?php checked( 1, (int) $cfg['auto_purge_post'] ); ?>> <?php esc_html_e( 'Auto-purge updated posts & Elementor clears', 'edgesync-cache-for-cloudflare' ); ?></label><br>
						<label><input type="checkbox" name="auto_purge_woo" value="1" <?php checked( 1, (int) $cfg['auto_purge_woo'] ); ?>> <?php esc_html_e( 'Auto-purge WooCommerce products on stock changes', 'edgesync-cache-for-cloudflare' ); ?></label><br>
						<label><input type="checkbox" name="emit_cdn_headers" value="1" <?php checked( 1, (int) $cfg['emit_cdn_headers'] ); ?>> <?php esc_html_e( 'Emit CDN-Cache-Control & cart/session bypass headers', 'edgesync-cache-for-cloudflare' ); ?></label>
					</p>
					<p><button type="submit" name="eosite_cf_save" class="es-btn es-btn-primary"><?php esc_html_e( 'Save EdgeSync Configuration', 'edgesync-cache-for-cloudflare' ); ?></button></p>
				</form>
			</div>

			<div class="es-panel">
				<div class="es-panel-head">
					<h2><?php esc_html_e( '1-Click Cloudflare Bypass Rule Expression', 'edgesync-cache-for-cloudflare' ); ?></h2>
					<button type="button" class="es-btn-sm" id="es-copy-rule" data-rule="<?php echo esc_attr( $rule_expr ); ?>"><?php esc_html_e( 'Copy Expression', 'edgesync-cache-for-cloudflare' ); ?></button>
				</div>
				<pre class="es-code"><?php echo esc_html( $rule_expr ); ?></pre>
				<h3 style="margin:14px 0 8px;font-size:14px;"><?php esc_html_e( 'Recent Purge Log', 'edgesync-cache-for-cloudflare' ); ?></h3>
				<table class="es-table">
					<thead><tr><th><?php esc_html_e( 'Time', 'edgesync-cache-for-cloudflare' ); ?></th><th><?php esc_html_e( 'Event', 'edgesync-cache-for-cloudflare' ); ?></th></tr></thead>
					<tbody>
						<?php if ( empty( $log ) ) : ?>
							<tr><td colspan="2"><?php esc_html_e( 'No purge events recorded yet.', 'edgesync-cache-for-cloudflare' ); ?></td></tr>
						<?php else : ?>
							<?php foreach ( array_slice( $log, 0, 10 ) as $row ) : ?>
								<tr><td><?php echo esc_html( (string) ( $row['ts'] ?? '' ) ); ?></td><td><?php echo esc_html( (string) ( $row['detail'] ?? '' ) ); ?></td></tr>
							<?php endforeach; ?>
						<?php endif; ?>
					</tbody>
				</table>
			</div>
		</div>
	</div>
	<?php
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	WP_CLI::add_command(
		'eosite-cf',
		static function ( $args ) {
			$sub = $args[0] ?? 'purge';
			if ( 'purge' === $sub ) {
				$url = $args[1] ?? '';
				$res = '' !== $url ? eosite_cf_purge_urls( array( $url ), false ) : eosite_cf_purge_urls( array(), true );
				if ( is_wp_error( $res ) ) {
					WP_CLI::error( $res->get_error_message() );
				}
				WP_CLI::success( '' !== $url ? ( 'Purged edge URL: ' . $url ) : 'Purged entire Cloudflare zone cleanly.' );
			}
		}
	);
}
