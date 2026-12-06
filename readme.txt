=== EdgeSync Cache for Cloudflare ===
Contributors: abdullahalshoyeb
Tags: cloudflare, cache, purge, edge cache, woocommerce
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 2.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Modern Cloudflare API v4 edge cache sync, surgical URL purges, live CF-Cache-Status header inspector & bypass rules for WordPress & WooCommerce.

== Description ==

**EdgeSync Cache for Cloudflare** replaces broken/legacy Cloudflare plugins with surgical URL purges via scoped API v4 tokens, live header inspection (`CF-Cache-Status`, `CF-RAY`), and WooCommerce cookie bypass headers.

== Installation ==

1. Upload `edgesync-cache-for-cloudflare.zip` via **Plugins -> Add New -> Upload Plugin** and activate.
2. Open **Settings -> EdgeSync Cache** to enter Zone ID + Token and probe edge headers.

== Changelog ==

= 2.0.0 =
* Visual Studio dashboard with live CF-Cache-Status / CF-RAY / LiteSpeed header probe, 1-click Cloudflare bypass rule generator, and clean admin assets.
* Fixed header compliance and WordPress 7.1 compatibility.
