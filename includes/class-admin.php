<?php
defined('ABSPATH') || exit;

class MUD_Admin {

    private $scanner;

    public function __construct() {
        $this->scanner = new MUD_Scanner();
        add_action('network_admin_menu', [$this, 'add_admin_menu']);
        add_action('admin_post_mud_uninstall', [$this, 'handle_uninstall']);
        add_action('admin_post_mud_remove_data', [$this, 'handle_remove_data']);
        add_action('admin_post_mud_scan', [$this, 'handle_scan']);
    }

    public function add_admin_menu() {
        add_menu_page(
            esc_html__('Multisite Usage Detector', 'multisite-usage-detector'),
            esc_html__('Usage Detector', 'multisite-usage-detector'),
            'manage_network_plugins',
            'multisite-usage-detector',
            [$this, 'render_page'],
            'dashicons-search',
            75
        );
    }

    public function render_page() {
        if (!current_user_can('manage_network_plugins')) {
            wp_die(esc_html__('You do not have sufficient permissions.', 'multisite-usage-detector'));
        }

        $scan_result = get_transient('mud_scan_result');
        $message     = get_transient('mud_message');
        $error       = get_transient('mud_error');
        ?>
        <div class="wrap">
            <h1><?php echo esc_html__('Multisite Usage Detector', 'multisite-usage-detector'); ?></h1>
            <p><?php echo esc_html__('Scan your multisite network to identify unused plugins and remove leftover database data safely.', 'multisite-usage-detector'); ?></p>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-bottom:20px">
                <input type="hidden" name="action" value="mud_scan">
                <?php wp_nonce_field('mud_scan_action', 'mud_scan_nonce'); ?>
                <?php submit_button(esc_html__('Run Scan', 'multisite-usage-detector'), 'primary', 'submit', false); ?>
            </form>

            <?php if ($message): ?>
                <div class="notice notice-success is-dismissible"><p><?php echo esc_html($message); ?></p></div>
                <?php delete_transient('mud_message'); ?>
            <?php endif; ?>
            <?php if ($error): ?>
                <div class="notice notice-error is-dismissible"><p><?php echo esc_html($error); ?></p></div>
                <?php delete_transient('mud_error'); ?>
            <?php endif; ?>

            <?php if ($scan_result): ?>
                <?php $this->render_report($scan_result); ?>
            <?php endif; ?>
        </div>
        <?php
    }

    private function render_report($report) {
        $sorted   = $this->scanner->get_plugins_sorted($report);
        $total    = count($sorted);
        $unused   = 0;
        $has_data = 0;

        foreach ($sorted as $p) {
            if ($p['can_uninstall']) { $unused++; }
            if ($p['has_db_footprint']) { $has_data++; }
        }

        $in_use = $total - $unused - $has_data;
        ?>
        <div style="margin-bottom:15px">
            <strong><?php echo (int) $total; ?></strong>
            <?php esc_html_e('total', 'multisite-usage-detector'); ?> |
            <strong style="color:#46b450"><?php echo (int) $unused; ?></strong>
            <?php esc_html_e('safely uninstallable', 'multisite-usage-detector'); ?> |
            <strong style="color:#dba617"><?php echo (int) $has_data; ?></strong>
            <?php esc_html_e('with leftover data', 'multisite-usage-detector'); ?> |
            <strong style="color:#dc3232"><?php echo (int) $in_use; ?></strong>
            <?php esc_html_e('in use', 'multisite-usage-detector'); ?>
        </div>

        <table class="wp-list-table widefat fixed striped">
            <thead>
                <tr>
                    <th><?php esc_html_e('Plugin', 'multisite-usage-detector'); ?></th>
                    <th><?php esc_html_e('Version', 'multisite-usage-detector'); ?></th>
                    <th><?php esc_html_e('Network', 'multisite-usage-detector'); ?></th>
                    <th><?php esc_html_e('Sites', 'multisite-usage-detector'); ?></th>
                    <th><?php esc_html_e('Leftover Data', 'multisite-usage-detector'); ?></th>
                    <th><?php esc_html_e('Status', 'multisite-usage-detector'); ?></th>
                    <th><?php esc_html_e('Actions', 'multisite-usage-detector'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($sorted as $plugin_file => $info): ?>
                    <tr>
                        <td><strong><?php echo esc_html($info['name']); ?></strong></td>
                        <td><?php echo esc_html($info['version']); ?></td>
                        <td>
                            <?php if ($info['network_active']): ?>
                                <span class="dashicons dashicons-yes" style="color:#46b450"></span>
                            <?php else: ?>
                                <span class="dashicons dashicons-no" style="color:#ccc"></span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo esc_html($info['active_sites_count'] . ' / ' . $info['total_sites']); ?></td>
                        <td>
                            <?php if ($info['has_db_footprint'] && is_array($info['db_footprint'])): ?>
                                <a href="#" onclick="jQuery(this).next().toggle();return false;" style="color:#dba617">
                                    <?php esc_html_e('View Data', 'multisite-usage-detector'); ?>
                                </a>
                                <div style="display:none;margin-top:5px;font-size:12px;color:#666;">
                                    <?php if (!empty($info['db_footprint']['options'])): ?>
                                        <strong><?php esc_html_e('Options:', 'multisite-usage-detector'); ?></strong>
                                        <?php echo esc_html(implode(', ', $info['db_footprint']['options'])); ?><br>
                                    <?php endif; ?>
                                    <?php if (!empty($info['db_footprint']['tables'])): ?>
                                        <strong><?php esc_html_e('Tables:', 'multisite-usage-detector'); ?></strong>
                                        <?php echo esc_html(implode(', ', $info['db_footprint']['tables'])); ?><br>
                                    <?php endif; ?>
                                    <?php if (!empty($info['db_footprint']['post_types'])): ?>
                                        <strong><?php esc_html_e('Post Types:', 'multisite-usage-detector'); ?></strong>
                                        <?php echo esc_html(implode(', ', $info['db_footprint']['post_types'])); ?>
                                    <?php endif; ?>
                                </div>
                            <?php else: ?>
                                <span style="color:#ccc">—</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($info['can_uninstall']): ?>
                                <span style="color:#46b450;font-weight:bold"><?php esc_html_e('Unused', 'multisite-usage-detector'); ?></span>
                            <?php elseif ($info['has_db_footprint']): ?>
                                <span style="color:#dba617;font-weight:bold"><?php esc_html_e('Has Data', 'multisite-usage-detector'); ?></span>
                            <?php elseif ($info['is_active']): ?>
                                <span style="color:#2271b1;font-weight:bold"><?php esc_html_e('In Use', 'multisite-usage-detector'); ?></span>
                            <?php endif; ?>
                        </td>
                        <td style="white-space:nowrap">
                            <?php if ($info['can_uninstall']): ?>
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline">
                                    <input type="hidden" name="action" value="mud_uninstall">
                                    <input type="hidden" name="plugin_file" value="<?php echo esc_attr($plugin_file); ?>">
                                    <?php wp_nonce_field('mud_uninstall_action', 'mud_uninstall_nonce'); ?>
                                    <?php submit_button(
                                        esc_html__('Uninstall', 'multisite-usage-detector'),
                                        'delete',
                                        'submit',
                                        false,
                                        ['onclick' => 'return confirm(\'' . esc_js(sprintf(
                                            /* translators: %s: plugin name */
                                            __('Uninstall "%s"?', 'multisite-usage-detector'),
                                            $info['name']
                                        )) . '\')']
                                    ); ?>
                                </form>
                            <?php elseif ($info['has_db_footprint']): ?>
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline">
                                    <input type="hidden" name="action" value="mud_remove_data">
                                    <input type="hidden" name="plugin_file" value="<?php echo esc_attr($plugin_file); ?>">
                                    <?php wp_nonce_field('mud_remove_data_action', 'mud_remove_data_nonce'); ?>
                                    <?php submit_button(
                                        esc_html__('Remove Data', 'multisite-usage-detector'),
                                        'delete',
                                        'submit',
                                        false,
                                        ['onclick' => 'return confirm(\'' . esc_js(sprintf(
                                            /* translators: %s: plugin name */
                                            __('WARNING: Backup recommended!\\n\\nThis will permanently delete all leftover data for "%s":\\n- Options\\n- Database tables\\n- Post type entries\\n\\nThis action cannot be undone! Continue?', 'multisite-usage-detector'),
                                            $info['name']
                                        )) . '\')']
                                    ); ?>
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
        if (!isset($_POST['mud_scan_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['mud_scan_nonce'])), 'mud_scan_action')) {
            wp_die(esc_html__('Security check failed.', 'multisite-usage-detector'));
        }
        if (!current_user_can('manage_network_plugins')) {
            wp_die(esc_html__('Insufficient permissions.', 'multisite-usage-detector'));
        }

        $result = $this->scanner->scan();
        set_transient('mud_scan_result', $result, HOUR_IN_SECONDS);
        set_transient('mud_message', __('Scan completed successfully.', 'multisite-usage-detector'), 30);

        wp_safe_redirect(network_admin_url('admin.php?page=multisite-usage-detector'));
        exit;
    }

    public function handle_uninstall() {
        if (!isset($_POST['mud_uninstall_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['mud_uninstall_nonce'])), 'mud_uninstall_action')) {
            wp_die(esc_html__('Security check failed.', 'multisite-usage-detector'));
        }
        if (!current_user_can('manage_network_plugins')) {
            wp_die(esc_html__('Insufficient permissions.', 'multisite-usage-detector'));
        }
        if (empty($_POST['plugin_file'])) {
            wp_die(esc_html__('No plugin specified.', 'multisite-usage-detector'));
        }

        $plugin_file = sanitize_text_field(wp_unslash($_POST['plugin_file']));
        $result = $this->scanner->uninstall_plugin($plugin_file);

        if (is_wp_error($result)) {
            set_transient('mud_error', $result->get_error_message(), 30);
        } else {
            delete_transient('mud_scan_result');
            set_transient('mud_message', __('Plugin uninstalled successfully.', 'multisite-usage-detector'), 30);
        }

        wp_safe_redirect(network_admin_url('admin.php?page=multisite-usage-detector'));
        exit;
    }

    public function handle_remove_data() {
        if (!isset($_POST['mud_remove_data_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['mud_remove_data_nonce'])), 'mud_remove_data_action')) {
            wp_die(esc_html__('Security check failed.', 'multisite-usage-detector'));
        }
        if (!current_user_can('manage_network_plugins')) {
            wp_die(esc_html__('Insufficient permissions.', 'multisite-usage-detector'));
        }
        if (empty($_POST['plugin_file'])) {
            wp_die(esc_html__('No plugin specified.', 'multisite-usage-detector'));
        }

        $plugin_file = sanitize_text_field(wp_unslash($_POST['plugin_file']));
        $result = $this->scanner->remove_db_footprint($plugin_file);

        if (is_wp_error($result)) {
            set_transient('mud_error', $result->get_error_message(), 30);
        } else {
            delete_transient('mud_scan_result');
            set_transient(
                'mud_message',
                __('Leftover data removed successfully. Always verify your database backup!', 'multisite-usage-detector'),
                30
            );
        }

        wp_safe_redirect(network_admin_url('admin.php?page=multisite-usage-detector'));
        exit;
    }
}
