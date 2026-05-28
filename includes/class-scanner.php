<?php
defined('ABSPATH') || exit;

class PUS_Scanner {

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
            switch_to_blog($site_id);
            $active = get_option('active_plugins', []);
            $this->site_active_plugins[$site_id] = !empty($active) ? $active : [];
            restore_current_blog();
        }
    }

    private function get_slug($plugin_file) {
        $slug = dirname($plugin_file);
        if ($slug === '.') {
            $slug = pathinfo($plugin_file, PATHINFO_FILENAME);
        }
        return $slug;
    }

    private function plugin_has_db_footprint($plugin_file) {
        global $wpdb;

        $slug = $this->get_slug($plugin_file);
        $prefix = str_replace('-', '_', sanitize_title($slug));
        $like = '%' . $wpdb->esc_like($slug) . '%';

        $found = [
            'options'    => [],
            'tables'     => [],
            'post_types' => [],
        ];

        $option_names = $wpdb->get_col(
            $wpdb->prepare("SELECT DISTINCT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $like)
        );
        foreach ($option_names as $opt) {
            if (stripos($opt, $slug) !== false || stripos($opt, $prefix) !== false) {
                $found['options'][] = $opt;
            }
        }

        $tables = $wpdb->get_results("SHOW TABLES", ARRAY_N);
        foreach ($tables as $t) {
            $table_name = $t[0];
            if (stripos($table_name, $slug) !== false || stripos($table_name, $prefix) !== false) {
                $found['tables'][] = $table_name;
            }
        }

        $post_types = get_post_types([], 'objects');
        foreach ($post_types as $pt) {
            if (stripos($pt->name, $slug) !== false || stripos($pt->name, $prefix) !== false) {
                $count = $wpdb->get_var(
                    $wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s", $pt->name)
                );
                if ($count > 0) {
                    $found['post_types'][] = $pt->name . ' (' . $count . ' ' . __('posts', 'plugin-usage-scanner') . ')';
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
                    $active_sites[] = $site_id;
                }
            }

            $is_active_anywhere = $is_network_active || !empty($active_sites);

            $db_footprint = false;
            if (!$is_active_anywhere) {
                $db_footprint = $this->plugin_has_db_footprint($plugin_file);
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

    public function get_all_plugins_sorted($report) {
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
            return new WP_Error('permission', __('You do not have permission.', 'plugin-usage-scanner'));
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
            return new WP_Error('not_found', __('Plugin not found.', 'plugin-usage-scanner'));
        }

        if (is_plugin_active_for_network($plugin_file)) {
            deactivate_plugins($plugin_file, false, true);
        }

        foreach ($this->sites as $site_id) {
            switch_to_blog($site_id);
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
            return new WP_Error('permission', __('You do not have permission.', 'plugin-usage-scanner'));
        }

        $footprint = $this->plugin_has_db_footprint($plugin_file);
        if (!$footprint) {
            return new WP_Error('no_data', __('No leftover data found for this plugin.', 'plugin-usage-scanner'));
        }

        $removed = [];

        foreach ($footprint['options'] as $opt) {
            $wpdb->delete($wpdb->options, ['option_name' => $opt]);
            $removed[] = __('Option', 'plugin-usage-scanner') . ': ' . $opt;
        }

        foreach ($footprint['tables'] as $table) {
            $wpdb->query("DROP TABLE IF EXISTS `{$table}`");
            $removed[] = __('Table', 'plugin-usage-scanner') . ': ' . $table;
        }

        foreach ($footprint['post_types'] as $pt_info) {
            $pt = explode(' ', $pt_info)[0];
            $wpdb->delete($wpdb->posts, ['post_type' => $pt]);
            $removed[] = __('Post Type', 'plugin-usage-scanner') . ': ' . $pt;
        }

        return $removed;
    }
}
