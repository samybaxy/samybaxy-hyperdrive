<?php
/**
 * Reads the queries saved in JetEngine's Query Builder
 *
 * A listing that uses such a query stores only its number. What it lists is in the
 * query, and JetEngine cannot list products without WooCommerce, for example.
 *
 * Queries are read through JetEngine's documented functions, get_queries_for_options()
 * and get_query_by_id(), and never run. Their settings are not documented. So whatever
 * is not recognised counts as a query that needs every plugin: a slower page, not a
 * broken one.
 *
 * @package SamybaxyHyperdrive
 */

if (!defined('ABSPATH')) {
    exit;
}

class SHYPDR_Jet_Queries {

    const MANAGER = '\Jet_Engine\Query_Builder\Manager';

    /**
     * ['hash' => of all queries when they were last read, 'changed' => when a change
     * was last noticed]
     */
    const STATE_OPTION = 'shypdr_jet_queries';

    /**
     * Cron hook that looks for changed queries
     */
    const CHECK_HOOK = 'shypdr_check_queries';

    /**
     * Seconds between two rebuilds because of changed queries
     */
    const MIN_INTERVAL = 120;

    /**
     * Query types whose settings name what they list, or that list nothing of another
     * plugin. Dashes and the word "query" at the end are optional.
     */
    const PLAIN_TYPES = '/^(posts?|terms?|users?|comments?|repeaters?|current-?wp|(custom-)?content-types?|cct|rest(-api)?)$/';

    /**
     * Read a query.
     *
     * @param int $query_id Number of the query
     * @return array|null See SHYPDR_Content_Analyzer::get_document(), with the name of
     *                    the query. Null when there is no such query.
     */
    public static function read($query_id) {
        if (!self::is_jetengine_active()) {
            return null;
        }

        $unknown = ['plugins' => SHYPDR_Scan_Guard::get_unknown_requirements(), 'references' => [], 'name' => '#' . $query_id];
        try {
            $names = self::get_names();
            if ($names === null) {
                return $unknown;
            }
            $query = call_user_func([self::MANAGER, 'instance'])->get_query_by_id($query_id);
            if (!is_object($query)) {
                return isset($names[$query_id]) ? $unknown : null;
            }
            if (isset($names[$query_id]) && is_string($names[$query_id]) && $names[$query_id] !== '') {
                $unknown['name'] = $names[$query_id];
            }

            $settings = self::get_settings($query);
            $found = $settings ? self::read_settings($settings[0], $settings[1]) : null;
            return $found ? $found + ['name' => $unknown['name']] : $unknown;
        } catch (\Throwable $e) {
            return $unknown;
        }
    }

    /**
     * @return bool
     */
    private static function is_jetengine_active() {
        return in_array('jet-engine', SHYPDR_Active_Plugins::get_slugs(), true);
    }

    /**
     * Names of all queries.
     *
     * @return array|null Query number => name. Null when they cannot be read in this
     *                    request: JetEngine registers them while 'init' runs, and code
     *                    that has switched to another site still sees the first one's.
     */
    private static function get_names() {
        if (!did_action('init') || doing_action('init') || (is_multisite() && ms_is_switched())
            || !method_exists(self::MANAGER, 'instance')) {
            return null;
        }
        $manager = call_user_func([self::MANAGER, 'instance']);
        if (!is_callable([$manager, 'get_queries_for_options']) || !is_callable([$manager, 'get_query_by_id'])) {
            return null;
        }
        $names = $manager->get_queries_for_options();
        return is_array($names) ? $names : null;
    }

    /**
     * @param object $query JetEngine's object for a query
     * @return array|null [type, settings], or null when they are not where they are expected
     */
    private static function get_settings($query) {
        $values = get_object_vars($query); // public ones
        if (!is_string($values['query_type'] ?? null) || !is_array($values['query'] ?? null)) {
            return null;
        }
        // Settings that hold a placeholder are kept apart
        return [$values['query_type'], [$values['query'], $values['dynamic_query'] ?? []]];
    }

    /**
     * Find out what a query needs.
     *
     * @param string $type     Query type
     * @param array  $settings Settings of any shape
     * @return array|null Null when that cannot be told
     */
    private static function read_settings($type, array $settings) {
        $type = preg_replace('/-?query$/', '', str_replace('_', '-', strtolower($type)));
        $values = self::flatten($settings);
        $found = ['plugins' => [], 'references' => []];

        if ($type === 'merged') {
            foreach ($values as list($name, $value)) {
                if (preg_match('/quer/i', $name) && is_numeric($value) && (int) $value > 0) {
                    $found['references'][] = 'query:' . (int) $value;
                }
            }
            return $found['references'] ? $found : null;
        }

        if (preg_match('/^(wc|woo|woocommerce)(-|$)/', $type)) {
            $found['plugins'][] = 'woocommerce';
        } elseif ($type !== 'sql' && !preg_match(self::PLAIN_TYPES, $type)) {
            return null; // a relation can lead to anything, and so can a type of another plugin
        }

        $types = SHYPDR_Ecosystems::get_map('post_types') + SHYPDR_Ecosystems::get_map('taxonomies');
        foreach ($values as list($name, $value)) {
            if (!is_string($value)) {
                continue;
            }
            if (isset($types[$value])) {
                $found['plugins'][] = $types[$value];
            } elseif ($type === 'sql') {
                if (preg_match('/post_type\W+(in\W+)?[%{]/i', $value)) {
                    return null;
                }
                $found['plugins'] = array_merge($found['plugins'], self::read_sql($value, $types));
            } elseif (preg_match('/post_?type|taxonom/i', $name) && ($value === 'any' || strpos($value, '%') !== false)) {
                return null; // decided when the page is shown
            }
        }

        $found['plugins'] = SHYPDR_Content_Analyzer::finish_list(array_filter($found['plugins'], ['SHYPDR_Content_Analyzer', 'is_plugin_active']));
        return $found;
    }

    /**
     * Find plugins by the names in an SQL query: post types, taxonomies, tables.
     *
     * @param string $sql   SQL, or the name of a table or class
     * @param array  $types Post type or taxonomy => plugin
     * @return array Plugin slugs
     */
    private static function read_sql($sql, array $types) {
        global $wpdb;

        $plugins = [];
        preg_match_all('/\w+/', strtolower($sql), $words);
        foreach (array_unique($words[0]) as $word) {
            $table_prefix = strtolower($wpdb->prefix);
            $table = $table_prefix !== '' && strpos($word, $table_prefix) === 0 ? substr($word, strlen($table_prefix)) : $word;
            $plugins[] = $types[$word] ?? SHYPDR_Ecosystems::find_by_prefix('tables', $table);
        }
        return $plugins;
    }

    /**
     * @param mixed  $value Value of any shape
     * @param string $name  Setting name
     * @return array List of [name, value]. Items of a list have the name of the list.
     */
    private static function flatten($value, $name = '') {
        if (!is_array($value)) {
            return [[$name, $value]];
        }
        $result = [];
        foreach ($value as $key => $item) {
            foreach (self::flatten($item, is_int($key) ? $name : $key) as $found) {
                $result[] = $found;
            }
        }
        return $result;
    }

    /**
     * Fingerprint of all queries.
     *
     * @return string|null Null when they cannot be read
     */
    private static function get_hash() {
        if (!self::is_jetengine_active()) {
            return null;
        }
        try {
            $names = self::get_names();
            if ($names === null) {
                return null;
            }
            $queries = [];
            foreach (array_filter(array_keys($names), 'is_int') as $query_id) {
                $query = call_user_func([self::MANAGER, 'instance'])->get_query_by_id($query_id);
                $queries[$query_id] = is_object($query) ? self::get_settings($query) : null;
            }
            ksort($queries);
            return md5((string) wp_json_encode($queries, JSON_PARTIAL_OUTPUT_ON_ERROR));
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Note what the queries are like now that an index build starts.
     */
    public static function remember() {
        $hash = self::get_hash();
        if ($hash !== null) {
            update_option(self::STATE_OPTION, ['hash' => $hash, 'changed' => (int) (get_option(self::STATE_OPTION, [])['changed'] ?? 0)], false);
        }
    }

    /**
     * Queue a rebuild if a query was changed, added or deleted.
     */
    public static function check() {
        if (!get_option('shypdr_enabled', false) || shypdr_postpone_if_filtered(self::CHECK_HOOK)) {
            return;
        }
        $state = get_option(self::STATE_OPTION, []);
        $hash = self::get_hash();
        if ($hash === null || !isset($state['hash']) || $state['hash'] === $hash) {
            return; // without a note there has been no build yet, and the next one makes it
        }

        $wait = (int) ($state['changed'] ?? 0) + self::MIN_INTERVAL - time();
        if ($wait > 0) {
            shypdr_schedule(self::CHECK_HOOK, $wait);
            return;
        }
        update_option(self::STATE_OPTION, ['hash' => $hash, 'changed' => time()], false);
        // Otherwise saving a post again would keep what was found with the old query
        delete_post_meta_by_key('_shypdr_analyzed_hash');
        shypdr_schedule('shypdr_rebuild_sitewide', 10);
    }

    /**
     * At the end of an admin page or of a request that can have stored something.
     *
     * JetEngine does not document a hook for a saved query. In the request that saves
     * one, the old settings are still in memory, so a cron event compares them.
     */
    public static function handle_request_end() {
        if (!self::is_jetengine_active() || !current_user_can('manage_options')) {
            return;
        }
        if (in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
            if (!wp_doing_ajax()) {
                self::check();
            }
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- Only searched for a word, to queue a check
        $request = ($_SERVER['REQUEST_URI'] ?? '') . ' ' . (is_string($_REQUEST['action'] ?? null) ? $_REQUEST['action'] : '');
        if (preg_match('/jet[-_]engine/i', rawurldecode($request)) && get_option('shypdr_enabled', false)) {
            shypdr_schedule(self::CHECK_HOOK, 15);
        }
    }
}
