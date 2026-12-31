<?php
/**
 * What Samybaxy's Hyperdrive does outside its admin pages
 *
 * Loaded on every request, so only what most requests need belongs here: the hooks
 * that keep the index up to date, and the switches for the debug widget and the log.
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

        // Queries saved in JetEngine are not posts. Visitors cannot change them.
        if (is_admin() || !in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
            add_action('shutdown', ['SHYPDR_Jet_Queries', 'handle_request_end']);
        }

        if (is_multisite()) {
            add_action('switch_blog', [__CLASS__, 'forget_site_data'], 10, 0);
        }

        // Plugins can be switched outside wp-admin too, with WP-CLI for example
        add_action('activated_plugin', [$this, 'handle_plugin_change']);
        add_action('deactivated_plugin', [$this, 'handle_plugin_change']);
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

        // Off unless switched on: writing to the log file costs time
        if (get_option('shypdr_runtime_logging', false) && shypdr_is_mu_loader_active()) {
            add_action('wp_loaded', ['SHYPDR_Runtime_Log', 'log_mu_filter_results']);
        }
    }

    /**
     * Queue a rebuild after a plugin was activated or deactivated. It reads the main
     * file of every plugin, which takes too long for the request that did it. Several
     * plugins switched at once make one rebuild.
     */
    public function handle_plugin_change() {
        // The per-page index stays in place until the rebuild replaces it. If it
        // were deleted here, the next post save would write a near-empty one into
        // the MU-loader payload and every other page would lose its plugins.

        shypdr_schedule('shypdr_deferred_rebuild', 15);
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
            shypdr_schedule('shypdr_deferred_rebuild', 15);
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
     * (the rebuild scans all elementor_library posts), and several
     * saves within a few seconds make one rebuild.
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
        shypdr_schedule('shypdr_rebuild_sitewide', 10);
    }

    /**
     * The same for a menu item or navigation: only the site-wide list is rebuilt.
     *
     * @param int $post_id Post ID being saved
     */
    public function schedule_sitewide_refresh($post_id) {
        if (!wp_is_post_revision($post_id) && !wp_is_post_autosave($post_id)) {
            shypdr_schedule('shypdr_refresh_sitewide', 10);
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

        require __DIR__ . '/views/debug-widget.php';
    }
}
