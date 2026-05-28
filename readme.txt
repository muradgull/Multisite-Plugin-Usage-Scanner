=== Multisite Usage Detector ===
Contributors: muradgull
Tags: multisite, network, usage, scanner, cleanup
Requires at least: 5.0
Tested up to: 7.0
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Scans all multisite sites to find unused plugins with no active sites or leftover data, allowing safe uninstall and cleanup with backup warning.

== Description ==

Multisite Usage Detector & Scanner helps WordPress multisite administrators identify plugins that are no longer in use across the network. It scans every site, checks network activation, detects leftover database data, and safely removes it — all with a backup warning.

= Features =

* Network-wide scan of all sites
* Detect leftover database options, tables, and custom post types
* One-click uninstall for completely unused plugins
* Remove leftover database data with a backup warning
* Color-coded status report

== Installation ==

1. Upload the `multisite-usage-detector` folder to `/wp-content/plugins/`
2. Go to **Plugins → Installed Plugins** in the Network Admin
3. **Network Activate** the plugin
4. Go to **Usage Detector** in the Network Admin menu

== Frequently Asked Questions ==

= Can I use this on a single-site WordPress installation? =

No, this plugin is designed specifically for WordPress multisite networks.

= Will this delete data from active plugins? =

No. It only shows uninstall/remove options for plugins that are not active on any site.

= Is it safe to remove leftover data? =

The plugin shows a backup warning before data removal. Always take a database backup first.

== Changelog ==

= 1.0.0 =
* Initial release
