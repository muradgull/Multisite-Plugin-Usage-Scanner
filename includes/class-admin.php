<?php
defined('ABSPATH') || exit;

class PUS_Admin {

    private $scanner;

    public function __construct() {
        $this->scanner = new PUS_Scanner();
        add_action('network_admin_menu', [$this, 'add_admin_menu']);
        add_action('admin_post_pus_uninstall', [$this, 'handle_uninstall']);
        add_action('admin_post_pus_remove_data', [$this, 'handle_remove_data']);
        add_action('admin_post_pus_scan', [$this, 'handle_scan']);
    }

    public function add_admin_menu() {
        add_menu_page(
            __('Multisite Plugin Usage Scanner', 'plugin-usage-scanner'),
            __('Plugin Usage', 'plugin-usage-scanner'),
            'manage_network_plugins',
            'plugin-usage-scanner',
            [$this, 'render_page'],
            'dashicons-search',
            75
        );
    }

    public function render_page() {
        $scan_result = get_transient('pus_scan_result');
        $message = get_transient('pus_message');
        $error = get_transient('pus_error');

        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Multisite Plugin Usage Scanner', 'plugin-usage-scanner'); ?></h1>
            <p><?php esc_html_e('Scan your multisite network to identify unused plugins and remove leftover database data safely.', 'plugin-usage-scanner'); ?></p>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-bottom:20px">
                <input type="hidden" name="action" value="pus_scan">
                <?php wp_nonce_field('pus_scan_action', 'pus_scan_nonce'); ?>
                <?php submit_button(__('Run Scan', 'plugin-usage-scanner'), 'primary', 'submit', false); ?>
            </form>

            <?php if ($message): ?>
                <div class="notice notice-success is-dismissible"><p><?php echo esc_html($message); ?></p></div>
                <?php delete_transient('pus_message'); ?>
            <?php endif; ?>
            <?php if ($error): ?>
                <div class="notice notice-error is-dismissible"><p><?php echo esc_html($error); ?></p></div>
                <?php delete_transient('pus_error'); ?>
            <?php endif; ?>

            <?php if ($scan_result): ?>
                <?php $this->render_report($scan_result); ?>
            <?php endif; ?>
        </div>
        <?php
    }

    private function render_report($report) {
        $sorted = $this->scanner->get_all_plugins_sorted($report);
        $total = count($sorted);
        $unused = 0;
        $has_data = 0;
        foreach ($sorted as $p) {
            if ($p['can_uninstall']) { $unused++; }
            if ($p['has_db_footprint']) { $has_data++; }
        }

        ?>
        <div style="margin-bottom:15px">
            <strong><?php echo esc_html($total); ?></strong> <?php esc_html_e('plugins total', 'plugin-usage-scanner'); ?> |
            <strong style="color:#46b450"><?php echo esc_html($unused); ?></strong> <?php esc_html_e('safely uninstallable', 'plugin-usage-scanner'); ?> |
            <strong style="color:#dba617"><?php echo esc_html($has_data); ?></strong> <?php esc_html_e('with leftover data', 'plugin-usage-scanner'); ?> |
            <strong style="color:#dc3232"><?php echo esc_html($total - $unused - $has_data); ?></strong> <?php esc_html_e('in use', 'plugin-usage-scanner'); ?>
        </div>

        <table class="wp-list-table widefat fixed striped">
            <thead>
                <tr>
                    <th><?php esc_html_e('Plugin', 'plugin-usage-scanner'); ?></th>
                    <th><?php esc_html_e('Version', 'plugin-usage-scanner'); ?></th>
                    <th><?php esc_html_e('Network', 'plugin-usage-scanner'); ?></th>
                    <th><?php esc_html_e('Sites', 'plugin-usage-scanner'); ?></th>
                    <th><?php esc_html_e('Leftover Data', 'plugin-usage-scanner'); ?></th>
                    <th><?php esc_html_e('Status', 'plugin-usage-scanner'); ?></th>
                    <th><?php esc_html_e('Actions', 'plugin-usage-scanner'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($sorted as $plugin_file => $info): ?>
                    <tr>
                        <td><strong><?php echo esc_html($info['name']); ?></strong></td>
                        <td><?php echo esc_html($info['version']); ?></td>
                        <td><?php echo $info['network_active'] ? '<span class="dashicons dashicons-yes" style="color:#46b450"></span>' : '<span class="dashicons dashicons-no" style="color:#ccc"></span>'; ?></td>
                        <td><?php echo esc_html($info['active_sites_count'] . ' / ' . $info['total_sites']); ?></td>
                        <td>
                            <?php if ($info['has_db_footprint'] && is_array($info['db_footprint'])): ?>
                                <a href="#" onclick="jQuery(this).next().toggle();return false;" style="color:#dba617">
                                    <?php esc_html_e('View Data', 'plugin-usage-scanner'); ?>
                                </a>
                                <div style="display:none;margin-top:5px;font-size:12px;color:#666;">
                                    <?php if (!empty($info['db_footprint']['options'])): ?>
                                        <strong><?php esc_html_e('Options:', 'plugin-usage-scanner'); ?></strong>
                                        <?php echo esc_html(implode(', ', $info['db_footprint']['options'])); ?><br>
                                    <?php endif; ?>
                                    <?php if (!empty($info['db_footprint']['tables'])): ?>
                                        <strong><?php esc_html_e('Tables:', 'plugin-usage-scanner'); ?></strong>
                                        <?php echo esc_html(implode(', ', $info['db_footprint']['tables'])); ?><br>
                                    <?php endif; ?>
                                    <?php if (!empty($info['db_footprint']['post_types'])): ?>
                                        <strong><?php esc_html_e('Post Types:', 'plugin-usage-scanner'); ?></strong>
                                        <?php echo esc_html(implode(', ', $info['db_footprint']['post_types'])); ?>
                                    <?php endif; ?>
                                </div>
                            <?php else: ?>
                                <span style="color:#ccc">—</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($info['can_uninstall']): ?>
                                <span style="color:#46b450;font-weight:bold"><?php esc_html_e('Unused', 'plugin-usage-scanner'); ?></span>
                            <?php elseif ($info['has_db_footprint']): ?>
                                <span style="color:#dba617;font-weight:bold"><?php esc_html_e('Has Data', 'plugin-usage-scanner'); ?></span>
                            <?php elseif ($info['is_active']): ?>
                                <span style="color:#2271b1;font-weight:bold"><?php esc_html_e('In Use', 'plugin-usage-scanner'); ?></span>
                            <?php endif; ?>
                        </td>
                        <td style="white-space:nowrap">
                            <?php if ($info['can_uninstall']): ?>
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline" onsubmit="return confirm('<?php echo esc_js(sprintf(__('Uninstall "%s"?', 'plugin-usage-scanner'), $info['name'])); ?>')">
                                    <input type="hidden" name="action" value="pus_uninstall">
                                    <input type="hidden" name="plugin_file" value="<?php echo esc_attr($plugin_file); ?>">
                                    <?php wp_nonce_field('pus_uninstall_action', 'pus_uninstall_nonce'); ?>
                                    <?php submit_button(__('Uninstall', 'plugin-usage-scanner'), 'delete', 'submit', false); ?>
                                </form>
                            <?php elseif ($info['has_db_footprint']): ?>
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline" onsubmit="return confirm('<?php echo esc_js(sprintf(
                                    __('WARNING: Backup recommended!\n\nThis will permanently delete all leftover data for "%s":\n- Options\n- Database tables\n- Post type entries\n\nThis action cannot be undone! Continue?', 'plugin-usage-scanner'),
                                    $info['name']
                                )); ?>')">
                                    <input type="hidden" name="action" value="pus_remove_data">
                                    <input type="hidden" name="plugin_file" value="<?php echo esc_attr($plugin_file); ?>">
                                    <?php wp_nonce_field('pus_remove_data_action', 'pus_remove_data_nonce'); ?>
                                    <?php submit_button(__('Remove Data', 'plugin-usage-scanner'), 'delete', 'submit', false); ?>
                                </form>
                            <?php else: ?>
                                <span style="color:#999">—</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php
    }

    public function handle_scan() {
        if (!wp_verify_nonce($_POST['pus_scan_nonce'], 'pus_scan_action')) {
            wp_die(__('Security check failed.', 'plugin-usage-scanner'));
        }
        if (!current_user_can('manage_network_plugins')) {
            wp_die(__('Insufficient permissions.', 'plugin-usage-scanner'));
        }

        $result = $this->scanner->scan();
        set_transient('pus_scan_result', $result, HOUR_IN_SECONDS);
        set_transient('pus_message', __('Scan completed successfully.', 'plugin-usage-scanner'), 30);

        wp_safe_redirect(network_admin_url('admin.php?page=plugin-usage-scanner'));
        exit;
    }

    public function handle_uninstall() {
        if (!wp_verify_nonce($_POST['pus_uninstall_nonce'], 'pus_uninstall_action')) {
            wp_die(__('Security check failed.', 'plugin-usage-scanner'));
        }
        if (!current_user_can('manage_network_plugins')) {
            wp_die(__('Insufficient permissions.', 'plugin-usage-scanner'));
        }
        if (empty($_POST['plugin_file'])) {
            wp_die(__('No plugin specified.', 'plugin-usage-scanner'));
        }

        $plugin_file = sanitize_text_field(wp_unslash($_POST['plugin_file']));
        $result = $this->scanner->uninstall_plugin($plugin_file);

        if (is_wp_error($result)) {
            set_transient('pus_error', $result->get_error_message(), 30);
        } else {
            delete_transient('pus_scan_result');
            set_transient('pus_message', __('Plugin uninstalled successfully.', 'plugin-usage-scanner'), 30);
        }

        wp_safe_redirect(network_admin_url('admin.php?page=plugin-usage-scanner'));
        exit;
    }

    public function handle_remove_data() {
        if (!wp_verify_nonce($_POST['pus_remove_data_nonce'], 'pus_remove_data_action')) {
            wp_die(__('Security check failed.', 'plugin-usage-scanner'));
        }
        if (!current_user_can('manage_network_plugins')) {
            wp_die(__('Insufficient permissions.', 'plugin-usage-scanner'));
        }
        if (empty($_POST['plugin_file'])) {
            wp_die(__('No plugin specified.', 'plugin-usage-scanner'));
        }

        $plugin_file = sanitize_text_field(wp_unslash($_POST['plugin_file']));
        $result = $this->scanner->remove_db_footprint($plugin_file);

        if (is_wp_error($result)) {
            set_transient('pus_error', $result->get_error_message(), 30);
        } else {
            delete_transient('pus_scan_result');
            set_transient('pus_message', __('Leftover data removed successfully. Always verify your database backup!', 'plugin-usage-scanner'), 30);
        }

        wp_safe_redirect(network_admin_url('admin.php?page=plugin-usage-scanner'));
        exit;
    }
}
