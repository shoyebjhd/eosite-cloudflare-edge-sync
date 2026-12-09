# EOSITE EdgePurge Cache for Cloudflare

[![Plugin CI](https://github.com/shoyebjhd/eosite-cloudflare-edge-sync/actions/workflows/ci.yml/badge.svg)](https://github.com/shoyebjhd/eosite-cloudflare-edge-sync/actions/workflows/ci.yml)
![WordPress 6.2–7.2](https://img.shields.io/badge/WordPress-6.2%E2%80%937.2-21759b?style=flat-square)
![PHP 7.4–8.3](https://img.shields.io/badge/PHP-7.4%E2%80%938.3-777bb4?style=flat-square)
![License GPLv2+](https://img.shields.io/badge/License-GPLv2%2B-10b981?style=flat-square)
![Release v2.6.0](https://img.shields.io/badge/Release-v2.6.0-6366f1?style=flat-square)

Non-blocking Cloudflare edge purge queue with upgrader auto-purge, 25-entry purge URL history, masked token security & JSON blueprint export/import.

- **Direct WordPress Install ZIP (v2.6.0):** [eosite-edgepurge-for-cloudflare.zip](https://github.com/shoyebjhd/eosite-cloudflare-edge-sync/releases/latest/download/eosite-edgepurge-for-cloudflare.zip)
- **Try Live in Browser (WordPress Playground):** [Launch Interactive Demo](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/shoyebjhd/eosite-cloudflare-edge-sync/main/.wordpress-org/blueprints/blueprint.json)
- **EOSITE Open-Source Hub & Companion Tools:** [https://eosite.com/open-source/#eosite-edgepurge-for-cloudflare](https://eosite.com/open-source/#eosite-edgepurge-for-cloudflare)
- **Plugin Slug / Text Domain:** `eosite-edgepurge-for-cloudflare`
- **Author:** [Abdullah Al Shoyeb](https://eosite.com/about/) (`@abdullahalshoyeb` / `@shoyebjhd`)

## Highlights in v2.6.0

- 25-Entry Purge URL History Ring, Auto-Purge on Theme & Plugin Updates (`upgrader_process_complete`), and token-safe JSON Blueprint Export/Import
- Non-blocking WP-Cron Cloudflare batch queue (30 URLs/call), masked Bearer token security, live Verify & `CF-Cache-Status` probe
- GitHub Actions PHP 7.4–8.3 CI + CORS-safe WordPress Playground (`git:directory`) live demo blueprint
- WordPress 7.2 + PHP 8.3 verified: 0 PCP errors, 0 warnings

## Quick Installation

1. Download the ready-to-install ZIP from the [Latest Release](https://github.com/shoyebjhd/eosite-cloudflare-edge-sync/releases/latest/download/eosite-edgepurge-for-cloudflare.zip).
2. In your WordPress Admin, open **Plugins -> Add New -> Upload Plugin**.
3. Upload `eosite-edgepurge-for-cloudflare.zip`, click **Install Now**, and activate.

For full documentation, FAQs, WP-CLI commands, and External Services disclosures, see [`readme.txt`](./readme.txt).

## License

Licensed under the [GNU General Public License v2 or later](https://www.gnu.org/licenses/gpl-2.0.html).
