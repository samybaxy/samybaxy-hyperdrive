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
        add_action('admin_init', [$page, 'handle_clear_logs_request']);
        add_action('admin_enqueue_scripts', [$page, 'enqueue_admin_assets']);
    }

    /**
     * Read the most recent log entries from the runtime log file.
     *
     * @param int $limit Maximum entries to return.
     * @return array Decoded log entries, newest first.
     */
    public static function get_runtime_logs($limit = 20) {
        $log_file = SHYPDR_Runtime::ensure_runtime_log_file();
        if (!$log_file) {
            return [];
        }

        // The file is moved to .log.1 when it is full; the entries before that are there
        $lines = [];
        foreach ([$log_file, $log_file . '.1'] as $file) {
            if (count($lines) < $limit && file_exists($file)) {
                $lines = array_merge(@file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [], $lines);
            }
        }

        $lines = array_slice($lines, -$limit);
        $entries = [];
        foreach (array_reverse($lines) as $line) {
            $decoded = json_decode($line, true);
            if (is_array($decoded)) {
                $entries[] = $decoded;
            }
        }
        return $entries;
    }

    /**
     * Read up to $limit log entries and aggregate them by URL pattern.
     *
     * Patterns collapse the third path segment onward to '*' so that
     * /shop/product/abc, /shop/product/def, etc. roll up to
     * /shop/product/* in the report.
     *
     * @param int $limit Maximum log entries to scan.
     * @return array {
     *     overall:  ['samples', 'median_reduction', 'median_elapsed_ms',
     *                'median_loaded', 'median_total'],
     *     patterns: list of ['pattern', 'samples', 'median_reduction',
     *                'median_elapsed_ms', 'median_loaded', 'median_total',
     *                'sample_url', 'last_seen'],
     *     no_savings: list of patterns whose median_reduction is 0%
     * }
     */
    public static function get_runtime_aggregates($limit = 2000) {
        $entries = self::get_runtime_logs($limit);
        if (empty($entries)) {
            return [
                'overall'    => [],
                'patterns'   => [],
                'no_savings' => [],
            ];
        }

        $all_reduction = [];
        $all_elapsed = [];
        $all_loaded = [];
        $all_total = [];
        $by_pattern = [];

        foreach ($entries as $entry) {
            $reduction = isset($entry['reduction_percent'])
                ? (float) rtrim($entry['reduction_percent'], '%')
                : 0.0;
            $elapsed = isset($entry['elapsed_ms']) ? (int) $entry['elapsed_ms'] : null;
            $loaded = isset($entry['plugins_loaded']) ? (int) $entry['plugins_loaded'] : 0;
            $total = isset($entry['total_plugins']) ? (int) $entry['total_plugins'] : 0;
            $url = $entry['url'] ?? '';
            $pattern = self::url_to_pattern($url);

            $all_reduction[] = $reduction;
            if ($elapsed !== null) {
                $all_elapsed[] = $elapsed;
            }
            $all_loaded[] = $loaded;
            $all_total[] = $total;

            if (!isset($by_pattern[$pattern])) {
                $by_pattern[$pattern] = [
                    'pattern'    => $pattern,
                    'reduction'  => [],
                    'elapsed'    => [],
                    'loaded'     => [],
                    'total'      => [],
                    'sample_url' => $url,
                    'last_seen'  => $entry['timestamp'] ?? '',
                ];
            }
            $by_pattern[$pattern]['reduction'][] = $reduction;
            if ($elapsed !== null) {
                $by_pattern[$pattern]['elapsed'][] = $elapsed;
            }
            $by_pattern[$pattern]['loaded'][] = $loaded;
            $by_pattern[$pattern]['total'][] = $total;

            // Keep the most-recent timestamp (entries are newest-first).
            if (empty($by_pattern[$pattern]['last_seen']) && !empty($entry['timestamp'])) {
                $by_pattern[$pattern]['last_seen'] = $entry['timestamp'];
            }
        }

        $patterns = [];
        foreach ($by_pattern as $row) {
            $patterns[] = [
                'pattern'           => $row['pattern'],
                'samples'           => count($row['reduction']),
                'median_reduction'  => self::median($row['reduction']),
                'median_elapsed_ms' => empty($row['elapsed']) ? null : self::median($row['elapsed']),
                'median_loaded'     => self::median($row['loaded']),
                'median_total'      => self::median($row['total']),
                'sample_url'        => $row['sample_url'],
                'last_seen'         => $row['last_seen'],
            ];
        }

        usort($patterns, function ($a, $b) {
            return $b['samples'] <=> $a['samples'];
        });

        $no_savings = array_values(array_filter($patterns, function ($p) {
            return $p['median_reduction'] <= 0 && $p['samples'] >= 3;
        }));

        return [
            'overall' => [
                'samples'           => count($entries),
                'median_reduction'  => self::median($all_reduction),
                'median_elapsed_ms' => empty($all_elapsed) ? null : self::median($all_elapsed),
                'median_loaded'     => self::median($all_loaded),
                'median_total'      => self::median($all_total),
            ],
            'patterns'   => $patterns,
            'no_savings' => $no_savings,
        ];
    }

    /**
     * Collapse a request URI into a roll-up pattern. Drops the query
     * string and replaces the third path segment onward with '*'.
     */
    private static function url_to_pattern($url) {
        if (empty($url) || !is_string($url)) {
            return '/';
        }

        $path = parse_url($url, PHP_URL_PATH);
        if (!$path) {
            return '/';
        }

        $segments = array_values(array_filter(explode('/', $path), 'strlen'));
        if (count($segments) === 0) {
            return '/';
        }
        if (count($segments) <= 2) {
            return '/' . implode('/', $segments);
        }
        return '/' . $segments[0] . '/' . $segments[1] . '/*';
    }

    /**
     * Median of a numeric array. Returns 0 for empty input.
     */
    private static function median(array $values) {
        $values = array_values(array_filter($values, function ($v) {
            return $v !== null;
        }));
        $count = count($values);
        if ($count === 0) {
            return 0;
        }
        sort($values);
        $mid = (int) floor($count / 2);
        if ($count % 2) {
            return $values[$mid];
        }
        return ($values[$mid - 1] + $values[$mid]) / 2;
    }

    /**
     * List the restrictable plugins that load on every page, and why.
     */
    private function render_sitewide_plugins() {
        ?>
        <h3><?php esc_html_e( 'Loaded on every page', 'samybaxy-hyperdrive' ); ?></h3>
        <?php
        $sitewide = SHYPDR_Requirements_Cache::get_sitewide_sources();
        if ( empty( $sitewide ) ) {
            echo '<p>' . esc_html__( 'No plugin has to load on every page because of a header, footer, widget or menu.', 'samybaxy-hyperdrive' ) . '</p>';
            return;
        }
        ?>
        <p><?php esc_html_e( 'These plugins could be unloaded from pages that do not need them, but something that can appear on any page uses them:', 'samybaxy-hyperdrive' ); ?></p>
        <table class="widefat striped shypdr-sitewide">
            <thead>
                <tr>
                    <th><?php esc_html_e( 'Plugin', 'samybaxy-hyperdrive' ); ?></th>
                    <th><?php esc_html_e( 'Used by', 'samybaxy-hyperdrive' ); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ( $sitewide as $slug => $sources ) : ?>
                    <tr>
                        <td><code><?php echo esc_html( $slug ); ?></code></td>
                        <td>
                            <?php
                            if ( empty( $sources ) ) {
                                esc_html_e( 'Added by code (shypdr_sitewide_plugins filter)', 'samybaxy-hyperdrive' );
                            }
                            foreach ( $sources as $source ) {
                                $text = $this->describe_sitewide_source( $source );
                                if ( ! empty( $source['in'] ) ) {
                                    /* translators: 1: where a plugin is used, for example "Reusable block: Promo", 2: what contains it, for example "Widget: block-2" */
                                    $text = sprintf( __( '%1$s (in %2$s)', 'samybaxy-hyperdrive' ), $text, $this->describe_sitewide_source( $source['in'] ) );
                                }
                                echo '<div>' . esc_html( $text ) . '</div>';
                            }
                            ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php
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

    /**
     * NOTE: Dependency map is now auto-detected by SHYPDR_Dependency_Detector
     *
     * The dependency map is no longer hardcoded. Instead, it is:
     * 1. Automatically detected by scanning plugin headers and code
     * 2. Stored in database option 'shypdr_dependency_map'
     * 3. Rebuilt on plugin activation/deactivation
     * 4. Can be customized via filter: apply_filters('shypdr_dependency_map', $map)
     *
     * To add custom dependencies programmatically:
     *
     * add_filter('shypdr_dependency_map', function($map) {
     *     $map['my-plugin'] = [
     *         'depends_on' => ['parent-plugin'],
     *         'plugins_depending' => []
     *     ];
     *     return $map;
     * });
     *
     * Or use the admin UI: Settings → Samybaxy's Hyperdrive → Dependencies
     */

    /**
     * Handle clear logs request
     */
    public function handle_clear_logs_request() {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verification handled in called methods based on action type
        if (!isset($_POST['shypdr_action'])) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verification handled in called methods based on action type
        $action = sanitize_text_field( wp_unslash( $_POST['shypdr_action'] ) );

        if ( 'clear_logs' === $action ) {
            $this->clear_performance_logs();
        }

        if ( 'rebuild_cache' === $action ) {
            $this->rebuild_requirements_cache();
        }

        if ( 'rebuild_all' === $action ) {
            $this->rebuild_all_caches();
        }

        if ( 'clear_caches' === $action ) {
            $this->clear_all_rebuild_caches();
        }
    }

    /**
     * Wipe every Hyperdrive-built data source to zero so the next Rebuild
     * Now starts from a clean slate. Used as a "prove the rebuild really
     * ran" diagnostic: clear → reload (counters read 0) → Rebuild Now →
     * counters read N. Without this, a stamped timestamp could lie about
     * whether the rebuild actually changed the underlying data.
     *
     * Wipes: lookup table, sitewide plugins, dependency map, restrictable
     * set, restriction rules, MU payload, rebuild timestamp, plus the
     * URL-detection and content-scan transients owned by Detection_Cache.
     * Leaves user settings (shypdr_enabled, debug, runtime_logging) and
     * post-meta debounce markers alone — those aren't rebuild artefacts.
     *
     * @since 6.1.9
     */
    public function clear_all_rebuild_caches() {
        if ( ! isset( $_POST['shypdr_clear_caches_nonce'] )
            || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['shypdr_clear_caches_nonce'] ) ), 'shypdr_clear_caches_action' ) ) {
            wp_die( esc_html__( 'Security check failed', 'samybaxy-hyperdrive' ) );
        }
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Access denied', 'samybaxy-hyperdrive' ) );
        }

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

        if ( class_exists( 'SHYPDR_Detection_Cache' ) ) {
            SHYPDR_Detection_Cache::clear_all_caches();
        }

        wp_safe_redirect( add_query_arg( 'shypdr_caches_cleared', count( $cleared ), admin_url( 'options-general.php?page=shypdr-settings' ) ) );
        exit;
    }

    /**
     * Run every Hyperdrive rebuild now. Triggered from the "Rebuild Now" button
     * on the settings page, for hosts where WP-Cron is unreliable (most notably
     * WP Engine Alternate Cron). Only an index that takes longer than one request
     * allows is finished by cron.
     *
     * @since 6.1.8
     */
    public function rebuild_all_caches() {
        if (!isset($_POST['shypdr_rebuild_all_nonce'])
            || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['shypdr_rebuild_all_nonce'])), 'shypdr_rebuild_all_action')) {
            wp_die(esc_html__('Security check failed', 'samybaxy-hyperdrive'));
        }
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Access denied', 'samybaxy-hyperdrive'));
        }

        if (function_exists('shypdr_run_full_rebuild')) {
            $results = shypdr_run_full_rebuild(true);
            set_transient('shypdr_last_manual_rebuild', $results, 120);
        }

        wp_safe_redirect(add_query_arg(
            'shypdr_manual_rebuild',
            '1',
            admin_url('options-general.php?page=shypdr-settings')
        ));
        exit;
    }

    /**
     * Rebuild the requirements lookup cache
     */
    public function rebuild_requirements_cache() {
        if ( ! isset( $_POST['shypdr_rebuild_cache_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['shypdr_rebuild_cache_nonce'] ) ), 'shypdr_rebuild_cache_action' ) ) {
            wp_die( esc_html__( 'Security check failed', 'samybaxy-hyperdrive' ) );
        }

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Access denied', 'samybaxy-hyperdrive' ) );
        }

        $count = SHYPDR_Requirements_Cache::rebuild_lookup_table();

        wp_safe_redirect(add_query_arg('shypdr_cache_rebuilt', $count, admin_url('options-general.php?page=shypdr-settings')));
        exit;
    }

    /**
     * Clear performance logs
     */
    public function clear_performance_logs() {
        if ( ! isset( $_POST['shypdr_clear_logs_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['shypdr_clear_logs_nonce'] ) ), 'shypdr_clear_logs_action' ) ) {
            wp_die( esc_html__( 'Security check failed', 'samybaxy-hyperdrive' ) );
        }

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Access denied', 'samybaxy-hyperdrive' ) );
        }

        // Wipe rotated runtime log file (transient log was retired in 6.2).
        shypdr_delete_runtime_logs();
        delete_transient('shypdr_logs'); // Legacy cleanup for pre-6.2 installs

        wp_safe_redirect(add_query_arg('shypdr_logs_cleared', '1', admin_url('options-general.php?page=shypdr-settings')));
        exit;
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
        register_setting('shypdr_settings', 'shypdr_enabled', [
            'type'              => 'integer',
            'sanitize_callback' => 'absint',
            'default'           => 0,
        ]);
        register_setting('shypdr_settings', 'shypdr_debug_enabled', [
            'type'              => 'integer',
            'sanitize_callback' => 'absint',
            'default'           => 0,
        ]);
        register_setting('shypdr_settings', 'shypdr_runtime_logging', [
            'type'              => 'integer',
            'sanitize_callback' => 'absint',
            'default'           => 0,
        ]);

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
        $logs = self::get_runtime_logs(20);
        $mu_loader_active = shypdr_is_mu_loader_active();
        $blocker = $mu_loader_active ? shypdr_get_filtering_blocker() : '';

        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'Samybaxy\'s Hyperdrive Settings', 'samybaxy-hyperdrive' ); ?></h1>

            <?php
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only notice, no action taken
            if ( isset( $_GET['shypdr_logs_cleared'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['shypdr_logs_cleared'] ) ) ) : ?>
                <div class="notice notice-success is-dismissible">
                    <p><strong><?php esc_html_e( 'Success!', 'samybaxy-hyperdrive' ); ?></strong> <?php esc_html_e( 'Performance logs have been cleared.', 'samybaxy-hyperdrive' ); ?></p>
                </div>
            <?php endif; ?>

            <?php
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only notice, no action taken
            if ( isset( $_GET['shypdr_cache_rebuilt'] ) ) : ?>
                <div class="notice notice-success is-dismissible">
                    <p><strong><?php esc_html_e( 'Success!', 'samybaxy-hyperdrive' ); ?></strong>
                    <?php
                    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only notice, no action taken
                    $pages_count = intval( sanitize_text_field( wp_unslash( $_GET['shypdr_cache_rebuilt'] ) ) );
                    printf(
                        /* translators: %d: number of pages analyzed */
                        esc_html__( 'Requirements cache rebuilt. Analyzed %d pages.', 'samybaxy-hyperdrive' ),
                        absint( $pages_count )
                    );
                    ?></p>
                </div>
            <?php endif; ?>

            <?php
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only notice, no action taken
            if ( isset( $_GET['shypdr_caches_cleared'] ) ) : ?>
                <div class="notice notice-success is-dismissible">
                    <p><strong><?php esc_html_e( 'Caches cleared.', 'samybaxy-hyperdrive' ); ?></strong>
                    <?php
                    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only notice, no action taken
                    $cleared_count = intval( sanitize_text_field( wp_unslash( $_GET['shypdr_caches_cleared'] ) ) );
                    printf(
                        /* translators: %d: number of options cleared */
                        esc_html__( 'Wiped %d Hyperdrive data sources to zero. Click Rebuild Now to repopulate.', 'samybaxy-hyperdrive' ),
                        absint( $cleared_count )
                    );
                    ?></p>
                </div>
            <?php endif; ?>

            <!-- MU-Loader Status Banner -->
            <div style="background: <?php echo esc_attr( $mu_loader_active && '' === $blocker ? '#d4edda' : '#f8d7da' ); ?>; padding: 20px; margin: 20px 0; border-left: 4px solid <?php echo esc_attr( $mu_loader_active && '' === $blocker ? '#28a745' : '#dc3545' ); ?>; box-shadow: 0 1px 1px rgba(0,0,0,.04);">
                <h2 style="margin-top: 0;">
                    <?php if ( '' !== $blocker ) : ?>
                        <?php esc_html_e( 'MU-Loader Installed - Filtering Is Off', 'samybaxy-hyperdrive' ); ?>
                    <?php elseif ( $mu_loader_active ) : ?>
                        <?php esc_html_e( 'MU-Loader Active - Real Filtering Enabled', 'samybaxy-hyperdrive' ); ?>
                    <?php else : ?>
                        <?php esc_html_e( 'MU-Loader Not Installed - Filtering Won\'t Work', 'samybaxy-hyperdrive' ); ?>
                    <?php endif; ?>
                </h2>
                <?php if ( 'constant' === $blocker ) : ?>
                    <p style="color: #721c24; margin-bottom: 0;">
                        <?php esc_html_e( 'SHYPDR_DISABLE is set in wp-config.php, so every plugin loads on every page. Remove that line to filter again.', 'samybaxy-hyperdrive' ); ?>
                    </p>
                <?php elseif ( 'multisite' === $blocker ) : ?>
                    <p style="color: #721c24; margin-bottom: 0;">
                        <?php esc_html_e( 'This is a multisite network, so every plugin loads on every page. Filtering on networks is new and has to be switched on by adding define( \'SHYPDR_MULTISITE\', true ); to wp-config.php.', 'samybaxy-hyperdrive' ); ?>
                    </p>
                <?php elseif ( 'outdated' === $blocker ) : ?>
                    <p style="color: #721c24;">
                        <?php esc_html_e( 'The MU-loader in the mu-plugins folder is an older version that cannot read the data of this one, so every plugin loads on every page. It is replaced automatically if the folder is writable.', 'samybaxy-hyperdrive' ); ?>
                    </p>
                    <?php shypdr_render_install_button(); ?>
                <?php elseif ( $mu_loader_active ) : ?>
                    <p style="color: #155724; margin-bottom: 0;">
                        <?php esc_html_e( 'The MU-loader is installed and filtering plugins before they load. This is the correct setup for actual performance gains.', 'samybaxy-hyperdrive' ); ?>
                    </p>
                <?php else : ?>
                    <p style="color: #721c24;">
                        <strong><?php esc_html_e( 'Without the MU-loader, plugin filtering cannot work.', 'samybaxy-hyperdrive' ); ?></strong>
                        <?php esc_html_e( 'Regular plugins load too late to filter out other plugins.', 'samybaxy-hyperdrive' ); ?>
                    </p>
                    <?php shypdr_render_install_button(); ?>
                <?php endif; ?>
            </div>

            <!-- Scanner / Dependencies / Performance Section -->
            <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px; margin: 20px 0;">
                <div style="background: white; padding: 20px; border-left: 4px solid #667eea; box-shadow: 0 1px 1px rgba(0,0,0,.04);">
                    <h2 style="margin-top: 0;"><?php esc_html_e( 'Essential Plugins', 'samybaxy-hyperdrive' ); ?></h2>
                    <p><?php esc_html_e( 'See which plugins can be unloaded from pages that do not need them, and why. Switch any of them to "Never restrict" to load it on every page.', 'samybaxy-hyperdrive' ); ?></p>
                    <a href="<?php echo esc_url( admin_url( 'options-general.php?page=shypdr-settings&tab=scanner' ) ); ?>" class="button button-primary button-large">
                        <?php esc_html_e( 'Manage Essential Plugins', 'samybaxy-hyperdrive' ); ?>
                    </a>
                </div>

                <div style="background: white; padding: 20px; border-left: 4px solid #28a745; box-shadow: 0 1px 1px rgba(0,0,0,.04);">
                    <h2 style="margin-top: 0;"><?php esc_html_e( 'Plugin Dependencies', 'samybaxy-hyperdrive' ); ?></h2>
                    <p><?php esc_html_e( 'View automatically detected plugin dependencies. Dependencies are discovered by analyzing plugin headers, plugin names, and ecosystem relationships.', 'samybaxy-hyperdrive' ); ?></p>
                    <a href="<?php echo esc_url( admin_url( 'options-general.php?page=shypdr-settings&tab=dependencies' ) ); ?>" class="button button-secondary button-large">
                        <?php esc_html_e( 'View Dependency Map', 'samybaxy-hyperdrive' ); ?>
                    </a>
                </div>

                <div style="background: white; padding: 20px; border-left: 4px solid #d63638; box-shadow: 0 1px 1px rgba(0,0,0,.04);">
                    <h2 style="margin-top: 0;"><?php esc_html_e( 'Performance Insights', 'samybaxy-hyperdrive' ); ?></h2>
                    <p><?php esc_html_e( 'Aggregated stats from the runtime log: median plugin reduction per URL pattern, PHP-time proxy for TTFB, and patterns where filtering isn\'t helping.', 'samybaxy-hyperdrive' ); ?></p>
                    <a href="<?php echo esc_url( admin_url( 'options-general.php?page=shypdr-settings&tab=performance' ) ); ?>" class="button button-secondary button-large">
                        <?php esc_html_e( 'Open Performance Tab', 'samybaxy-hyperdrive' ); ?>
                    </a>
                </div>
            </div>

            <!-- Smart Content Detection -->
            <?php
            $cache_stats = SHYPDR_Requirements_Cache::get_stats();
            ?>
            <div style="background: white; padding: 20px; margin: 20px 0; border-left: 4px solid #17a2b8; box-shadow: 0 1px 1px rgba(0,0,0,.04);">
                <h2 style="margin-top: 0;"><?php esc_html_e( 'Smart Content Detection', 'samybaxy-hyperdrive' ); ?></h2>
                <p><?php esc_html_e( 'Analyzes page content (shortcodes, Elementor widgets, Gutenberg blocks) to detect which plugins each page needs. This enables O(1) lookup for maximum performance.', 'samybaxy-hyperdrive' ); ?></p>
                <div style="display: flex; gap: 15px; align-items: center; margin: 15px 0; flex-wrap: wrap;">
                    <form method="post" style="display: inline;">
                        <input type="hidden" name="shypdr_action" value="rebuild_all" />
                        <?php wp_nonce_field( 'shypdr_rebuild_all_action', 'shypdr_rebuild_all_nonce' ); ?>
                        <button type="submit" class="button button-primary" onclick="return confirm('<?php echo esc_js( __( 'Rebuild every cached data source (dependency map, restrictable set, sitewide plugins, per-URL requirements, MU payload). May take 10-30 seconds. Continue?', 'samybaxy-hyperdrive' ) ); ?>');">
                            <?php esc_html_e( 'Rebuild Now', 'samybaxy-hyperdrive' ); ?>
                        </button>
                    </form>
                    <form method="post" style="display: inline;">
                        <input type="hidden" name="shypdr_action" value="clear_caches" />
                        <?php wp_nonce_field( 'shypdr_clear_caches_action', 'shypdr_clear_caches_nonce' ); ?>
                        <button type="submit" class="button button-secondary" onclick="return confirm('<?php echo esc_js( __( 'Wipe every Hyperdrive-built data source (lookup, dependency map, restrictable set, sitewide plugins, MU payload, rebuild timestamp). Counters drop to zero. Use this to verify a fresh rebuild really happened: clear → confirm 0 → Rebuild Now → confirm N. Continue?', 'samybaxy-hyperdrive' ) ); ?>');">
                            <?php esc_html_e( 'Clear Caches', 'samybaxy-hyperdrive' ); ?>
                        </button>
                    </form>
                    <span style="color: #666; font-size: 13px;">
                        <?php
                        printf(
                            /* translators: 1: number of pages cached, 2: cache size in KB */
                            esc_html__( '%1$s pages cached (%2$s KB)', 'samybaxy-hyperdrive' ),
                            '<strong>' . esc_html( $cache_stats['pages'] ) . '</strong>',
                            esc_html( $cache_stats['size_kb'] )
                        );
                        ?>
                        <?php
                        $last_rebuild = (int) get_option( 'shypdr_last_rebuild_at', 0 );
                        if ( $last_rebuild ) {
                            echo ' &mdash; ';
                            printf(
                                /* translators: %s: human-readable time since last rebuild */
                                esc_html__( 'Last full rebuild: %s ago', 'samybaxy-hyperdrive' ),
                                esc_html( human_time_diff( $last_rebuild, time() ) )
                            );
                        } else {
                            echo ' &mdash; <span style="color:#d63638;">' . esc_html__( 'Never rebuilt', 'samybaxy-hyperdrive' ) . '</span>';
                        }
                        ?>
                    </span>
                </div>
                <?php $this->render_sitewide_plugins(); ?>
                <?php $index_status = SHYPDR_Requirements_Cache::get_index_status(); ?>
                <?php if ( ! empty( $index_status['truncated'] ) ) : ?>
                    <p style="color: #d63638;">
                        <?php
                        printf(
                            /* translators: 1: number of posts in the index, 2: number of posts that need a plugin */
                            esc_html__( 'Index truncated: %1$d of %2$d posts that need a plugin fit. Posts found by their address alone (products, courses) were left out first. If a page misses something, set its plugin to "Never restrict" on the Essential Plugins tab.', 'samybaxy-hyperdrive' ),
                            absint( $index_status['stored'] ),
                            absint( $index_status['needing'] )
                        );
                        ?>
                    </p>
                <?php endif; ?>
                <?php $skipped_posts = SHYPDR_Scan_Guard::get_skipped_posts(); ?>
                <?php if ( $skipped_posts ) : ?>
                    <div class="shypdr-skipped-posts" style="color: #d63638;">
                        <p><?php esc_html_e( 'PHP stopped each time these posts were scanned, most likely because they need more memory than the server allows. Every plugin loads where they are shown. They are scanned again when they are edited or after Clear Caches.', 'samybaxy-hyperdrive' ); ?></p>
                        <ul style="margin: 5px 0 0 20px; list-style: disc;">
                            <?php foreach ( $skipped_posts as $post_id => $title ) : ?>
                                <li><a href="<?php echo esc_url( admin_url( 'post.php?action=edit&post=' . absint( $post_id ) ) ); ?>"><?php echo esc_html( '' !== $title ? $title : '#' . $post_id ); ?></a></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>
                <?php if ( false !== get_option( SHYPDR_Requirements_Cache::INDEX_BUILD_OPTION, false ) ) : ?>
                    <p><?php esc_html_e( 'A rebuild is in progress in the background. The previous index stays in use until it is complete.', 'samybaxy-hyperdrive' ); ?></p>
                <?php endif; ?>
                <p class="description">
                    <strong><?php esc_html_e( 'Rebuild Now', 'samybaxy-hyperdrive' ); ?></strong>
                    <?php esc_html_e( '— rebuilds every Hyperdrive data source: dependency map, restrictable plugins, sitewide-plugins set, per-URL requirements lookup, and the MU-loader payload. On large sites the lookup is finished in the background. Use this on hosts where WP-Cron is unreliable (e.g. WP Engine), after installing or removing plugins, or whenever the menu cart / header widgets are missing.', 'samybaxy-hyperdrive' ); ?>
                    <br>
                    <strong><?php esc_html_e( 'Clear Caches', 'samybaxy-hyperdrive' ); ?></strong>
                    <?php esc_html_e( '— wipes every Hyperdrive-built data source to zero. Use it as a sanity check: clear → confirm counters read 0 → Rebuild Now → confirm counters read N. Without a baseline of zero, you cannot tell whether a rebuild actually changed the data or just stamped the timestamp.', 'samybaxy-hyperdrive' ); ?>
                </p>

                <?php
                $manual_results = get_transient('shypdr_last_manual_rebuild');
                if (!empty($_GET['shypdr_manual_rebuild']) && is_array($manual_results)) :
                    delete_transient('shypdr_last_manual_rebuild');
                ?>
                    <div class="notice notice-success" style="margin: 10px 0; padding: 10px;">
                        <strong><?php esc_html_e( 'Manual rebuild complete:', 'samybaxy-hyperdrive' ); ?></strong>
                        <ul style="margin: 5px 0 0 20px; list-style: disc;">
                            <?php foreach ($manual_results as $step => $value) : ?>
                                <li><code><?php echo esc_html($step); ?></code>: <?php echo esc_html(is_scalar($value) ? (string) $value : wp_json_encode($value)); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>
            </div>

            <form method="post" action="options.php">
                <?php settings_fields( 'shypdr_settings' ); ?>
                <table class="form-table">
                    <tr>
                        <th scope="row">
                            <label for="shypdr_enabled"><?php esc_html_e( 'Enable Plugin Filtering', 'samybaxy-hyperdrive' ); ?></label>
                        </th>
                        <td>
                            <input type="hidden" name="shypdr_enabled" value="0" />
                            <input type="checkbox" id="shypdr_enabled" name="shypdr_enabled" value="1"
                                <?php checked( $enabled, 1 ); ?>
                                <?php echo ! $mu_loader_active ? 'style="opacity: 0.5;"' : ''; ?> />
                            <?php if ( ! $mu_loader_active ) : ?>
                                <span style="color: #dc3545; font-weight: bold;"><?php esc_html_e( 'Install MU-Loader first!', 'samybaxy-hyperdrive' ); ?></span>
                            <?php endif; ?>
                            <p class="description">
                                <?php esc_html_e( 'When enabled, plugins on the Essential Plugins tab are left out of pages that do not need them.', 'samybaxy-hyperdrive' ); ?>
                                <?php if ( ! $mu_loader_active ) : ?>
                                    <br><strong style="color: #dc3545;"><?php esc_html_e( 'Requires MU-Loader to actually work.', 'samybaxy-hyperdrive' ); ?></strong>
                                <?php endif; ?>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="shypdr_debug_enabled"><?php esc_html_e( 'Enable Debug Widget', 'samybaxy-hyperdrive' ); ?></label>
                        </th>
                        <td>
                            <input type="hidden" name="shypdr_debug_enabled" value="0" />
                            <input type="checkbox" id="shypdr_debug_enabled" name="shypdr_debug_enabled" value="1"
                                <?php checked( $debug_enabled, 1 ); ?> />
                            <p class="description"><?php esc_html_e( 'Show floating debug widget on frontend with performance stats (admins only).', 'samybaxy-hyperdrive' ); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label for="shypdr_runtime_logging"><?php esc_html_e( 'Runtime Logging', 'samybaxy-hyperdrive' ); ?></label>
                        </th>
                        <td>
                            <input type="hidden" name="shypdr_runtime_logging" value="0" />
                            <input type="checkbox" id="shypdr_runtime_logging" name="shypdr_runtime_logging" value="1"
                                <?php checked( $runtime_logging, 1 ); ?> />
                            <p class="description"><?php esc_html_e( 'Sample 10% of filtered frontend requests to a rotated log file under uploads/shypdr-logs/. Off by default — leave off in production unless diagnosing an issue (file I/O still costs a few hundred microseconds per sampled request).', 'samybaxy-hyperdrive' ); ?>
                                <?php esc_html_e( 'Turns itself off after 7 days. Only the path of each URL is logged, never its query string.', 'samybaxy-hyperdrive' ); ?></p>
                        </td>
                    </tr>

                </table>
                <?php submit_button(); ?>
            </form>

            <?php if ( ! empty( $logs ) ) : ?>
                <hr>
                <h2><?php esc_html_e( 'Recent Performance Logs', 'samybaxy-hyperdrive' ); ?></h2>
                <p class="description">
                    <?php esc_html_e( 'These logs show which plugins were loaded on each page request.', 'samybaxy-hyperdrive' ); ?>
                    <?php if ( '' !== $blocker ) : ?>
                        <span style="color: #dc3545;"><?php esc_html_e( 'Filtering is off now; these entries are from before', 'samybaxy-hyperdrive' ); ?></span>
                    <?php elseif ( $mu_loader_active ) : ?>
                        <span style="color: #28a745;"><?php esc_html_e( 'Using MU-loader for real filtering', 'samybaxy-hyperdrive' ); ?></span>
                    <?php else : ?>
                        <span style="color: #dc3545;"><?php esc_html_e( 'Logs show intended filtering, not actual (MU-loader not installed)', 'samybaxy-hyperdrive' ); ?></span>
                    <?php endif; ?>
                </p>
                <table class="wp-list-table widefat fixed striped">
                    <thead>
                        <tr>
                            <th style="width: 15%;">Time</th>
                            <th style="width: 25%;">URL</th>
                            <th style="width: 8%;">Loaded</th>
                            <th style="width: 8%;">Filtered</th>
                            <th style="width: 10%;">Reduction</th>
                            <th style="width: 34%;">Details</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($logs as $log): ?>
                            <tr>
                                <td><?php echo esc_html($log['timestamp'] ?? ''); ?></td>
                                <td>
                                    <code style="font-size: 11px;">
                                        <?php echo esc_html(substr($log['url'] ?? '', 0, 60)); ?>
                                    </code>
                                </td>
                                <td><strong><?php echo esc_html($log['plugins_loaded'] ?? ''); ?></strong></td>
                                <td><?php echo esc_html($log['plugins_filtered'] ?? ''); ?></td>
                                <td>
                                    <span style="background-color: <?php echo isset($log['mu_loader']) ? '#d4edda' : '#fff3cd'; ?>; padding: 2px 6px; border-radius: 3px;">
                                        <?php echo esc_html($log['reduction_percent'] ?? ''); ?>
                                    </span>
                                </td>
                                <td>
                                    <details style="font-size: 12px; cursor: pointer;">
                                        <summary style="cursor: pointer;">
                                            <?php
                                            $restricted_sample = array_slice($log['restricted_plugins'] ?? [], 0, 3);
                                            echo esc_html($restricted_sample ? '-' . implode(', -', $restricted_sample) : '—');
                                            ?>
                                        </summary>
                                        <div style="margin-top: 10px; padding: 10px; background: #f5f5f5; border-radius: 3px;">
                                            <?php if (!empty($log['needed_plugins'])): ?>
                                                <strong><?php esc_html_e('Needed:', 'samybaxy-hyperdrive'); ?></strong>
                                                <ul style="margin: 5px 0 10px; padding-left: 20px;">
                                                    <?php foreach ($log['needed_plugins'] as $plugin): ?>
                                                        <li><?php echo esc_html($plugin); ?></li>
                                                    <?php endforeach; ?>
                                                </ul>
                                            <?php endif; ?>
                                            <?php if (!empty($log['restricted_plugins'])): ?>
                                                <strong><?php esc_html_e('Restricted:', 'samybaxy-hyperdrive'); ?></strong>
                                                <ul style="margin: 5px 0; padding-left: 20px;">
                                                    <?php foreach ($log['restricted_plugins'] as $plugin): ?>
                                                        <li><?php echo esc_html($plugin); ?></li>
                                                    <?php endforeach; ?>
                                                </ul>
                                            <?php endif; ?>
                                        </div>
                                    </details>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <div style="margin-top: 20px; padding: 15px; background: #f9f9f9; border: 1px solid #ddd; border-radius: 4px;">
                    <form method="post" style="display: inline;">
                        <input type="hidden" name="shypdr_action" value="clear_logs" />
                        <?php wp_nonce_field('shypdr_clear_logs_action', 'shypdr_clear_logs_nonce'); ?>
                        <button type="submit" class="button button-secondary" onclick="return confirm('Are you sure you want to clear all performance logs?');">
                            Clear Performance Logs
                        </button>
                    </form>
                </div>
            <?php else: ?>
                <div style="padding: 20px; background: #f0f0f0; border: 1px solid #ddd; border-radius: 4px; margin-top: 20px;">
                    <p><em>No performance logs yet. Enable filtering and visit some pages to see stats.</em></p>
                </div>
            <?php endif; ?>

            <!-- Technical Info -->
            <div style="margin-top: 30px; padding: 20px; background: #f9f9f9; border: 1px solid #ddd; border-radius: 4px;">
                <h3>Technical Information</h3>
                <ul>
                    <li><strong>Plugin Version:</strong> <?php echo esc_html(SHYPDR_VERSION); ?></li>
                    <li><strong>MU-Loader:</strong> <?php
                    if (shypdr_is_mu_loader_running()) {
                        echo '✅ Active (v' . esc_html(SHYPDR_MU_LOADER_VERSION) . ')';
                    } elseif ($mu_loader_active) {
                        echo '✅ Installed, active from the next request';
                    } else {
                        echo '❌ Not Installed';
                    }
                    ?></li>
                    <li><strong>Total Active Plugins:</strong> <?php echo count(SHYPDR_Active_Plugins::get_paths()); ?></li>
                    <li><strong>Essential Plugins Configured:</strong> <?php echo count(SHYPDR_Plugin_Scanner::get_essential_plugins()); ?></li>
                    <li><strong>Object Cache:</strong> <?php echo wp_using_ext_object_cache() ? '✅ Active (Redis/Memcached)' : '❌ Not Available'; ?></li>
                </ul>
            </div>
        </div>
        <?php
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
            if ( ! wp_next_scheduled( 'shypdr_deferred_rebuild' ) ) {
                wp_schedule_single_event( time() + 10, 'shypdr_deferred_rebuild' );
            }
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

        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'Samybaxy\'s Hyperdrive - Essential Plugins', 'samybaxy-hyperdrive' ); ?></h1>

            <a href="<?php echo esc_url( admin_url( 'options-general.php?page=shypdr-settings' ) ); ?>" class="button button-secondary" style="margin-bottom: 15px;">
                <?php esc_html_e( '← Back to Settings', 'samybaxy-hyperdrive' ); ?>
            </a>

            <div class="notice notice-info">
                <p><strong><?php esc_html_e( 'Which plugins can be unloaded?', 'samybaxy-hyperdrive' ); ?></strong></p>
                <p><?php esc_html_e( 'Only the plugins listed here. They are left out of pages that do not need them. Every other plugin loads on every page. If something is missing on a page, switch its plugin to "Never restrict": it then loads everywhere, together with the plugins it requires.', 'samybaxy-hyperdrive' ); ?></p>
            </div>

            <?php if ( ! empty( $unconfirmed ) ) : ?>
                <div class="notice notice-warning">
                    <p>
                        <?php
                        printf(
                            /* translators: %s: comma-separated list of plugin names */
                            esc_html__( 'These plugins were ticked by an earlier automatic scan, or by you before that setting had any effect: %s. They are not treated as essential until you confirm it. Tick the ones that must load on every page, then save.', 'samybaxy-hyperdrive' ),
                            esc_html( implode( ', ', array_map( function ( $slug ) use ( $names ) {
                                return $names[ $slug ] ?? $slug;
                            }, $unconfirmed ) ) )
                        );
                        ?>
                    </p>
                </div>
            <?php endif; ?>

            <form method="post" style="margin: 20px 0;">
                <?php wp_nonce_field( 'shypdr_rescan_plugins', 'shypdr_rescan_nonce' ); ?>
                <button type="submit" name="shypdr_rescan" value="1" class="button button-secondary">
                    <?php esc_html_e( 'Rescan All Plugins', 'samybaxy-hyperdrive' ); ?>
                </button>
                <small style="margin-left: 10px; color: #666;"><?php esc_html_e( 'Finds restrictable plugins again. Does not change your choices.', 'samybaxy-hyperdrive' ); ?></small>
            </form>

            <?php if ( ! empty( $candidates ) ) : ?>
                <form method="post">
                    <?php wp_nonce_field( 'shypdr_essential_plugins', 'shypdr_essential_nonce' ); ?>

                    <p>
                        <?php
                        printf(
                            /* translators: 1: number of plugins that can be restricted, 2: number of active plugins */
                            esc_html__( '%1$d of %2$d active plugins can currently be restricted.', 'samybaxy-hyperdrive' ),
                            count( $restrictable ),
                            count( SHYPDR_Active_Plugins::get_paths() )
                        );
                        ?>
                    </p>

                    <table class="wp-list-table widefat fixed striped">
                        <thead>
                            <tr>
                                <th style="width: 15%;"><?php esc_html_e( 'Never restrict', 'samybaxy-hyperdrive' ); ?></th>
                                <th style="width: 30%;"><?php esc_html_e( 'Plugin', 'samybaxy-hyperdrive' ); ?></th>
                                <th style="width: 35%;"><?php esc_html_e( 'Why it can be restricted', 'samybaxy-hyperdrive' ); ?></th>
                                <th style="width: 20%;"><?php esc_html_e( 'Now', 'samybaxy-hyperdrive' ); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ( $candidates as $slug => $candidate ) : ?>
                                <?php
                                $slug = (string) $slug;
                                $needed_by = $always_loaded[ $slug ] ?? '';
                                ?>
                                <tr>
                                    <td>
                                        <input type="checkbox" id="shypdr-essential-<?php echo esc_attr( $slug ); ?>" name="shypdr_essential[]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( in_array( $slug, $essential, true ) ); ?>>
                                    </td>
                                    <td>
                                        <label for="shypdr-essential-<?php echo esc_attr( $slug ); ?>">
                                            <strong><?php echo esc_html( $names[ $slug ] ?? $slug ); ?></strong><br>
                                            <code><?php echo esc_html( $slug ); ?></code>
                                        </label>
                                    </td>
                                    <td><?php echo esc_html( self::describe_restrictable_reason( $candidate, $names ) ); ?></td>
                                    <td>
                                        <?php
                                        if ( '' !== $needed_by ) {
                                            printf(
                                                /* translators: %s: plugin name */
                                                esc_html__( 'Always loads: %s requires it', 'samybaxy-hyperdrive' ),
                                                esc_html( $names[ $needed_by ] ?? $needed_by )
                                            );
                                        } elseif ( in_array( $slug, $restrictable, true ) ) {
                                            esc_html_e( 'Loads only where needed', 'samybaxy-hyperdrive' );
                                        } else {
                                            esc_html_e( 'Always loads', 'samybaxy-hyperdrive' );
                                        }
                                        ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>

                    <p class="submit">
                        <button type="submit" name="shypdr_save_essential" value="1" class="button button-primary button-hero">
                            <?php esc_html_e( 'Save Essential Plugins', 'samybaxy-hyperdrive' ); ?>
                        </button>
                    </p>
                </form>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Explain why a plugin is in the restrictable list.
     *
     * @param array $candidate Entry of SHYPDR_Plugin_Scanner::get_restrictable_candidates()
     * @param array $names Slug => plugin name
     * @return string
     */
    private static function describe_restrictable_reason( $candidate, $names ) {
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
                /* translators: %d: number of plugins analyzed */
                esc_html__( 'Dependency map rebuilt. Analyzed %d plugins.', 'samybaxy-hyperdrive' ),
                absint( $count )
            );
            echo '</p></div>';
        }

        $dependency_map = SHYPDR_Dependency_Detector::get_dependency_map();
        $stats = SHYPDR_Dependency_Detector::get_stats();

        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'Samybaxy\'s Hyperdrive - Plugin Dependencies', 'samybaxy-hyperdrive' ); ?></h1>

            <a href="<?php echo esc_url( admin_url( 'options-general.php?page=shypdr-settings' ) ); ?>" class="button button-secondary" style="margin-bottom: 15px;">
                <?php esc_html_e( '← Back to Settings', 'samybaxy-hyperdrive' ); ?>
            </a>

            <div class="notice notice-info">
                <p><strong><?php esc_html_e( 'About Plugin Dependencies', 'samybaxy-hyperdrive' ); ?></strong></p>
                <p><?php esc_html_e( 'Dependencies are automatically detected by analyzing plugin headers, plugin names, and ecosystem relationships. When a plugin is loaded, all its dependencies are automatically loaded too.', 'samybaxy-hyperdrive' ); ?></p>
            </div>

            <!-- Statistics -->
            <div style="background: white; padding: 20px; margin: 20px 0; border: 1px solid #ccd0d4; box-shadow: 0 1px 1px rgba(0,0,0,.04);">
                <h2><?php esc_html_e( 'Dependency Statistics', 'samybaxy-hyperdrive' ); ?></h2>
                <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 15px; margin: 20px 0;">
                    <div style="padding: 15px; background: #e7f3ff; border: 1px solid #b3d9ff; border-radius: 4px;">
                        <h3 style="margin: 0 0 5px 0; color: #004085;"><?php esc_html_e( 'Total Plugins', 'samybaxy-hyperdrive' ); ?></h3>
                        <div style="font-size: 24px; font-weight: bold; color: #004085;"><?php echo esc_html( $stats['total_plugins'] ); ?></div>
                        <small><?php esc_html_e( 'In dependency map', 'samybaxy-hyperdrive' ); ?></small>
                    </div>
                    <div style="padding: 15px; background: #fff3cd; border: 1px solid #ffeeba; border-radius: 4px;">
                        <h3 style="margin: 0 0 5px 0; color: #856404;"><?php esc_html_e( 'With Dependencies', 'samybaxy-hyperdrive' ); ?></h3>
                        <div style="font-size: 24px; font-weight: bold; color: #856404;"><?php echo esc_html( $stats['plugins_with_dependencies'] ); ?></div>
                        <small><?php esc_html_e( 'Plugins requiring others', 'samybaxy-hyperdrive' ); ?></small>
                    </div>
                    <div style="padding: 15px; background: #d4edda; border: 1px solid #c3e6cb; border-radius: 4px;">
                        <h3 style="margin: 0 0 5px 0; color: #155724;"><?php esc_html_e( 'Relationships', 'samybaxy-hyperdrive' ); ?></h3>
                        <div style="font-size: 24px; font-weight: bold; color: #155724;"><?php echo esc_html( $stats['total_dependency_relationships'] ); ?></div>
                        <small><?php esc_html_e( 'Total dependencies', 'samybaxy-hyperdrive' ); ?></small>
                    </div>
                </div>

                <form method="post" style="margin-top: 20px;">
                    <?php wp_nonce_field( 'shypdr_rebuild_dependencies', 'shypdr_rebuild_deps_nonce' ); ?>
                    <button type="submit" name="shypdr_rebuild_dependencies" class="button button-primary" onclick="return confirm('<?php echo esc_js( __( 'Rebuild dependency map? This will scan all active plugins.', 'samybaxy-hyperdrive' ) ); ?>');">
                        <?php esc_html_e( '🔄 Rebuild Dependency Map', 'samybaxy-hyperdrive' ); ?>
                    </button>
                    <small style="margin-left: 10px; color: #666;"><?php esc_html_e( 'Detection method: plugin headers, naming patterns and known ecosystems', 'samybaxy-hyperdrive' ); ?></small>
                </form>
            </div>

            <!-- Dependency List -->
            <h2><?php esc_html_e( 'Plugin Dependency Map', 'samybaxy-hyperdrive' ); ?></h2>

            <table class="shypdr-dep-table">
                <thead>
                    <tr>
                        <th style="width: 25%;"><?php esc_html_e( 'Plugin', 'samybaxy-hyperdrive' ); ?></th>
                        <th style="width: 35%;"><?php esc_html_e( 'Depends On', 'samybaxy-hyperdrive' ); ?></th>
                        <th style="width: 35%;"><?php esc_html_e( 'Required By', 'samybaxy-hyperdrive' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    ksort( $dependency_map );
                    foreach ( $dependency_map as $plugin_slug => $data ) :
                        $depends_on = ! empty( $data['depends_on'] ) ? $data['depends_on'] : [];
                        $required_by = ! empty( $data['plugins_depending'] ) ? $data['plugins_depending'] : [];
                        ?>
                        <tr>
                            <td>
                                <span class="shypdr-plugin-name"><?php echo esc_html( $plugin_slug ); ?></span>
                            </td>
                            <td>
                                <?php if ( ! empty( $depends_on ) ) : ?>
                                    <?php foreach ( $depends_on as $dep ) : ?>
                                        <span class="shypdr-dep-badge depends"><?php echo esc_html( $dep ); ?></span>
                                    <?php endforeach; ?>
                                <?php else : ?>
                                    <span class="shypdr-dep-badge none"><?php esc_html_e( 'None', 'samybaxy-hyperdrive' ); ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ( ! empty( $required_by ) ) : ?>
                                    <?php foreach ( $required_by as $req ) : ?>
                                        <span class="shypdr-dep-badge required"><?php echo esc_html( $req ); ?></span>
                                    <?php endforeach; ?>
                                <?php else : ?>
                                    <span class="shypdr-dep-badge none"><?php esc_html_e( 'None', 'samybaxy-hyperdrive' ); ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <div style="margin-top: 30px; padding: 20px; background: #f9f9f9; border: 1px solid #ddd; border-radius: 4px;">
                <h3><?php esc_html_e( 'How Dependencies Are Detected', 'samybaxy-hyperdrive' ); ?></h3>
                <ul>
                    <li><strong><?php esc_html_e( 'WordPress 6.5+ Headers:', 'samybaxy-hyperdrive' ); ?></strong> <?php esc_html_e( 'Reads "Requires Plugins" header from plugin files', 'samybaxy-hyperdrive' ); ?></li>
                    <li><strong><?php esc_html_e( 'Code Analysis:', 'samybaxy-hyperdrive' ); ?></strong> <?php esc_html_e( 'A plugin whose main file mentions another one loads together with it, but is never unloaded for that reason alone', 'samybaxy-hyperdrive' ); ?></li>
                    <li><strong><?php esc_html_e( 'Naming Patterns:', 'samybaxy-hyperdrive' ); ?></strong> <?php esc_html_e( '"jet-*" depends on "jet-engine", "woocommerce-*" depends on "woocommerce"', 'samybaxy-hyperdrive' ); ?></li>
                    <li><strong><?php esc_html_e( 'Known Ecosystems:', 'samybaxy-hyperdrive' ); ?></strong> <?php esc_html_e( 'Built-in knowledge of major plugin families (Elementor, WooCommerce, LearnPress, etc.)', 'samybaxy-hyperdrive' ); ?></li>
                </ul>
                <p><strong><?php esc_html_e( 'Filter Hook:', 'samybaxy-hyperdrive' ); ?></strong> <?php esc_html_e( 'Developers can customize dependencies using the', 'samybaxy-hyperdrive' ); ?> <code>shypdr_dependency_map</code> <?php esc_html_e( 'filter.', 'samybaxy-hyperdrive' ); ?></p>
            </div>
        </div>
        <?php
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
        $aggregates = self::get_runtime_aggregates(2000);
        $overall = $aggregates['overall'];
        $patterns = $aggregates['patterns'];
        $no_savings = $aggregates['no_savings'];
        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'Samybaxy\'s Hyperdrive — Performance Insights', 'samybaxy-hyperdrive' ); ?></h1>

            <a href="<?php echo esc_url( admin_url( 'options-general.php?page=shypdr-settings' ) ); ?>" class="button button-secondary" style="margin-bottom: 15px;">
                <?php esc_html_e( '← Back to Settings', 'samybaxy-hyperdrive' ); ?>
            </a>

            <?php if ( ! $runtime_logging_on ) : ?>
                <div class="notice notice-warning">
                    <p>
                        <strong><?php esc_html_e( 'Runtime logging is OFF.', 'samybaxy-hyperdrive' ); ?></strong>
                        <?php esc_html_e( 'This tab is empty until you enable it.', 'samybaxy-hyperdrive' ); ?>
                        <?php
                        printf(
                            ' <a href="%s">%s</a>',
                            esc_url( admin_url( 'options-general.php?page=shypdr-settings#shypdr_runtime_logging' ) ),
                            esc_html__( 'Enable on the Settings tab', 'samybaxy-hyperdrive' )
                        );
                        ?> <?php esc_html_e( '— samples 10% of filtered frontend requests to a rotated log file. Disable again once you\'ve gathered enough data.', 'samybaxy-hyperdrive' ); ?>
                    </p>
                </div>
            <?php endif; ?>

            <?php if ( empty( $patterns ) ) : ?>
                <div style="padding: 20px; background: #f0f0f0; border: 1px solid #ddd; border-radius: 4px;">
                    <p><em><?php esc_html_e( 'No log entries yet. Enable runtime logging, browse a few frontend pages, then return here.', 'samybaxy-hyperdrive' ); ?></em></p>
                </div>
            <?php else : ?>

                <!-- Overall stats card -->
                <div style="background: white; padding: 20px; margin: 20px 0; border: 1px solid #ccd0d4; box-shadow: 0 1px 1px rgba(0,0,0,.04);">
                    <h2 style="margin-top: 0;"><?php esc_html_e( 'Overall', 'samybaxy-hyperdrive' ); ?></h2>
                    <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 15px;">
                        <div style="padding: 15px; background: #e7f3ff; border: 1px solid #b3d9ff; border-radius: 4px;">
                            <h3 style="margin: 0 0 5px 0; color: #004085; font-size: 13px; text-transform: uppercase;"><?php esc_html_e( 'Samples', 'samybaxy-hyperdrive' ); ?></h3>
                            <div style="font-size: 26px; font-weight: bold; color: #004085;"><?php echo esc_html( number_format_i18n( $overall['samples'] ) ); ?></div>
                            <small><?php esc_html_e( 'Logged requests in window', 'samybaxy-hyperdrive' ); ?></small>
                        </div>
                        <div style="padding: 15px; background: #d4edda; border: 1px solid #c3e6cb; border-radius: 4px;">
                            <h3 style="margin: 0 0 5px 0; color: #155724; font-size: 13px; text-transform: uppercase;"><?php esc_html_e( 'Median Reduction', 'samybaxy-hyperdrive' ); ?></h3>
                            <div style="font-size: 26px; font-weight: bold; color: #155724;"><?php echo esc_html( number_format( (float) $overall['median_reduction'], 1 ) ); ?>%</div>
                            <small><?php esc_html_e( 'Plugins skipped vs total', 'samybaxy-hyperdrive' ); ?></small>
                        </div>
                        <div style="padding: 15px; background: #fff3cd; border: 1px solid #ffeeba; border-radius: 4px;">
                            <h3 style="margin: 0 0 5px 0; color: #856404; font-size: 13px; text-transform: uppercase;"><?php esc_html_e( 'Median PHP Time', 'samybaxy-hyperdrive' ); ?></h3>
                            <div style="font-size: 26px; font-weight: bold; color: #856404;">
                                <?php echo $overall['median_elapsed_ms'] !== null ? esc_html( number_format_i18n( (int) $overall['median_elapsed_ms'] ) ) . ' ms' : '—'; ?>
                            </div>
                            <small><?php esc_html_e( 'Request start → wp_loaded', 'samybaxy-hyperdrive' ); ?></small>
                        </div>
                        <div style="padding: 15px; background: #f8d7da; border: 1px solid #f5c6cb; border-radius: 4px;">
                            <h3 style="margin: 0 0 5px 0; color: #721c24; font-size: 13px; text-transform: uppercase;"><?php esc_html_e( 'Median Loaded', 'samybaxy-hyperdrive' ); ?></h3>
                            <div style="font-size: 26px; font-weight: bold; color: #721c24;">
                                <?php echo esc_html( (int) $overall['median_loaded'] ); ?>
                                <span style="font-size: 14px; font-weight: normal;">/ <?php echo esc_html( (int) $overall['median_total'] ); ?></span>
                            </div>
                            <small><?php esc_html_e( 'Plugins loaded / total active', 'samybaxy-hyperdrive' ); ?></small>
                        </div>
                    </div>
                </div>

                <?php if ( ! empty( $no_savings ) ) : ?>
                    <div style="background: #fff3cd; padding: 20px; margin: 20px 0; border-left: 4px solid #f0ad4e; box-shadow: 0 1px 1px rgba(0,0,0,.04);">
                        <h2 style="margin-top: 0;"><?php esc_html_e( 'Patterns where filtering is not helping', 'samybaxy-hyperdrive' ); ?></h2>
                        <p><?php esc_html_e( 'These URL patterns consistently show 0% reduction across 3+ samples. Filtering overhead on these pages may exceed the savings — check on the Essential Plugins tab which plugins can be restricted.', 'samybaxy-hyperdrive' ); ?></p>
                        <ul style="margin: 10px 0 0 20px;">
                            <?php foreach ( $no_savings as $row ) : ?>
                                <li>
                                    <code><?php echo esc_html( $row['pattern'] ); ?></code>
                                    <span style="color: #666;">— <?php
                                    printf(
                                        /* translators: 1: sample count, 2: median loaded plugins, 3: median total plugins */
                                        esc_html__( '%1$d samples, %2$d/%3$d plugins loaded', 'samybaxy-hyperdrive' ),
                                        (int) $row['samples'],
                                        (int) $row['median_loaded'],
                                        (int) $row['median_total']
                                    );
                                    ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <!-- Per-pattern breakdown -->
                <h2><?php esc_html_e( 'Per URL Pattern', 'samybaxy-hyperdrive' ); ?></h2>
                <p class="description">
                    <?php esc_html_e( 'Patterns collapse the third path segment onward to "*", so /shop/product/abc and /shop/product/def roll up together.', 'samybaxy-hyperdrive' ); ?>
                </p>
                <table class="wp-list-table widefat fixed striped">
                    <thead>
                        <tr>
                            <th style="width: 28%;"><?php esc_html_e( 'Pattern', 'samybaxy-hyperdrive' ); ?></th>
                            <th style="width: 10%;"><?php esc_html_e( 'Samples', 'samybaxy-hyperdrive' ); ?></th>
                            <th style="width: 14%;"><?php esc_html_e( 'Median Reduction', 'samybaxy-hyperdrive' ); ?></th>
                            <th style="width: 14%;"><?php esc_html_e( 'Median PHP Time', 'samybaxy-hyperdrive' ); ?></th>
                            <th style="width: 14%;"><?php esc_html_e( 'Loaded / Total', 'samybaxy-hyperdrive' ); ?></th>
                            <th style="width: 20%;"><?php esc_html_e( 'Last Seen', 'samybaxy-hyperdrive' ); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ( $patterns as $row ) : ?>
                            <?php
                            $is_zero = $row['median_reduction'] <= 0;
                            $reduction_color = $is_zero ? '#dc3545' : ( $row['median_reduction'] >= 30 ? '#28a745' : '#856404' );
                            ?>
                            <tr>
                                <td>
                                    <code style="font-size: 12px;"><?php echo esc_html( $row['pattern'] ); ?></code>
                                    <?php if ( ! empty( $row['sample_url'] ) && $row['sample_url'] !== $row['pattern'] ) : ?>
                                        <br><small style="color: #888;"><?php echo esc_html( substr( $row['sample_url'], 0, 80 ) ); ?></small>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo esc_html( (int) $row['samples'] ); ?></td>
                                <td>
                                    <strong style="color: <?php echo esc_attr( $reduction_color ); ?>;">
                                        <?php echo esc_html( number_format( (float) $row['median_reduction'], 1 ) ); ?>%
                                    </strong>
                                </td>
                                <td>
                                    <?php echo $row['median_elapsed_ms'] !== null ? esc_html( (int) $row['median_elapsed_ms'] ) . ' ms' : '—'; ?>
                                </td>
                                <td>
                                    <?php echo esc_html( (int) $row['median_loaded'] ); ?>
                                    <span style="color: #888;">/ <?php echo esc_html( (int) $row['median_total'] ); ?></span>
                                </td>
                                <td><?php echo esc_html( $row['last_seen'] ); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <div style="margin-top: 20px; padding: 15px; background: #f9f9f9; border: 1px solid #ddd; border-radius: 4px;">
                    <form method="post" style="display: inline;">
                        <input type="hidden" name="shypdr_action" value="clear_logs" />
                        <?php wp_nonce_field( 'shypdr_clear_logs_action', 'shypdr_clear_logs_nonce' ); ?>
                        <button type="submit" class="button button-secondary" onclick="return confirm('<?php echo esc_js( __( 'Clear the runtime log file?', 'samybaxy-hyperdrive' ) ); ?>');">
                            <?php esc_html_e( 'Clear Runtime Log', 'samybaxy-hyperdrive' ); ?>
                        </button>
                    </form>
                    <span style="margin-left: 15px; color: #666; font-size: 13px;">
                        <?php
                        printf(
                            /* translators: %s: number of log entries */
                            esc_html__( 'Computed from %s logged samples. The log keeps the newest entries only: at most 2000 are read, from the current file and the one before it (about 100 KB each).', 'samybaxy-hyperdrive' ),
                            esc_html( number_format_i18n( $overall['samples'] ) )
                        );
                        ?>
                    </span>
                </div>

            <?php endif; ?>
        </div>
        <?php
    }
}
