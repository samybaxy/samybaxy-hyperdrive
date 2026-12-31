<?php
/**
 * The buttons on the settings pages that are not part of a settings form
 *
 * @package SamybaxyHyperdrive
 */

if (!defined('ABSPATH')) {
    exit;
}

class SHYPDR_Admin_Actions {

    /**
     * Run the action that a button has sent, if there is one.
     */
    public static function handle_request() {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only picks the action, which then calls verify()
        $action = isset( $_POST['shypdr_action'] ) ? sanitize_text_field( wp_unslash( $_POST['shypdr_action'] ) ) : '';

        if ( 'clear_logs' === $action ) {
            self::clear_performance_logs();
        } elseif ( 'rebuild_all' === $action ) {
            self::rebuild_all_caches();
        } elseif ( 'clear_caches' === $action ) {
            self::clear_all_rebuild_caches();
        }
    }

    /**
     * Stop unless the request comes from a button of ours and from an administrator.
     *
     * @param string $action Name of the action; the nonce and its field are named after it
     */
    private static function verify( $action ) {
        $field = "shypdr_{$action}_nonce";
        if ( ! isset( $_POST[ $field ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ $field ] ) ), "shypdr_{$action}_action" ) ) {
            wp_die( esc_html__( 'Security check failed', 'samybaxy-hyperdrive' ) );
        }
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Access denied', 'samybaxy-hyperdrive' ) );
        }
    }

    /**
     * Go back to the settings page, so that a reload does not repeat the action.
     *
     * @param string $key   Query variable that makes the page show a notice
     * @param mixed  $value Its value
     */
    private static function redirect( $key, $value ) {
        wp_safe_redirect( add_query_arg( $key, $value, admin_url( 'options-general.php?page=shypdr-settings' ) ) );
        exit;
    }

    /**
     * Delete everything that a rebuild makes, so that the next one starts from nothing.
     * Settings stay. Until then every plugin loads on every page.
     *
     * @since 6.1.9
     */
    public static function clear_all_rebuild_caches() {
        self::verify( 'clear_caches' );

        $cleared = [
            'shypdr_url_requirements',
            'shypdr_sitewide_plugins',
            'shypdr_sitewide_sources',
            'shypdr_menu_links',
            'shypdr_dependency_map',
            'shypdr_code_mentions',
            'shypdr_circular_dependencies',
            'shypdr_restrictable_plugins',
            'shypdr_restriction_rules',
            'shypdr_mu_payload',
            'shypdr_last_rebuild_at',
            'shypdr_data_version',
            'shypdr_index_status',
            'shypdr_index_build',
            'shypdr_uncovered_plugins',
            'shypdr_scan_failures',
            'shypdr_theme_files',
        ];
        foreach ( $cleared as $option ) {
            delete_option( $option );
        }
        SHYPDR_Scan_Guard::flush();
        // Without one, the MU-loader looks for six other options on every page view
        SHYPDR_Mu_Payload::write();

        SHYPDR_Requirements_Cache::delete_post_meta();

        self::redirect( 'shypdr_caches_cleared', count( $cleared ) );
    }

    /**
     * Run every Hyperdrive rebuild now. Triggered from the "Rebuild Now" button
     * on the settings page, for hosts where WP-Cron is unreliable (most notably
     * WP Engine Alternate Cron). Only an index that takes longer than one request
     * allows is finished by cron.
     *
     * @since 6.1.8
     */
    public static function rebuild_all_caches() {
        self::verify( 'rebuild_all' );

        set_transient( 'shypdr_last_manual_rebuild', shypdr_run_full_rebuild( true ), 120 );

        self::redirect( 'shypdr_manual_rebuild', '1' );
    }

    /**
     * Clear performance logs
     */
    public static function clear_performance_logs() {
        self::verify( 'clear_logs' );

        shypdr_delete_runtime_logs();

        self::redirect( 'shypdr_logs_cleared', '1' );
    }
}
