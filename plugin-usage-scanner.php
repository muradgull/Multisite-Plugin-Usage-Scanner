<?php
/**
 * Plugin Name: Multisite Plugin Usage Scanner
 * Plugin URI:  https://github.com/muradgull
 * Description: Multisite network plugin to scan and identify unused plugins across all sites. Remove leftover database tables, options, and post types with backup warning.
 * Version:     1.0.0
 * Author:      Murad khan
 * Author URI:  https://github.com/muradgull
 * Network:     true
 * Text Domain: plugin-usage-scanner
 */

defined('ABSPATH') || exit;

define('PUS_VERSION', '1.0.0');
define('PUS_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('PUS_PLUGIN_URL', plugin_dir_url(__FILE__));

require_once PUS_PLUGIN_DIR . 'includes/class-scanner.php';
require_once PUS_PLUGIN_DIR . 'includes/class-admin.php';

function pus_init() {
    if (is_admin()) {
        new PUS_Admin();
    }
}
add_action('plugins_loaded', 'pus_init');
