<?php
/**
 * Removes everything Samybaxy's Hyperdrive has stored. Core includes this file when
 * the plugin is deleted; the plugin itself is not loaded then.
 *
 * @package SamybaxyHyperdrive
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

/**
 * Clean up the current site.
 */
function shypdr_uninstall_site() {
    global $wpdb;

    foreach (['shypdr_deferred_initial_scan', 'shypdr_deferred_rebuild', 'shypdr_rebuild_sitewide', 'shypdr_refresh_sitewide',
        'shypdr_continue_index', 'shypdr_periodic_rebuild', 'shypdr_make_rewrite_rules', 'shypdr_check_queries'] as $hook) {
        if (wp_next_scheduled($hook)) {
            wp_clear_scheduled_hook($hook);
        }
    }

    // Transients are in the object cache, if there is one, and in the options otherwise
    foreach (['shypdr_logs', 'shypdr_safety_net_last_attempt', 'shypdr_last_manual_rebuild', 'shypdr_mu_update_attempt'] as $transient) {
        delete_transient($transient);
    }

    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Names of options of every version; delete_option() then clears the caches
    $options = $wpdb->get_col(
        "SELECT option_name FROM {$wpdb->options}
         WHERE option_name LIKE 'shypdr\\_%' OR option_name LIKE '\\_transient\\_shypdr\\_%' OR option_name LIKE '\\_transient\\_timeout\\_shypdr\\_%'"
    );
    foreach ($options as $option) {
        delete_option($option);
    }
    $wpdb->query(
        "DELETE FROM {$wpdb->postmeta}
         WHERE meta_key IN ('_shypdr_required_plugins', '_shypdr_cache_time', '_shypdr_analyzed_at', '_shypdr_analyzed_modified', '_shypdr_analyzed_hash')"
    );
    // phpcs:enable

    $upload_dir = wp_upload_dir(null, false);
    $log_dir = empty($upload_dir['error']) ? trailingslashit($upload_dir['basedir']) . 'shypdr-logs' : '';
    if ($log_dir !== '' && is_dir($log_dir)) {
        foreach (scandir($log_dir) ?: [] as $name) {
            if (preg_match('/^(runtime(-.*)?\.log(\.1)?|\.htaccess|index\.html|index\.php|web\.config)$/', $name)) {
                @unlink($log_dir . '/' . $name);
            }
        }
        @rmdir($log_dir);
    }
}

/**
 * Clean up every site. On a large network that can take longer than one request may:
 * the time is limited then, and what is left are options that nothing reads.
 */
function shypdr_uninstall() {
    // The file belongs to the whole installation
    $loader = WPMU_PLUGIN_DIR . '/shypdr-mu-loader.php';
    if (file_exists($loader)) {
        wp_delete_file($loader);
    }

    if (!is_multisite()) {
        shypdr_uninstall_site();
        return;
    }

    $deadline = defined('WP_CLI') && WP_CLI ? INF : microtime(true) + 25;
    for ($offset = 0; ; $offset += 100) {
        $site_ids = get_sites(['fields' => 'ids', 'number' => 100, 'offset' => $offset]);
        foreach ($site_ids as $site_id) {
            if (microtime(true) >= $deadline) {
                return;
            }
            switch_to_blog($site_id);
            shypdr_uninstall_site();
            restore_current_blog();
        }
        if (count($site_ids) < 100) {
            return;
        }
    }
}

shypdr_uninstall();
