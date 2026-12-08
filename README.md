# EOSITE EdgePurge Cache for Cloudflare

![WordPress 6.2–7.1](https://img.shields.io/badge/WordPress-6.2%E2%80%937.1-21759b?style=flat-square)
![PHP 7.4–8.3](https://img.shields.io/badge/PHP-7.4%E2%80%938.3-777bb4?style=flat-square)
![License GPLv2+](https://img.shields.io/badge/License-GPLv2%2B-10b981?style=flat-square)
![Release v2.5.0](https://img.shields.io/badge/Release-v2.5.0-6366f1?style=flat-square)

Non-blocking Cloudflare edge cache purge engine with async WP-Cron URL batching, masked API token storage, smart CDN-Cache-Control & header probe.

- **Direct WordPress Install ZIP (v2.5.0):** [eosite-edgepurge-for-cloudflare.zip](https://github.com/shoyebjhd/eosite-cloudflare-edge-sync/releases/latest/download/eosite-edgepurge-for-cloudflare.zip)
- **EOSITE Open-Source Hub & Companion Tools:** [https://eosite.com/open-source/#eosite-edgepurge-for-cloudflare](https://eosite.com/open-source/#eosite-edgepurge-for-cloudflare)
- **Plugin Slug / Text Domain:** `eosite-edgepurge-for-cloudflare`
- **Author:** [Abdullah Al Shoyeb](https://eosite.com/about/) (`@abdullahalshoyeb` / `@shoyebjhd`)

## Highlights in v2.5.0

- Non-blocking deduplicated WP-Cron Cloudflare purge queue chunked cleanly to 30 URLs per API call
- Masked scoped Cloudflare API v4 Bearer token security (`wp-config.php` constants supported), live Token Verify, and `CF-Cache-Status` Header Probe
- Smart `CDN-Cache-Control` TTL headers with automatic `no-store` bypass for logged-in editors and WooCommerce carts/checkouts
- WordPress 7.1 + PHP 8.3 verified: 0 PCP errors, 0 warnings

## Quick Installation

1. Download the ready-to-install ZIP from the [Latest Release](https://github.com/shoyebjhd/eosite-cloudflare-edge-sync/releases/latest/download/eosite-edgepurge-for-cloudflare.zip).
2. In your WordPress Admin, open **Plugins -> Add New -> Upload Plugin**.
3. Upload `eosite-edgepurge-for-cloudflare.zip`, click **Install Now**, and activate.

For full documentation, FAQs, WP-CLI commands, and External Services disclosures, see [`readme.txt`](./readme.txt).

## License

Licensed under the [GNU General Public License v2 or later](https://www.gnu.org/licenses/gpl-2.0.html).
