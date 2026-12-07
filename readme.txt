=== EdgeSync Cache for Cloudflare ===
Contributors: abdullahalshoyeb
Tags: cloudflare, cloudflare cache, page cache, cache purge, woocommerce
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 2.3.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Modern Cloudflare API v4 WordPress edge cache sync: surgical batch URL purges, live CF-Cache-Status header tester & WooCommerce CDN bypass headers.

== Description ==

**EdgeSync Cache for Cloudflare** replaces legacy Global API Key plugins with scoped Cloudflare API v4 Bearer Tokens, automatic surgical URL invalidation on post/product/Elementor updates, batch multi-URL edge purging (up to 30 URLs at once), live edge header inspection, and WooCommerce session bypass headers.

### Key Features

* **Scoped API v4 Token Security:** Authenticate cleanly with a least-privilege Zone Cache Purge token (or define constants inside `wp-config.php`).
* **Surgical & Batch Multi-URL Purges:** Automatically invalidates edited post/product URLs and home page, or manually paste up to 30 comma/newline URLs for 1-click batch edge purge.
* **Live Edge Header Diagnostics:** Probes `CF-Cache-Status`, `CF-RAY`, `Cache-Control`, and `X-LiteSpeed-Cache` timing right inside `wp-admin`.
* **WooCommerce Safe CDN Bypass Rules:** Emits `CDN-Cache-Control` bypass headers for logged-in admins & cart cookies plus a copy-ready Cloudflare Cache Rule expression.

== Installation ==

1. Upload `edgesync-cache-for-cloudflare.zip` via **Plugins -> Add New -> Upload Plugin** and activate.
2. Open **Settings -> EdgeSync Cache** to enter Zone ID + API Token and probe edge headers.

== Changelog ==

= 2.3.1 =
* Enforced wp_safe_remote_head and wp_http_validate_url on live edge header diagnostics.

= 2.3.0 =
* Added automatic homepage edge cache purge on WordPress navigation menu updates (wp_update_nav_menu).

= 2.2.0 =
* Added WP-Admin mobile & tablet responsiveness (`<= 782px`) for URL purge matrix, header diagnostics, and log tables.

= 2.1.0 =
* Upgraded URL Purge field to support batch purging of up to 30 comma- or newline-separated URLs in one Cloudflare API v4 call.

= 2.0.0 =
* Visual Studio dashboard with live CF-Cache-Status / CF-RAY / LiteSpeed header probe, 1-click Cloudflare bypass rule generator, and clean admin assets.
