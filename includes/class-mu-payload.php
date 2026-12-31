<?php
/**
 * The data the MU-loader works with
 *
 * One autoloaded option, so that it costs no query of its own. WordPress loads it on
 * every request of every kind, therefore it holds only what the loader can act on:
 * plugins that can be restricted, and per page the complete list of those to load,
 * with everything they need already added.
 *
 * Format, version 3. Older loaders look for other names; what they find is an empty
 * 'restrictable', and then they load every plugin.
 * - v, enabled, plain (plain permalinks: no filtering), home (folder WordPress is in),
 *   network (see SHYPDR_Active_Plugins::get_network_hash())
 * - slugs:  plugins that can be restricted
 * - always: the ones among them that load on every page
 * - sets:   lists of plugins
 * - pages:  part of the address => number of its set; also 'front:', and 'id:12' if
 *           addresses are made of post numbers
 * - with:   plugin => what loads along with it
 * - rules:  ecosystem => what in a request needs it, see SHYPDR_Plugin_Scanner
 * - loose:  true when the rules were written for matching parts of words
 *
 * @package SamybaxyHyperdrive
 */

if (!defined('ABSPATH')) {
    exit;
}

class SHYPDR_Mu_Payload {

    const OPTION = 'shypdr_mu_payload';
    const VERSION = SHYPDR_PAYLOAD_VERSION;

    /**
     * How many callers want the option left alone for now, and what they held back
     */
    private static $held = 0;
    private static $write_is_due = false;
    private static $purge_is_due = false;

    /**
     * Restrictable plugins as keys, during build()
     */
    private static $restrictable = [];

    /**
     * What each active plugin requires, and which plugins load along with it
     */
    private static $requires = [];
    private static $addons = [];

    /**
     * Do not write until release(). A rebuild changes many of the options that the
     * payload is made of, and half of them say nothing.
     */
    public static function hold() {
        self::$held++;
    }

    public static function release() {
        self::$held = max(0, self::$held - 1);
        if (self::$held > 0) {
            return;
        }
        if (self::$write_is_due) {
            self::write();
        }
        if (self::$purge_is_due) {
            self::$purge_is_due = false;
            shypdr_purge_page_cache();
        }
    }

    /**
     * Empty the page cache, after the payload has been written.
     */
    public static function purge_page_cache() {
        if (self::$held > 0) {
            self::$purge_is_due = true;
        } else {
            shypdr_purge_page_cache();
        }
    }

    /**
     * Build and store the payload.
     *
     * @return bool Whether it was stored and differs from before
     */
    public static function write() {
        if (self::$held > 0) {
            self::$write_is_due = true;
            return false;
        }
        self::$write_is_due = false;
        return update_option(self::OPTION, self::build(), true);
    }

    /**
     * @return array See the top of this file
     */
    private static function build() {
        $payload = [
            'v'            => self::VERSION,
            'enabled'      => (bool) get_option('shypdr_enabled', false),
            'restrictable' => [],
            // Plain permalinks: the loader cannot judge ?p=12 and skips filtering.
            'plain'        => '' === get_option('permalink_structure', null),
            // Folder WordPress is in (/blog/). The option rather than home_url(): that
            // one is filtered, by translation plugins for example.
            'home'         => trim((string) wp_parse_url((string) get_option('home', ''), PHP_URL_PATH), '/'),
        ];
        if (is_multisite()) {
            $payload['network'] = (string) (SHYPDR_Requirements_Cache::get_index_status()['network'] ?? '');
        }

        $slugs = $payload['enabled'] ? self::get_restrictable() : [];
        if (!$slugs) {
            return $payload;
        }

        self::$restrictable = array_flip($slugs);
        self::read_dependencies();

        $payload['slugs'] = $slugs;
        $payload['always'] = self::expand(SHYPDR_Requirements_Cache::get_sitewide_plugins());
        list($payload['pages'], $payload['sets']) = self::build_pages();
        $payload['rules'] = self::build_rules();
        $payload['with'] = [];
        // The loader's built-in rules name some plugins by themselves
        foreach (array_unique(array_merge($slugs, array_keys($payload['rules']), ['woocommerce', 'learnpress', 'affiliatewp', 'affiliate-wp'])) as $slug) {
            $others = array_values(array_diff(self::expand([$slug]), [$slug]));
            if ($others) {
                $payload['with'][$slug] = $others;
            }
        }
        // Rules from an earlier release rely on 'product' finding /product-category/
        if (SHYPDR_Requirements_Cache::needs_full_rebuild()) {
            $payload['loose'] = true;
        }

        self::$restrictable = self::$requires = self::$addons = [];
        return array_filter($payload, function ($value) {
            return $value !== [];
        }) + ['restrictable' => []];
    }

    /**
     * Active restrictable plugins the index has been built with. Without an index the
     * MU-loader would leave plugins out of pages nobody has looked at yet. That
     * is the case after installation, and for a plugin activated since.
     *
     * @return array
     */
    private static function get_restrictable() {
        // An inactive one would be missing among the add-ons if it came back
        $restrictable = array_values(array_intersect(
            array_filter((array) SHYPDR_Requirements_Cache::get_restrictable_plugins(), 'is_string'),
            SHYPDR_Active_Plugins::get_slugs()
        ));
        $status = SHYPDR_Requirements_Cache::get_index_status();
        if (isset($status['slugs'])) {
            return array_values(array_intersect($restrictable, (array) $status['slugs']));
        }
        // Versions up to 6.1.11 recorded only the time of a rebuild
        return get_option(SHYPDR_Requirements_Cache::LAST_REBUILD_OPTION, false) ? $restrictable : [];
    }

    /**
     * Pages and the plugins they need.
     *
     * @return array [part of the address => number of a set, sets]
     */
    private static function build_pages() {
        $by_number = strpos((string) get_option('permalink_structure', ''), '%post_id%') !== false;

        $table = (array) SHYPDR_Requirements_Cache::get_lookup_table();
        if (SHYPDR_Requirements_Cache::needs_full_rebuild()) {
            // Versions up to 6.1.10 knew the front page by these names only
            foreach (['home', 'front-page', 'homepage', 'frontpage'] as $name) {
                $table[SHYPDR_Requirements_Cache::FRONT_KEY] = array_merge((array) ($table[SHYPDR_Requirements_Cache::FRONT_KEY] ?? []), (array) ($table[$name] ?? []));
            }
        }

        $needed = [];
        foreach ($table as $key => $plugins) {
            $key = (string) $key;
            if (!$plugins || !is_array($plugins)) {
                continue;
            }
            if (strpos($key, 'id:') === 0) {
                if (!$by_number) {
                    continue;
                }
            } elseif ($key !== SHYPDR_Requirements_Cache::FRONT_KEY) {
                // The path of a child page ends with its slug
                $key = self::normalize_segment((string) substr((string) strrchr('/' . $key, '/'), 1));
            }
            $needed[$key] = isset($needed[$key]) ? array_merge($needed[$key], $plugins) : $plugins;
        }

        $pages = $sets = $numbers = $expanded = [];
        foreach ($needed as $key => $plugins) {
            $plugins = array_values(array_unique($plugins));
            $list = implode(',', $plugins);
            $expanded[$list] = $expanded[$list] ?? self::expand($plugins);
            if (!$expanded[$list]) {
                continue;
            }
            $set = implode(',', $expanded[$list]);
            if (!isset($numbers[$set])) {
                $numbers[$set] = count($sets);
                $sets[] = $expanded[$list];
            }
            $pages[$key] = $numbers[$set];
        }
        return [$pages, $sets];
    }

    /**
     * Bring a slug into the form the MU-loader gives to the parts of an address, see
     * get_path_segments() there.
     */
    private static function normalize_segment($slug) {
        return preg_replace('/\.(html?|php)$/', '', strtolower($slug));
    }

    /**
     * Rules of ecosystems that something restrictable belongs to, without empty members.
     *
     * @return array
     */
    private static function build_rules() {
        $rules = [];
        foreach ((array) SHYPDR_Requirements_Cache::get_restriction_rules() as $ecosystem => $rule) {
            if (!is_array($rule) || !self::expand([(string) $ecosystem])) {
                continue;
            }
            $slim = [];
            foreach (['keywords', 'query_keys', 'cookies', 'post_types'] as $member) {
                $words = array_filter((array) ($rule[$member] ?? []), 'is_string');
                if ($member === 'keywords') {
                    $words = array_map(function ($word) {
                        return implode('/', array_map([__CLASS__, 'normalize_segment'], explode('/', trim($word, '/'))));
                    }, $words);
                }
                $words = array_values(array_unique(array_filter($words, 'strlen')));
                if ($words) {
                    $slim[$member] = $words;
                }
            }
            if (!empty($rule['logged_in_only'])) {
                $slim['logged_in_only'] = true;
            }
            $rules[$ecosystem] = $slim;
        }
        return $rules;
    }

    /**
     * Read the dependency map into $requires and $addons.
     */
    private static function read_dependencies() {
        self::$requires = self::$addons = [];
        $active = SHYPDR_Active_Plugins::get_slugs();

        // The restrictable set is built from the filtered map, so this needs the same
        // one. A map that does not exist yet is not built here: that takes long.
        $map = get_option('shypdr_dependency_map', false);
        $map = is_array($map) ? apply_filters('shypdr_dependency_map', $map) : [];
        foreach (is_array($map) ? $map : [] as $slug => $data) {
            if (!in_array((string) $slug, $active, true) || !is_array($data)) {
                continue;
            }
            $depends_on = array_filter((array) ($data['depends_on'] ?? []), 'is_string');
            $requires = array_filter((array) ($data['requires'] ?? $depends_on), 'is_string');
            // A plugin that only mentions another one loads along with it
            $parents = array_merge($depends_on, array_filter((array) ($data['mentions'] ?? []), 'is_string'));

            // An add-on of several plugins comes along with the ones that make it
            // restrictable. JetWooBuilder is an add-on of WooCommerce and of JetEngine,
            // which always loads: a page with a JetEngine widget has no use for it, and it
            // would bring WooCommerce along. An add-on without a restrictable parent
            // still comes with any of its parents.
            if (isset(self::$restrictable[$slug]) && array_intersect_key(array_flip($requires), self::$restrictable)) {
                $parents = array_keys(array_intersect_key(array_flip($parents), self::$restrictable));
            }

            self::$requires[$slug] = $requires;
            foreach ($parents as $parent) {
                self::$addons[$parent][] = (string) $slug;
            }
        }

        // Add-ons that are not in the dependency map: a-b-c is taken for an add-on of
        // a-b and of a.
        foreach ($active as $slug) {
            foreach (array_keys(array_intersect(str_split($slug), ['-', '_'])) as $position) {
                self::$addons[substr($slug, 0, $position)][] = $slug;
            }
            if (strpos($slug, 'woo-') === 0 || strpos($slug, 'wc-') === 0 || strpos($slug, 'jet-woo') === 0) {
                self::$addons['woocommerce'][] = $slug;
            }
        }
    }

    /**
     * Find everything that has to be loaded for some plugins: what they require, and
     * their add-ons.
     *
     * @param array $needed Plugin slugs
     * @return array Restrictable plugins only, sorted
     */
    private static function expand(array $needed) {
        // slug => whether its add-ons are followed. They are not for a plugin that
        // always loads anyway and is only here because a needed plugin requires it:
        // one Elementor add-on on a page says nothing about the other ones.
        $done = [];
        $queue = [];
        foreach (array_filter($needed, 'is_string') as $slug) {
            $queue[] = [$slug, true];
        }
        while ($queue) {
            list($slug, $with_addons) = array_pop($queue);
            if (isset($done[$slug]) && ($done[$slug] || !$with_addons)) {
                continue;
            }
            $done[$slug] = $with_addons;

            foreach (SHYPDR_Dependency_Detector::with_aliases([$slug]) as $alias) {
                $queue[] = [$alias, $with_addons];
            }
            foreach (array_merge(self::$requires[$slug] ?? [], $with_addons ? self::$addons[$slug] ?? [] : []) as $other) {
                $queue[] = [$other, isset(self::$restrictable[$other])];
            }
        }

        $result = array_map('strval', array_keys(array_intersect_key($done, self::$restrictable)));
        sort($result);
        return $result;
    }
}
