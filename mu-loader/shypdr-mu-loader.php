<?php
/**
 * Plugin Name: Samybaxy's Hyperdrive - MU Loader
 * Plugin URI: https://github.com/samybaxy/samybaxy-hyperdrive
 * Description: High-performance plugin filter using blacklist architecture. Loads everything by default, only restricts known-heavy plugins when not needed. Requires the main Samybaxy's Hyperdrive plugin.
 * Version: 6.1.11
 * Author: samybaxy
 * Author URI: https://github.com/samybaxy
 * License: GPL v2 or later
 *
 * This file MUST be placed in wp-content/mu-plugins/ to work.
 *
 * ARCHITECTURE (v6.2.0 - Blacklist Model + Single-Payload Read):
 * - Loads ALL plugins by default (safe)
 * - Only restricts plugins in the "restrictable set" (built by scanner)
 * - Restrictable plugins load when their URL/content conditions match
 * - Lightweight plugins, page builders, utilities always load
 * - No hardcoded plugin lists — everything is DB-driven
 * - Yields control to page-cache plugins during warmups so cached HTML
 *   reflects a full plugin set
 *
 * PERFORMANCE:
 * - 1 get_option() read for the combined shypdr_mu_payload (autoloaded —
 *   piggybacks on the alloptions cache; zero extra DB queries)
 * - O(1) hash lookups for URL matching
 * - O(m) plugin filtering where m = active plugins
 *
 * @package SamybaxyHyperdrive
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Define constants FIRST so main plugin knows MU-loader is installed
if (!defined('SHYPDR_MU_LOADER_ACTIVE')) {
    define('SHYPDR_MU_LOADER_ACTIVE', true);
    define('SHYPDR_MU_LOADER_VERSION', '6.1.11');
}

// Kill switch for wp-config.php: define('SHYPDR_DISABLE', true);
if (defined('SHYPDR_DISABLE') && SHYPDR_DISABLE) {
    return;
}

// Multisite is not supported yet. Core reads the network's plugin list first and
// the site's own list second; the filter below keeps one result for both, so the
// site would get the network's list instead of its own.
if (function_exists('is_multisite') && is_multisite()) {
    return;
}

// CRITICAL: Never filter on admin, AJAX, REST, CRON, CLI
if (is_admin()) {
    return;
}

if (defined('DOING_AJAX') && DOING_AJAX) {
    return;
}

if (defined('REST_REQUEST') && REST_REQUEST) {
    return;
}

if (defined('DOING_CRON') && DOING_CRON) {
    return;
}

if (defined('WP_CLI') && WP_CLI) {
    return;
}

// Fast URI checks for admin paths, REST API, and AJAX (string operations only, no regex)
// CRITICAL: REST API and AJAX must bypass filtering for checkout payment gateways
// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Read-only early detection, no actions performed
$shypdr_request_uri = isset($_SERVER['REQUEST_URI']) ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : '';
if (strpos($shypdr_request_uri, '/wp-admin') !== false ||
    strpos($shypdr_request_uri, '/wp-login') !== false ||
    strpos($shypdr_request_uri, '/wp-json/') !== false ||
    strpos($shypdr_request_uri, 'rest_route=') !== false ||
    strpos($shypdr_request_uri, 'admin-ajax.php') !== false ||
    strpos($shypdr_request_uri, 'wc-ajax=') !== false ||
    strpos($shypdr_request_uri, 'wc-api=') !== false ||
    strpos($shypdr_request_uri, '/wc-api/') !== false ||
    strpos($shypdr_request_uri, 'wp-activate.php') !== false ||
    strpos($shypdr_request_uri, 'wp-signup.php') !== false ||
    strpos($shypdr_request_uri, 'xmlrpc.php') !== false) {
    return;
}

// Sitemaps and feeds list content of every post type, so every plugin that
// registers one has to be loaded while they are built.
$shypdr_path = strtolower(explode('?', $shypdr_request_uri, 2)[0]);
if (strpos($shypdr_path, '/wp-sitemap') !== false) {
    return;
}
if (strpos($shypdr_path, 'sitemap') !== false &&
    (str_ends_with($shypdr_path, '.xml') || str_ends_with($shypdr_path, '.xsl') || str_ends_with($shypdr_path, '.xml.gz'))) {
    return;
}
$shypdr_segments = explode('/', trim($shypdr_path, '/'));
if (in_array('feed', $shypdr_segments, true) ||
    in_array(end($shypdr_segments), ['rss', 'rss2', 'rdf', 'atom'], true)) {
    return;
}

// Query keys that bypass filtering on any path: sitemaps and feeds, posts
// requested by number (the path says nothing about them), and page-builder
// editors and previews, which need the full plugin set.
$shypdr_bypass_keys = [
    'sitemap', 'sitemap-stylesheet', 'feed',
    'p', 'page_id', 'attachment_id',
    'preview', 'wp_customize', 'customize_changeset_uuid', 'customize_theme',
    'elementor-preview',             // Elementor
    'fl_builder',                    // Beaver Builder
    'et_fb',                         // Divi
    'ct_builder',                    // Oxygen
    'bricks',                        // Bricks
    'breakdance', 'breakdance_iframe', // Breakdance
    'vc_editable', 'vc_action',      // WPBakery
    'tve',                           // Thrive Architect
    'brizy-edit', 'brizy-edit-iframe', // Brizy
    'fb-edit',                       // Avada
    'siteorigin_panels_live_editor', // SiteOrigin
];
// Site-specific additions from wp-config.php: an array or a comma-separated
// string. Plugin filters cannot be registered this early.
if (defined('SHYPDR_BYPASS_QUERY_KEYS')) {
    $shypdr_extra_keys = is_string(SHYPDR_BYPASS_QUERY_KEYS)
        ? array_map('trim', explode(',', SHYPDR_BYPASS_QUERY_KEYS))
        : (array) SHYPDR_BYPASS_QUERY_KEYS;
    $shypdr_bypass_keys = array_merge($shypdr_bypass_keys, array_filter($shypdr_extra_keys, 'is_string'));
}
foreach ($shypdr_bypass_keys as $shypdr_key) {
    // phpcs:ignore WordPress.Security.NonceVerification -- Read-only early detection, no actions performed
    if (isset($_GET[$shypdr_key]) || isset($_POST[$shypdr_key])) {
        return;
    }
}

// Fast action parameter check
// phpcs:ignore WordPress.Security.NonceVerification -- Read-only early detection, prevents plugin loading conflicts
$shypdr_action = isset($_GET['action']) ? sanitize_key(wp_unslash($_GET['action'])) : (isset($_POST['action']) ? sanitize_key(wp_unslash($_POST['action'])) : '');
if ($shypdr_action && in_array($shypdr_action, ['activate', 'deactivate', 'activate-selected', 'deactivate-selected'], true)) {
    return;
}

// Cache-plugin coexistence: when a page cache is mid-warmup, return the
// full plugin set so the cached HTML reflects every feature a real visitor
// could need. Without this, warmers and on-demand visits diverge — the
// cache plugin warms a "minimal" page that lacks plugins the actual
// visitor needed, causing cascading cache misses.
$shypdr_warming = false;

if (defined('WP_IMPORTING') && WP_IMPORTING) {
    $shypdr_warming = true;
}
if (defined('WPSC_CACHE_PRELOAD_IN_PROGRESS') && WPSC_CACHE_PRELOAD_IN_PROGRESS) {
    $shypdr_warming = true;
}
if (defined('WP_ROCKET_PRELOAD') && WP_ROCKET_PRELOAD) {
    $shypdr_warming = true;
}
if (defined('LSCACHE_IS_ESI') && LSCACHE_IS_ESI) {
    // LiteSpeed ESI requests should not be filtered.
    $shypdr_warming = true;
}

if (!$shypdr_warming && isset($_SERVER['HTTP_USER_AGENT'])) {
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Read-only UA sniff
    $shypdr_ua = (string) $_SERVER['HTTP_USER_AGENT'];
    $shypdr_warming_uas = [
        'WP Rocket/Preload',
        'wprocket',
        'lscache_runner',
        'lscache_walker',
        'lsrunner',
        'Cache Crawler',
        'cache-warmer',
        'Super Cache Preload',
        'NitroPack',
        'ShortPixel',
    ];
    foreach ($shypdr_warming_uas as $shypdr_needle) {
        if (stripos($shypdr_ua, $shypdr_needle) !== false) {
            $shypdr_warming = true;
            break;
        }
    }
}

if ($shypdr_warming) {
    return;
}

// Safety net: the MU-loader file may survive a deactivation (e.g., the
// mu-plugins directory wasn't writable, or it was placed manually).
// WordPress loads MU-plugins unconditionally, so without this check a
// deactivated Hyperdrive could keep filtering plugin loads. We bail
// unless the main plugin is currently in active_plugins (or, on
// multisite, in active_sitewide_plugins). active_plugins is autoloaded
// so this is a cache lookup — zero extra DB queries.
$shypdr_main_basename = 'samybaxy-hyperdrive/samybaxy-hyperdrive.php';
$shypdr_main_is_active = in_array(
    $shypdr_main_basename,
    (array) get_option('active_plugins', []),
    true
);

if (!$shypdr_main_is_active && function_exists('is_multisite') && is_multisite()) {
    $shypdr_network_plugins = (array) get_site_option('active_sitewide_plugins', []);
    if (isset($shypdr_network_plugins[$shypdr_main_basename])) {
        $shypdr_main_is_active = true;
    }
}

if (!$shypdr_main_is_active) {
    return;
}

// Pull the combined MU-loader payload. It's autoloaded, so this read
// rides on the same alloptions query WordPress was going to do anyway —
// no extra DB hit. The five separate $wpdb->get_var() calls used in
// 6.1.x have been collapsed into this single get_option() call.
$shypdr_payload = get_option('shypdr_mu_payload', null);

if (!is_array($shypdr_payload) || empty($shypdr_payload['enabled'])) {
    // Legacy fallback for installs upgrading from 6.1.x before the
    // first admin page view has rebuilt the payload. After the main
    // plugin's upgrade hook fires once, this branch is never used.
    $shypdr_payload_enabled = get_option('shypdr_enabled', false);
    if (!$shypdr_payload_enabled) {
        return;
    }
    $shypdr_payload = [
        'enabled'      => true,
        'restrictable' => get_option('shypdr_restrictable_plugins', []),
        'rules'        => get_option('shypdr_restriction_rules', []),
        'lookup'       => get_option('shypdr_url_requirements', []),
        'dep_map'      => get_option('shypdr_dependency_map', []),
        'sitewide'     => get_option('shypdr_sitewide_plugins', []),
    ];
}

// Plain permalinks (/?product=x) cannot be judged from the path. Payloads written
// by 6.1.10 and older have no 'plain' key; permalink_structure is autoloaded, so
// reading it instead costs nothing.
if ($shypdr_payload['plain'] ?? ('' === get_option('permalink_structure', null))) {
    return;
}

/**
 * Blacklist-Based Plugin Filter
 *
 * Instead of whitelisting what to load, this blacklists what to RESTRICT.
 * Everything loads by default. Only known-heavy ecosystems get conditionally
 * restricted when their page conditions aren't met.
 *
 * Data sources (all DB-driven, built by main plugin's scanner):
 * - shypdr_restrictable_plugins: slugs that CAN be restricted
 * - shypdr_restriction_rules: ecosystem => conditions for loading
 * - shypdr_url_requirements: per-page plugin requirements (content-analyzed)
 * - shypdr_dependency_map: plugin dependency graph
 */
class SHYPDR_Early_Filter {

    private static $filtered = false;
    private static $original_count = 0;
    private static $filtered_count = 0;
    private static $loaded_plugins = [];
    private static $filtering_active = false;
    private static $restricted_plugins = [];
    private static $needed_plugins = [];
    private static $original_plugins = [];

    // DB-driven caches (populated once per request)
    private static $restrictable_set = null;
    private static $restriction_rules = null;
    private static $lookup_table = null;
    private static $dependency_map = null;
    private static $sitewide_plugins = null;
    private static $home_path = '';

    // Query keys and cookies that need an ecosystem on any path. The payload's
    // rules add to these; they are built in so that the protection does not
    // depend on the payload having been rebuilt since the loader was updated.
    private static $default_signals = [
        'woocommerce' => [
            'query_keys' => ['add-to-cart', 'download_file', 'remove_item', 'undo_item', 'order_again', 'pay_for_order', 'product_cat', 'product_tag'],
            'cookies'    => ['woocommerce_items_in_cart'],
        ],
        'affiliatewp'  => ['query_keys' => ['ref']],
        'affiliate-wp' => ['query_keys' => ['ref']],
        'learnpress'   => ['query_keys' => ['lp-ajax']],
    ];

    // Plugins that exist under more than one folder name.
    private static $slug_aliases = [
        'affiliatewp'  => 'affiliate-wp',
        'affiliate-wp' => 'affiliatewp',
    ];

    /**
     * Initialize early filtering
     */
    public static function init() {
        add_filter('option_active_plugins', [__CLASS__, 'filter_plugins'], 1, 1);
        add_filter('site_option_active_sitewide_plugins', [__CLASS__, 'filter_sitewide_plugins'], 1, 1);
        add_filter('pre_update_option_active_plugins', [__CLASS__, 'protect_saved_plugins'], 1, 1);
        add_action('update_option_active_plugins', [__CLASS__, 'sync_saved_plugins'], 1, 2);
        add_action('plugins_loaded', [__CLASS__, 'store_filter_data'], 1);
    }

    /**
     * Put the restricted plugins back into a list that is about to be saved.
     *
     * Code that saves active_plugins (deactivate_plugins(), for example) starts
     * from the filtered list, so without this every restricted plugin would be
     * deactivated for good.
     */
    public static function protect_saved_plugins($new) {
        if (!self::$filtered || !is_array($new)) {
            return $new;
        }

        $hidden = array_diff(self::$original_plugins, self::$loaded_plugins);
        if (empty($hidden)) {
            return $new;
        }

        $out = [];
        foreach (self::$original_plugins as $plugin_path) {
            if (in_array($plugin_path, $new, true) || in_array($plugin_path, $hidden, true)) {
                $out[] = $plugin_path;
            }
        }
        // Newly activated plugins
        foreach ($new as $plugin_path) {
            if (!in_array($plugin_path, $out, true)) {
                $out[] = $plugin_path;
            }
        }

        return $out;
    }

    /**
     * Follow a saved change for the rest of the request. filter_plugins() answers
     * from memory, so a second deactivation in the same request would otherwise
     * start from the old list and bring the first plugin back.
     */
    public static function sync_saved_plugins($old, $new) {
        if (!self::$filtered || !is_array($new)) {
            return;
        }

        $hidden = array_diff(self::$original_plugins, self::$loaded_plugins);
        self::$original_plugins = array_values($new);
        self::$loaded_plugins = array_values(array_diff($new, $hidden));
    }

    /**
     * Filter active plugins using blacklist architecture
     *
     * Logic: load everything EXCEPT restrictable plugins whose
     * page conditions are NOT met.
     */
    public static function filter_plugins($plugins) {
        // Recursion guard
        if (self::$filtering_active) {
            return $plugins;
        }

        // Only filter once per request
        if (self::$filtered) {
            return self::$loaded_plugins;
        }

        if (!is_array($plugins)) {
            return $plugins;
        }

        self::$filtering_active = true;
        self::$original_count = count($plugins);
        self::$original_plugins = $plugins;

        try {
            // Step 1: Get restrictable set from DB
            $restrictable = self::get_restrictable_set();

            // SAFE DEFAULT: No restrictable set = no filtering
            if (empty($restrictable)) {
                self::$loaded_plugins = $plugins;
                self::$filtered_count = 0;
                self::$filtered = true;
                self::$filtering_active = false;
                return $plugins;
            }

            // Step 2: Determine which restrictable plugins ARE needed on this page
            $needed = self::detect_needed_plugins();

            // Step 3: Expand needed set with dependencies
            // If woocommerce is needed, all its children are also needed
            $restrictable_flip = array_flip($restrictable);
            $needed = self::expand_with_dependencies($needed, $plugins, $restrictable_flip);

            self::$needed_plugins = $needed;

            // Step 4: Build restriction set = restrictable - needed
            $needed_flip = array_flip($needed);
            $restrict_set = array_diff_key($restrictable_flip, $needed_flip);

            // Step 5: Filter — remove only restricted plugins, keep everything else
            $filtered_plugins = [];
            $restricted_list = [];
            foreach ($plugins as $plugin_path) {
                $slug = self::get_plugin_slug($plugin_path);
                if (isset($restrict_set[$slug])) {
                    $restricted_list[] = $slug;
                } else {
                    $filtered_plugins[] = $plugin_path;
                }
            }

            self::$restricted_plugins = $restricted_list;

            // Safety: Never return fewer than 3 plugins
            if (count($filtered_plugins) < 3) {
                self::$loaded_plugins = $plugins;
                self::$filtered_count = 0;
            } else {
                self::$loaded_plugins = $filtered_plugins;
                self::$filtered_count = self::$original_count - count($filtered_plugins);
            }

            self::$filtered = true;
            self::$filtering_active = false;

            // WordPress's object cache stores the RAW (pre-filter) option
            // value, so the filtered active_plugins list never enters the
            // alloptions cache — no defensive wp_cache_delete needed. The
            // delete used in 6.1.x was actively harmful: it invalidated
            // the alloptions cache key on every cache-miss frontend request,
            // forcing the next get_option() to rehit the DB on hosts with
            // a persistent object cache (Redis on WP Engine, etc.).

            return self::$loaded_plugins;

        } catch (\Throwable $e) {
            self::$filtering_active = false;
            return $plugins;
        }
    }

    /**
     * Detect which restrictable plugins are needed on this page.
     *
     * Checks:
     * 1. URL lookup table (content-analyzed per-page requirements)
     * 2. Restriction rules (query keys, cookies, keyword/URL matching)
     * 3. Search query detection
     *
     * @return array Plugin slugs needed on this page
     */
    private static function detect_needed_plugins() {
        // Plugins required by site-wide header/footer/general templates
        // ALWAYS load. Without this, widgets like the Elementor Pro
        // WooCommerce menu cart in the header render empty on any page
        // whose own content doesn't reference WooCommerce.
        $needed = self::$sitewide_plugins ?? [];

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Read-only URL parsing for plugin detection
        $request_uri = isset($_SERVER['REQUEST_URI']) ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : '';

        // Normalize and extract slug
        $uri = strtok($request_uri, '?');
        $uri = rtrim($uri, '/');
        $parts = explode('/', $uri);
        $slug = end($parts);
        $parent_slug = count($parts) > 1 ? $parts[count($parts) - 2] : '';

        // --- Source 1: Content-analyzed lookup table ---
        $lookup = self::get_lookup_table();

        $segments = self::get_path_segments($uri);

        // The same path as seen from the home page, which can be in a folder
        // (/blog/) and can carry a referral (/ref/12/).
        $home_segments = self::get_path_segments(self::strip_home_path($uri));
        $referral = self::find_path_referral($home_segments);
        if ($referral !== null) {
            $needed[] = 'affiliate-wp';
            array_splice($home_segments, $referral, 2);
        }

        // Homepage detection, including its /page/N/. 'front:' is a reserved key
        // that cannot collide with a slug; the other names serve payloads written by
        // 6.1.10 and older.
        if (empty($segments) || empty($home_segments) || ($home_segments[0] === 'page' && ctype_digit($home_segments[1] ?? ''))) {
            foreach (['front:', 'home', 'front-page', 'homepage', 'frontpage'] as $fp_slug) {
                if (isset($lookup[$fp_slug])) {
                    $needed = array_merge($needed, $lookup[$fp_slug]);
                }
            }
        }

        // Slug match
        if (!empty($slug) && isset($lookup[$slug])) {
            $needed = array_merge($needed, $lookup[$slug]);
        }

        // Path match for hierarchical pages
        $path_key = 'path:' . trim($uri, '/');
        if (isset($lookup[$path_key])) {
            $needed = array_merge($needed, $lookup[$path_key]);
        }

        // Every segment and every leading path, because something can follow the
        // page's own slug (/my-account/orders/, /landing/2/, /page/amp/). A false
        // match only loads more. 'id:' is for permalinks made of the post number.
        foreach ($home_segments === $segments ? [$segments] : [$segments, $home_segments] as $list) {
            $path = '';
            foreach ($list as $segment) {
                $path = $path === '' ? $segment : $path . '/' . $segment;
                foreach ([$segment, 'path:' . $path, 'id:' . $segment] as $key) {
                    if (isset($lookup[$key])) {
                        $needed = array_merge($needed, $lookup[$key]);
                    }
                }
            }
        }

        // --- Source 2: Restriction rules (query keys, cookies, keywords) ---
        $rules = self::get_restriction_rules();
        $lower_uri = strtolower($uri); // WordPress stores %d0, browsers send %D0

        foreach (self::$default_signals as $ecosystem_slug => $signals) {
            if (self::request_has_signal($signals)) {
                $needed[] = $ecosystem_slug;
            }
        }

        foreach ($rules as $ecosystem_slug => $rule) {
            if (is_array($rule) && self::request_has_signal($rule)) {
                $needed[] = $ecosystem_slug;
                continue;
            }

            // Skip logged_in_only rules for logged-out users
            if (!empty($rule['logged_in_only']) && !self::is_user_logged_in_early()) {
                continue;
            }

            // Check keywords against URI
            if (!empty($rule['keywords'])) {
                if (self::uri_matches_keywords($uri, $slug, $parent_slug, $rule['keywords']) ||
                    ($lower_uri !== $uri && self::uri_matches_keywords($lower_uri, strtolower($slug), strtolower($parent_slug), $rule['keywords']))) {
                    $needed[] = $ecosystem_slug;
                }
            }
        }

        // --- Source 3: Search detection ---
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only plugin detection
        if (isset($_GET['s']) || strpos($uri, '/search/') !== false) {
            // Search pages may need various ecosystems — load all restrictable
            // that have content on the site. This is a broad match but safe.
            $needed = array_merge($needed, array_keys($rules));
        }

        return array_unique($needed);
    }

    /**
     * Remove the folder WordPress is in from a path.
     *
     * @param string $uri URI path without the query string
     * @return string
     */
    private static function strip_home_path($uri) {
        $prefix = '/' . self::$home_path;
        if (self::$home_path !== '' && stripos($uri . '/', $prefix . '/') === 0) {
            return (string) substr($uri, strlen($prefix));
        }
        return $uri;
    }

    /**
     * Find an AffiliateWP referral written as part of the path: /pricing/ref/12/.
     *
     * @param array $segments Path segments
     * @return int|null Position of the referral variable
     */
    private static function find_path_referral(array $segments) {
        $variables = self::$default_signals['affiliate-wp']['query_keys'];
        foreach (self::$slug_aliases as $slug) {
            $keys = self::get_restriction_rules()[$slug]['query_keys'] ?? [];
            $variables = array_merge($variables, is_array($keys) ? array_filter($keys, 'is_string') : []);
        }
        $variables = array_map('strtolower', $variables);

        foreach ($segments as $position => $segment) {
            if (isset($segments[$position + 1]) && in_array($segment, $variables, true)) {
                return $position;
            }
        }
        return null;
    }

    /**
     * Split a request path into segments the way post slugs are stored:
     * lower-case (browsers send %D0, WordPress stores %d0), without a file
     * extension, and without the index.php of PATHINFO permalinks.
     *
     * @param string $uri URI path without the query string
     * @return array Non-empty segments
     */
    private static function get_path_segments($uri) {
        $segments = [];
        foreach (explode('/', strtolower($uri)) as $segment) {
            if ($segment === '' || ($segment === 'index.php' && empty($segments))) {
                continue;
            }
            foreach (['.html', '.htm', '.php'] as $extension) {
                if (str_ends_with($segment, $extension)) {
                    $segment = substr($segment, 0, -strlen($extension));
                    break;
                }
            }
            if ($segment !== '') {
                $segments[] = $segment;
            }
        }
        return $segments;
    }

    /**
     * Check whether the request carries one of a rule's query keys, cookies or
     * post type query vars (?post_type=product, ?product=blue-shirt).
     *
     * @param array $rule Rule or default signals
     * @return bool
     */
    private static function request_has_signal(array $rule) {
        // phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- Read-only plugin detection
        foreach (['query_keys', 'post_types'] as $member) {
            if (empty($rule[$member]) || !is_array($rule[$member])) {
                continue;
            }
            foreach ($rule[$member] as $key) {
                if (is_string($key) && (isset($_GET[$key]) || isset($_POST[$key]))) {
                    return true;
                }
            }
        }

        if (isset($_GET['post_type']) && !empty($rule['post_types']) && is_array($rule['post_types'])) {
            foreach ((array) $_GET['post_type'] as $post_type) {
                if (in_array($post_type, $rule['post_types'], true)) {
                    return true;
                }
            }
        }

        if (!empty($rule['cookies']) && is_array($rule['cookies'])) {
            foreach ($rule['cookies'] as $name) {
                if (is_string($name) && !empty($_COOKIE[$name])) {
                    return true;
                }
            }
        }
        // phpcs:enable

        return false;
    }

    /**
     * Expand the "needed" set with everything it has to be loaded together with:
     * the plugins a needed plugin requires, and the add-ons of a needed plugin
     * (woocommerce-subscriptions, jet-woo-builder, etc. for woocommerce). Both
     * are followed until nothing changes, so the order of the map is irrelevant.
     *
     * A dependency map entry has:
     * - depends_on: plugins this one is loaded along with
     * - requires:   the ones among them it cannot work without. Payloads written
     *               by 6.1.11 and older lack it; depends_on then serves as both.
     *
     * @param array $needed Plugin slugs that are needed
     * @param array $active_plugins Full list of active plugin paths
     * @param array $restrictable_set Restrictable slugs as keys
     * @return array Expanded needed set
     */
    private static function expand_with_dependencies($needed, $active_plugins, $restrictable_set) {
        $active_set = [];
        foreach ($active_plugins as $plugin_path) {
            $active_set[self::get_plugin_slug($plugin_path)] = true;
        }

        $requires = [];
        $addons = [];
        foreach (self::get_dependency_map() as $slug => $data) {
            if (!isset($active_set[$slug]) || !is_array($data)) {
                continue;
            }
            $loads_with = isset($data['depends_on']) && is_array($data['depends_on']) ? array_filter($data['depends_on'], 'is_string') : [];
            $requires[$slug] = isset($data['requires']) && is_array($data['requires']) ? array_filter($data['requires'], 'is_string') : $loads_with;
            foreach ($loads_with as $parent) {
                $addons[$parent][] = $slug;
            }
        }

        // Prefix-based detection for add-ons that are not in the dependency map:
        // a-b-c is taken for an add-on of a-b and of a.
        foreach ($active_set as $addon => $unused) {
            $addon = (string) $addon;
            $length = strlen($addon);
            for ($i = strcspn($addon, '-_'); $i < $length; $i += 1 + strcspn($addon, '-_', $i + 1)) {
                $addons[substr($addon, 0, $i)][] = $addon;
            }
            if (strpos($addon, 'woo-') === 0 || strpos($addon, 'wc-') === 0 || strpos($addon, 'jet-woo') === 0) {
                $addons['woocommerce'][] = $addon;
            }
        }

        // slug => whether its add-ons are followed. They are not for a plugin that
        // always loads anyway and is only here because a needed plugin requires it:
        // one Elementor add-on on a page says nothing about the other ones.
        $done = [];
        $queue = [];
        foreach ($needed as $slug) {
            $queue[] = [$slug, true];
        }

        while ($queue) {
            list($slug, $with_addons) = array_pop($queue);
            if (isset($done[$slug]) && ($done[$slug] || !$with_addons)) {
                continue;
            }
            $is_new = !isset($done[$slug]);
            $done[$slug] = $with_addons;

            if (isset(self::$slug_aliases[$slug])) {
                $queue[] = [self::$slug_aliases[$slug], $with_addons];
            }

            if ($is_new) {
                foreach ($requires[$slug] ?? [] as $parent) {
                    $queue[] = [$parent, isset($restrictable_set[$parent])];
                }
            }

            if (!$with_addons) {
                continue;
            }

            foreach ($addons[$slug] ?? [] as $addon) {
                $queue[] = [$addon, isset($restrictable_set[$addon])];
            }

        }

        return array_keys($done);
    }

    /**
     * Check if URI matches any keyword (handles nested paths)
     *
     * @param string $uri Full URI path
     * @param string $slug Last segment of URI
     * @param string $parent_slug Second-to-last segment
     * @param array  $keywords Keywords to check
     * @return bool
     */
    private static function uri_matches_keywords($uri, $slug, $parent_slug, $keywords) {
        if (in_array($slug, $keywords, true) || in_array($parent_slug, $keywords, true)) {
            return true;
        }

        foreach ($keywords as $keyword) {
            if (strpos($uri, '/' . $keyword) !== false ||
                strpos($uri, $keyword . '/') !== false ||
                $uri === $keyword) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check if user is logged in (cookie check)
     */
    private static function is_user_logged_in_early() {
        foreach ($_COOKIE as $name => $value) {
            if (strpos($name, 'wordpress_logged_in_') === 0) {
                return true;
            }
        }
        return false;
    }

    /**
     * Inject the pre-built MU-payload so the getters skip any further
     * DB work. Called once at the bottom of this file after the
     * single get_option() read.
     */
    public static function set_payload(array $payload) {
        self::$restrictable_set = isset($payload['restrictable']) && is_array($payload['restrictable'])
            ? $payload['restrictable'] : [];
        self::$restriction_rules = isset($payload['rules']) && is_array($payload['rules'])
            ? $payload['rules'] : [];
        self::$lookup_table = isset($payload['lookup']) && is_array($payload['lookup'])
            ? $payload['lookup'] : [];
        self::$dependency_map = isset($payload['dep_map']) && is_array($payload['dep_map'])
            ? $payload['dep_map'] : [];
        self::$sitewide_plugins = isset($payload['sitewide']) && is_array($payload['sitewide'])
            ? $payload['sitewide'] : [];
        // Payloads written by 6.1.11 and older have no 'home' key
        self::$home_path = isset($payload['home']) && is_string($payload['home'])
            ? trim($payload['home'], '/') : '';
    }

    private static function get_restrictable_set() {
        return self::$restrictable_set ?? [];
    }

    private static function get_restriction_rules() {
        return self::$restriction_rules ?? [];
    }

    private static function get_lookup_table() {
        return self::$lookup_table ?? [];
    }

    private static function get_dependency_map() {
        return self::$dependency_map ?? [];
    }

    /**
     * Extract plugin slug from path
     */
    private static function get_plugin_slug($plugin_path) {
        $pos = strpos($plugin_path, '/');
        return $pos !== false ? substr($plugin_path, 0, $pos) : $plugin_path;
    }

    /**
     * Filter sitewide plugins for multisite
     */
    public static function filter_sitewide_plugins($plugins) {
        if (!is_array($plugins)) {
            return $plugins;
        }

        $plugin_list = array_keys($plugins);
        $filtered = self::filter_plugins($plugin_list);

        $result = [];
        foreach ($filtered as $plugin) {
            if (isset($plugins[$plugin])) {
                $result[$plugin] = $plugins[$plugin];
            }
        }

        return $result;
    }

    /**
     * Store filter data for main plugin
     */
    public static function store_filter_data() {
        $GLOBALS['shypdr_mu_filter_data'] = [
            'filtered' => self::$filtered,
            'original_count' => self::$original_count,
            'filtered_count' => self::$filtered_count,
            'loaded_plugins' => self::$loaded_plugins,
            'restricted_plugins' => self::$restricted_plugins,
            'needed_plugins' => self::$needed_plugins,
            'original_plugins' => self::$original_plugins,
            'reduction_percent' => self::$original_count > 0
                ? round((self::$filtered_count / self::$original_count) * 100, 1)
                : 0
        ];
    }

    /**
     * Get filter statistics
     */
    public static function get_stats() {
        return [
            'original_count' => self::$original_count,
            'loaded_count' => count(self::$loaded_plugins),
            'filtered_count' => self::$filtered_count,
            'reduction_percent' => self::$original_count > 0
                ? round((self::$filtered_count / self::$original_count) * 100, 1)
                : 0,
            'restricted_plugins' => self::$restricted_plugins,
            'needed_plugins' => self::$needed_plugins,
            'loaded_plugins' => self::$loaded_plugins
        ];
    }
}

// Inject the pre-built payload and initialize early filtering.
SHYPDR_Early_Filter::set_payload($shypdr_payload);
SHYPDR_Early_Filter::init();
