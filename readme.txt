=== EdgeSync Cache for Cloudflare ===
Contributors: abdullahalshoyeb
Tags: cloudflare, cache, cdn, performance, edge cache
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Scoped Cloudflare API v4 Bearer token edge sync: surgical URL cache purge on post/WooCommerce/Elementor updates, CDN headers & WP-CLI.

== Description ==

**EdgeSync Cache for Cloudflare** provides a clean, modern replacement for bloated legacy Cloudflare plugins—supporting scoped Bearer API tokens (`Cache Purge` permission only) and surgical URL invalidation without wiping your entire CDN zone on every post edit.

= Key Features =

* **Scoped API v4 Bearer Token Support:** Store Zone ID & API Token safely via `wp-config.php` constants (`EOSITE_CF_ZONE_ID`, `EOSITE_CF_API_TOKEN`) or non-autoloaded settings.
* **Surgical Auto-Purge:** Automatically purges the edited post URL, homepage, blog page, and updated WooCommerce product URLs on `save_post` or `woocommerce_product_set_stock_status`, plus zone purge when clearing Elementor CSS cache.
* **Cloudflare Bypass Headers:** Emits `CDN-Cache-Control: no-store` for logged-in users and active `woocommerce_items_in_cart` sessions while enabling `stale-while-revalidate` edge caching for guests.
* **Admin Bar Quick Purge & WP-CLI:** Run full or single-URL purges via the top Admin Bar or `wp eosite-cf purge [url]`.

== Installation ==

1. Install and activate `edgesync-cache-for-cloudflare.zip`.
2. Enter your Cloudflare Zone ID and scoped `Zone.Cache Purge` API Token under **Settings -> EdgeSync Cache** (or define constants in `wp-config.php`).

== Frequently Asked Questions ==

= Does it require my Cloudflare Global API Key? =
No. It authenticates cleanly via modern scoped Cloudflare API v4 Bearer Tokens (`Cache Purge` scope only).

= Can I lock credentials in wp-config.php across staging and production? =
Yes—define `EOSITE_CF_ZONE_ID` and `EOSITE_CF_API_TOKEN` inside `wp-config.php` to keep tokens out of the database.

== Changelog ==

= 1.0.1 =
* Standalone WordPress.org naming (`EdgeSync Cache for Cloudflare`), trademark-safe slug, and Plugin Check polish.

= 1.0.0 =
* Initial release with surgical URL purging, scoped Bearer token support, WooCommerce stock purge hooks, and `wp eosite-cf purge`.
