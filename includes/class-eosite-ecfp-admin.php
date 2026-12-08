<?php
/**
 * Admin Studio UI for EOSITE EdgePurge Cache for Cloudflare.
 *
 * @package Eosite_EdgePurge_For_Cloudflare
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Eosite_Ecfp_Admin
 */
class Eosite_Ecfp_Admin {

	/**
	 * Hook into WP Admin.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_filter( 'plugin_action_links_' . EOSITE_ECFP_BASENAME, array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Add submenu under Tools.
	 */
	public static function register_menu() {
		add_management_page(
			__( 'EOSITE EdgePurge CF', 'eosite-edgepurge-for-cloudflare' ),
			__( 'EdgePurge CF', 'eosite-edgepurge-for-cloudflare' ),
			'manage_options',
			'eosite-edgepurge-for-cloudflare',
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Add Studio action link on Plugins screen.
	 *
	 * @param array<int, string> $links Existing links.
	 * @return array<int, string>
	 */
	public static function action_links( $links ) {
		$url = admin_url( 'tools.php?page=eosite-edgepurge-for-cloudflare' );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Open Studio', 'eosite-edgepurge-for-cloudflare' ) . '</a>' );
		return $links;
	}

	/**
	 * Enqueue Studio CSS & JS strictly on this page.
	 *
	 * @param string $hook Admin page hook.
	 */
	public static function enqueue_assets( $hook ) {
		if ( 'tools_page_eosite-edgepurge-for-cloudflare' !== $hook ) {
			return;
		}
		wp_enqueue_style( 'eosite-ecfp-admin', EOSITE_ECFP_URL . 'assets/admin.css', array(), EOSITE_ECFP_VERSION );
		wp_enqueue_script( 'eosite-ecfp-admin', EOSITE_ECFP_URL . 'assets/admin.js', array(), EOSITE_ECFP_VERSION, true );

		wp_localize_script(
			'eosite-ecfp-admin',
			'eositeEcfpData',
			array(
				'restUrl' => esc_url_raw( rest_url( 'eosite-ecfp/v1/' ) ),
				'nonce'   => wp_create_nonce( 'wp_rest' ),
				'i18n'    => array(
					'saved'       => __( 'EdgePurge settings saved.', 'eosite-edgepurge-for-cloudflare' ),
					'verifying'   => __( 'Verifying API token & zone...', 'eosite-edgepurge-for-cloudflare' ),
					'purging'     => __( 'Sending purge request to Cloudflare...', 'eosite-edgepurge-for-cloudflare' ),
					'probing'     => __( 'Probing homepage edge headers...', 'eosite-edgepurge-for-cloudflare' ),
					'confirmAll'  => __( 'Purge the entire Cloudflare zone cache now?', 'eosite-edgepurge-for-cloudflare' ),
					'copied'      => __( 'Cloudflare Cache Rule expression copied.', 'eosite-edgepurge-for-cloudflare' ),
					'error'       => __( 'Request failed. Verify credentials and retry.', 'eosite-edgepurge-for-cloudflare' ),
				),
			)
		);
	}

	/**
	 * Render Studio v2 UI.
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$pub         = Eosite_Ecfp_Client::get_public_settings();
		$queue       = get_option( EOSITE_ECFP_OPT_QUEUE, array() );
		$log         = get_option( EOSITE_ECFP_OPT_LOG, array() );
		$q_count     = ( is_array( $queue ) && ! empty( $queue['urls'] ) ) ? count( $queue['urls'] ) : 0;
		$q_all       = is_array( $queue ) && ! empty( $queue['purge_all'] );
		$is_ready    = '' !== $pub['zone_id'] && ! empty( $pub['has_token'] );
		$verified_ok = ! empty( $pub['last_verify']['ok'] );
		$bypass_expr = Eosite_Ecfp_Client::get_cf_bypass_expression();
		?>
		<div class="wrap eosite-ecfp-studio">
			<div class="eosite-ecfp-hero">
				<div>
					<div class="eosite-ecfp-kicker">
						<span class="eosite-ecfp-dot"></span>
						<span><?php esc_html_e( 'EOSITE EDGE CACHE STUDIO', 'eosite-edgepurge-for-cloudflare' ); ?></span>
						<span class="eosite-ecfp-ver">v<?php echo esc_html( EOSITE_ECFP_VERSION ); ?></span>
					</div>
					<h1><?php esc_html_e( 'EOSITE EdgePurge Cache for Cloudflare', 'eosite-edgepurge-for-cloudflare' ); ?></h1>
					<p><?php esc_html_e( 'Zero-blocking async Cloudflare URL cache invalidation, masked API token security, smart CDN-Cache-Control headers, and live CF-Cache-Status diagnostics.', 'eosite-edgepurge-for-cloudflare' ); ?></p>
				</div>
				<div class="eosite-ecfp-hero-actions">
					<button type="button" class="eosite-ecfp-btn eosite-ecfp-btn-ghost" id="eosite-ecfp-probe-btn"><?php esc_html_e( 'Probe Edge Headers', 'eosite-edgepurge-for-cloudflare' ); ?></button>
					<button type="button" class="eosite-ecfp-btn eosite-ecfp-btn-primary" id="eosite-ecfp-purge-all-btn"><?php esc_html_e( 'Purge Everything', 'eosite-edgepurge-for-cloudflare' ); ?></button>
				</div>
			</div>

			<div class="eosite-ecfp-checklist">
				<div class="eosite-ecfp-step <?php echo $is_ready ? 'is-done' : ''; ?>">
					<span class="eosite-ecfp-step-num">1</span>
					<div>
						<strong><?php esc_html_e( 'Connect Scoped Cloudflare Token', 'eosite-edgepurge-for-cloudflare' ); ?></strong>
						<span><?php esc_html_e( 'Enter Zone ID & Cache Purge token (or define wp-config.php constants).', 'eosite-edgepurge-for-cloudflare' ); ?></span>
					</div>
				</div>
				<div class="eosite-ecfp-step <?php echo $verified_ok ? 'is-done' : ''; ?>">
					<span class="eosite-ecfp-step-num">2</span>
					<div>
						<strong><?php esc_html_e( 'Verify Zone Access', 'eosite-edgepurge-for-cloudflare' ); ?></strong>
						<span><?php esc_html_e( 'Run live API v4 verification to confirm token scope.', 'eosite-edgepurge-for-cloudflare' ); ?></span>
					</div>
				</div>
				<div class="eosite-ecfp-step <?php echo ! empty( $pub['emit_cdn_headers'] ) ? 'is-done' : ''; ?>">
					<span class="eosite-ecfp-step-num">3</span>
					<div>
						<strong><?php esc_html_e( 'Enable Edge Headers & Bypass Rules', 'eosite-edgepurge-for-cloudflare' ); ?></strong>
						<span><?php esc_html_e( 'Send CDN-Cache-Control and paste the WooCommerce bypass rule.', 'eosite-edgepurge-for-cloudflare' ); ?></span>
					</div>
				</div>
			</div>

			<div class="eosite-ecfp-kpi-grid">
				<div class="eosite-ecfp-card">
					<div class="eosite-ecfp-kpi-lbl"><?php esc_html_e( 'Connection State', 'eosite-edgepurge-for-cloudflare' ); ?></div>
					<div class="eosite-ecfp-kpi-val" id="eosite-ecfp-kpi-conn">
						<?php echo $verified_ok ? esc_html__( 'Verified', 'eosite-edgepurge-for-cloudflare' ) : ( $is_ready ? esc_html__( 'Configured', 'eosite-edgepurge-for-cloudflare' ) : esc_html__( 'Pending', 'eosite-edgepurge-for-cloudflare' ) ); ?>
					</div>
					<div class="eosite-ecfp-kpi-sub" id="eosite-ecfp-kpi-zone">
						<?php
						echo ! empty( $pub['last_verify']['zone_name'] )
							? esc_html( (string) $pub['last_verify']['zone_name'] )
							: esc_html__( 'Run Verify Token to inspect zone', 'eosite-edgepurge-for-cloudflare' );
						?>
					</div>
				</div>
				<div class="eosite-ecfp-card">
					<div class="eosite-ecfp-kpi-lbl"><?php esc_html_e( 'Async Purge Queue', 'eosite-edgepurge-for-cloudflare' ); ?></div>
					<div class="eosite-ecfp-kpi-val" id="eosite-ecfp-kpi-queue">
						<?php echo $q_all ? esc_html__( 'Full Zone', 'eosite-edgepurge-for-cloudflare' ) : absint( $q_count ); ?>
					</div>
					<div class="eosite-ecfp-kpi-sub"><?php esc_html_e( 'Non-blocking WP-Cron URL batches (30/req)', 'eosite-edgepurge-for-cloudflare' ); ?></div>
				</div>
				<div class="eosite-ecfp-card">
					<div class="eosite-ecfp-kpi-lbl"><?php esc_html_e( 'Edge HTML TTL', 'eosite-edgepurge-for-cloudflare' ); ?></div>
					<div class="eosite-ecfp-kpi-val"><?php echo absint( $pub['edge_ttl'] ); ?><span>s</span></div>
					<div class="eosite-ecfp-kpi-sub">
						<?php
						printf(
							/* translators: %d: stale-while-revalidate seconds */
							esc_html__( 'stale-while-revalidate: %ds', 'eosite-edgepurge-for-cloudflare' ),
							absint( $pub['swr_ttl'] )
						);
						?>
					</div>
				</div>
				<div class="eosite-ecfp-card">
					<div class="eosite-ecfp-kpi-lbl"><?php esc_html_e( 'Recent Purges Logged', 'eosite-edgepurge-for-cloudflare' ); ?></div>
					<div class="eosite-ecfp-kpi-val"><?php echo is_array( $log ) ? count( $log ) : 0; ?></div>
					<div class="eosite-ecfp-kpi-sub"><?php esc_html_e( 'Ring-buffered (last 40 API events)', 'eosite-edgepurge-for-cloudflare' ); ?></div>
				</div>
			</div>

			<div class="eosite-ecfp-tabs" role="tablist">
				<button type="button" class="eosite-ecfp-tab is-active" data-tab="connect" role="tab" aria-selected="true"><?php esc_html_e( 'Credentials & Auto-Purge', 'eosite-edgepurge-for-cloudflare' ); ?></button>
				<button type="button" class="eosite-ecfp-tab" data-tab="manual" role="tab" aria-selected="false"><?php esc_html_e( 'Manual Purge & Live Probe', 'eosite-edgepurge-for-cloudflare' ); ?></button>
				<button type="button" class="eosite-ecfp-tab" data-tab="headers" role="tab" aria-selected="false"><?php esc_html_e( 'Edge Headers & Bypass Rule', 'eosite-edgepurge-for-cloudflare' ); ?></button>
				<button type="button" class="eosite-ecfp-tab" data-tab="log" role="tab" aria-selected="false"><?php esc_html_e( 'Audit Log', 'eosite-edgepurge-for-cloudflare' ); ?></button>
			</div>

			<section class="eosite-ecfp-tab-pane is-active" data-pane="connect">
				<div class="eosite-ecfp-two-col">
					<div class="eosite-ecfp-panel">
						<div class="eosite-ecfp-panel-head">
							<h2><?php esc_html_e( 'Cloudflare Zone & Scoped API Token', 'eosite-edgepurge-for-cloudflare' ); ?></h2>
							<button type="button" class="eosite-ecfp-btn-sm" id="eosite-ecfp-verify-btn"><?php esc_html_e( 'Verify Token', 'eosite-edgepurge-for-cloudflare' ); ?></button>
						</div>
						<p class="eosite-ecfp-muted"><?php esc_html_e( 'API tokens are never echoed back into HTML source. For maximum hardening, define EOSITE_ECFP_ZONE_ID and EOSITE_ECFP_API_TOKEN in wp-config.php.', 'eosite-edgepurge-for-cloudflare' ); ?></p>
						<div class="eosite-ecfp-form">
							<label>
								<span>
									<?php esc_html_e( 'Cloudflare Zone ID', 'eosite-edgepurge-for-cloudflare' ); ?>
									<?php if ( ! empty( $pub['locks']['zone_id'] ) ) : ?>
										<span class="eosite-ecfp-pill is-good"><?php esc_html_e( 'Locked in wp-config.php', 'eosite-edgepurge-for-cloudflare' ); ?></span>
									<?php endif; ?>
								</span>
								<input type="text" id="eosite-ecfp-zone-id" value="<?php echo esc_attr( (string) $pub['zone_id'] ); ?>" placeholder="32-character hex Zone ID" <?php disabled( ! empty( $pub['locks']['zone_id'] ) ); ?>>
							</label>
							<label>
								<span>
									<?php esc_html_e( 'Scoped API Token (Zone -> Cache Purge)', 'eosite-edgepurge-for-cloudflare' ); ?>
									<?php if ( ! empty( $pub['locks']['api_token'] ) ) : ?>
										<span class="eosite-ecfp-pill is-good"><?php esc_html_e( 'Locked in wp-config.php', 'eosite-edgepurge-for-cloudflare' ); ?></span>
									<?php elseif ( ! empty( $pub['has_token'] ) ) : ?>
										<span class="eosite-ecfp-pill"><?php esc_html_e( 'Saved (Masked)', 'eosite-edgepurge-for-cloudflare' ); ?></span>
									<?php endif; ?>
								</span>
								<input type="password" id="eosite-ecfp-api-token" value="" autocomplete="new-password" placeholder="<?php echo ! empty( $pub['has_token'] ) ? esc_attr__( '•••••••••••• (Leave blank to keep existing token)', 'eosite-edgepurge-for-cloudflare' ) : esc_attr__( 'Paste scoped Cloudflare API Token', 'eosite-edgepurge-for-cloudflare' ); ?>" <?php disabled( ! empty( $pub['locks']['api_token'] ) ); ?>>
							</label>
							<div class="eosite-ecfp-row-actions">
								<button type="button" class="eosite-ecfp-btn eosite-ecfp-btn-primary" id="eosite-ecfp-save-btn"><?php esc_html_e( 'Save Settings', 'eosite-edgepurge-for-cloudflare' ); ?></button>
								<?php if ( ! empty( $pub['has_token'] ) && empty( $pub['locks']['api_token'] ) ) : ?>
									<button type="button" class="eosite-ecfp-btn-sm eosite-ecfp-btn-warn" id="eosite-ecfp-clear-token-btn"><?php esc_html_e( 'Clear Saved Token', 'eosite-edgepurge-for-cloudflare' ); ?></button>
								<?php endif; ?>
							</div>
							<div id="eosite-ecfp-verify-output" class="eosite-ecfp-status-box" hidden></div>
						</div>
					</div>

					<div class="eosite-ecfp-panel">
						<div class="eosite-ecfp-panel-head">
							<h2><?php esc_html_e( 'Non-Blocking Async Auto-Purge Triggers', 'eosite-edgepurge-for-cloudflare' ); ?></h2>
							<button type="button" class="eosite-ecfp-btn-sm" id="eosite-ecfp-flush-queue-btn"><?php esc_html_e( 'Flush Queue Now', 'eosite-edgepurge-for-cloudflare' ); ?></button>
						</div>
						<p class="eosite-ecfp-muted"><?php esc_html_e( 'Content updates enqueue URLs into a deduplicated WP-Cron queue so post saves and WooCommerce orders never block waiting on external HTTP calls.', 'eosite-edgepurge-for-cloudflare' ); ?></p>
						<div class="eosite-ecfp-toggle-list">
							<label class="eosite-ecfp-toggle-row">
								<input type="checkbox" data-ecfp-bool="auto_purge_posts" <?php checked( ! empty( $pub['auto_purge_posts'] ) ); ?>>
								<span><strong><?php esc_html_e( 'Posts, Pages & Approved Comments', 'eosite-edgepurge-for-cloudflare' ); ?></strong><small><?php esc_html_e( 'Queues post permalink, homepage, blog archive, and up to 4 categories.', 'eosite-edgepurge-for-cloudflare' ); ?></small></span>
							</label>
							<label class="eosite-ecfp-toggle-row">
								<input type="checkbox" data-ecfp-bool="auto_purge_woo" <?php checked( ! empty( $pub['auto_purge_woo'] ) ); ?>>
								<span><strong><?php esc_html_e( 'WooCommerce Product & Stock Updates', 'eosite-edgepurge-for-cloudflare' ); ?></strong><small><?php esc_html_e( 'Queues product URL, shop archive, and homepage without delaying checkout.', 'eosite-edgepurge-for-cloudflare' ); ?></small></span>
							</label>
							<label class="eosite-ecfp-toggle-row">
								<input type="checkbox" data-ecfp-bool="auto_purge_menus" <?php checked( ! empty( $pub['auto_purge_menus'] ) ); ?>>
								<span><strong><?php esc_html_e( 'Navigation Menu Changes', 'eosite-edgepurge-for-cloudflare' ); ?></strong><small><?php esc_html_e( 'Queues a background zone purge whenever a menu is saved.', 'eosite-edgepurge-for-cloudflare' ); ?></small></span>
							</label>
							<label class="eosite-ecfp-toggle-row">
								<input type="checkbox" data-ecfp-bool="auto_purge_builder" <?php checked( ! empty( $pub['auto_purge_builder'] ) ); ?>>
								<span><strong><?php esc_html_e( 'Page Builder CSS Cache Flush', 'eosite-edgepurge-for-cloudflare' ); ?></strong><small><?php esc_html_e( 'Hooks elementor/core/files/clear_cache asynchronously.', 'eosite-edgepurge-for-cloudflare' ); ?></small></span>
							</label>
							<label class="eosite-ecfp-toggle-row">
								<input type="checkbox" data-ecfp-bool="purge_on_upgrader" <?php checked( ! empty( $pub['purge_on_upgrader'] ) ); ?>>
								<span><strong><?php esc_html_e( 'Auto-Purge on Theme & Plugin Updates', 'eosite-edgepurge-for-cloudflare' ); ?></strong><small><?php esc_html_e( 'Queues homepage & core endpoints via upgrader_process_complete.', 'eosite-edgepurge-for-cloudflare' ); ?></small></span>
							</label>
						</div>
					</div>
				</div>
			</section>

			<section class="eosite-ecfp-tab-pane" data-pane="manual">
				<div class="eosite-ecfp-two-col">
					<div class="eosite-ecfp-panel">
						<div class="eosite-ecfp-panel-head">
							<h2><?php esc_html_e( 'Manual URL Batch Purge (Up to 30 URLs)', 'eosite-edgepurge-for-cloudflare' ); ?></h2>
						</div>
						<div class="eosite-ecfp-form">
							<label>
								<span><?php esc_html_e( 'Target URLs (one absolute URL per line)', 'eosite-edgepurge-for-cloudflare' ); ?></span>
								<textarea rows="6" id="eosite-ecfp-manual-urls" placeholder="<?php echo esc_attr( home_url( '/' ) ); ?>"><?php echo esc_textarea( home_url( '/' ) ); ?></textarea>
							</label>
							<button type="button" class="eosite-ecfp-btn eosite-ecfp-btn-primary" id="eosite-ecfp-purge-urls-btn"><?php esc_html_e( 'Purge Listed URLs Now', 'eosite-edgepurge-for-cloudflare' ); ?></button>
						</div>
					</div>

					<div class="eosite-ecfp-panel">
						<div class="eosite-ecfp-panel-head">
							<h2><?php esc_html_e( 'Live CF-Cache-Status & Edge Header Probe', 'eosite-edgepurge-for-cloudflare' ); ?></h2>
							<button type="button" class="eosite-ecfp-btn-sm" id="eosite-ecfp-probe-btn-2"><?php esc_html_e( 'Run Probe', 'eosite-edgepurge-for-cloudflare' ); ?></button>
						</div>
						<p class="eosite-ecfp-muted"><?php esc_html_e( 'Fetches your homepage as an anonymous visitor to verify Cloudflare proxy headers (CF-Cache-Status, CF-RAY, CDN-Cache-Control).', 'eosite-edgepurge-for-cloudflare' ); ?></p>
						<pre class="eosite-ecfp-code-pre" id="eosite-ecfp-probe-output"><?php esc_html_e( 'Click "Run Probe" to inspect live response headers.', 'eosite-edgepurge-for-cloudflare' ); ?></pre>
					</div>
				</div>
			</section>

			<section class="eosite-ecfp-tab-pane" data-pane="headers">
				<div class="eosite-ecfp-two-col">
					<div class="eosite-ecfp-panel">
						<div class="eosite-ecfp-panel-head">
							<h2><?php esc_html_e( 'Smart CDN-Cache-Control Policy', 'eosite-edgepurge-for-cloudflare' ); ?></h2>
						</div>
						<div class="eosite-ecfp-form">
							<label class="eosite-ecfp-inline-check">
								<input type="checkbox" data-ecfp-bool="emit_cdn_headers" <?php checked( ! empty( $pub['emit_cdn_headers'] ) ); ?>>
								<span><?php esc_html_e( 'Emit CDN-Cache-Control & Cloudflare-CDN-Cache-Control Headers', 'eosite-edgepurge-for-cloudflare' ); ?></span>
							</label>
							<label>
								<span><?php esc_html_e( 'Edge Cache Max-Age TTL (seconds, 60–2592000)', 'eosite-edgepurge-for-cloudflare' ); ?></span>
								<input type="number" id="eosite-ecfp-edge-ttl" min="60" max="2592000" value="<?php echo absint( $pub['edge_ttl'] ); ?>">
							</label>
							<label>
								<span><?php esc_html_e( 'Stale-While-Revalidate Window (seconds, 0–86400)', 'eosite-edgepurge-for-cloudflare' ); ?></span>
								<input type="number" id="eosite-ecfp-swr-ttl" min="0" max="86400" value="<?php echo absint( $pub['swr_ttl'] ); ?>">
							</label>
							<label>
								<span><?php esc_html_e( 'Always Also Purge URLs (included with every post/product update)', 'eosite-edgepurge-for-cloudflare' ); ?></span>
								<textarea rows="3" id="eosite-ecfp-extra-urls" placeholder="https://example.com/sitemap_index.xml"><?php echo esc_textarea( implode( "\n", (array) $pub['extra_purge_urls'] ) ); ?></textarea>
							</label>
							<button type="button" class="eosite-ecfp-btn eosite-ecfp-btn-primary" id="eosite-ecfp-save-headers-btn"><?php esc_html_e( 'Save Header Policy', 'eosite-edgepurge-for-cloudflare' ); ?></button>
						</div>
					</div>

					<div class="eosite-ecfp-panel">
						<div class="eosite-ecfp-panel-head">
							<h2><?php esc_html_e( 'Cloudflare Cache Rule Bypass Expression', 'eosite-edgepurge-for-cloudflare' ); ?></h2>
							<button type="button" class="eosite-ecfp-btn-sm" id="eosite-ecfp-copy-expr"><?php esc_html_e( 'Copy Expression', 'eosite-edgepurge-for-cloudflare' ); ?></button>
						</div>
						<p class="eosite-ecfp-muted"><?php esc_html_e( 'Paste this into Cloudflare Dashboard -> Caching -> Cache Rules (Action: Bypass Cache) so logged-in editors and WooCommerce shoppers never receive stale HTML.', 'eosite-edgepurge-for-cloudflare' ); ?></p>
						<pre class="eosite-ecfp-code-pre" id="eosite-ecfp-bypass-expr"><?php echo esc_html( $bypass_expr ); ?></pre>
						<div class="eosite-ecfp-panel-head" style="margin-top:16px;">
							<h2><?php esc_html_e( 'Agency Settings Blueprint (JSON)', 'eosite-edgepurge-for-cloudflare' ); ?></h2>
							<button type="button" class="eosite-ecfp-btn-sm" id="eosite-ecfp-export-json"><?php esc_html_e( 'Export Safe JSON', 'eosite-edgepurge-for-cloudflare' ); ?></button>
						</div>
						<div class="eosite-ecfp-form">
							<textarea rows="3" id="eosite-ecfp-import-textarea" placeholder="<?php esc_attr_e( 'Paste EdgePurge settings JSON here to import (existing API token is never overwritten)...', 'eosite-edgepurge-for-cloudflare' ); ?>"></textarea>
							<button type="button" class="eosite-ecfp-btn-sm" id="eosite-ecfp-import-json"><?php esc_html_e( 'Import Settings JSON', 'eosite-edgepurge-for-cloudflare' ); ?></button>
						</div>
					</div>
				</div>
			</section>

			<section class="eosite-ecfp-tab-pane" data-pane="log">
				<div class="eosite-ecfp-panel">
					<div class="eosite-ecfp-panel-head">
						<h2><?php esc_html_e( 'Purge Activity Audit Log', 'eosite-edgepurge-for-cloudflare' ); ?></h2>
					</div>
					<div class="eosite-ecfp-table-wrap">
						<table class="eosite-ecfp-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'UTC Timestamp', 'eosite-edgepurge-for-cloudflare' ); ?></th>
									<th><?php esc_html_e( 'Scope', 'eosite-edgepurge-for-cloudflare' ); ?></th>
									<th><?php esc_html_e( 'Trigger', 'eosite-edgepurge-for-cloudflare' ); ?></th>
									<th><?php esc_html_e( 'Status', 'eosite-edgepurge-for-cloudflare' ); ?></th>
									<th><?php esc_html_e( 'Detail', 'eosite-edgepurge-for-cloudflare' ); ?></th>
								</tr>
							</thead>
							<tbody id="eosite-ecfp-log-body">
								<?php if ( empty( $log ) ) : ?>
									<tr><td colspan="5"><?php esc_html_e( 'No Cloudflare purge events recorded yet.', 'eosite-edgepurge-for-cloudflare' ); ?></td></tr>
								<?php else : ?>
									<?php foreach ( (array) $log as $row ) : ?>
										<tr>
											<td><code><?php echo esc_html( (string) ( $row['time'] ?? '' ) ); ?></code></td>
											<td><span class="eosite-ecfp-pill"><?php echo esc_html( strtoupper( (string) ( $row['scope'] ?? 'urls' ) ) ); ?></span></td>
											<td><?php echo esc_html( (string) ( $row['reason'] ?? '' ) ); ?></td>
											<td>
												<span class="eosite-ecfp-pill <?php echo ! empty( $row['ok'] ) ? 'is-good' : 'is-crit'; ?>">
													<?php echo ! empty( $row['ok'] ) ? esc_html__( 'OK', 'eosite-edgepurge-for-cloudflare' ) : esc_html__( 'FAIL', 'eosite-edgepurge-for-cloudflare' ); ?>
												</span>
											</td>
											<td><?php echo esc_html( (string) ( $row['message'] ?? '' ) ); ?></td>
										</tr>
									<?php endforeach; ?>
								<?php endif; ?>
							</tbody>
						</table>
					</div>
				</div>
			</section>

			<div class="eosite-ecfp-toast" id="eosite-ecfp-toast" role="status" aria-live="polite"></div>
		</div>
		<?php
	}
}
