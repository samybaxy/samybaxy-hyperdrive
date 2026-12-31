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
    define('SHYPDR_MU_LOADER_PAYLOAD', 3); // newest payload format this loader reads
}

// Kill switch for wp-config.php: define('SHYPDR_DISABLE', true);
if (defined('SHYPDR_DISABLE') && SHYPDR_DISABLE) {
    return;
}

// On a multisite network filtering has to be switched on in wp-config.php:
// define('SHYPDR_MULTISITE', true);
if (function_exists('is_multisite') && is_multisite() && !(defined('SHYPDR_MULTISITE') && SHYPDR_MULTISITE)) {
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
// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Only compared with fixed strings and array keys, never printed or stored. esc_url_raw() would run a filter and several regexes on every page view.
$shypdr_request_uri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';
$shypdr_path = explode('?', $shypdr_request_uri, 2)[0];
foreach (['/wp-admin', '/wp-login', '/wp-json/', 'admin-ajax.php', '/wc-api/', '/wc-auth/', 'wp-activate.php', 'wp-signup.php', 'xmlrpc.php'] as $shypdr_needle) {
    if (strpos($shypdr_path, $shypdr_needle) !== false) {
        return;
    }
}
if (str_ends_with($shypdr_path, '/wp-json')) {
    return;
}

// Sitemaps and feeds list content of every post type, so every plugin that
// registers one has to be loaded while they are built.
$shypdr_path = strtolower($shypdr_path);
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

// Query keys that bypass filtering on any path: the REST API and WooCommerce's own
// endpoints, sitemaps and feeds, posts requested by number (the path says nothing
// about them), and page-builder editors and previews, which need the full plugin set.
$shypdr_bypass_keys = [
    'rest_route', 'wc-ajax', 'wc-api',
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

// Written by a newer version of the plugin
if (is_array($shypdr_payload) && ($shypdr_payload['v'] ?? 0) > SHYPDR_MU_LOADER_PAYLOAD) {
    return;
}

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

// The network can activate a plugin without any site noticing. Until this site has
// been rebuilt, its data says nothing about that plugin.
if (function_exists('is_multisite') && is_multisite()) {
    $shypdr_network_state = (array) get_site_option('active_sitewide_plugins', []);
    ksort($shypdr_network_state);
    if (($shypdr_payload['network'] ?? '') !== md5(serialize($shypdr_network_state))) {
        return;
    }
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

    // 'site' (active_plugins) and 'network' (active_sitewide_plugins) => paths of
    // the active plugins, hidden ones included. Null until the first list is read.
    private static $lists = null;
    private static $network_times = []; // the network's list as it is stored: path => time
    private static $hidden = []; // slugs left out of this request, as keys
    private static $last = []; // list => [value before, value after filtering]
    private static $filtering_active = false;
    private static $needed_plugins = [];

    // The lists above belong to this site and network. Code that switches to another
    // one has to see that one's lists as they are.
    private static $site_id = null;
    private static $network_id = null;

    // DB-driven caches (populated once per request)
    private static $restrictable_set = null;
    private static $sets = null; // plugin lists the lookup table refers to; null up to payload version 2
    private static $loaded_with = []; // slug => everything restrictable that comes along
    private static $match_part_of_segment = true;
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
        add_filter('pre_update_option_active_plugins', [__CLASS__, 'protect_saved_plugins'], 1, 1);
        add_action('update_option_active_plugins', [__CLASS__, 'sync_saved_plugins'], 1, 2);
        add_action('plugins_loaded', [__CLASS__, 'store_filter_data'], 1);

        if (function_exists('is_multisite') && is_multisite()) {
            self::$site_id = get_current_blog_id();
            self::$network_id = get_current_network_id();
            add_filter('site_option_active_sitewide_plugins', [__CLASS__, 'filter_sitewide_plugins'], 1, 3);
            add_filter('pre_update_site_option_active_sitewide_plugins', [__CLASS__, 'protect_saved_sitewide_plugins'], 1, 4);
            add_action('update_site_option_active_sitewide_plugins', [__CLASS__, 'sync_saved_sitewide_plugins'], 1, 4);
        }
    }

    /**
     * Whether active_plugins currently means the list this request started with
     */
    private static function is_own_site() {
        return self::$site_id === null || get_current_blog_id() === self::$site_id;
    }

    private static function is_own_network($network_id) {
        return $network_id === null || (int) $network_id === (int) self::$network_id;
    }

    /**
     * Put the restricted plugins back into a list that is about to be saved.
     *
     * Code that saves active_plugins (deactivate_plugins(), for example) starts
     * from the filtered list, so without this every restricted plugin would be
     * deactivated for good.
     */
    public static function protect_saved_plugins($new) {
        if (!self::$hidden || !is_array($new) || !self::is_own_site()) {
            return $new;
        }

        $out = [];
        foreach (self::$lists['site'] as $plugin_path) {
            if (in_array($plugin_path, $new, true) || self::is_hidden($plugin_path)) {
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
     * Follow a saved change for the rest of the request. A second deactivation in
     * the same request would otherwise bring the first plugin back.
     */
    public static function sync_saved_plugins($old, $new) {
        if (self::$lists !== null && is_array($new) && self::is_own_site()) {
            self::$lists['site'] = array_values($new);
        }
    }

    /**
     * The same two for the network's list, which is path => time of activation.
     */
    public static function protect_saved_sitewide_plugins($new, $old = null, $option = '', $network_id = null) {
        if (!self::$hidden || !is_array($new) || !self::is_own_network($network_id)) {
            return $new;
        }

        foreach (self::$network_times as $plugin_path => $time) {
            if (!isset($new[$plugin_path]) && self::is_hidden($plugin_path)) {
                $new[$plugin_path] = $time;
            }
        }
        return $new;
    }

    public static function sync_saved_sitewide_plugins($option, $new, $old = null, $network_id = null) {
        if (self::$lists !== null && is_array($new) && self::is_own_network($network_id)) {
            self::$lists['network'] = array_keys($new);
            self::$network_times = $new;
        }
    }

    /**
     * Filter active plugins using blacklist architecture
     *
     * Logic: load everything EXCEPT restrictable plugins whose
     * page conditions are NOT met.
     */
    public static function filter_plugins($plugins) {
        // Recursion guard
        if (self::$filtering_active || !is_array($plugins) || !self::is_own_site()) {
            return $plugins;
        }

        self::decide('site', $plugins);
        if (!self::$hidden) {
            return $plugins;
        }
        if (!isset(self::$last['site']) || self::$last['site'][0] !== $plugins) {
            self::$last['site'] = [$plugins, array_values(array_filter($plugins, function ($plugin_path) {
                return !self::is_hidden($plugin_path);
            }))];
        }
        return self::$last['site'][1];
    }

    /**
     * Filter the network's list. Core reads it before the site's own list.
     */
    public static function filter_sitewide_plugins($plugins, $option = '', $network_id = null) {
        if (self::$filtering_active || !is_array($plugins) || !self::is_own_network($network_id)) {
            return $plugins;
        }

        self::decide('network', $plugins);
        if (!self::$hidden) {
            return $plugins;
        }
        if (!isset(self::$last['network']) || self::$last['network'][0] !== $plugins) {
            self::$last['network'] = [$plugins, array_filter($plugins, function ($plugin_path) {
                return !self::is_hidden($plugin_path);
            }, ARRAY_FILTER_USE_KEY)];
        }
        return self::$last['network'][1];
    }

    private static function is_hidden($plugin_path) {
        return is_string($plugin_path) && isset(self::$hidden[self::get_plugin_slug($plugin_path)]);
    }

    /**
     * Decide once per request which plugins are left out, for both lists together:
     * a plugin of the site can need one of the network.
     *
     * @param string $kind List that is being read, 'site' or 'network'
     * @param array  $plugins Its value
     */
    private static function decide($kind, array $plugins) {
        if (self::$lists !== null) {
            return;
        }

        self::$filtering_active = true; // the options read below come unfiltered
        try {
            $site = $kind === 'site' ? $plugins : (array) get_option('active_plugins', []);
            $network = [];
            if (self::$network_id !== null) {
                $network = $kind === 'network' ? $plugins : (array) get_site_option('active_sitewide_plugins', []);
            }
            self::$lists = ['site' => $site, 'network' => array_keys($network)];
            self::$network_times = $network;
            $all = self::get_original_plugins();

            // SAFE DEFAULT: No restrictable set = no filtering
            $restrictable = array_flip(array_filter(self::get_restrictable_set(), 'is_string'));
            if (!$restrictable) {
                return;
            }

            // Expand the needed set with dependencies: if woocommerce is needed, all
            // its children are also needed
            $needed = self::detect_needed_plugins();
            if (self::$sets === null) {
                $needed = self::expand_with_dependencies($needed, $all, $restrictable);
            } else {
                foreach ($needed as $slug) {
                    $needed = array_merge($needed, self::$loaded_with[$slug] ?? []);
                }
                $needed = array_values(array_unique($needed));
            }
            self::$needed_plugins = $needed;

            $restricted = array_diff_key($restrictable, array_flip($needed));
            $hidden = [];
            $left = 0;
            foreach ($all as $plugin_path) {
                $slug = self::get_plugin_slug($plugin_path);
                if (isset($restricted[$slug])) {
                    $hidden[$slug] = true;
                } else {
                    $left++;
                }
            }

            // Safety: Never leave fewer than 3 plugins
            self::$hidden = $left < 3 ? [] : $hidden;
        } catch (\Throwable $e) {
            self::$hidden = [];
        } finally {
            self::$filtering_active = false;
        }
    }

    /**
     * @return array Paths of all active plugins, the network's first
     */
    private static function get_original_plugins() {
        return array_values(array_unique(array_filter(array_merge(self::$lists['network'] ?? [], self::$lists['site'] ?? []), 'is_string')));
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

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Only compared with array keys and keywords, never printed or stored
        $uri = rtrim(explode('?', (string) ($_SERVER['REQUEST_URI'] ?? ''), 2)[0], '/');

        // --- Source 1: Content-analyzed lookup table ---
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
            $keys = self::$sets !== null ? ['front:'] : ['front:', 'home', 'front-page', 'homepage', 'frontpage'];
        } else {
            $keys = [];
        }

        // Every segment, because something can follow the page's own slug
        // (/my-account/orders/, /landing/2/, /page/amp/). A false match only loads
        // more. 'id:' is for permalinks made of the post number.
        foreach ($segments as $segment) {
            $keys[] = $segment;
            $keys[] = 'id:' . $segment;
        }

        // Payloads up to version 2 have separate entries for the paths of child pages,
        // and names as they were stored
        if (self::$sets === null) {
            $keys[] = (string) substr((string) strrchr('/' . $uri, '/'), 1);
            $keys[] = 'path:' . trim($uri, '/');
            foreach ($home_segments === $segments ? [$segments] : [$segments, $home_segments] as $list) {
                $path = '';
                foreach ($list as $segment) {
                    $path = $path === '' ? $segment : $path . '/' . $segment;
                    $keys[] = 'path:' . $path;
                }
            }
        }

        foreach ($keys as $key) {
            if (isset(self::$lookup_table[$key])) {
                $entry = self::$lookup_table[$key];
                $needed = array_merge($needed, self::$sets === null ? $entry : self::$sets[$entry] ?? null);
            }
        }

        // --- Source 2: Restriction rules (query keys, cookies, keywords) ---
        $rules = self::get_restriction_rules();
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
                $matches = self::$match_part_of_segment
                    ? self::uri_matches_keywords($uri, $rule['keywords']) || self::uri_matches_keywords(strtolower($uri), $rule['keywords'])
                    : self::path_has_keyword('/' . implode('/', $home_segments) . '/', $rule['keywords']);
                if ($matches) {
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
     * Check whether one of the keywords is a segment, or several in a row, of the path.
     *
     * @param string $path Lower-case path with a slash at both ends
     * @param array  $keywords Lower-case keywords without slashes at the ends
     * @return bool
     */
    private static function path_has_keyword($path, array $keywords) {
        foreach ($keywords as $keyword) {
            if (strpos($path, '/' . $keyword . '/') !== false) {
                return true;
            }
        }
        return false;
    }

    /**
     * The same for payloads that were not made for whole segments: 'product' also
     * has to find /product-category/ there.
     *
     * @param string $uri URI path without a slash at the end
     * @param array  $keywords Keywords
     * @return bool
     */
    private static function uri_matches_keywords($uri, $keywords) {
        foreach ($keywords as $keyword) {
            if (strpos($uri, '/' . $keyword) !== false || strpos($uri, $keyword . '/') !== false) {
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
        $get = function ($key) use ($payload) {
            return isset($payload[$key]) && is_array($payload[$key]) ? $payload[$key] : [];
        };

        self::$restriction_rules = $get('rules');
        // Payloads written by 6.1.11 and older have no 'home' key
        self::$home_path = isset($payload['home']) && is_string($payload['home']) ? trim($payload['home'], '/') : '';

        // Version 3 uses other names, so that older loaders find nothing to restrict
        if (($payload['v'] ?? 0) >= 3) {
            self::$restrictable_set = $get('slugs');
            self::$lookup_table = $get('pages');
            self::$sets = $get('sets');
            self::$loaded_with = $get('with');
            self::$sitewide_plugins = $get('always');
            self::$match_part_of_segment = !empty($payload['loose']);
            return;
        }

        self::$restrictable_set = $get('restrictable');
        self::$lookup_table = $get('lookup');
        self::$dependency_map = $get('dep_map');
        self::$sitewide_plugins = $get('sitewide');
    }

    private static function get_restrictable_set() {
        return self::$restrictable_set ?? [];
    }

    private static function get_restriction_rules() {
        return self::$restriction_rules ?? [];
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
     * Store filter data for main plugin
     */
    public static function store_filter_data() {
        $original = self::get_original_plugins();
        $loaded = $restricted = [];
        foreach ($original as $plugin_path) {
            if (self::is_hidden($plugin_path)) {
                $restricted[] = self::get_plugin_slug($plugin_path);
            } else {
                $loaded[] = $plugin_path;
            }
        }

        $GLOBALS['shypdr_mu_filter_data'] = [
            'filtered' => self::$lists !== null,
            'original_count' => count($original),
            'filtered_count' => count($restricted),
            'loaded_plugins' => $loaded,
            'restricted_plugins' => $restricted,
            'needed_plugins' => self::$needed_plugins,
            'original_plugins' => $original,
            'site_id' => self::$site_id,
            'reduction_percent' => $original ? round(count($restricted) / count($original) * 100, 1) : 0
        ];
    }
}

// Inject the pre-built payload and initialize early filtering.
SHYPDR_Early_Filter::set_payload($shypdr_payload);
SHYPDR_Early_Filter::init();
