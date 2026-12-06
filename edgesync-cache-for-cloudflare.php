<?php
/**
 * Plugin Name:       EdgeSync Cache for Cloudflare
 * Plugin URI:        https://eosite.com/open-source/
 * Description:       Modern, lightweight replacement for legacy Cloudflare plugins. Authenticates via scoped Cloudflare API v4 Bearer tokens (or wp-config constant), surgically purges edge URLs on post/product/Elementor/stock updates without wiping your whole CDN cache, emits cache-bypass rules, and adds Admin Bar + WP-CLI purges.
 * Version:           1.0.1
 * Requires at least: 6.0
 * Tested up to:      6.7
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

define( 'EOSITE_CF_VERSION', '1.0.0' );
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
				esc_html__( 'EdgeSync Settings', 'edgesync-cache-for-cloudflare' )
			)
		);
		return $links;
	}
);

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
 * @param array<int, string> $urls URLs to purge cleanly (empty when $purge_all true).
 * @param bool $purge_all Whether to purge entire Cloudflare zone.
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

/**
 * Surgically purge post + home + archives on content updates.
 */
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

/**
 * Emit Cloudflare edge bypass cache-control headers when session cookies are active.
 */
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

/**
 * Admin Bar instant "Purge This URL" action.
 */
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
	'admin_menu',
	static function () {
		add_options_page(
			__( 'EdgeSync Cache for Cloudflare', 'edgesync-cache-for-cloudflare' ),
			__( 'EdgeSync Cache', 'edgesync-cache-for-cloudflare' ),
			'manage_options',
			'eosite-cloudflare-edgesync',
			'eosite_cf_render_admin_page'
		);
	}
);

function eosite_cf_render_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( isset( $_GET['eosite_cf_quick_purge'] ) && check_admin_referer( 'eosite_cf_quick' ) ) {
		$res = eosite_cf_purge_urls( array(), true );
		if ( is_wp_error( $res ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $res->get_error_message() ) . '</p></div>';
		} else {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Purged entire Cloudflare edge cache cleanly.', 'edgesync-cache-for-cloudflare' ) . '</p></div>';
		}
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
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Cloudflare EdgeSync settings updated.', 'edgesync-cache-for-cloudflare' ) . '</p></div>';
	}
	if ( isset( $_POST['eosite_cf_purge_url'] ) && check_admin_referer( 'eosite_cf_url_nonce' ) ) {
		$u   = isset( $_POST['single_url'] ) ? esc_url_raw( wp_unslash( $_POST['single_url'] ) ) : home_url( '/' );
		$res = eosite_cf_purge_urls( array( $u ), false );
		echo is_wp_error( $res )
			? '<div class="notice notice-error"><p>' . esc_html( $res->get_error_message() ) . '</p></div>'
			: '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Purged single edge URL cleanly.', 'edgesync-cache-for-cloudflare' ) . '</p></div>';
	}

	$cfg = eosite_cf_get_settings();
	$log = get_option( EOSITE_CF_OPT_LOG, array() );
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'EdgeSync Cache - Cloudflare Surgical Cache & APO Sync', 'edgesync-cache-for-cloudflare' ); ?></h1>
		<p>
			<?php esc_html_e( 'Supports scoped Cloudflare API Tokens (Cache Purge scope) via wp-config constants (EOSITE_CF_ZONE_ID / EOSITE_CF_API_TOKEN) or non-autoloaded option.', 'edgesync-cache-for-cloudflare' ); ?>
			<a href="https://eosite.com/tools/speed-audit/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Verify Edge Headers & TTFB ->', 'edgesync-cache-for-cloudflare' ); ?></a>
		</p>

		<div class="card" style="max-width:840px;padding:16px 20px;margin-bottom:20px;">
			<form method="post" action="">
				<?php wp_nonce_field( 'eosite_cf_save_nonce' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="zone_id"><?php esc_html_e( 'Cloudflare Zone ID', 'edgesync-cache-for-cloudflare' ); ?></label></th>
						<td><input type="text" id="zone_id" name="zone_id" class="regular-text" value="<?php echo esc_attr( (string) $cfg['zone_id'] ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><label for="api_token"><?php esc_html_e( 'Scoped API Bearer Token', 'edgesync-cache-for-cloudflare' ); ?></label></th>
						<td><input type="password" id="api_token" name="api_token" class="regular-text" value="<?php echo esc_attr( (string) $cfg['api_token'] ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Automatic Sync', 'edgesync-cache-for-cloudflare' ); ?></th>
						<td>
							<label><input type="checkbox" name="auto_purge_post" value="1" <?php checked( 1, (int) $cfg['auto_purge_post'] ); ?>> <?php esc_html_e( 'Purge URL + homepage on post update or Elementor CSS clear', 'edgesync-cache-for-cloudflare' ); ?></label><br>
							<label><input type="checkbox" name="auto_purge_woo" value="1" <?php checked( 1, (int) $cfg['auto_purge_woo'] ); ?>> <?php esc_html_e( 'Purge WooCommerce product URL on stock status change', 'edgesync-cache-for-cloudflare' ); ?></label><br>
							<label><input type="checkbox" name="emit_cdn_headers" value="1" <?php checked( 1, (int) $cfg['emit_cdn_headers'] ); ?>> <?php esc_html_e( 'Emit CDN-Cache-Control & cart/session bypass headers', 'edgesync-cache-for-cloudflare' ); ?></label>
						</td>
					</tr>
				</table>
				<?php submit_button( __( 'Save EdgeSync Settings', 'edgesync-cache-for-cloudflare' ), 'primary', 'eosite_cf_save' ); ?>
			</form>
		</div>

		<div class="card" style="max-width:840px;padding:16px 20px;margin-bottom:20px;">
			<h2><?php esc_html_e( 'Manual URL Purge', 'edgesync-cache-for-cloudflare' ); ?></h2>
			<form method="post" action="" style="display:flex;gap:8px;">
				<?php wp_nonce_field( 'eosite_cf_url_nonce' ); ?>
				<input type="url" name="single_url" class="regular-text" value="<?php echo esc_attr( home_url( '/' ) ); ?>" required>
				<button type="submit" name="eosite_cf_purge_url" class="button button-secondary"><?php esc_html_e( 'Purge Single URL', 'edgesync-cache-for-cloudflare' ); ?></button>
			</form>
		</div>

		<h2><?php esc_html_e( 'Recent Cloudflare Purge Events', 'edgesync-cache-for-cloudflare' ); ?></h2>
		<table class="widefat striped" style="max-width:840px;">
			<thead><tr><th>Time</th><th>Event</th></tr></thead>
			<tbody>
				<?php if ( empty( $log ) ) : ?>
					<tr><td colspan="2"><?php esc_html_e( 'No purge events recorded yet.', 'edgesync-cache-for-cloudflare' ); ?></td></tr>
				<?php else : ?>
					<?php foreach ( $log as $row ) : ?>
						<tr><td><?php echo esc_html( (string) ( $row['ts'] ?? '' ) ); ?></td><td><?php echo esc_html( (string) ( $row['detail'] ?? '' ) ); ?></td></tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>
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

