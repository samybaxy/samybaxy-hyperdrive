<?php
/**
 * High-Performance Requirements Cache for Samybaxy's Hyperdrive
 *
 * This class maintains a pre-computed lookup table for plugin requirements.
 * All analysis happens on post save, so runtime lookups are O(1).
 *
 * The lookup table is stored as a single serialized option for fast retrieval.
 * The MU-loader does ONE database query and ONE hash lookup per request.
 *
 * @package SamybaxyHyperdrive
 */

if (!defined('ABSPATH')) {
    exit;
}

class SHYPDR_Requirements_Cache {

    /**
     * Option name for the lookup table
     */
    const LOOKUP_TABLE_OPTION = 'shypdr_url_requirements';

    /**
     * Hard cap on lookup-table entries. Larger sites fall back to runtime
     * rule-based detection (still O(1) via the restriction rules) once the
     * cap is reached, keeping the serialized option payload well under the
     * autoload budget.
     */
    const LOOKUP_MAX_ENTRIES = 1500;

    /**
     * Reserved lookup key for the front page, whose URL has no slug. Same style
     * as the 'path:' and 'id:' keys; the colon cannot occur in a slug.
     */
    const FRONT_KEY = 'front:';

    /**
     * Combined autoloaded payload consumed by the MU-loader. Replaces five
     * separate direct DB reads with one cached alloptions hit.
     */
    const MU_PAYLOAD_OPTION = 'shypdr_mu_payload';
    const MU_PAYLOAD_VERSION = 2;

    /**
     * Plugins required by site-wide Elementor Pro Theme Builder templates
     * (header, footer, and any template with an "include/general" condition).
     * Must always load — even on pages whose own content doesn't reference
     * them — otherwise widgets in the header/footer render empty.
     *
     * @since 6.1.7
     */
    const SITEWIDE_PLUGINS_OPTION = 'shypdr_sitewide_plugins';

    /**
     * Unix timestamp of the last completed full rebuild (dependency map,
     * restrictable set, rules, sitewide plugins and per-page index).
     *
     * @since 6.1.8
     */
    const LAST_REBUILD_OPTION = 'shypdr_last_rebuild_at';

    /**
     * Format of the stored data. Raise it when a release needs every site to
     * rebuild: data stored under another version counts as missing.
     */
    const DATA_VERSION = '3';
    const DATA_VERSION_OPTION = 'shypdr_data_version';

    /**
     * About the index in use: number of posts looked at, entries needed and
     * stored, and the plugins that were active when it was built.
     */
    const INDEX_STATUS_OPTION = 'shypdr_index_status';

    /**
     * Work in progress of an index build, never read by the MU-loader.
     */
    const INDEX_BUILD_OPTION = 'shypdr_index_build';

    /**
     * Why each plugin is in the site-wide set, for the settings page only.
     */
    const SITEWIDE_SOURCES_OPTION = 'shypdr_sitewide_sources';

    /**
     * Lock that keeps rebuilds from running side by side. It is taken over once
     * it is this old, so a killed process cannot block rebuilds for good.
     */
    const LOCK_OPTION = 'shypdr_rebuild_lock';
    const LOCK_SECONDS = 300;

    /**
     * Posts read per database query during a build. Elementor documents can be
     * hundreds of kilobytes each, and a batch is in memory at once.
     */
    const BATCH_SIZE = 100;

    /**
     * Cron hook that carries on with an unfinished index build
     */
    const CONTINUE_HOOK = 'shypdr_continue_index';

    /**
     * Records that a full rebuild just completed.
     *
     * @since 6.1.8
     */
    public static function mark_rebuild_completed() {
        update_option(self::DATA_VERSION_OPTION, self::DATA_VERSION, false);
        update_option(self::LAST_REBUILD_OPTION, time(), false);
    }

    /**
     * Whether data is missing that only a full rebuild can provide, or was
     * stored in another version's format.
     *
     * @return bool
     */
    public static function needs_full_rebuild() {
        return get_option(self::DATA_VERSION_OPTION, '') !== self::DATA_VERSION
            || false === get_option(self::RESTRICTABLE_OPTION, false)
            || false === get_option(self::RESTRICTION_RULES_OPTION, false);
    }

    /**
     * Returns true when any data the MU-loader needs is missing or outdated in
     * format. Age is not a reason: saves keep the index current, and a daily cron
     * event refreshes it.
     *
     * @since 6.1.8
     * @return bool
     */
    public static function is_payload_stale() {
        return self::needs_full_rebuild()
            || false === get_option(self::MU_PAYLOAD_OPTION, false)
            || false === get_option(self::SITEWIDE_PLUGINS_OPTION, false);
    }

    /**
     * Option name for post type requirements
     */
    const POST_TYPE_OPTION = 'shypdr_post_type_requirements';

    /**
     * Get the full lookup table (for MU-loader to fetch once per request)
     *
     * @return array URL slug => plugins mapping
     */
    public static function get_lookup_table() {
        return get_option(self::LOOKUP_TABLE_OPTION, []);
    }

    /**
     * Get post type requirements
     *
     * @return array Post type => plugins mapping
     */
    public static function get_post_type_requirements() {
        return get_option(self::POST_TYPE_OPTION, self::get_default_post_type_requirements());
    }

    /**
     * Update requirements for a single page/post
     *
     * @param int $post_id Post ID
     * @return bool Success
     */
    public static function update_post_requirements($post_id) {
        $post = get_post($post_id);
        if (!$post || $post->post_status !== 'publish' || empty($post->post_name)) {
            return false;
        }

        // Skip revisions and autosaves
        if (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) {
            return false;
        }

        // Analyze the post
        $required = SHYPDR_Content_Analyzer::analyze_post($post_id);

        // Update the lookup table atomically.
        $table = get_option(self::LOOKUP_TABLE_OPTION, []);

        $for_slug = self::finish_slug_entry($table, $post, $required);

        // Move-to-end semantics: drop any existing entries for this post
        // before re-inserting so this post becomes "most recent" in PHP's
        // insertion-ordered array.
        unset(
            $table[$post->post_name],
            $table['id:' . $post_id]
        );

        $table[$post->post_name] = $for_slug;
        $table['id:' . $post_id] = $required;

        if ($post->post_type === 'page') {
            $path = get_page_uri($post);
            if ($path && $path !== $post->post_name) {
                unset($table['path:' . $path]);
                $table['path:' . $path] = $required;
            }
        }

        $table = self::update_front_entry($table, $post, $required);

        return update_option(self::LOOKUP_TABLE_OPTION, self::apply_cap($table), false);
    }

    /**
     * Keep the table within its size limit. Entries without plugins go first:
     * the MU-loader treats them like a page it does not know. Then the first
     * (oldest or least important) entries fall off.
     *
     * @param array $table Lookup table
     * @return array
     */
    private static function apply_cap(array $table) {
        if (count($table) > self::LOOKUP_MAX_ENTRIES) {
            $table = array_filter($table);
        }
        if (count($table) > self::LOOKUP_MAX_ENTRIES) {
            $table = array_slice($table, -self::LOOKUP_MAX_ENTRIES, null, true);
        }
        return $table;
    }

    /**
     * Entry for a post's slug: what the post requires, plus what every other
     * published post with the same slug requires (a page and a product may share
     * one), plus the fixed entry for that slug.
     *
     * @param array   $table Lookup table
     * @param WP_Post $post Post object
     * @param array   $required Plugins this post requires; empty when it is being deleted
     * @return array
     */
    private static function finish_slug_entry(array $table, $post, array $required) {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- post_name is indexed; the type list is escaped
        $others = $wpdb->get_col($wpdb->prepare(
            "SELECT ID FROM {$wpdb->posts}
             WHERE post_name = %s AND ID != %d AND post_status = 'publish'
             AND post_type IN (" . self::get_indexed_post_types_sql() . ")
             LIMIT 20",
            $post->post_name,
            $post->ID
        ));
        foreach ($others as $other_id) {
            $required = array_merge($required, $table['id:' . $other_id] ?? SHYPDR_Content_Analyzer::analyze_post((int) $other_id));
        }

        return array_values(array_unique(array_merge($required, self::get_fixed_entries()[$post->post_name] ?? [])));
    }

    /**
     * Post types whose posts are indexed: every type with public pages.
     *
     * @return array Post type names
     */
    public static function get_indexed_post_types() {
        $types = array_values(array_diff(get_post_types(['public' => true]), ['attachment']));

        /**
         * Filter the post types whose content is analyzed for the per-page index.
         *
         * @param array $types Post type names
         */
        $types = apply_filters('shypdr_indexed_post_types', $types);
        return is_array($types) ? array_values(array_filter($types, 'is_string')) : [];
    }

    /**
     * The same list for an SQL IN () clause
     *
     * @return string
     */
    private static function get_indexed_post_types_sql() {
        $types = self::get_indexed_post_types();
        return empty($types) ? "''" : "'" . implode("', '", array_map('esc_sql', $types)) . "'";
    }

    /**
     * Entries that do not come from a post's content: the WooCommerce pages, and
     * the shop, product category and other archive addresses when a template needs
     * a plugin there.
     *
     * @return array Slug => plugins
     */
    private static function get_fixed_entries() {
        // 'woocommerce' brings its active add-ons along; the gateway is named for
        // sites where the MU-loader does not know that it is one.
        $entries = array_fill_keys(
            array_merge(['shop', 'cart', 'checkout', 'my-account'], SHYPDR_Plugin_Scanner::get_woocommerce_page_slugs()),
            ['woocommerce', 'woocommerce-stripe-gateway']
        );

        $archives = array_fill_keys(SHYPDR_Plugin_Scanner::get_product_archive_slugs(), SHYPDR_Content_Analyzer::get_template_plugins_for('product_archive'));
        foreach ([$archives, SHYPDR_Content_Analyzer::get_template_plugins_by_slug()] as $additions) {
            foreach (array_filter($additions) as $slug => $plugins) {
                $entries[$slug] = array_values(array_unique(array_merge($entries[$slug] ?? [], $plugins)));
            }
        }

        return $entries;
    }

    /**
     * Remove requirements for a deleted post
     *
     * @param int $post_id Post ID
     * @return bool Success
     */
    public static function remove_post_requirements($post_id) {
        $post = get_post($post_id);
        if (!$post || $post->post_type === 'revision') {
            return false;
        }

        // Every indexed post has an 'id:' entry, so its absence covers the post
        // types that are never indexed.
        $table = get_option(self::LOOKUP_TABLE_OPTION, []);
        $id_key = 'id:' . $post_id;
        if (!isset($table[$id_key])) {
            return false;
        }

        // Remove by slug, unless the entry also serves another post
        $for_slug = self::finish_slug_entry($table, $post, []);
        if (empty($for_slug)) {
            unset($table[$post->post_name]);
        } else {
            $table[$post->post_name] = $for_slug;
        }

        // Remove by path
        if ($post->post_type === 'page') {
            unset($table['path:' . get_page_uri($post)]);
        }

        // Remove by ID
        unset($table[$id_key]);

        return update_option(self::LOOKUP_TABLE_OPTION, $table, false);
    }

    /**
     * Posts whose content the front page shows: the static front page, or the
     * sticky posts and the newest posts. Twice the number shown is used, because
     * older posts move up when one is unpublished.
     *
     * @return array Post IDs
     */
    private static function get_front_post_ids() {
        if (get_option('show_on_front') === 'page') {
            return array_filter([(int) get_option('page_on_front')]);
        }

        return array_unique(array_merge(
            array_map('intval', (array) get_option('sticky_posts', [])),
            array_map('intval', get_posts([
                'post_type'   => 'post',
                'post_status' => 'publish',
                'numberposts' => 2 * max(1, (int) get_option('posts_per_page', 10)),
                'fields'      => 'ids',
            ]))
        ));
    }

    /**
     * Store the front page entry as the last (most recent) one, so that the size
     * cap drops it last.
     *
     * @param array $table Lookup table
     * @param array $required Required plugins
     * @return array
     */
    private static function set_front_entry(array $table, array $required) {
        unset($table[self::FRONT_KEY]);
        if (!empty($required)) {
            $table[self::FRONT_KEY] = array_values(array_unique($required));
        }
        return $table;
    }

    /**
     * Compute the front page entry from scratch.
     *
     * @param array $table Lookup table
     * @return array
     */
    private static function build_front_entry(array $table) {
        $required = SHYPDR_Content_Analyzer::get_template_plugins_for('front');
        foreach (self::get_front_post_ids() as $post_id) {
            $required = array_merge($required, $table['id:' . $post_id] ?? SHYPDR_Content_Analyzer::analyze_post($post_id));
        }
        return self::set_front_entry($table, $required);
    }

    /**
     * Bring the front page entry up to date after one post was saved, without
     * analyzing any other post. On a "latest posts" front page this only adds;
     * the next rebuild drops what is no longer needed.
     *
     * @param array   $table Lookup table
     * @param WP_Post $post Saved post
     * @param array   $required Plugins the saved post requires
     * @return array
     */
    private static function update_front_entry(array $table, $post, array $required) {
        $front = $table[self::FRONT_KEY] ?? [];

        if (get_option('show_on_front') === 'page') {
            if ((int) get_option('page_on_front') === (int) $post->ID) {
                $front = array_merge($required, SHYPDR_Content_Analyzer::get_template_plugins_for('front'));
            }
        } elseif ($post->post_type === 'post' && !empty($required) && in_array((int) $post->ID, self::get_front_post_ids(), true)) {
            $front = array_merge($front, $required);
        }

        return self::set_front_entry($table, $front);
    }

    /**
     * Refresh only the front page entry, after a change of the settings that
     * decide what the front page shows.
     *
     * @return bool Success
     */
    public static function refresh_front_entry() {
        $table = self::build_front_entry(get_option(self::LOOKUP_TABLE_OPTION, []));
        return update_option(self::LOOKUP_TABLE_OPTION, $table, false);
    }

    /**
     * Rebuild the entire lookup table in one go, however long it takes.
     *
     * @return int Number of posts looked at
     */
    public static function rebuild_lookup_table() {
        self::run_index_build();
        return (int) (self::get_index_status()['posts'] ?? 0);
    }

    /**
     * Build the index of what every post requires.
     *
     * The new index is collected in a separate option and replaces the one in use
     * only when every post has been looked at. If the time is up before that, a
     * cron event carries on where this run stopped.
     *
     * @param float|null $seconds Time to spend, or null for no limit
     * @param bool       $restart Start over, instead of carrying on with an unfinished build
     * @param bool       $completes_rebuild Record a completed full rebuild when done
     * @return string 'done', 'unfinished' or 'locked' (another process is at it)
     */
    public static function run_index_build($seconds = null, $restart = true, $completes_rebuild = false) {
        $nested = self::$lock !== '';
        if (!self::acquire_lock()) {
            return 'locked';
        }

        try {
            SHYPDR_Content_Analyzer::flush_templates();

            $signature = self::get_build_signature();
            $build = get_option(self::INDEX_BUILD_OPTION, false);
            $completes_rebuild = $completes_rebuild || (is_array($build) && !empty($build['completes_rebuild']));
            if ($restart || !is_array($build) || ($build['signature'] ?? '') !== $signature) {
                $build = self::start_build($signature);
            }
            $build['completes_rebuild'] = $completes_rebuild;

            // Queued before the work starts, for the case that PHP is killed halfway.
            self::schedule_continuation(self::LOCK_SECONDS + 60);

            $deadline = $seconds === null ? INF : microtime(true) + $seconds;
            do {
                $done = self::build_batch($build, $deadline);
                if ($done) {
                    self::finish_build($build);
                    delete_option(self::INDEX_BUILD_OPTION);
                    wp_clear_scheduled_hook(self::CONTINUE_HOOK);
                    return 'done';
                }
                update_option(self::INDEX_BUILD_OPTION, $build, false);
                if (!self::renew_lock()) {
                    return 'locked';
                }
            } while (microtime(true) < $deadline);

            self::schedule_continuation(10);
            return 'unfinished';
        } finally {
            if (!$nested) {
                self::release_lock();
            }
        }
    }

    /**
     * @param int $delay Seconds from now
     */
    private static function schedule_continuation($delay) {
        // An event of the same name within ten minutes would make core refuse this one
        wp_clear_scheduled_hook(self::CONTINUE_HOOK);
        wp_schedule_single_event(time() + $delay, self::CONTINUE_HOOK);
    }

    /**
     * What a build depends on besides the posts. When it changes, posts looked at
     * earlier have to be looked at again.
     *
     * @return string
     */
    private static function get_build_signature() {
        return md5(serialize([SHYPDR_VERSION, self::DATA_VERSION, SHYPDR_Content_Analyzer::get_active_plugin_paths(), self::get_indexed_post_types()]));
    }

    /**
     * @param string $signature Build signature
     * @return array Empty build
     */
    private static function start_build($signature) {
        return [
            'signature' => $signature,
            'started'   => gmdate('Y-m-d H:i:s', time() - 1),
            'slugs'     => array_map(function ($path) {
                return explode('/', $path)[0];
            }, SHYPDR_Content_Analyzer::get_active_plugin_paths()),
            'cursor'    => 0,  // last post ID looked at
            'posts'     => 0,  // posts looked at
            'needing'   => 0,  // posts that need a plugin
            'entries'   => [], // post ID => [slug, plugins, modified, post type, 1 if its own content needs something]
            'templates' => [], // post type => plugins of its theme-builder templates
            'dropped'   => [], // post types of posts that did not fit, as keys
        ];
    }

    /**
     * Number of posts that fit in the index: two entries each (slug and ID), with
     * room for the fixed entries and the front page.
     *
     * @return int
     */
    private static function get_post_capacity() {
        return (int) floor((self::LOOKUP_MAX_ENTRIES - 100) / 2);
    }

    /**
     * Look at the next posts.
     *
     * @param array &$build Build data
     * @param float $deadline Unix time to stop at
     * @return bool True when no posts are left
     */
    private static function build_batch(array &$build, $deadline) {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Bulk rebuild, cache is being built; the type list is escaped
        $posts = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT ID FROM {$wpdb->posts}
                 WHERE post_status = 'publish' AND post_name != ''
                 AND post_type IN (" . self::get_indexed_post_types_sql() . ")
                 AND ID > %d
                 ORDER BY ID
                 LIMIT %d",
                $build['cursor'],
                self::BATCH_SIZE
            ),
            ARRAY_A
        );
        $post_ids = array_map('intval', array_column($posts, 'ID'));

        if ($post_ids && function_exists('_prime_post_caches')) {
            _prime_post_caches($post_ids, false, true);
        }

        foreach ($post_ids as $i => $post_id) {
            // At least a few posts per run, so that every run gets further
            if ($i >= 20 && microtime(true) >= $deadline) {
                self::free_post_caches($post_ids);
                return false;
            }
            self::add_to_build($build, $post_id);
            $build['cursor'] = $post_id;
            $build['posts']++;
        }
        self::free_post_caches($post_ids);

        return count($post_ids) < self::BATCH_SIZE;
    }

    /**
     * Drop a batch of posts from this process's memory. What a persistent object
     * cache has stored stays there.
     *
     * @param array $post_ids Post IDs
     */
    private static function free_post_caches(array $post_ids) {
        if (wp_using_ext_object_cache()) {
            if (function_exists('wp_cache_supports') && wp_cache_supports('flush_runtime')) {
                wp_cache_flush_runtime();
            }
            return;
        }
        foreach ($post_ids as $post_id) {
            wp_cache_delete($post_id, 'posts');
            wp_cache_delete($post_id, 'post_meta');
        }
    }

    /**
     * Analyze one post and record it in the build if it needs anything.
     *
     * @param array &$build Build data
     * @param int   $post_id Post ID
     */
    private static function add_to_build(array &$build, $post_id) {
        $post = get_post($post_id);
        if (!$post) {
            return;
        }

        try {
            $shared = SHYPDR_Content_Analyzer::get_shared_requirements($post);
            $own = array_diff(SHYPDR_Content_Analyzer::analyze_content($post), $shared);
        } catch (\Throwable $e) {
            // Keep what the index in use says about this post
            $shared = [];
            $own = get_option(self::LOOKUP_TABLE_OPTION, [])['id:' . $post_id] ?? [];
        }

        $from_templates = array_diff($shared, SHYPDR_Content_Analyzer::finish_list(SHYPDR_Content_Analyzer::detect_from_post_type($post->post_type)));
        if ($from_templates) {
            $build['templates'][$post->post_type] = array_values(array_unique(array_merge($build['templates'][$post->post_type] ?? [], $from_templates)));
        }

        $required = array_values(array_merge($shared, $own));
        if (empty($required)) {
            return;
        }

        $build['needing']++;
        $build['entries'][$post_id] = [$post->post_name, $required, $post->post_modified_gmt, $post->post_type, $own ? 1 : 0];

        if (count($build['entries']) > 3 * self::get_post_capacity()) {
            self::trim_build($build, 2 * self::get_post_capacity());
        }
    }

    /**
     * Keep the most useful entries, least useful first. A post whose own content
     * needs a plugin beats one that needs only what its type and templates need:
     * the URL rules find the latter by its address. Then the last edited wins.
     *
     * @param array &$build Build data
     * @param int   $limit Number of posts to keep
     */
    private static function trim_build(array &$build, $limit) {
        uasort($build['entries'], function ($a, $b) {
            return [$a[4], $a[2]] <=> [$b[4], $b[2]];
        });

        $excess = count($build['entries']) - $limit;
        if ($excess > 0) {
            foreach (array_slice($build['entries'], 0, $excess, true) as $entry) {
                $build['dropped'][$entry[3]] = true;
            }
            $build['entries'] = array_slice($build['entries'], $excess, null, true);
        }
    }

    /**
     * Turn a complete build into the index in use.
     *
     * @param array $build Build data
     */
    private static function finish_build(array $build) {
        global $wpdb;

        // Posts saved, published or unpublished since the build started
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Bulk rebuild; the type list is escaped
        $changed = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT ID, post_status FROM {$wpdb->posts}
                 WHERE post_modified_gmt >= %s AND post_name != ''
                 AND post_type IN (" . self::get_indexed_post_types_sql() . ")",
                $build['started']
            ),
            ARRAY_A
        );
        foreach ($changed as $row) {
            $post_id = (int) $row['ID'];
            if (isset($build['entries'][$post_id])) {
                unset($build['entries'][$post_id]);
                $build['needing']--;
            }
            if ($row['post_status'] === 'publish') {
                self::add_to_build($build, $post_id);
            }
        }

        self::trim_build($build, self::get_post_capacity());

        $table = [];
        foreach ($build['entries'] as $post_id => $entry) {
            list($slug, $required) = $entry;
            $table[$slug] = isset($table[$slug]) ? array_values(array_unique(array_merge($table[$slug], $required))) : $required;
            $table['id:' . $post_id] = $required;
        }
        foreach (self::get_fixed_entries() as $slug => $plugins) {
            $plugins = array_values(array_unique(array_merge($table[$slug] ?? [], $plugins)));
            unset($table[$slug]);
            $table[$slug] = $plugins;
        }
        $table = self::apply_cap(self::build_front_entry($table));

        // In this order: the site-wide set may get smaller because the new index
        // covers more, and new plugins become restrictable with the status.
        $stored = count($build['entries']);
        update_option(self::LOOKUP_TABLE_OPTION, $table, false);
        self::rebuild_sitewide_plugins(array_intersect_key($build['templates'], $build['dropped']));
        update_option(self::INDEX_STATUS_OPTION, [
            'posts'     => $build['posts'],
            'needing'   => $build['needing'],
            'stored'    => $stored,
            'truncated' => $stored < $build['needing'],
            'finished'  => time(),
            'slugs'     => $build['slugs'],
        ], false);

        if (!empty($build['completes_rebuild'])) {
            self::mark_rebuild_completed();
            delete_option('shypdr_needs_setup');
        }
    }

    /**
     * Facts about the index in use.
     *
     * @return array See INDEX_STATUS_OPTION; empty when no index has been built yet
     */
    public static function get_index_status() {
        $status = get_option(self::INDEX_STATUS_OPTION, []);
        return is_array($status) ? $status : [];
    }

    /**
     * Value of the lock held by this process, or ''
     *
     * @var string
     */
    private static $lock = '';

    /**
     * Take the rebuild lock. Uses statements that only one of several parallel
     * processes can succeed with; add_option() would overwrite.
     *
     * @return bool True when this process holds the lock
     */
    public static function acquire_lock() {
        global $wpdb;

        if (self::$lock !== '') {
            return true;
        }

        $value = time() . ':' . wp_generate_password(12, false);

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A lock has to bypass the options cache
        $taken = $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
            self::LOCK_OPTION,
            $value
        ));
        if (!$taken) {
            $current = (string) $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::LOCK_OPTION));
            if ((int) $current + self::LOCK_SECONDS > time()) {
                return false;
            }
            $taken = self::replace_lock($current, $value);
        }
        // phpcs:enable

        if ($taken) {
            self::$lock = $value;
        }
        return (bool) $taken;
    }

    /**
     * Restart the lock's time limit.
     *
     * @return bool False when another process has taken over
     */
    private static function renew_lock() {
        $value = time() . ':' . wp_generate_password(12, false);
        if (!self::replace_lock(self::$lock, $value)) {
            self::$lock = '';
            return false;
        }
        self::$lock = $value;
        return true;
    }

    /**
     * @param string $current Expected current value
     * @param string $value New value
     * @return bool
     */
    private static function replace_lock($current, $value) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- See acquire_lock()
        return (bool) $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s",
            $value,
            self::LOCK_OPTION,
            $current
        ));
    }

    /**
     * Give the lock back, unless another process has taken it over.
     */
    public static function release_lock() {
        global $wpdb;
        if (self::$lock === '') {
            return;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- See acquire_lock()
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s",
            self::LOCK_OPTION,
            self::$lock
        ));
        self::$lock = '';
    }

    /**
     * Get default post type to plugin requirements
     *
     * @return array Post type => plugins mapping
     */
    public static function get_default_post_type_requirements() {
        return [
            'product' => ['woocommerce', 'jet-woo-builder', 'jet-woo-product-gallery'],
            'product_cat' => ['woocommerce'],
            'product_tag' => ['woocommerce'],
            'lp_course' => ['learnpress'],
            'lp_lesson' => ['learnpress'],
            'lp_quiz' => ['learnpress'],
            'jet-popup' => ['jet-popup', 'jet-engine'],
            'jet-menu' => ['jet-menu', 'jet-engine'],
            'jet-smart-filters' => ['jet-smart-filters', 'jet-engine'],
            'tribe_events' => ['the-events-calendar'],
            'forum' => ['bbpress'],
            'topic' => ['bbpress'],
        ];
    }

    /**
     * Get requirements for a specific post type
     *
     * @param string $post_type Post type slug
     * @return array Required plugins
     */
    public static function get_for_post_type($post_type) {
        $requirements = self::get_post_type_requirements();
        return $requirements[$post_type] ?? [];
    }

    /**
     * Get requirements for a URL (fast O(1) lookup)
     *
     * @param string $url_slug URL slug to lookup
     * @return array Required plugins
     */
    public static function get_for_slug($url_slug) {
        $table = self::get_lookup_table();
        return $table[$url_slug] ?? [];
    }

    /**
     * Get cache statistics
     *
     * @return array Statistics
     */
    public static function get_stats() {
        $table = self::get_lookup_table();
        $size = strlen(serialize($table));

        return [
            'total_entries' => count($table),
            'size_bytes' => $size,
            'size_kb' => round($size / 1024, 2),
        ];
    }

    /**
     * Option names for restrictable data (consumed by MU-loader)
     */
    const RESTRICTABLE_OPTION = 'shypdr_restrictable_plugins';
    const RESTRICTION_RULES_OPTION = 'shypdr_restriction_rules';

    /**
     * Build and persist the combined MU-loader payload as a single
     * autoloaded option. The MU-loader reads ONLY this option, which means
     * it costs zero additional DB queries (it rides on the alloptions
     * cache that WordPress loads anyway).
     *
     * Call this from any path that mutates the individual source options
     * (rebuild_lookup_table, rebuild_restrictable_data, rebuild_dependency_map,
     * update_post_requirements, and the shypdr_enabled toggle).
     *
     * @return bool Success
     */
    public static function write_mu_payload() {
        $payload = [
            'v'            => self::MU_PAYLOAD_VERSION,
            'enabled'      => (bool) get_option('shypdr_enabled', false),
            // Plain permalinks: the loader cannot judge ?p=12 and skips filtering.
            'plain'        => '' === get_option('permalink_structure', null),
            'restrictable' => self::get_payload_restrictable(),
            'rules'        => get_option(self::RESTRICTION_RULES_OPTION, []),
            'lookup'       => get_option(self::LOOKUP_TABLE_OPTION, []),
            // Folder WordPress is in (/blog/). The option rather than home_url(): that
            // one is filtered, by translation plugins for example.
            'home'         => trim((string) wp_parse_url((string) get_option('home', ''), PHP_URL_PATH), '/'),
            'dep_map'      => [],
            'sitewide'     => get_option(self::SITEWIDE_PLUGINS_OPTION, []),
        ];

        $payload['dep_map'] = self::get_payload_dependency_map($payload['restrictable']);

        // Sanity coercion — every key must be the expected type so the
        // MU-loader can trust the payload without re-validating.
        foreach (['restrictable', 'rules', 'lookup', 'dep_map', 'sitewide'] as $k) {
            if (!is_array($payload[$k])) {
                $payload[$k] = [];
            }
        }

        // Final autoload safety cap on the lookup blob.
        $payload['lookup'] = self::apply_cap($payload['lookup']);

        // Loaders up to 6.1.11 do not load what a listed plugin requires, so it is
        // listed as well: WooCommerce next to a WooCommerce add-on.
        $required = self::get_restrictable_requirements($payload['dep_map']);
        $payload['sitewide'] = self::add_requirements($payload['sitewide'], $required);
        foreach ($payload['lookup'] as $key => $plugins) {
            $payload['lookup'][$key] = self::add_requirements($plugins, $required);
        }

        return update_option(self::MU_PAYLOAD_OPTION, $payload, true);
    }

    /**
     * Restrictable plugins the index has been built with. Without an index the
     * MU-loader would leave plugins out of pages nobody has looked at yet. That
     * is the case after installation, and for a plugin activated since.
     *
     * @return array
     */
    private static function get_payload_restrictable() {
        $restrictable = (array) get_option(self::RESTRICTABLE_OPTION, []);
        $status = self::get_index_status();
        if (isset($status['slugs'])) {
            return array_values(array_intersect($restrictable, (array) $status['slugs']));
        }
        // Versions up to 6.1.11 recorded only the time of a rebuild
        return get_option(self::LAST_REBUILD_OPTION, false) ? $restrictable : [];
    }

    /**
     * Restrictable plugins that each restrictable plugin requires.
     *
     * @param array $dep_map Result of get_payload_dependency_map()
     * @return array Slug => slugs
     */
    private static function get_restrictable_requirements(array $dep_map) {
        $restrictable = (array) get_option(self::RESTRICTABLE_OPTION, []);
        $required = [];
        foreach ($restrictable as $slug) {
            $found = [];
            $queue = [$slug];
            while ($queue) {
                $entry = $dep_map[array_pop($queue)] ?? [];
                foreach (array_intersect((array) ($entry['requires'] ?? $entry['depends_on'] ?? []), $restrictable) as $parent) {
                    if ($parent !== $slug && !isset($found[$parent])) {
                        $found[$parent] = true;
                        $queue[] = $parent;
                    }
                }
            }
            if ($found) {
                $required[$slug] = array_keys($found);
            }
        }
        return $required;
    }

    /**
     * @param mixed $plugins List of slugs
     * @param array $required Result of get_restrictable_requirements()
     * @return mixed The list with the requirements added
     */
    private static function add_requirements($plugins, array $required) {
        if (is_array($plugins)) {
            foreach ($plugins as $slug) {
                if (is_string($slug) && isset($required[$slug])) {
                    $plugins = array_values(array_unique(array_merge($plugins, $required[$slug])));
                }
            }
        }
        return $plugins;
    }

    /**
     * Dependency map in the form the MU-loader reads. Loaders up to 6.1.11 know
     * only 'depends_on' and use it to find what loads along with a needed plugin,
     * so mentions are merged into it; 'requires' holds the real dependencies.
     *
     * @param array $restrictable Restrictable plugins in the payload
     * @return array
     */
    private static function get_payload_dependency_map(array $restrictable) {
        $map = get_option('shypdr_dependency_map', false);
        if (!is_array($map)) {
            return [];
        }

        // The restrictable set is built from the filtered map, so the loader needs
        // the same one.
        $map = apply_filters('shypdr_dependency_map', $map);
        if (!is_array($map)) {
            return [];
        }

        foreach ($map as $slug => $data) {
            if (empty($data['mentions'])) {
                continue;
            }
            $requires = (array) ($data['depends_on'] ?? []);
            $map[$slug]['requires'] = $requires;
            $map[$slug]['depends_on'] = array_values(array_unique(array_merge($requires, (array) $data['mentions'])));
            unset($map[$slug]['mentions']);
        }

        // An add-on of several plugins comes along with the ones that make it
        // restrictable. JetWooBuilder is an add-on of WooCommerce and of JetEngine,
        // which always loads: a page with a JetEngine widget has no use for it, and it
        // would bring WooCommerce along. An add-on without a restrictable parent
        // still comes with any of its parents.
        $restrictable = array_flip($restrictable);
        foreach (array_intersect_key($map, $restrictable) as $slug => $data) {
            $loads_with = array_filter((array) ($data['depends_on'] ?? []), 'is_string');
            $requires = array_filter((array) ($data['requires'] ?? $loads_with), 'is_string');
            if (array_intersect_key(array_flip($requires), $restrictable)) {
                $map[$slug]['requires'] = array_values($requires);
                $map[$slug]['depends_on'] = array_keys(array_intersect_key(array_flip($loads_with), $restrictable));
            }
        }

        // Loaders up to 6.1.11 do not load what an add-on requires. Where a needed
        // plugin brings an add-on along, list what else that add-on requires as if
        // it were an add-on too. For newer loaders this changes nothing.
        $merged = $map;
        foreach (array_intersect_key($map, $restrictable) as $slug => $data) {
            $loads_with = (array) ($data['depends_on'] ?? []);
            foreach ((array) ($data['requires'] ?? $loads_with) as $required) {
                $others = array_diff($loads_with, [$required]);
                if (empty($others) || !isset($restrictable[$required])) {
                    continue;
                }
                $entry = $merged[$required] ?? ['depends_on' => []];
                $entry['requires'] = $entry['requires'] ?? $entry['depends_on'];
                $entry['depends_on'] = array_values(array_unique(array_merge($entry['depends_on'], $others)));
                $merged[$required] = $entry;
            }
        }

        return $merged;
    }

    /**
     * Rebuild the site-wide plugins set.
     *
     * Plugins needed by templates that can be on any page: headers, footers,
     * templates for "the entire site", templates for archives and other URLs that
     * the MU-loader cannot tell from the address; and by widgets, menus and theme
     * settings. Without this, a header containing a WooCommerce
     * menu cart widget renders empty on any page that the URL/lookup rules don't
     * already mark as needing WooCommerce.
     *
     * @since 6.1.7
     * @param array|null $uncovered Post type => plugins of its templates, for types
     *                              whose posts did not all fit in the index. Null
     *                              keeps what the last index build found.
     * @return int Number of plugin slugs in the sitewide set
     */
    public static function rebuild_sitewide_plugins($uncovered = null) {
        if ($uncovered === null) {
            $uncovered = (array) get_option('shypdr_uncovered_plugins', []);
        } else {
            $uncovered = array_values(array_unique(array_merge([], ...array_values($uncovered))));
            update_option('shypdr_uncovered_plugins', $uncovered, false);
        }

        $sources = SHYPDR_Content_Analyzer::get_sitewide_sources();
        foreach ($uncovered as $slug) {
            $sources[$slug][] = ['type' => 'uncovered', 'name' => '', 'in' => null];
        }
        $sitewide = array_map('strval', array_keys($sources));

        // Hard cap to keep the payload bounded. 200 unique plugin slugs is
        // far beyond any real site; the limit exists as a sanity backstop.
        if (count($sitewide) > 200) {
            $sitewide = array_slice($sitewide, 0, 200);
        }

        $sitewide = apply_filters('shypdr_sitewide_plugins', $sitewide);

        update_option(self::SITEWIDE_PLUGINS_OPTION, $sitewide, false);
        update_option(self::SITEWIDE_SOURCES_OPTION, $sources, false);

        return count($sitewide);
    }

    /**
     * Why plugins are in the site-wide set.
     *
     * @return array Restrictable plugins only, the others load everywhere anyway:
     *               slug => sources, see SHYPDR_Content_Analyzer::get_sitewide_sources().
     *               No sources: added by the shypdr_sitewide_plugins filter.
     */
    public static function get_sitewide_sources() {
        $sources = (array) get_option(self::SITEWIDE_SOURCES_OPTION, []);
        $result = [];
        foreach (array_intersect(self::get_sitewide_plugins(), (array) self::get_restrictable_plugins()) as $slug) {
            $result[$slug] = (array) ($sources[$slug] ?? []);
        }
        return $result;
    }

    /**
     * Get the site-wide plugins set.
     *
     * @since 6.1.7
     * @return array Plugin slugs that must load on every page
     */
    public static function get_sitewide_plugins() {
        return (array) get_option(self::SITEWIDE_PLUGINS_OPTION, []);
    }

    /**
     * Get the restrictable plugins set (for MU-loader)
     *
     * @return array Plugin slugs that can be restricted
     */
    public static function get_restrictable_plugins() {
        return get_option(self::RESTRICTABLE_OPTION, []);
    }

    /**
     * Get the restriction rules (for MU-loader)
     *
     * @return array Ecosystem slug => rule definition
     */
    public static function get_restriction_rules() {
        return get_option(self::RESTRICTION_RULES_OPTION, []);
    }
}
