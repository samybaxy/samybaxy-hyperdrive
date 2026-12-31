<?php
/**
 * Plugin Name: Samybaxy's Hyperdrive
 * Plugin URI: https://github.com/samybaxy/samybaxy-hyperdrive
 * Description: Revolutionary plugin filtering - Load only essential plugins per page. Requires MU-plugin loader for actual performance gains.
 * Version: 6.1.11
 * Author: samybaxy
 * Author URI: https://github.com/samybaxy
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: samybaxy-hyperdrive
 * Requires at least: 6.4
 * Requires PHP: 8.2
 *
 * @package SamybaxyHyperdrive
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Core initialization constants
define('SHYPDR_VERSION', '6.1.11');
define('SHYPDR_PAYLOAD_VERSION', 3); // format of the MU-loader's data, see SHYPDR_Mu_Payload
define('SHYPDR_DIR', plugin_dir_path(__FILE__));
define('SHYPDR_URL', plugin_dir_url(__FILE__));
define('SHYPDR_BASENAME', plugin_basename(__FILE__));

// PSR-style autoloader for SHYPDR_* classes. Heavy admin-only classes
// (~175 KB combined) no longer parse on every frontend request — they load
// only when first referenced.
spl_autoload_register(function ($class) {
    if (strpos($class, 'SHYPDR_') !== 0) {
        return;
    }
    $slug = strtolower(str_replace('_', '-', substr($class, 7)));
    $file = SHYPDR_DIR . 'includes/class-' . $slug . '.php';
    if (file_exists($file)) {
        require_once $file;
    }
});

// Register the runtime init hook. SHYPDR_Runtime loads via the autoloader
// the first time it's referenced (when this hook fires). It loads the admin
// pages (SHYPDR_Main) in wp-admin only.
add_action('plugins_loaded', [SHYPDR_Runtime::class, 'init'], 5);

/**
 * Whether changes to the current site concern this plugin. Always, except when code
 * on a multisite network has switched to another site that does not use it.
 *
 * @return bool
 */
function shypdr_is_active_here() {
    return !is_multisite() || !ms_is_switched() ||
        (get_option('shypdr_enabled', false) && in_array(SHYPDR_BASENAME, SHYPDR_Active_Plugins::get_paths(), true));
}

/**
 * Rebuild the combined MU-loader payload whenever any of its source
 * options change. The payload is autoloaded so the MU-loader reads it
 * from the alloptions cache on every request (zero extra DB queries).
 *
 * @param string $option Option name that triggered the hook.
 */
function shypdr_maybe_rebuild_mu_payload($option) {
    static $sources = [
        'shypdr_enabled',
        'shypdr_restrictable_plugins',
        'shypdr_restriction_rules',
        'shypdr_url_requirements',
        'shypdr_dependency_map',
        'shypdr_sitewide_plugins',
        'shypdr_index_status',
        'permalink_structure',
        'home',
    ];

    if (!in_array($option, $sources, true) || !shypdr_is_active_here()) {
        return;
    }

    SHYPDR_Mu_Payload::write();
}
add_action('updated_option', 'shypdr_maybe_rebuild_mu_payload', 10, 1);
add_action('added_option', 'shypdr_maybe_rebuild_mu_payload', 10, 1);

/**
 * Refresh the front page's entry in the per-page index when a setting that
 * decides what the front page shows changes.
 *
 * @param string $option Option name that triggered the hook.
 */
function shypdr_maybe_refresh_front_entry($option) {
    if (in_array($option, ['show_on_front', 'page_on_front', 'posts_per_page', 'sticky_posts'], true) && shypdr_is_active_here()) {
        SHYPDR_Requirements_Cache::refresh_front_entry();
    }
}
add_action('updated_option', 'shypdr_maybe_refresh_front_entry', 10, 1);
add_action('added_option', 'shypdr_maybe_refresh_front_entry', 10, 1);

/**
 * Schedule a rebuild when a setting changes that decides which addresses belong
 * to which plugin: permalinks, the WooCommerce pages and account endpoints, and
 * the AffiliateWP referral variable.
 *
 * @param string $option Option name that triggered the hook.
 */
function shypdr_maybe_schedule_rebuild($option) {
    $relevant = $option === 'permalink_structure' || $option === 'affwp_settings' ||
        (strpos($option, 'woocommerce_') === 0 &&
            ($option === 'woocommerce_permalinks' || str_ends_with($option, '_page_id') || str_ends_with($option, '_endpoint')));

    if ($relevant && get_option('shypdr_enabled', false) && !wp_next_scheduled('shypdr_deferred_rebuild')) {
        wp_schedule_single_event(time() + 15, 'shypdr_deferred_rebuild');
    }
}
add_action('updated_option', 'shypdr_maybe_schedule_rebuild', 10, 1);
add_action('added_option', 'shypdr_maybe_schedule_rebuild', 10, 1);

/**
 * Queue a refresh of the site-wide list when widgets or theme settings change in a
 * way that matters to it. Some plugins and themes write to these options all the
 * time (counters, caches), so the old and the new value are compared first.
 *
 * @param string $option Option name that triggered the hook.
 * @param mixed  $old    Old value.
 * @param mixed  $new    New value.
 */
function shypdr_maybe_refresh_sitewide($option, $old, $new) {
    $is_content = strpos($option, 'widget_') === 0 || strpos($option, 'theme_mods_') === 0;
    if (!$is_content && $option !== 'sidebars_widgets' && $option !== 'woocommerce_coming_soon') {
        return;
    }
    if (strpos($option, 'theme_mods_') === 0 && $option !== 'theme_mods_' . get_stylesheet()) {
        return;
    }
    if (!get_option('shypdr_enabled', false) || wp_next_scheduled('shypdr_refresh_sitewide')) {
        return;
    }

    if ($is_content) {
        // Looks for shortcodes, blocks and template IDs in these two values only.
        // Widgets one by one, and only those in a sidebar: the option holds inactive
        // ones as well, and moving a widget changes sidebars_widgets.
        $widget_ids = SHYPDR_Content_Analyzer::get_active_widgets(get_option('sidebars_widgets', []));
        $id_base = strpos($option, 'widget_') === 0 ? substr($option, 7) : '';
        $read = function ($value) use ($id_base, $widget_ids) {
            $parts = [$value];
            if ($id_base !== '' && !in_array($id_base, $widget_ids, true)) {
                $parts = array_filter((array) $value, function ($number) use ($id_base, $widget_ids) {
                    return in_array($id_base . '-' . $number, $widget_ids, true);
                }, ARRAY_FILTER_USE_KEY);
            }
            return array_filter(array_map(['SHYPDR_Content_Analyzer', 'read_value'], $parts), function ($document) {
                return $document['plugins'] || $document['references'];
            });
        };
        $same = $read($old) == $read($new);
    } elseif ($option === 'sidebars_widgets') {
        $same = SHYPDR_Content_Analyzer::get_active_widgets($old) === SHYPDR_Content_Analyzer::get_active_widgets($new);
    } else {
        $same = false;
    }
    if (!$same) {
        wp_schedule_single_event(time() + 10, 'shypdr_refresh_sitewide');
    }
}
add_action('updated_option', 'shypdr_maybe_refresh_sitewide', 10, 3);

/**
 * The same for an option that did not exist before.
 *
 * @param string $option Option name that triggered the hook.
 * @param mixed  $value  Value.
 */
function shypdr_maybe_refresh_sitewide_added($option, $value) {
    shypdr_maybe_refresh_sitewide($option, [], $value);
}
add_action('added_option', 'shypdr_maybe_refresh_sitewide_added', 10, 2);

/**
 * Queue a rebuild when the theme is switched or updated: block templates, their
 * parts and patterns are files of the theme.
 */
function shypdr_schedule_theme_rebuild() {
    if (get_option('shypdr_enabled', false) && !wp_next_scheduled('shypdr_rebuild_sitewide')) {
        wp_schedule_single_event(time() + 10, 'shypdr_rebuild_sitewide');
    }
}
add_action('switch_theme', 'shypdr_schedule_theme_rebuild', 10, 0);

/**
 * @param object $upgrader   Unused.
 * @param array  $hook_extra What was installed or updated.
 */
function shypdr_after_theme_update($upgrader, $hook_extra) {
    if (is_array($hook_extra) && ($hook_extra['type'] ?? '') === 'theme') {
        shypdr_schedule_theme_rebuild();
    }
}
add_action('upgrader_process_complete', 'shypdr_after_theme_update', 10, 2);

/**
 * Purge any active page-cache plugin when Hyperdrive's filtering CONFIG
 * changes. Without this, cached HTML built under the previous plugin set
 * keeps serving until natural expiry, hiding the effect of the change
 * and leaving stale per-URL plugin assumptions in the cache.
 *
 * Triggered only for config options, NOT for shypdr_url_requirements —
 * that one updates on every save_post and would thrash the cache.
 *
 * @param string $option Option name that triggered the hook.
 */
function shypdr_maybe_purge_page_cache($option) {
    static $config_options = [
        'shypdr_enabled',
        'shypdr_restrictable_plugins',
        'shypdr_restriction_rules',
        'shypdr_dependency_map',
    ];

    if (!in_array($option, $config_options, true)) {
        return;
    }

    SHYPDR_Mu_Payload::purge_page_cache();
}
add_action('updated_option', 'shypdr_maybe_purge_page_cache', 20, 1);

/**
 * Call known purge APIs of installed page-cache plugins. Each call is
 * gated by function_exists / class_exists so this is a no-op when the
 * plugin isn't installed. Errors are swallowed because we don't want a
 * misbehaving cache plugin to abort a settings save.
 */
function shypdr_purge_page_cache() {
    // NitroPack
    if (function_exists('nitropack_sdk_purge_full_cache')) {
        try { nitropack_sdk_purge_full_cache(); } catch (Throwable $e) {}
    } elseif (class_exists('NitroPack\WordPress\NitroPack')) {
        try {
            do_action('nitropack_integration_purge_all');
        } catch (Throwable $e) {}
    }

    // WP Rocket
    if (function_exists('rocket_clean_domain')) {
        try { rocket_clean_domain(); } catch (Throwable $e) {}
    }

    // LiteSpeed Cache
    if (defined('LSCWP_V') || class_exists('LiteSpeed\Purge')) {
        do_action('litespeed_purge_all');
    }

    // WP Super Cache
    if (function_exists('wp_cache_clear_cache')) {
        try { wp_cache_clear_cache(); } catch (Throwable $e) {}
    }

    // W3 Total Cache
    if (function_exists('w3tc_pgcache_flush')) {
        try { w3tc_pgcache_flush(); } catch (Throwable $e) {}
    }

    // Cache Enabler
    if (class_exists('Cache_Enabler') && method_exists('Cache_Enabler', 'clear_complete_cache')) {
        try { Cache_Enabler::clear_complete_cache(); } catch (Throwable $e) {}
    }

    // SiteGround Optimizer
    if (function_exists('sg_cachepress_purge_cache')) {
        try { sg_cachepress_purge_cache(); } catch (Throwable $e) {}
    }
}

// Activation hook - Run intelligent plugin scan and install MU-loader
register_activation_hook(__FILE__, 'shypdr_activation_handler');

function shypdr_activation_handler() {
    // KEEP ACTIVATION FAST. Heavy work (dependency-map rebuild,
    // restrictable-set scan, content-analyzer) reads dozens of plugin
    // files synchronously — on a 100+ plugin site that exceeds PHP-FPM
    // timeout and yields 502 Bad Gateway. We do only the cheap, safe
    // bits here and defer the rest to a background cron event.

    // Set default options using add_option (won't overwrite existing)
    add_option('shypdr_enabled', false);
    add_option('shypdr_debug_enabled', false);

    // Flag that initial scan is still pending. Admin UI surfaces this
    // until the deferred cron has populated the data.
    update_option('shypdr_needs_setup', true);

    // CRITICAL: Install/update MU-loader during activation. Single file
    // copy — fast and safe even on large sites.
    if (shypdr_can_change_mu_loader()) {
        shypdr_install_mu_loader();
    }

    // Write a *minimal* MU-payload so the MU-loader has something valid
    // to read on the very first post-activation request. enabled=false
    // (which is the just-set default) means the MU-loader bails before
    // doing any filtering work, so an empty payload is fine here.
    try {
        SHYPDR_Mu_Payload::write();
    } catch (\Throwable $e) {
        // Never let payload-write failure break activation.
    }

    // Store current version for upgrade detection
    update_option('shypdr_version', SHYPDR_VERSION);

    // For small sites, run the rebuild SYNCHRONOUSLY during activation —
    // cron-based deferral is unreliable on hosts where WP-Cron is
    // traffic-dependent (most notably WP Engine Alternate Cron). The
    // sitewide-plugins scan + payload write is cheap on small sites
    // (< ~50 templates, < 200 plugins) and avoids the "I activated but
    // nothing happened" UX. Larger sites stay on the deferred path so
    // activation doesn't 502 PHP-FPM.
    global $wpdb;
    $template_count = (int) $wpdb->get_var(
        "SELECT COUNT(*) FROM {$wpdb->posts}
         WHERE post_type = 'elementor_library' AND post_status = 'publish'"
    );
    $active_count = count(SHYPDR_Active_Plugins::get_paths());

    if ($template_count < 50 && $active_count < 100) {
        // What does not fit in the time is finished by cron.
        shypdr_run_full_rebuild(true, 10);
        return;
    }

    // Schedule the heavy scan to run in the background ~30 seconds
    // after activation. WPE Alternate Cron (or any cron runner) will
    // fire it independently of the activation HTTP request — visitors
    // never pay the cost.
    if (!wp_next_scheduled('shypdr_deferred_initial_scan')) {
        wp_schedule_single_event(time() + 30, 'shypdr_deferred_initial_scan');
    }
}

/**
 * Deferred initial scan. Runs out-of-band via WP-Cron so the heavy
 * file I/O and regex work doesn't block the activation HTTP request.
 *
 * Safe to re-run; each rebuilder is idempotent.
 */
function shypdr_run_deferred_initial_scan() {
    shypdr_run_full_rebuild(true);
}
add_action('shypdr_deferred_initial_scan', 'shypdr_run_deferred_initial_scan', 10, 0);

/**
 * Shared deferred rebuild used for:
 * - Plugin activation/deactivation (handle_plugin_change)
 * - Version upgrades (shypdr_check_version_upgrade)
 * - The daily refresh (shypdr_periodic_rebuild)
 *
 * Thin wrapper around shypdr_run_full_rebuild() to keep all rebuild paths
 * (manual button, activation cron, plugin-change cron, upgrade cron) in
 * lockstep. Previously this function diverged from shypdr_run_full_rebuild
 * by omitting the URL-requirements lookup rebuild, which left the lookup
 * table empty after every plugin activation/deactivation until the next
 * save_post slowly refilled it (or the user clicked Rebuild Now).
 */
function shypdr_run_deferred_rebuild() {
    shypdr_run_full_rebuild(true);
}
add_action('shypdr_deferred_rebuild', 'shypdr_run_deferred_rebuild', 10, 0);
add_action('shypdr_periodic_rebuild', 'shypdr_run_deferred_rebuild', 10, 0);

/**
 * Cron handler: carry on with an index build that ran out of time.
 *
 * @param float $seconds Time to spend.
 */
function shypdr_continue_index_build($seconds = 20) {
    if (shypdr_is_request_filtered()) {
        if (!wp_next_scheduled('shypdr_continue_index')) {
            wp_schedule_single_event(time() + 300, 'shypdr_continue_index');
        }
        return;
    }
    if (function_exists('wp_raise_memory_limit')) {
        wp_raise_memory_limit('admin');
    }
    if (function_exists('set_time_limit')) {
        @set_time_limit(120);
    }
    // The process that holds the lock clears this event when it completes the build
    if (SHYPDR_Requirements_Cache::run_index_build($seconds, false) === 'locked' && !wp_next_scheduled('shypdr_continue_index')) {
        wp_schedule_single_event(time() + 300, 'shypdr_continue_index');
    }
}
add_action('shypdr_continue_index', 'shypdr_continue_index_build', 10, 0);

/**
 * Whether the MU-loader left plugins out of this request. Nothing may be rebuilt
 * then: their post types are not registered, and active_plugins is shortened.
 * Happens with ALTERNATE_WP_CRON, which runs events inside front-end requests.
 *
 * @return bool
 */
function shypdr_is_request_filtered() {
    return !empty($GLOBALS['shypdr_mu_filter_data']['filtered_count']);
}

/**
 * Filter: do not store rewrite rules that were made while plugins were left out of
 * the request. Core makes new rules in the first request after a flush. Without the
 * rules of the missing plugins, all their pages would be "not found" until the next
 * flush. This request uses its own rules; a cron event makes complete ones.
 *
 * @param mixed $new Rules to be stored.
 * @param mixed $old Stored rules.
 * @return mixed
 */
function shypdr_keep_rewrite_rules($new, $old) {
    if (empty($new)) {
        return $new; // a flush
    }
    if (!wp_next_scheduled('shypdr_make_rewrite_rules')) {
        wp_schedule_single_event(time(), 'shypdr_make_rewrite_rules');
    }
    return $old;
}

/**
 * Cron handler: make and store the rewrite rules, unless that has happened.
 */
function shypdr_make_rewrite_rules() {
    if (!shypdr_is_request_filtered() && !get_option('rewrite_rules')) {
        flush_rewrite_rules(false);
    }
}
add_action('shypdr_make_rewrite_rules', 'shypdr_make_rewrite_rules', 10, 0);

/**
 * Cron handler: rebuild the site-wide plugins set.
 *
 * Triggered on edits to templates (header, footer, etc.) and reusable blocks.
 * Then rebuilds the per-page index too, because a template also counts for the
 * posts that it is displayed for and the pages that embed it.
 * Fires from a debounced wp_schedule_single_event so multiple edits within
 * a few seconds coalesce into one rebuild.
 *
 * @since 6.1.7
 */
function shypdr_run_sitewide_rebuild() {
    if (shypdr_is_request_filtered()) {
        if (!wp_next_scheduled('shypdr_rebuild_sitewide')) {
            wp_schedule_single_event(time() + 300, 'shypdr_rebuild_sitewide');
        }
        return;
    }
    if (function_exists('set_time_limit')) {
        @set_time_limit(60);
    }
    try {
        SHYPDR_Content_Analyzer::flush_templates();
        SHYPDR_Requirements_Cache::rebuild_sitewide_plugins();
        if (SHYPDR_Requirements_Cache::run_index_build(20) === 'locked' && !wp_next_scheduled('shypdr_rebuild_sitewide')) {
            wp_schedule_single_event(time() + 60, 'shypdr_rebuild_sitewide');
        }
    } catch (\Throwable $e) {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('[shypdr] sitewide rebuild failed: ' . $e->getMessage());
        }
    }
}
add_action('shypdr_rebuild_sitewide', 'shypdr_run_sitewide_rebuild', 10, 0);

/**
 * Cron handler: rebuild the site-wide plugins set only.
 *
 * Triggered by changes to widgets, menus and theme settings. These are not part of
 * any post, so the per-page index stays as it is.
 */
function shypdr_run_sitewide_refresh() {
    if (shypdr_is_request_filtered()) {
        if (!wp_next_scheduled('shypdr_refresh_sitewide')) {
            wp_schedule_single_event(time() + 300, 'shypdr_refresh_sitewide');
        }
        return;
    }
    SHYPDR_Content_Analyzer::flush_templates();
    shypdr_run_light_rebuild();
}
add_action('shypdr_refresh_sitewide', 'shypdr_run_sitewide_refresh', 10, 0);

/**
 * Rebuild of every cached data source the MU-loader needs.
 * Shared body between the cron handlers, the "Rebuild Now" button and the
 * admin_init safety net.
 *
 * Each step is wrapped so one failure doesn't break the others. The per-page
 * index is built last. On a large site it does not fit in one request: cron
 * then finishes it, and the index in use stays until that is done.
 *
 * @since 6.1.8
 * @param bool  $include_heavy Whether to rebuild the dependency map, the
 *                             restrictable set and the per-page index. When
 *                             false, only the sitewide-plugins rebuild + payload
 *                             write run — cheap enough for inline admin_init.
 * @param float $seconds       Time to spend on the per-page index.
 * @return array Result counts for each step.
 */
function shypdr_run_full_rebuild($include_heavy = true, $seconds = 20) {
    $results = [];

    if (shypdr_is_request_filtered()) {
        shypdr_reschedule_rebuild(300);
        return ['lookup' => __('error: some plugins are not loaded in this request; trying again in the background', 'samybaxy-hyperdrive')];
    }

    if (function_exists('wp_raise_memory_limit')) {
        wp_raise_memory_limit('admin');
    }
    if (function_exists('set_time_limit')) {
        @set_time_limit(120);
    }

    if (!$include_heavy) {
        return shypdr_run_light_rebuild();
    }

    if (!SHYPDR_Requirements_Cache::acquire_lock()) {
        shypdr_reschedule_rebuild(60);
        return ['lookup' => __('another rebuild is running; this one follows in the background', 'samybaxy-hyperdrive')];
    }

    SHYPDR_Mu_Payload::hold();
    try {
        try {
            SHYPDR_Dependency_Detector::rebuild_dependency_map();
            $results['dependency_map'] = 'ok';
        } catch (\Throwable $e) {
            $results['dependency_map'] = 'error: ' . $e->getMessage();
        }

        try {
            SHYPDR_Plugin_Scanner::rebuild_restrictable_data();
            $results['restrictable'] = 'ok';
        } catch (\Throwable $e) {
            $results['restrictable'] = 'error: ' . $e->getMessage();
        }

        $no_errors = !in_array(false, array_map(function ($result) {
            return $result === 'ok';
        }, $results), true);

        // Per-URL requirements lookup. Re-analyzes published posts of every public
        // type for shortcodes, blocks, Elementor widgets, and templates, and brings
        // the site-wide set along. Bounded by LOOKUP_MAX_ENTRIES so the resulting
        // option stays within the autoload budget on large sites.
        try {
            if (SHYPDR_Requirements_Cache::run_index_build($seconds, true, $no_errors) === 'done') {
                $status = SHYPDR_Requirements_Cache::get_index_status();
                $results['lookup'] = $status['posts'];
                $results['sitewide'] = count(SHYPDR_Requirements_Cache::get_sitewide_plugins());
            } else {
                $results['lookup'] = __('continues in the background', 'samybaxy-hyperdrive');
            }
        } catch (\Throwable $e) {
            $results['lookup'] = 'error: ' . $e->getMessage();
        }

        try {
            SHYPDR_Mu_Payload::write();
            SHYPDR_Mu_Payload::release();
            $results['payload'] = 'ok';
        } catch (\Throwable $e) {
            $results['payload'] = 'error: ' . $e->getMessage();
        }
    } finally {
        SHYPDR_Requirements_Cache::release_lock();
    }

    return $results;
}

/**
 * The part of a rebuild that is cheap enough for an admin page load. Does not
 * count as a rebuild for the "last rebuild" time.
 *
 * @return array Result counts for each step.
 */
function shypdr_run_light_rebuild() {
    try {
        $results = ['sitewide' => SHYPDR_Requirements_Cache::rebuild_sitewide_plugins()];
        SHYPDR_Mu_Payload::write();
        $results['payload'] = 'ok';
        return $results;
    } catch (\Throwable $e) {
        return ['sitewide' => 'error: ' . $e->getMessage()];
    }
}

/**
 * Rebuild when the network has activated or deactivated a plugin since this site was
 * scanned. The MU-loader does not filter until then. Only the site on which it was
 * done receives the activation hooks.
 */
function shypdr_follow_network_plugins() {
    if (!is_multisite() || !get_option('shypdr_enabled', false)) {
        return;
    }
    $payload = get_option('shypdr_mu_payload', []);
    if (is_array($payload) && ($payload['network'] ?? '') !== SHYPDR_Active_Plugins::get_network_hash()) {
        shypdr_reschedule_rebuild(15);
    }
}
add_action('plugins_loaded', 'shypdr_follow_network_plugins', 6);

/**
 * Queue a full rebuild, unless one is queued already.
 *
 * @param int $delay Seconds from now.
 */
function shypdr_reschedule_rebuild($delay) {
    if (!wp_next_scheduled('shypdr_deferred_rebuild')) {
        wp_schedule_single_event(time() + $delay, 'shypdr_deferred_rebuild');
    }
}

/**
 * Admin_init safety net.
 *
 * WP-Cron on WP Engine (and other hosts) is traffic-dependent: scheduled
 * events can sit in the queue for hours without firing. When that happens,
 * data the MU-loader needs can be missing — most visibly, header widgets
 * (menu cart) rendering empty because the sitewide-plugins set was never
 * built.
 *
 * This safety net runs on admin_init for administrators, when
 * Hyperdrive is enabled. It keeps the daily refresh scheduled and fills in the
 * cheap data (sitewide plugins, payload) when it is missing. Scanning plugins and
 * posts takes too long for a page load: that is queued, and a notice with a
 * button is shown until it has happened (shypdr_missing_data_notice()).
 *
 * @since 6.1.8
 */
function shypdr_admin_init_safety_net() {
    // Administrators of a site in a network cannot activate plugins
    if (!current_user_can('manage_options')) {
        return;
    }
    if (!get_option('shypdr_enabled', false)) {
        return;
    }

    if (!wp_next_scheduled('shypdr_periodic_rebuild')) {
        wp_schedule_event(time() + DAY_IN_SECONDS, 'daily', 'shypdr_periodic_rebuild');
    }

    if (!SHYPDR_Requirements_Cache::is_payload_stale()) {
        return;
    }

    // Throttle: only attempt once per 5 minutes to avoid running on every
    // admin page load if a rebuild keeps failing for some reason.
    $last_attempt = (int) get_transient('shypdr_safety_net_last_attempt');
    if ($last_attempt && (time() - $last_attempt) < 300) {
        return;
    }
    set_transient('shypdr_safety_net_last_attempt', time(), 600);

    if (SHYPDR_Requirements_Cache::needs_full_rebuild()) {
        shypdr_reschedule_rebuild(15);
    }
    if (false === get_option('shypdr_sitewide_plugins', false) || false === get_option('shypdr_mu_payload', false)) {
        shypdr_run_full_rebuild(false);
    }
}
add_action('admin_init', 'shypdr_admin_init_safety_net', 99);

/**
 * Say that data is missing until a full rebuild has completed.
 */
function shypdr_missing_data_notice() {
    if (!current_user_can('manage_options') || !get_option('shypdr_enabled', false) || !SHYPDR_Requirements_Cache::needs_full_rebuild()) {
        return;
    }
    ?>
    <div class="notice notice-warning">
        <form method="post" action="<?php echo esc_url( admin_url( 'options-general.php?page=shypdr-settings' ) ); ?>">
            <p>
                <strong><?php esc_html_e( 'Samybaxy\'s Hyperdrive:', 'samybaxy-hyperdrive' ); ?></strong>
                <?php esc_html_e( 'Your plugins and pages have not been scanned by this version yet. A scan is scheduled in the background. If this notice stays, start it here.', 'samybaxy-hyperdrive' ); ?>
                <input type="hidden" name="shypdr_action" value="rebuild_all" />
                <?php wp_nonce_field( 'shypdr_rebuild_all_action', 'shypdr_rebuild_all_nonce' ); ?>
                <button type="submit" class="button button-primary"><?php esc_html_e( 'Rebuild Now', 'samybaxy-hyperdrive' ); ?></button>
            </p>
        </form>
    </div>
    <?php
}
add_action('admin_notices', 'shypdr_missing_data_notice');

/**
 * Check for plugin version upgrade.
 *
 * Heavy rebuild work is deferred to the shypdr_deferred_rebuild cron event
 * so it doesn't 502 on the first admin page load after upgrade. We do the
 * minimal synchronous work here: bump the stored version and ensure the
 * MU-loader file is up to date (single file copy — fast).
 */
function shypdr_check_version_upgrade() {
    $stored_version = get_option('shypdr_version', '0');

    if (version_compare($stored_version, SHYPDR_VERSION, '<')) {
        // Cheap synchronous: update MU-loader file (single copy operation).
        if (shypdr_is_mu_loader_installed() || shypdr_can_change_mu_loader()) {
            shypdr_install_mu_loader();
        }

        // Versions up to 6.1.10 logged full URLs to a guessable public file.
        shypdr_delete_runtime_logs(true);

        // A list of every plugin with its description, stored by earlier versions
        if (function_exists('wp_set_option_autoload')) {
            wp_set_option_autoload('shypdr_plugin_analysis', false);
        }

        // Store new version BEFORE scheduling cron so reruns are idempotent.
        update_option('shypdr_version', SHYPDR_VERSION);

        // Defer the heavy rebuild — gives PHP-FPM time to return 200.
        if (!wp_next_scheduled('shypdr_deferred_rebuild')) {
            wp_schedule_single_event(time() + 15, 'shypdr_deferred_rebuild');
        }
    }
}
add_action('admin_init', 'shypdr_check_version_upgrade');

/**
 * Replace an outdated MU-loader file on any request.
 *
 * Background auto-updates replace the plugin without anyone opening wp-admin,
 * and until then the old loader would keep running. The constant holds the
 * version of the loader that this request started with.
 *
 * One attempt per version every 10 minutes, whether it worked or not: a
 * read-only folder fails every time, and an OPcache that ignores file changes
 * keeps reporting the old version after a successful copy.
 */
function shypdr_maybe_update_mu_loader() {
    if (!defined('SHYPDR_MU_LOADER_VERSION') ||
        (SHYPDR_MU_LOADER_VERSION === SHYPDR_VERSION && shypdr_can_mu_loader_read_payload())) {
        return;
    }
    if (get_transient('shypdr_mu_update_attempt') === SHYPDR_VERSION) {
        return;
    }
    set_transient('shypdr_mu_update_attempt', SHYPDR_VERSION, 600);

    shypdr_install_mu_loader();
    shypdr_delete_runtime_logs(true);
}
add_action('plugins_loaded', 'shypdr_maybe_update_mu_loader', 1);

/**
 * Whether the MU-loader this request started with knows the current payload format.
 *
 * @return bool
 */
function shypdr_can_mu_loader_read_payload() {
    return (defined('SHYPDR_MU_LOADER_PAYLOAD') ? SHYPDR_MU_LOADER_PAYLOAD : 2) >= SHYPDR_PAYLOAD_VERSION;
}

/**
 * Message for an MU-loader installation error code.
 *
 * @param string $code Error code from shypdr_install_mu_loader().
 * @return string
 */
function shypdr_get_mu_error_message( $code ) {
    $messages = [
        'source_missing' => __( 'MU-loader source file not found', 'samybaxy-hyperdrive' ),
        'mkdir_failed'   => __( 'Could not create mu-plugins directory', 'samybaxy-hyperdrive' ),
        'not_writable'   => __( 'mu-plugins directory is not writable', 'samybaxy-hyperdrive' ),
        'copy_failed'    => __( 'Could not copy MU-loader file', 'samybaxy-hyperdrive' ),
    ];
    return $messages[ $code ] ?? __( 'Unknown error', 'samybaxy-hyperdrive' );
}

/**
 * Whether the MU-loader file may be installed or removed in this request. On a
 * multisite network it runs on every site, so that is up to the network's admins.
 *
 * @return bool
 */
function shypdr_can_change_mu_loader() {
    return !is_multisite() || (defined('WP_CLI') && WP_CLI) || current_user_can('manage_network_plugins');
}

/**
 * Install MU-plugin loader automatically
 *
 * @return bool|WP_Error Success or error
 */
function shypdr_install_mu_loader() {
    $mu_plugins_dir = WPMU_PLUGIN_DIR;
    $source_file = SHYPDR_DIR . 'mu-loader/shypdr-mu-loader.php';
    $dest_file = $mu_plugins_dir . '/shypdr-mu-loader.php';

    // Check if source file exists
    if ( ! file_exists( $source_file ) ) {
        return new WP_Error( 'source_missing', shypdr_get_mu_error_message( 'source_missing' ) );
    }

    // Create mu-plugins directory if it doesn't exist
    if ( ! file_exists( $mu_plugins_dir ) ) {
        if ( ! wp_mkdir_p( $mu_plugins_dir ) ) {
            return new WP_Error( 'mkdir_failed', shypdr_get_mu_error_message( 'mkdir_failed' ) );
        }
    }

    // Check if we can write to mu-plugins directory
    // Use WordPress filesystem check instead of is_writable()
    if ( ! wp_is_writable( $mu_plugins_dir ) ) {
        return new WP_Error( 'not_writable', shypdr_get_mu_error_message( 'not_writable' ) );
    }

    // Copy to a temporary name, then rename: a request that arrives halfway
    // must never include half a file. The name must not end in .php, because
    // WordPress loads every .php file in this directory.
    $temp_file = $mu_plugins_dir . '/shypdr-mu-loader.' . uniqid( '', true ) . '.tmp';
    if ( ! @copy( $source_file, $temp_file ) || ! @rename( $temp_file, $dest_file ) ) {
        if ( file_exists( $temp_file ) ) {
            @unlink( $temp_file );
        }
        return new WP_Error( 'copy_failed', shypdr_get_mu_error_message( 'copy_failed' ) );
    }

    // wp_opcache_invalidate() is an admin include, so it is missing on the
    // front-end requests that install an auto-updated loader.
    if ( function_exists( 'wp_opcache_invalidate' ) ) {
        wp_opcache_invalidate( $dest_file, true );
    } elseif ( function_exists( 'opcache_invalidate' ) ) {
        @opcache_invalidate( $dest_file, true );
    }

    return true;
}

/**
 * Uninstall MU-plugin loader
 *
 * @return bool Success
 */
function shypdr_uninstall_mu_loader() {
    $dest_file = WPMU_PLUGIN_DIR . '/shypdr-mu-loader.php';

    if (file_exists($dest_file)) {
        return wp_delete_file($dest_file);
    }

    return true;
}

/**
 * Check if the MU-loader file was loaded when this request started. Only then
 * is SHYPDR_MU_LOADER_VERSION defined.
 *
 * @return bool
 */
function shypdr_is_mu_loader_running() {
    return defined('SHYPDR_MU_LOADER_ACTIVE') && SHYPDR_MU_LOADER_ACTIVE === true && defined('SHYPDR_MU_LOADER_VERSION');
}

/**
 * Check if the MU-loader file is in place. It may have been installed during
 * this request, in which case it runs from the next one.
 *
 * @return bool
 */
function shypdr_is_mu_loader_installed() {
    return file_exists(WPMU_PLUGIN_DIR . '/shypdr-mu-loader.php');
}

/**
 * Check if MU-loader is running, or installed and about to run
 *
 * @return bool
 */
function shypdr_is_mu_loader_active() {
    return shypdr_is_mu_loader_running() || shypdr_is_mu_loader_installed();
}

/**
 * Why the MU-loader does not filter on this site although it is in place.
 *
 * @return string 'constant' (SHYPDR_DISABLE), 'multisite', 'outdated' (it cannot read the
 *                data of this version) or ''
 */
function shypdr_get_filtering_blocker() {
    if (defined('SHYPDR_DISABLE') && SHYPDR_DISABLE) {
        return 'constant';
    }
    if (is_multisite() && !(defined('SHYPDR_MULTISITE') && SHYPDR_MULTISITE)) {
        return 'multisite';
    }
    return shypdr_is_mu_loader_running() && !shypdr_can_mu_loader_read_payload() ? 'outdated' : '';
}

/**
 * Get MU-loader filter data
 *
 * @return array|null Filter data or null if not available
 */
function shypdr_get_mu_filter_data() {
    if (!shypdr_is_mu_loader_active()) {
        return null;
    }

    return $GLOBALS['shypdr_mu_filter_data'] ?? null;
}

/**
 * Folder that holds the runtime log.
 *
 * @return string Absolute path, or '' when the uploads folder is unavailable.
 */
function shypdr_get_runtime_log_dir() {
    $upload_dir = wp_upload_dir();
    return empty($upload_dir['error']) ? trailingslashit($upload_dir['basedir']) . 'shypdr-logs' : '';
}

/**
 * Delete runtime log files.
 *
 * @param bool $legacy_only Only the fixed-name files written up to 6.1.10.
 */
function shypdr_delete_runtime_logs($legacy_only = false) {
    $log_dir = shypdr_get_runtime_log_dir();
    if ($log_dir === '' || !is_dir($log_dir)) {
        return;
    }

    $names = ['runtime.log', 'runtime.log.1'];
    if (!$legacy_only) {
        $names = array_merge($names, preg_grep('/^runtime-.*\.log(\.1)?$/', scandir($log_dir) ?: []));
    }
    foreach ($names as $name) {
        if (file_exists($log_dir . '/' . $name)) {
            @unlink($log_dir . '/' . $name);
        }
    }
}

/**
 * Remember when runtime logging was switched on.
 *
 * @param string $option Option name that triggered the hook.
 */
function shypdr_track_runtime_logging($option) {
    if ($option !== 'shypdr_runtime_logging') {
        return;
    }
    if (get_option('shypdr_runtime_logging', false)) {
        update_option('shypdr_runtime_logging_since', time());
    } else {
        delete_option('shypdr_runtime_logging_since');
    }
}
add_action('updated_option', 'shypdr_track_runtime_logging', 10, 1);
add_action('added_option', 'shypdr_track_runtime_logging', 10, 1);

/**
 * Switch runtime logging off once it has been on for 7 days.
 *
 * @return bool True when it was switched off just now.
 */
function shypdr_maybe_expire_runtime_logging() {
    if (!get_option('shypdr_runtime_logging', false)) {
        return false;
    }

    $since = (int) get_option('shypdr_runtime_logging_since', 0);
    if ($since === 0) {
        // Was already on before the time limit existed: the period starts now.
        update_option('shypdr_runtime_logging_since', time());
        return false;
    }
    if (time() - $since < WEEK_IN_SECONDS) {
        return false;
    }

    update_option('shypdr_runtime_logging', 0);
    return true;
}
add_action('admin_init', 'shypdr_maybe_expire_runtime_logging');

// Deactivation hook - Cleanup
register_deactivation_hook(__FILE__, 'shypdr_deactivation_handler');

/**
 * @param bool $network_wide Whether the whole network deactivates the plugin.
 */
function shypdr_deactivation_handler($network_wide = false) {
    shypdr_stop_site();

    // Clear all caches on deactivation
    SHYPDR_Detection_Cache::clear_all_caches();
    delete_transient('shypdr_logs');

    // Tear down the MU-loader so a deactivated Hyperdrive never touches
    // a request. WordPress always loads MU-plugins regardless of plugin
    // activation state, so we have to physically remove the file. It is
    // re-installed automatically by shypdr_activation_handler() when the
    // plugin is reactivated.
    //
    // On a network the file serves every site. One that still uses it would be
    // left without filtering, while a file that stays does no harm: the loader
    // checks that the plugin is active.
    if (!is_multisite() || ($network_wide && shypdr_stop_network())) {
        shypdr_uninstall_mu_loader();
    }

    // Note: user preferences (shypdr_enabled, shypdr_essential_plugins,
    // etc.) are intentionally preserved so a reactivation restores the
    // previous setup. They are only removed on uninstall.
}

/**
 * Cancel what is scheduled on the current site and drop what must not be used after
 * a reactivation. Without a payload the MU-loader does not filter.
 */
function shypdr_stop_site() {
    foreach (['shypdr_deferred_initial_scan', 'shypdr_deferred_rebuild', 'shypdr_rebuild_sitewide', 'shypdr_refresh_sitewide',
        'shypdr_continue_index', 'shypdr_periodic_rebuild', 'shypdr_make_rewrite_rules'] as $hook) {
        if (wp_next_scheduled($hook)) {
            wp_clear_scheduled_hook($hook);
        }
    }
    delete_option('shypdr_index_build');
    delete_option('shypdr_rebuild_lock');
    delete_option('shypdr_mu_payload');
}

/**
 * The same for every site of a network that deactivates the plugin, as far as that
 * is possible within a few seconds. Sites that are not reached keep events nobody
 * listens to, and data that no longer counts: the network's activation times are part
 * of what the MU-loader compares.
 *
 * @param float $seconds Time to spend.
 * @return bool True when it is certain that no site uses the plugin any more.
 */
function shypdr_stop_network($seconds = 10) {
    $deadline = microtime(true) + $seconds;
    $in_use = false;

    foreach (get_networks(['fields' => 'ids', 'number' => 100]) as $network_id) {
        $active = (array) get_network_option($network_id, 'active_sitewide_plugins', []);
        if ((int) $network_id !== get_current_network_id() && isset($active[SHYPDR_BASENAME])) {
            $in_use = true;
        }
    }

    for ($offset = 0; ; $offset += 100) {
        $site_ids = get_sites(['fields' => 'ids', 'number' => 100, 'offset' => $offset]);
        foreach ($site_ids as $site_id) {
            if (microtime(true) >= $deadline) {
                return false;
            }
            switch_to_blog($site_id);
            if (in_array(SHYPDR_BASENAME, (array) get_option('active_plugins', []), true)) {
                $in_use = true;
            } elseif (!$in_use) {
                shypdr_stop_site();
            }
            restore_current_blog();
        }
        if (count($site_ids) < 100) {
            return !$in_use;
        }
    }
}

// First-time setup on admin load (runs once after activation)
add_action('admin_init', 'shypdr_first_time_setup');

function shypdr_first_time_setup() {
    // Only run if setup is needed
    if (!get_option('shypdr_needs_setup')) {
        return;
    }

    // Only run for users who can manage options
    if (!current_user_can('manage_options')) {
        return;
    }

    // CRITICAL: do NOT run heavy plugin scanning here. On a large site
    // (150+ plugins) reading every plugin's main file can exceed the
    // PHP-FPM timeout and produce 502 Bad Gateway on the post-activation admin page load.
    //
    // The heavy scan is deferred to the shypdr_deferred_initial_scan
    // wp-cron event (scheduled in shypdr_activation_handler). This hook
    // now only does cheap, safe work that's OK to run in the visitor's
    // request.

    // Ensure MU-loader is present (single file copy — fast).
    if (shypdr_can_change_mu_loader()) {
        shypdr_install_mu_loader();
    }

    // If the deferred cron hasn't fired yet, make sure it's still
    // scheduled. This is a safety net for sites where the activation
    // schedule was somehow cleared (e.g. cron table wipe).
    if (!wp_next_scheduled('shypdr_deferred_initial_scan')) {
        wp_schedule_single_event(time() + 30, 'shypdr_deferred_initial_scan');
    }
}

/**
 * Button that installs the MU-loader, or who to ask.
 */
function shypdr_render_install_button() {
    if ( ! shypdr_can_change_mu_loader() ) {
        echo '<p>' . esc_html__( 'Please ask an administrator of the network to install the MU-loader.', 'samybaxy-hyperdrive' ) . '</p>';
        return;
    }
    ?>
    <p>
        <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'options-general.php?page=shypdr-settings&shypdr_install_mu=1' ), 'shypdr_install_mu' ) ); ?>"
           class="button button-primary">
            <?php esc_html_e( 'Install MU-Loader Now', 'samybaxy-hyperdrive' ); ?>
        </a>
    </p>
    <?php
}

// Admin notice for MU-loader status
add_action('admin_notices', 'shypdr_admin_notices');

function shypdr_admin_notices() {
    // Only show on our settings page or plugins page
    $screen = get_current_screen();
    if (!$screen || !in_array($screen->id, ['settings_page_shypdr-settings', 'plugins'])) {
        return;
    }

    // Check if filtering is enabled but MU-loader is not active
    $enabled = get_option('shypdr_enabled', false);

    if ( $enabled && ! shypdr_is_mu_loader_active() ) {
        ?>
        <div class="notice notice-error">
            <p><strong><?php esc_html_e( 'Samybaxy\'s Hyperdrive: MU-Loader Required!', 'samybaxy-hyperdrive' ); ?></strong></p>
            <p><?php esc_html_e( 'Plugin filtering is enabled but the MU-loader is not installed.', 'samybaxy-hyperdrive' ); ?> <strong><?php esc_html_e( 'Without the MU-loader, filtering will NOT work.', 'samybaxy-hyperdrive' ); ?></strong></p>
            <?php shypdr_render_install_button(); ?>
        </div>
        <?php
    }

    // Success notice after MU-loader installation
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only notice, no action taken
    if ( isset( $_GET['shypdr_mu_installed'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['shypdr_mu_installed'] ) ) ) {
        ?>
        <div class="notice notice-success is-dismissible">
            <p><strong><?php esc_html_e( 'MU-Loader installed successfully!', 'samybaxy-hyperdrive' ); ?></strong> <?php esc_html_e( 'Plugin filtering is now active and will work on the next page load.', 'samybaxy-hyperdrive' ); ?></p>
        </div>
        <?php
    }

    // Error notice if MU-loader installation failed
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only notice, no action taken
    if ( isset( $_GET['shypdr_mu_error'] ) ) {
        ?>
        <div class="notice notice-error is-dismissible">
            <p><strong><?php esc_html_e( 'MU-Loader installation failed:', 'samybaxy-hyperdrive' ); ?></strong> <?php
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only error code mapped to a fixed message
            echo esc_html( shypdr_get_mu_error_message( sanitize_key( wp_unslash( $_GET['shypdr_mu_error'] ) ) ) ); ?></p>
            <p><?php
            printf(
                /* translators: 1: source file path, 2: destination file path */
                esc_html__( 'Please manually copy %1$s to %2$s', 'samybaxy-hyperdrive' ),
                '<code>wp-content/plugins/samybaxy-hyperdrive/mu-loader/shypdr-mu-loader.php</code>',
                '<code>wp-content/mu-plugins/shypdr-mu-loader.php</code>'
            );
            ?></p>
        </div>
        <?php
    }
}

// Add plugin meta links (shown in plugins list)
add_filter( 'plugin_row_meta', 'shypdr_plugin_row_meta', 10, 2 );

/**
 * Add custom links to plugin row meta
 *
 * @param array  $links Existing meta links.
 * @param string $file  Plugin file path.
 * @return array Modified meta links.
 */
function shypdr_plugin_row_meta( $links, $file ) {
    if ( SHYPDR_BASENAME === $file ) {
        $links[] = sprintf(
            '<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
            esc_url( 'https://github.com/samybaxy/samybaxy-hyperdrive/issues' ),
            esc_html__( 'Report Issues', 'samybaxy-hyperdrive' )
        );
    }
    return $links;
}

// Handle MU-loader installation request
add_action('admin_init', 'shypdr_handle_mu_install');

function shypdr_handle_mu_install() {
    if ( ! isset( $_GET['shypdr_install_mu'] ) || ! isset( $_GET['_wpnonce'] ) ) {
        return;
    }

    if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'shypdr_install_mu' ) ) {
        wp_die( esc_html__( 'Security check failed', 'samybaxy-hyperdrive' ) );
    }

    if ( ! current_user_can( 'manage_options' ) || ! shypdr_can_change_mu_loader() ) {
        wp_die( esc_html__( 'Access denied', 'samybaxy-hyperdrive' ) );
    }

    $result = shypdr_install_mu_loader();

    if (is_wp_error($result)) {
        wp_safe_redirect(add_query_arg([
            'page' => 'shypdr-settings',
            'shypdr_mu_error' => $result->get_error_code()
        ], admin_url('options-general.php')));
    } else {
        wp_safe_redirect(add_query_arg([
            'page' => 'shypdr-settings',
            'shypdr_mu_installed' => '1'
        ], admin_url('options-general.php')));
    }
    exit;
}
