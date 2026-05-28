<?php
defined('ABSPATH') || exit;

class MUD_Scanner {

    private $all_plugins = [];
    private $network_active_plugins = [];
    private $site_active_plugins = [];
    private $sites = [];

    public function scan() {
        $this->load_all_plugins();
        $this->load_network_active_plugins();
        $this->load_sites();
        $this->load_site_active_plugins();
        return $this->build_report();
    }

    private function load_all_plugins() {
        if (!function_exists('get_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        $this->all_plugins = get_plugins();
    }

    private function load_network_active_plugins() {
        $network_plugins = get_site_option('active_sitewide_plugins', []);
        $this->network_active_plugins = !empty($network_plugins) ? array_keys($network_plugins) : [];
    }

    private function load_sites() {
        $this->sites = get_sites([
            'number' => 0,
            'fields' => 'ids',
        ]);
    }

    private function load_site_active_plugins() {
        $this->site_active_plugins = [];
        foreach ($this->sites as $site_id) {
            switch_to_blog((int) $site_id);
            $active = get_option('active_plugins', []);
            $this->site_active_plugins[$site_id] = !empty($active) ? (array) $active : [];
            restore_current_blog();
        }
    }

    private function get_slug($plugin_file) {
        $slug = dirname($plugin_file);
        if ($slug === '.') {
            $slug = pathinfo($plugin_file, PATHINFO_FILENAME);
        }
        return sanitize_title($slug);
    }

    private function get_prefix($slug) {
        return str_replace('-', '_', $slug);
    }

    private function get_plugin_footprint($plugin_file) {
        global $wpdb;

        $slug      = $this->get_slug($plugin_file);
        $prefix    = $this->get_prefix($slug);
        $like_slug = '%' . $wpdb->esc_like($slug) . '%';

        $found = [
            'options'    => [],
            'tables'     => [],
            'post_types' => [],
        ];

        $option_names = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->prepare("SELECT DISTINCT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $like_slug)
        );
        foreach ($option_names as $opt) {
            $found['options'][] = $opt;
        }

        $all_tables = $wpdb->get_col("SHOW TABLES"); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        foreach ($all_tables as $table_name) {
            if (stripos($table_name, $slug) !== false || stripos($table_name, $prefix) !== false) {
                $found['tables'][] = $table_name;
            }
        }

        $post_types = get_post_types([], 'objects');
        foreach ($post_types as $pt) {
            if (stripos($pt->name, $slug) !== false || stripos($pt->name, $prefix) !== false) {
                $count = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
                    $wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s", $pt->name)
                );
                if ($count > 0) {
                    $found['post_types'][] = $pt->name . ' (' . $count . ' ' . __('posts', 'multisite-usage-detector') . ')';
                }
            }
        }

        if (!empty($found['options']) || !empty($found['tables']) || !empty($found['post_types'])) {
            return $found;
        }
        return false;
    }

    private function build_report() {
        $report = [];
        $total_sites = count($this->sites);

        foreach ($this->all_plugins as $plugin_file => $plugin_data) {
            $active_sites = [];
            $is_network_active = in_array($plugin_file, $this->network_active_plugins, true);

            foreach ($this->site_active_plugins as $site_id => $plugins) {
                if (in_array($plugin_file, $plugins, true)) {
                    $active_sites[] = (int) $site_id;
                }
            }

            $is_active_anywhere = $is_network_active || !empty($active_sites);

            $db_footprint = false;
            if (!$is_active_anywhere) {
                $db_footprint = $this->get_plugin_footprint($plugin_file);
            }

            $report[$plugin_file] = [
                'name'               => $plugin_data['Name'],
                'version'            => $plugin_data['Version'],
                'plugin_file'        => $plugin_file,
                'network_active'     => $is_network_active,
                'active_sites'       => $active_sites,
                'active_sites_count' => count($active_sites),
                'total_sites'        => $total_sites,
                'is_active'          => $is_active_anywhere,
                'db_footprint'       => $db_footprint,
                'has_db_footprint'   => $db_footprint !== false,
                'can_uninstall'      => !$is_active_anywhere && !$db_footprint,
            ];
        }
        return $report;
    }

    public function get_plugins_sorted($report) {
        $sorted = $report;
        uasort($sorted, function ($a, $b) {
            if ($a['is_active'] !== $b['is_active']) {
                return $a['is_active'] ? 1 : -1;
            }
            if ($a['has_db_footprint'] !== $b['has_db_footprint']) {
                return $a['has_db_footprint'] ? 1 : -1;
            }
            return strcasecmp($a['name'], $b['name']);
        });
        return $sorted;
    }

    public function uninstall_plugin($plugin_file) {
        if (!current_user_can('manage_network_plugins')) {
            return new WP_Error(
                'mud_permission',
                __('You do not have permission to uninstall plugins.', 'multisite-usage-detector')
            );
        }

        if (!function_exists('get_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        if (!function_exists('delete_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
            require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
        }

        $plugins = get_plugins();
        if (!isset($plugins[$plugin_file])) {
            return new WP_Error('mud_not_found', __('Plugin not found.', 'multisite-usage-detector'));
        }

        if (is_plugin_active_for_network($plugin_file)) {
            deactivate_plugins($plugin_file, false, true);
        }
        foreach ($this->sites as $site_id) {
            switch_to_blog((int) $site_id);
            if (is_plugin_active($plugin_file)) {
                deactivate_plugins($plugin_file, false, false);
            }
            restore_current_blog();
        }

        ob_start();
        $result = delete_plugins([$plugin_file]);
        ob_end_clean();

        if (is_wp_error($result)) {
            return $result;
        }
        return true;
    }

    public function remove_db_footprint($plugin_file) {
        global $wpdb;

        if (!current_user_can('manage_network_plugins')) {
            return new WP_Error(
                'mud_permission',
                __('You do not have permission to remove database data.', 'multisite-usage-detector')
            );
        }

        $footprint = $this->get_plugin_footprint($plugin_file);
        if (!$footprint) {
            return new WP_Error(
                'mud_no_data',
                __('No leftover data found for this plugin.', 'multisite-usage-detector')
            );
        }

        $removed = [];

        foreach ($footprint['options'] as $opt) {
            $wpdb->delete($wpdb->options, ['option_name' => $opt], ['%s']); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $removed[] = __('Option', 'multisite-usage-detector') . ': ' . $opt;
        }
        foreach ($footprint['tables'] as $table) {
            $safe_table = str_replace('`', '``', $table);
            $wpdb->query("DROP TABLE IF EXISTS `{$safe_table}`"); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
            $removed[] = __('Table', 'multisite-usage-detector') . ': ' . $table;
        }
        foreach ($footprint['post_types'] as $pt_info) {
            $pt = explode(' ', $pt_info)[0];
            $wpdb->delete($wpdb->posts, ['post_type' => $pt], ['%s']); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $removed[] = __('Post Type', 'multisite-usage-detector') . ': ' . $pt;
        }

        return $removed;
    }
}
