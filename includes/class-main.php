<?php
/**
 * Settings pages of Samybaxy's Hyperdrive
 *
 * @package SamybaxyHyperdrive
 */

if (!defined('ABSPATH')) {
    exit;
}

class SHYPDR_Main {

    /**
     * Add the hooks of the admin pages. SHYPDR_Runtime calls this in wp-admin only;
     * nothing else may load this class in a visitor's request.
     */
    public static function init() {
        $page = new self();
        add_action('admin_menu', [$page, 'register_admin_menu']);
        add_action('admin_init', [$page, 'register_settings']);
        add_action('admin_init', ['SHYPDR_Admin_Actions', 'handle_request']);
        add_action('admin_enqueue_scripts', [$page, 'enqueue_admin_assets']);
    }

    /**
     * Register admin menu
     */
    public function register_admin_menu() {
        add_options_page(
            'Samybaxy\'s Hyperdrive',
            'Samybaxy\'s Hyperdrive',
            'manage_options',
            'shypdr-settings',
            [$this, 'render_settings_page']
        );
    }

    /**
     * Register settings
     */
    public function register_settings() {
        foreach (['shypdr_enabled', 'shypdr_debug_enabled', 'shypdr_runtime_logging'] as $option) {
            register_setting('shypdr_settings', $option, [
                'type'              => 'integer',
                'sanitize_callback' => 'absint',
                'default'           => 0,
            ]);
        }
    }

    /**
     * Enqueue admin styles
     */
    public function enqueue_admin_assets($hook) {
        if ($hook !== 'settings_page_shypdr-settings') {
            return;
        }
        wp_enqueue_style('shypdr-admin', SHYPDR_URL . 'assets/css/admin-styles.css', [], SHYPDR_VERSION);
    }

    /**
     * Render settings page
     */
    public function render_settings_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Access denied', 'samybaxy-hyperdrive' ) );
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Tab parameter for display only, no action taken
        $active_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'settings';

        if ( 'scanner' === $active_tab ) {
            $this->render_essential_plugins_page();
            return;
        }

        if ( 'dependencies' === $active_tab ) {
            $this->render_dependencies_page();
            return;
        }

        if ( 'performance' === $active_tab ) {
            $this->render_performance_page();
            return;
        }

        $enabled        = (int) get_option('shypdr_enabled', 0);
        $debug_enabled  = (int) get_option('shypdr_debug_enabled', 0);
        $runtime_logging = (int) get_option('shypdr_runtime_logging', 0);
        $logs = SHYPDR_Runtime_Log::get_runtime_logs(20);
        $mu_loader_active = shypdr_is_mu_loader_active();
        $blocker = $mu_loader_active ? shypdr_get_filtering_blocker() : '';
        $cache_stats = SHYPDR_Requirements_Cache::get_stats();
        $index_status = SHYPDR_Requirements_Cache::get_index_status();
        $skipped_posts = SHYPDR_Scan_Guard::get_skipped_posts();
        $last_rebuild = (int) get_option('shypdr_last_rebuild_at', 0);
        $sitewide = SHYPDR_Requirements_Cache::get_sitewide_sources();

        require __DIR__ . '/views/settings.php';
    }

    /**
     * Render Essential Plugins management page
     */
    public function render_essential_plugins_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Access denied', 'samybaxy-hyperdrive' ) );
        }

        // Handle form submission
        if ( isset( $_POST['shypdr_save_essential'] ) && check_admin_referer( 'shypdr_essential_plugins', 'shypdr_essential_nonce' ) ) {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Only entries that match a restrictable plugin are kept
            $chosen = isset( $_POST['shypdr_essential'] ) && is_array( $_POST['shypdr_essential'] ) ? wp_unslash( $_POST['shypdr_essential'] ) : [];
            SHYPDR_Plugin_Scanner::save_essential_plugins(
                array_map( 'sanitize_text_field', array_filter( $chosen, 'is_string' ) ),
                array_map( 'strval', array_keys( SHYPDR_Plugin_Scanner::get_restrictable_candidates() ) )
            );

            echo '<div class="notice notice-success is-dismissible"><p><strong>' . esc_html__( 'Essential plugins updated. The change applies from the next page view.', 'samybaxy-hyperdrive' ) . '</strong></p></div>';
        }

        // Handle rescan
        if ( isset( $_POST['shypdr_rescan'] ) && check_admin_referer( 'shypdr_rescan_plugins', 'shypdr_rescan_nonce' ) ) {
            SHYPDR_Dependency_Detector::rebuild_dependency_map();
            SHYPDR_Plugin_Scanner::rebuild_restrictable_data();

            echo '<div class="notice notice-success is-dismissible"><p><strong>' . esc_html__( 'Plugin scan completed. Your choices below were kept.', 'samybaxy-hyperdrive' ) . '</strong></p></div>';
        }

        $candidates = [];
        if ( false === get_option( 'shypdr_restrictable_plugins', false ) || false === get_option( 'shypdr_dependency_map', false ) ) {
            // Nothing scanned yet. Queue a background scan rather than reading
            // every plugin's files here, which can 502 PHP-FPM on large sites.
            shypdr_schedule( 'shypdr_deferred_rebuild', 10 );
            echo '<div class="notice notice-info"><p><strong>' . esc_html__( 'Scan pending.', 'samybaxy-hyperdrive' ) . '</strong> ' . esc_html__( 'A background scan has been scheduled. Refresh this page in a minute to see results.', 'samybaxy-hyperdrive' ) . '</p></div>';
        } else {
            $candidates = SHYPDR_Plugin_Scanner::get_restrictable_candidates();
        }

        $names = [];
        foreach ( SHYPDR_Active_Plugins::get_paths() as $plugin_path ) {
            $slug = SHYPDR_Active_Plugins::get_slug( $plugin_path );
            if ( isset( $candidates[ $slug ] ) && file_exists( WP_PLUGIN_DIR . '/' . $plugin_path ) ) {
                $names[ $slug ] = get_plugin_data( WP_PLUGIN_DIR . '/' . $plugin_path, false, false )['Name'];
            }
        }

        $essential = SHYPDR_Plugin_Scanner::get_essential_plugins();
        $restrictable = SHYPDR_Requirements_Cache::get_restrictable_plugins();
        $always_loaded = empty( $candidates ) ? [] : SHYPDR_Plugin_Scanner::get_always_loaded();
        $unconfirmed = array_intersect( SHYPDR_Plugin_Scanner::get_unconfirmed_essential_plugins(), array_keys( $candidates ) );

        require __DIR__ . '/views/essential-plugins.php';
    }

    /**
     * Explain why a plugin is in the restrictable list.
     *
     * @param array $candidate Entry of SHYPDR_Plugin_Scanner::get_restrictable_candidates()
     * @param array $names Slug => plugin name
     * @return string
     */
    private function describe_restrictable_reason( $candidate, $names ) {
        $parent = $names[ $candidate['parent'] ] ?? $candidate['parent'];
        switch ( $candidate['reason'] ) {
            case 'ecosystem':
                return __( 'Large plugin that most pages do not need', 'samybaxy-hyperdrive' );
            case 'dependency':
                /* translators: %s: plugin name */
                return sprintf( __( 'Add-on that requires %s', 'samybaxy-hyperdrive' ), $parent );
            case 'name':
                /* translators: %s: plugin name */
                return sprintf( __( 'Its folder name marks it as an add-on of %s', 'samybaxy-hyperdrive' ), $parent );
            default:
                return __( 'Added by the shypdr_manual_restrictable option', 'samybaxy-hyperdrive' );
        }
    }

    /**
     * Render dependencies management page
     */
    public function render_dependencies_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Access denied', 'samybaxy-hyperdrive' ) );
        }

        // Handle rebuild request
        if ( isset( $_POST['shypdr_rebuild_dependencies'] ) && check_admin_referer( 'shypdr_rebuild_dependencies', 'shypdr_rebuild_deps_nonce' ) ) {
            $count = SHYPDR_Dependency_Detector::rebuild_dependency_map();
            echo '<div class="notice notice-success is-dismissible"><p><strong>' . esc_html__( 'Success!', 'samybaxy-hyperdrive' ) . '</strong> ';
            printf(
                /* translators: %d: number of plugins */
                esc_html__( 'Dependency map rebuilt. It holds %d plugins.', 'samybaxy-hyperdrive' ),
                absint( $count )
            );
            echo '</p></div>';
        }

        $dependency_map = SHYPDR_Dependency_Detector::get_dependency_map();
        $stats = SHYPDR_Dependency_Detector::get_stats();

        require __DIR__ . '/views/dependencies.php';
    }

    /**
     * Render the Performance Insights tab. Aggregates the rotated runtime
     * log file and surfaces per-URL-pattern reduction + median PHP time.
     * Admin-only; no runtime cost on the frontend.
     */
    public function render_performance_page() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Access denied', 'samybaxy-hyperdrive'));
        }

        $runtime_logging_on = (bool) get_option('shypdr_runtime_logging', false);
        $aggregates = SHYPDR_Runtime_Log::get_runtime_aggregates(2000);
        $overall = $aggregates['overall'];
        $patterns = $aggregates['patterns'];
        $no_savings = $aggregates['no_savings'];

        require __DIR__ . '/views/performance.php';
    }

    /**
     * Describe an entry of SHYPDR_Content_Analyzer::get_sitewide_sources()
     *
     * @param array $source ['type' => ..., 'name' => ...]
     * @return string Not escaped
     */
    private function describe_sitewide_source( $source ) {
        $name = $source['name'] ?? '';
        switch ( $source['type'] ?? '' ) {
            case 'theme':
                return __( 'Theme settings', 'samybaxy-hyperdrive' );
            case 'file':
                /* translators: %s: path of a PHP file */
                return sprintf( __( 'Theme file: %s', 'samybaxy-hyperdrive' ), $name );
            case 'jet':
                return __( 'JetThemeCore template assignments', 'samybaxy-hyperdrive' );
            case 'uncovered':
                return __( 'Templates of posts that did not fit in the index', 'samybaxy-hyperdrive' );
            case 'widget':
                /* translators: %s: widget ID */
                return sprintf( __( 'Widget: %s', 'samybaxy-hyperdrive' ), $name );
            case 'menu':
                /* translators: %s: menu item title */
                return sprintf( __( 'Menu item: %s', 'samybaxy-hyperdrive' ), $name );
            case 'part':
                /* translators: %s: template part name */
                return sprintf( __( 'Template part: %s', 'samybaxy-hyperdrive' ), $name );
            case 'pattern':
                /* translators: %s: block pattern name */
                return sprintf( __( 'Block pattern: %s', 'samybaxy-hyperdrive' ), $name );
            case 'query':
                /* translators: %s: name of a query saved in JetEngine */
                return sprintf( __( 'JetEngine query: %s', 'samybaxy-hyperdrive' ), $name );
            case 'wp_block':
                /* translators: %s: reusable block title */
                return sprintf( __( 'Reusable block: %s', 'samybaxy-hyperdrive' ), $name );
            case 'wp_navigation':
                /* translators: %s: navigation menu title */
                return sprintf( __( 'Navigation: %s', 'samybaxy-hyperdrive' ), $name );
            default:
                /* translators: %s: template title */
                return sprintf( __( 'Template: %s', 'samybaxy-hyperdrive' ), $name );
        }
    }
}
