=== EOSITE EdgePurge Cache for Cloudflare ===
Contributors: abdullahalshoyeb
Tags: cloudflare, edge cache, cache purge, cdn-cache-control, performance
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 2.6.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Non-blocking Cloudflare edge cache purge engine with async WP-Cron URL batching, masked API token storage, smart CDN-Cache-Control & header probe.

== Description ==

**EOSITE EdgePurge Cache for Cloudflare** keeps your WordPress and WooCommerce site perfectly synchronized with the Cloudflare global edge network—without slowing down post publishing, without leaking API secrets into WP-Admin HTML, and without accidentally caching logged-in editors or customer shopping carts.

Instead of firing slow synchronous HTTP API calls while editors wait on the "Update" button or while WooCommerce processes checkout inventory updates, EdgePurge enqueues affected URLs locally and flushes them in deduplicated 30-URL batches asynchronously via WP-Cron.

### Ideal Use Cases

* **Full-Page HTML Caching on Cloudflare Free/Pro/Business Plans:** Emit clean `CDN-Cache-Control` and `Cloudflare-CDN-Cache-Control` headers (`max-age` + `stale-while-revalidate`) for anonymous visitors while automatically sending `no-store` for logged-in users and active WooCommerce carts.
* **High-Velocity Newsrooms & Publishers:** Automatically invalidate updated post permalinks, homepage feeds, category/tag archives, and parent pages in the background whenever editors publish or approve comments.
* **WooCommerce Inventory & Price Updates:** Flush product pages and shop archives cleanly on stock/price changes without blocking checkout PHP execution or risking stale "Out of Stock" edge pages.
* **Hardened Agency & Enterprise Deployments:** Keep Cloudflare credentials completely out of `wp_options` by defining `EOSITE_ECFP_ZONE_ID` and `EOSITE_ECFP_API_TOKEN` constants in `wp-config.php`, and run zone purges straight from CI/CD via WP-CLI.

### Key Capabilities

* **Zero-Blocking Asynchronous WP-Cron Purge Queue:** Content updates (`save_post`, approved comments, WooCommerce stock updates, nav menu saves, Elementor/Divi/Astra CSS flushes) push target URLs into a deduplicated queue processed cleanly via WP-Cron (`eosite_ecfp_flush_queue`) in Cloudflare-compliant 30-URL chunks.
* **Masked API Token Storage & `wp-config.php` Constants:** Stored Cloudflare API tokens are never echoed back into admin HTML `<input>` attributes or JavaScript config objects. Leave the token field blank when updating settings to retain your saved secret, or lock credentials to `EOSITE_ECFP_ZONE_ID` and `EOSITE_ECFP_API_TOKEN` in `wp-config.php`.
* **Live Cloudflare API v4 Token & Zone Verification:** Confirm your scoped `Zone -> Cache Purge -> Purge` and `Zone -> Zone -> Read` token permissions live from the Studio before going into production.
* **Smart `CDN-Cache-Control` Edge Headers:** Emits configurable edge TTL and `stale-while-revalidate` headers on anonymous public GET responses while automatically outputting `CDN-Cache-Control: no-store` whenever WordPress login cookies (`wordpress_logged_in_`), passworded post cookies (`wp-postpass_`), WooCommerce cart cookies (`woocommerce_items_in_cart`, `woocommerce_cart_hash`), or dynamic Cart/Checkout/My Account/Search endpoints are detected.
* **Live `CF-Cache-Status` Header Probe & Bypass Rule Generator:** Probe your live site homepage directly from WP-Admin to verify `CF-Cache-Status`, `CF-RAY`, `Cache-Control`, and `CDN-Cache-Control` response headers, and copy a production-ready Cloudflare Cache Rule expression tailored for WordPress and WooCommerce.
* **40-Entry Purge Audit Log & WP-CLI Automation:** Inspect recent purge triggers, URL counts, HTTP status codes, and API messages in a compact ring-buffered log, or automate edge invalidation from shell scripts.

### WP-CLI & REST API Reference

Verify credentials or trigger edge purges directly from CI/CD deployments:

`wp eosite-ecfp status`
`wp eosite-ecfp verify`
`wp eosite-ecfp flush-queue`
`wp eosite-ecfp purge-all`

Authenticated admin REST endpoints live under `eosite-ecfp/v1` (`/save-settings`, `/verify-token`, `/purge-urls`, `/purge-all`, `/flush-queue`, `/probe-headers`).

== External services ==

This plugin connects to the **Cloudflare API v4** (`https://api.cloudflare.com/client/v4/`) only after an administrator configures a Cloudflare Zone ID and scoped API Token.

* **What data is sent:** Your Cloudflare Zone ID, Bearer API Token (via HTTP `Authorization` header), and either a list of public site URLs to purge or a `purge_everything` flag. No personal user data, visitor IPs, or customer order payloads are transmitted.
* **When data is sent:** When you click **Verify Token**, run a manual URL or full-zone purge, or when the asynchronous background WP-Cron purge queue processes queued content update URLs.
* **Service provider policies:** [Cloudflare Terms of Use](https://www.cloudflare.com/terms/) and [Cloudflare Privacy Policy](https://www.cloudflare.com/privacypolicy/).

== Installation ==

1. Upload the `eosite-edgepurge-for-cloudflare` folder to `/wp-content/plugins/` or install the ZIP via **Plugins -> Add New -> Upload Plugin**.
2. In your Cloudflare dashboard, create a scoped API Token with **Zone -> Cache Purge -> Purge** and **Zone -> Zone -> Read** restricted strictly to your target domain.
3. Open **Tools -> EdgePurge CF**, save your Zone ID and API Token (or define `EOSITE_ECFP_ZONE_ID` and `EOSITE_ECFP_API_TOKEN` in `wp-config.php`), and click **Verify Token**.
4. Configure your desired auto-purge triggers and `CDN-Cache-Control` TTL, copy the Cloudflare Cache Rule expression into Cloudflare Rules -> Cache Rules, and run **Probe Live Headers** to verify `CF-Cache-Status: HIT`.

== Frequently Asked Questions ==

= Does auto-purging slow down saving posts or WooCommerce customer checkouts? =
No. All automatic purge triggers append deduplicated URLs to a lightweight local queue and schedule an immediate background WP-Cron flush (`eosite_ecfp_flush_queue`). Editor saves and WooCommerce orders never wait on external Cloudflare API latency.

= Is my Cloudflare API token ever exposed in the admin page HTML or browser JavaScript? =
Never. Once stored, EdgePurge displays only a masked placeholder and preserves the existing token if the field is submitted blank. For maximum hardening, define `EOSITE_ECFP_API_TOKEN` in `wp-config.php` so the secret is never written to the database.

= Are logged-in administrators or WooCommerce shopping carts ever cached at Cloudflare's edge? =
No. Whenever `wordpress_logged_in_`, `woocommerce_items_in_cart`, `woocommerce_cart_hash`, or `wp-postpass_` cookies are present—or on `/cart`, `/checkout`, `/my-account`, `/wp-admin`, REST API, or search URLs—EdgePurge emits `CDN-Cache-Control: no-store` and `Cloudflare-CDN-Cache-Control: no-store`.

= Should I use a Cloudflare Global API Key or a scoped API Token? =
Always use a scoped Cloudflare **API Token** restricted solely to `Zone -> Cache Purge -> Purge` and `Zone -> Zone -> Read` on the single zone for this site. EdgePurge uses Bearer token authentication exclusively and never asks for your Global API Key.

= What happens if I update 50 posts at once during a bulk import? =
EdgePurge deduplicates queued URLs automatically and chunks outbound API calls to Cloudflare's strict 30-URL limit per `purge_cache` request, preventing rate-limit errors and redundant API traffic.

= Does EdgePurge work alongside server page caches and Redis object caching? =
Yes. EdgePurge manages the Cloudflare CDN edge layer and `CDN-Cache-Control` headers cleanly without interfering with origin page caches (LiteSpeed, Nginx FastCGI, Varnish) or Redis object caches.

= How can I verify that Cloudflare is actually caching my HTML pages? =
Open **Tools -> EdgePurge CF -> Manual Purge & Live Probe** and click **Probe Live Headers**. EdgePurge fetches your homepage via `wp_safe_remote_get()` and reports exact `CF-Cache-Status` (`HIT`, `MISS`, `DYNAMIC`, `BYPASS`), `CF-RAY`, and `CDN-Cache-Control` headers.

= What happens to my settings and audit logs when I uninstall the plugin? =
Uninstalling EdgePurge removes all `eosite_ecfp_*` options and unschedules `eosite_ecfp_flush_queue`, leaving zero leftover database rows.

== Screenshots ==

1. EOSITE EdgePurge Studio credentials panel with masked API token protection, live Verify Token check, and async auto-purge triggers.
2. Manual URL Batch Purge tool and Live CF-Cache-Status & CDN-Cache-Control Header Probe.
3. Smart CDN-Cache-Control TTL controls and copy-ready Cloudflare Cache Rule bypass expression for WordPress & WooCommerce.
4. Ring-buffered Cloudflare Purge Activity Audit Log showing timestamps, triggers, and API outcomes.

== Changelog ==

= 2.6.0 =
* Added **25-Entry Purge Audit History Ring** (`eosite_ecfp_purge_history`) tracking timestamp, trigger reason, URL count, and sample paths cleanly.
* Added **Auto-Purge on Theme & Plugin Updates** (`upgrader_process_complete`) toggle so deployments invalidate Cloudflare edge caches automatically.
* Added safe **Settings JSON Blueprint Export/Import** REST endpoints (`/export-settings`, `/import-settings`) and Studio UI controls strictly omitting API tokens.

= 2.5.0 =
* Expanded WordPress.org SEO documentation, Cloudflare Cache Rule deployment guidance, WP-CLI automation reference, and FAQs.
* Verified full WordPress 7.1 and PHP 8.3 compatibility with zero Plugin Check errors or warnings.

= 2.4.0 =
* Re-architected as modular **EOSITE EdgePurge Cache for Cloudflare** (`eosite-edgepurge-for-cloudflare`) with unified `eosite_ecfp_` prefixing and REST API endpoints (`eosite-ecfp/v1`).
* Replaced blocking synchronous HTTP purges on `save_post` and WooCommerce hooks with a non-blocking deduplicated WP-Cron batch queue (30 URLs per Cloudflare API call).
* Hardened token security by removing plaintext token echo from admin HTML inputs, migrated all HTTP calls to `wp_safe_remote_get()` / `wp_safe_remote_post()`, and added live Token Verify + `CF-Cache-Status` Header Probe.

= 2.3.0 =
* Added `CDN-Cache-Control` header output, purge audit log, and `wp-config.php` constant support.

== Upgrade Notice ==

= 2.6.0 =
Adds automatic Cloudflare edge purge on WordPress theme/plugin upgrades, a 25-entry purge URL history log, and token-safe Settings JSON Export/Import.

= 2.5.0 =
Documentation and compatibility release confirming full WordPress 7.1 and PHP 8.3 support with zero Plugin Check warnings.
