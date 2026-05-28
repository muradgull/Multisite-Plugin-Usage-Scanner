<?php
/**
 * Plugin Name: Multisite Usage Detector
 * Description: WordPress multisite plugin that scans all sites to find unused plugins with no active sites and no leftover data, allowing safe uninstall. Also detects and removes leftover database data with backup warning.
 * Version:     1.0.0
 * Requires at least: 5.0
 * Requires PHP: 7.4
 * Author:      Murad khan
 * Author URI:  https://github.com/muradgull
 * License:     GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Network:     true
 * Text Domain: multisite-usage-detector
 * Domain Path: /languages
 */

defined('ABSPATH') || exit;

define('MUD_VERSION', '1.0.0');
define('MUD_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('MUD_PLUGIN_URL', plugin_dir_url(__FILE__));

require_once MUD_PLUGIN_DIR . 'includes/class-scanner.php';
require_once MUD_PLUGIN_DIR . 'includes/class-admin.php';

function mud_init() {
    if (is_admin()) {
        new MUD_Admin();
    }
}
add_action('plugins_loaded', 'mud_init');
