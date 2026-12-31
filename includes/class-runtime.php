<?php
/**
 * What Samybaxy's Hyperdrive does outside its admin pages
 *
 * Loaded on every request, so only what most requests need belongs here: the hooks
 * that keep the index up to date, the runtime log and the debug widget.
 *
 * @package SamybaxyHyperdrive
 */

if (!defined('ABSPATH')) {
    exit;
}

class SHYPDR_Runtime {
    private static $instance = null;

    /**
     * Post types whose content can be part of other posts and of any page. The list
     * is here because these hooks are added on every request, and the content
     * analyzer is not loaded then.
     */
    const TEMPLATE_TYPES = ['elementor_library', 'jet-theme-core', 'jet-engine', 'jet-popup', 'wp_block', 'wp_template', 'wp_template_part'];

    /**
     * Post types that menus consist of. They have no effect on the per-page index.
     */
    const MENU_TYPES = ['nav_menu_item', 'wp_navigation', 'jet-menu'];

    /**
     * Initialize the plugin
     */
    public static function init() {
        if (is_null(self::$instance)) {
            self::$instance = new self();
            self::$instance->setup();
        }
    }

    /**
     * Setup plugin hooks and components.
     *
     * This class is loaded on every request; the admin pages, the scanners and the
     * analyzer are loaded by the first hook that needs them.
     */
    private function setup() {
        $this->setup_content_hooks();

        if (shypdr_is_request_filtered()) {
            // First of all, so that other filters see a complete menu item
            add_filter('wp_setup_nav_menu_item', ['SHYPDR_Menu_Links', 'restore'], PHP_INT_MIN);
            add_filter('pre_update_option_rewrite_rules', 'shypdr_keep_rewrite_rules', PHP_INT_MAX, 2);
        }

        if (is_admin()) {
            SHYPDR_Main::init();
            return;
        }

        $this->setup_frontend_hooks();
    }

    /**
     * Register the hooks that keep the per-page index up to date.
     *
     * Needed on every request type: block-editor saves arrive over REST,
     * scheduled posts are published by cron, and WP-CLI is neither. None of
     * these is is_admin(), and REST_REQUEST is not defined yet at this point.
     * Nothing here runs, and no heavy class loads, until a post is written.
     */
    private function setup_content_hooks() {
        add_action('save_post', [$this, 'analyze_post_requirements'], 20, 2);
        // The REST API stores the page template and post meta after save_post.
        // When nothing changed since then, this second call returns early.
        add_action('wp_after_insert_post', [$this, 'analyze_post_requirements'], 20, 2);
        add_action('delete_post', [$this, 'remove_post_requirements'], 10, 1);

        // Template or reusable block change → schedule sitewide-plugins rebuild.
        // Elementor saves header/footer/general templates as 'elementor_library'
        // posts whose widget set determines which plugins must load on every
        // page. Without this hook a freshly-added WooCommerce menu cart in
        // the header wouldn't propagate to the MU-loader payload.
        // A changed template also has to reach the pages it is displayed on.
        foreach (self::TEMPLATE_TYPES as $template_type) {
            add_action('save_post_' . $template_type, [$this, 'schedule_sitewide_rebuild'], 20, 1);
        }
        foreach (self::MENU_TYPES as $menu_type) {
            add_action('save_post_' . $menu_type, [$this, 'schedule_sitewide_refresh'], 20, 1);
        }
        add_action('delete_post', [$this, 'maybe_schedule_sitewide_rebuild_on_delete'], 20, 1);

        // What the stored addresses of menu links depend on
        foreach (['save_post', 'delete_post'] as $hook) {
            add_action($hook, ['SHYPDR_Menu_Links', 'handle_post_change'], 30, 1);
        }
        foreach (['saved_term', 'delete_term'] as $hook) {
            add_action($hook, ['SHYPDR_Menu_Links', 'handle_term_change'], 10, 3);
        }
        add_action('wp_update_nav_menu_item', ['SHYPDR_Menu_Links', 'handle_item_change'], 20, 2);
        foreach (['add_option_rewrite_rules', 'update_option_rewrite_rules'] as $hook) {
            add_action($hook, ['SHYPDR_Menu_Links', 'handle_new_rewrite_rules'], 10, 0);
        }

        if (is_multisite()) {
            add_action('switch_blog', [__CLASS__, 'forget_site_data'], 10, 0);
        }

        // Plugins can be switched outside wp-admin too, with WP-CLI for example
        add_action('activated_plugin', [$this, 'handle_plugin_activation']);
        add_action('deactivated_plugin', [$this, 'handle_plugin_deactivation']);
    }

    /**
     * Register frontend hooks. Public visitors get only the debug widget
     * (when explicitly enabled).
     */
    private function setup_frontend_hooks() {
        if (get_option('shypdr_debug_enabled', false)) {
            add_action('wp_footer', [$this, 'render_debug_widget']);
            add_action('wp_enqueue_scripts', [$this, 'enqueue_debug_assets']);
        }

        // Runtime logging — opt-in only; default OFF so frontend never
        // writes transients on cache-miss requests. See Phase 1.3.
        if (get_option('shypdr_runtime_logging', false) && shypdr_is_mu_loader_active()) {
            add_action('wp_loaded', [$this, 'log_mu_filter_results']);
        }
    }

    /**
     * Log MU-loader filter results to a rotated file.
     *
     * Opt-in only (shypdr_runtime_logging option). Writes are appended to
     * a JSON-lines file under wp-content/uploads/shypdr-logs/. This avoids
     * the DB write that the previous transient-based log incurred on ~10%
     * of frontend requests.
     */
    public function log_mu_filter_results() {
        $data = shypdr_get_mu_filter_data();
        if (!$data || !$data['filtered']) {
            return;
        }

        if (shypdr_maybe_expire_runtime_logging()) {
            return;
        }

        // Sample only 10% of requests
        if (wp_rand(1, 10) !== 1) {
            return;
        }

        $log_file = self::ensure_runtime_log_file();
        if (!$log_file) {
            return;
        }

        // Directional TTFB proxy — PHP wall time from request start to
        // wp_loaded. Not full TTFB (that includes bytes-out), but enough
        // to see whether filtering is helping or hurting in aggregate.
        $elapsed_ms = null;
        if (isset($_SERVER['REQUEST_TIME_FLOAT'])) {
            $elapsed_ms = (int) round((microtime(true) - (float) $_SERVER['REQUEST_TIME_FLOAT']) * 1000);
        }

        $log = [
            'timestamp' => current_time('mysql'),
            // Path only. Query strings carry order keys, email addresses and tokens.
            'url' => isset($_SERVER['REQUEST_URI']) ? explode('?', esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])), 2)[0] : 'unknown',
            'needed_plugins' => array_slice($data['needed_plugins'] ?? [], 0, 10),
            'restricted_plugins' => array_slice($data['restricted_plugins'] ?? [], 0, 10),
            'plugins_loaded' => count($data['loaded_plugins']),
            'plugins_filtered' => $data['filtered_count'],
            'total_plugins' => $data['original_count'],
            'reduction_percent' => $data['reduction_percent'] . '%',
            'elapsed_ms' => $elapsed_ms,
            'mu_loader' => true,
        ];

        // Naive size-based rotation. error_log type 3 is a fast append; no
        // lock, no DB round-trip.
        if (file_exists($log_file) && filesize($log_file) > 100 * 1024) {
            @rename($log_file, $log_file . '.1');
        }

        @error_log(wp_json_encode($log) . "\n", 3, $log_file);
    }

    /**
     * Create the log directory on demand and lock it down for Apache and IIS.
     * nginx reads neither file, so what protects the log there is its random
     * name. Returns the absolute log file path, or '' if the directory can't
     * be created.
     */
    public static function ensure_runtime_log_file() {
        $log_dir = shypdr_get_runtime_log_dir();
        if ($log_dir === '' || (!is_dir($log_dir) && !wp_mkdir_p($log_dir))) {
            return '';
        }

        $guards = [
            '.htaccess'  => "Require all denied\n",
            'index.html' => '',
            'index.php'  => "<?php\n// Silence is golden.\n",
            'web.config' => '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
                . '<configuration><system.webServer><security><requestFiltering><fileExtensions allowUnlisted="false" />'
                . "</requestFiltering></security></system.webServer></configuration>\n",
        ];
        foreach ($guards as $name => $content) {
            if (!file_exists($log_dir . '/' . $name)) {
                @file_put_contents($log_dir . '/' . $name, $content);
            }
        }

        // Versions up to 6.1.10 wrote full URLs to a file with a fixed name.
        shypdr_delete_runtime_logs(true);

        $suffix = get_option('shypdr_runtime_log_suffix', '');
        if (!is_string($suffix) || $suffix === '') {
            $suffix = wp_generate_password(20, false);
            // add_option() loses to a parallel request that got here first.
            if (!add_option('shypdr_runtime_log_suffix', $suffix, '', false)) {
                $suffix = (string) get_option('shypdr_runtime_log_suffix', $suffix);
            }
        }

        return $log_dir . '/runtime-' . $suffix . '.log';
    }

    /**
     * Handle plugin activation/deactivation.
     *
     * The heavy work — dependency-map rebuild and restrictable-set scan —
     * reads dozens of plugin files (~50KB each) and runs regex over them.
     * On a 150-plugin site that can take 10-30 seconds, which exceeds
     * PHP-FPM timeout during a plugin-management HTTP request and yields
     * 502 Bad Gateway.
     *
     * We defer it to a single background cron event. The
     * event is debounced via wp_next_scheduled so bulk activations
     * (5 plugins toggled at once) coalesce into one rebuild.
     */
    public function handle_plugin_activation() {
        self::handle_plugin_change();
    }

    public function handle_plugin_deactivation() {
        self::handle_plugin_change();
    }

    /**
     * Shared cron schedule for plugin activation/deactivation.
     */
    private static function handle_plugin_change() {
        // The per-page index stays in place until the rebuild replaces it. If it
        // were deleted here, the next post save would write a near-empty one into
        // the MU-loader payload and every other page would lose its plugins.

        // Heavy work — schedule the rebuild ~15 seconds out, debounced.
        if (!wp_next_scheduled('shypdr_deferred_rebuild')) {
            wp_schedule_single_event(time() + 15, 'shypdr_deferred_rebuild');
        }
    }

    /**
     * Code on a network has switched to another site: nothing read so far applies.
     */
    public static function forget_site_data() {
        if (class_exists('SHYPDR_Content_Analyzer', false)) {
            SHYPDR_Content_Analyzer::flush_templates();
        }
        if (class_exists('SHYPDR_Dependency_Detector', false)) {
            SHYPDR_Dependency_Detector::flush();
        }
        if (class_exists('SHYPDR_Scan_Guard', false)) {
            SHYPDR_Scan_Guard::flush();
        }
    }

    /**
     * Analyze post content and cache plugin requirements
     *
     * @param int $post_id Post ID
     * @param WP_Post $post Post object
     */
    public function analyze_post_requirements($post_id, $post) {
        // Bail on revisions, autosaves, and the autosave flag.
        if (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) {
            return;
        }
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        if (is_multisite() && ms_is_switched()) {
            if (!shypdr_is_active_here()) {
                return;
            }
            // The other site's own plugins are not loaded. What is found now counts
            // until that site has looked at the post itself.
            shypdr_reschedule_rebuild(15);
        }

        // Theme-builder templates feed into the analysis of every other post, so
        // a changed template invalidates the "nothing changed" markers below.
        if (in_array($post->post_type, self::TEMPLATE_TYPES, true)) {
            SHYPDR_Content_Analyzer::flush_templates();
            delete_post_meta_by_key('_shypdr_analyzed_hash');
        }

        // Only re-analyze published content.
        if ($post->post_status !== 'publish') {
            return;
        }

        // Skip non-public post types — they never appear on the public
        // frontend so they don't influence per-URL plugin requirements.
        // A type that is not registered in this request may well be public.
        if (get_post_type_object($post->post_type) && !in_array($post->post_type, SHYPDR_Requirements_Cache::get_indexed_post_types(), true)) {
            return;
        }

        // Skip the (potentially expensive) re-analysis when nothing it looks at
        // has changed. This kills the thrash on ACF / meta saves that trigger
        // save_post without changing the post body. The index check matters
        // after Clear Caches or an eviction: the marker survives, the entry
        // does not.
        $hash = self::get_analysis_hash($post);
        $table = SHYPDR_Requirements_Cache::get_lookup_table();
        if (isset($table['id:' . $post_id]) && get_post_meta($post_id, '_shypdr_analyzed_hash', true) === $hash) {
            return;
        }

        SHYPDR_Requirements_Cache::update_post_requirements($post_id);

        update_post_meta($post_id, '_shypdr_analyzed_hash', $hash);
    }

    /**
     * Hash of everything that decides a post's index entries: its content, the
     * keys it is stored under, the active plugins that unknown shortcodes and
     * widgets are matched against, and the plugin version (detection maps).
     *
     * @param WP_Post $post Post object
     * @return string
     */
    private static function get_analysis_hash($post) {
        $elementor_data = get_post_meta($post->ID, '_elementor_data', true);
        $active = SHYPDR_Active_Plugins::get_paths();
        sort($active);

        return md5(serialize([
            SHYPDR_VERSION,
            $active,
            $post->post_type,
            $post->post_type === 'page' ? get_page_uri($post) : $post->post_name,
            get_page_template_slug($post->ID),
            md5($post->post_content),
            md5(is_string($elementor_data) ? $elementor_data : serialize($elementor_data)),
        ]));
    }

    /**
     * Remove post requirements from cache when post is deleted
     *
     * @param int $post_id Post ID
     */
    public function remove_post_requirements($post_id) {
        SHYPDR_Requirements_Cache::remove_post_requirements($post_id);
    }

    /**
     * Schedule a debounced site-wide plugins rebuild. Fired whenever a
     * template or reusable block is saved, since its widget set affects what
     * must always load on every page.
     *
     * Scheduling rather than running inline keeps the editor save fast
     * (the rebuild scans all elementor_library posts), and natural
     * debouncing kicks in via wp_next_scheduled.
     *
     * @since 6.1.7
     * @param int $post_id Post ID being saved
     */
    public function schedule_sitewide_rebuild($post_id) {
        if (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) {
            return;
        }
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        if (!wp_next_scheduled('shypdr_rebuild_sitewide')) {
            wp_schedule_single_event(time() + 10, 'shypdr_rebuild_sitewide');
        }
    }

    /**
     * The same for a menu item or navigation: only the site-wide list is rebuilt.
     *
     * @param int $post_id Post ID being saved
     */
    public function schedule_sitewide_refresh($post_id) {
        if (!wp_is_post_revision($post_id) && !wp_is_post_autosave($post_id) && !wp_next_scheduled('shypdr_refresh_sitewide')) {
            wp_schedule_single_event(time() + 10, 'shypdr_refresh_sitewide');
        }
    }

    /**
     * Same as schedule_sitewide_rebuild but for delete_post. Only fires
     * when the deleted post is a template, reusable block or menu item —
     * avoids unnecessary rebuilds on every post deletion.
     *
     * @since 6.1.7
     * @param int $post_id Post ID being deleted
     */
    public function maybe_schedule_sitewide_rebuild_on_delete($post_id) {
        $post = get_post($post_id);
        if ($post && in_array($post->post_type, self::TEMPLATE_TYPES, true)) {
            $this->schedule_sitewide_rebuild($post_id);
        } elseif ($post && in_array($post->post_type, self::MENU_TYPES, true)) {
            $this->schedule_sitewide_refresh($post_id);
        }
    }

    /**
     * Enqueue debug widget assets
     */
    public function enqueue_debug_assets() {
        if (!current_user_can('manage_options')) {
            return;
        }

        wp_enqueue_style('shypdr-debug', SHYPDR_URL . 'assets/css/debug-widget.css', [], SHYPDR_VERSION);
        wp_enqueue_script('shypdr-debug', SHYPDR_URL . 'assets/js/debug-widget.js', [], SHYPDR_VERSION, true);
    }

    /**
     * Render floating debug widget
     */
    public function render_debug_widget() {
        if (!current_user_can('manage_options')) {
            return;
        }

        $mu_data = shypdr_get_mu_filter_data();
        $mu_loader_active = shypdr_is_mu_loader_active();

        ?>
        <div id="shypdr-debug-widget" class="shypdr-debug-widget">
            <div class="shypdr-debug-toggle">
                <span class="shypdr-debug-title">⚡ Hyperdrive</span>
            </div>
            <div class="shypdr-debug-content">
                <?php if ($mu_loader_active && $mu_data): ?>
                    <div class="shypdr-debug-stat" style="background: #d4edda; padding: 5px; border-radius: 3px; margin-bottom: 10px;">
                        <strong>✅ MU-Loader Active</strong>
                    </div>
                    <div class="shypdr-debug-stat">
                        <strong>Total Plugins:</strong> <?php echo esc_html($mu_data['original_count']); ?>
                    </div>
                    <div class="shypdr-debug-stat">
                        <strong>Loaded:</strong> <?php echo esc_html(count($mu_data['loaded_plugins'])); ?>
                    </div>
                    <div class="shypdr-debug-stat">
                        <strong>Filtered:</strong> <?php echo esc_html($mu_data['filtered_count']); ?>
                    </div>
                    <div class="shypdr-debug-stat highlight">
                        <strong>Reduction:</strong> <?php echo esc_html($mu_data['reduction_percent']); ?>%
                    </div>
                    <hr>
                    <div class="shypdr-debug-section">
                        <strong class="shypdr-section-title">
                            ✓ Loaded Plugins (<?php echo esc_html(count($mu_data['loaded_plugins'])); ?>)
                        </strong>
                        <div class="shypdr-plugin-list-scrollable">
                            <ul>
                                <?php foreach ($mu_data['loaded_plugins'] as $plugin): ?>
                                    <li><span class="shypdr-plugin-bullet">•</span> <?php echo esc_html($plugin); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    </div>
                    <hr>
                    <div class="shypdr-debug-section">
                        <strong class="shypdr-section-title shypdr-collapsible" onclick="this.parentElement.classList.toggle('expanded')">
                            ⊖ Filtered Out (<?php echo esc_html($mu_data['filtered_count']); ?>)
                        </strong>
                        <div class="shypdr-plugin-list-scrollable shypdr-collapsible-content">
                            <ul>
                                <?php
                                $all_plugins = !empty($mu_data['original_plugins']) ? $mu_data['original_plugins'] : [];
                                $loaded_plugins = $mu_data['loaded_plugins'];

                                foreach ($all_plugins as $plugin_path):
                                    if (!in_array($plugin_path, $loaded_plugins, true)):
                                ?>
                                    <li><span class="shypdr-plugin-bullet">•</span> <?php echo esc_html($plugin_path); ?></li>
                                <?php
                                    endif;
                                endforeach;
                                ?>
                            </ul>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="shypdr-debug-stat" style="background: #f8d7da; padding: 5px; border-radius: 3px; margin-bottom: 10px;">
                        <strong>⚠️ MU-Loader Not Active</strong>
                    </div>
                    <p style="color: #721c24; font-size: 12px;">
                        Plugin filtering is not working. Install the MU-Loader from Settings → Samybaxy's Hyperdrive.
                    </p>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }
}
