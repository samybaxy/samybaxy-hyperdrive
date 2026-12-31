<?php
/**
 * Decides which plugins can be left out of a page, and what in a request needs them
 *
 * @package SamybaxyHyperdrive
 */

if (!defined('ABSPATH')) {
    exit;
}

class SHYPDR_Plugin_Scanner {

    /**
     * The next four lists are what get_legacy_score() goes by. They have to stay as
     * they were in 6.1.11.
     */
    private static $critical_plugins = [
        'elementor', 'elementor-pro', 'beaver-builder', 'divi-builder', 'wpbakery', 'oxygen', 'bricks', 'breakdance',
        'jet-engine', 'jet-theme-core', 'jetthemecore', 'astra-addon', 'kadence-blocks', 'generatepress-premium',
        'thim-elementor-kit', 'redux-framework', 'cmb2', 'acf-pro', 'advanced-custom-fields', 'code-snippets',
        'header-footer-code-manager', 'nitropack', 'presto-player', 'presto-player-pro',
    ];

    /**
     * Keywords indicating critical/essential plugins
     */
    private static $critical_keywords = [
        'page builder', 'theme framework', 'core', 'essential',
        'header', 'footer', 'layout', 'template', 'design system'
    ];

    /**
     * Keywords indicating conditional plugins
     */
    private static $conditional_keywords = [
        'ecommerce', 'shop', 'cart', 'checkout', 'woocommerce',
        'form', 'contact', 'learning', 'course', 'membership',
        'forum', 'community', 'social', 'booking', 'calendar'
    ];

    /**
     * Hooks that indicate a plugin modifies global appearance
     */
    private static $critical_hooks = [
        'wp_enqueue_scripts', 'wp_head', 'wp_footer',
        'body_class', 'wp_body_open', 'template_include',
        'template_redirect', 'init'
    ];

    /**
     * How essential the scan of versions up to 6.1.11 rated a plugin. Only used to tell
     * which saved entries may come from such a scan.
     *
     * @param string $plugin_path Plugin file path (e.g., "elementor/elementor.php")
     * @return int 0-100; 80 and more was ticked by itself
     */
    private static function get_legacy_score($plugin_path) {
        $plugin_file = WP_PLUGIN_DIR . '/' . $plugin_path;
        if (!file_exists($plugin_file)) {
            return 0;
        }
        if (in_array(SHYPDR_Active_Plugins::get_slug($plugin_path), self::$critical_plugins, true)) {
            return 100;
        }

        $count_in = function (array $words, $text) {
            return count(array_filter($words, function ($word) use ($text) {
                return strpos($text, $word) !== false;
            }));
        };

        // Name and description
        $plugin_data = get_plugin_data($plugin_file, false, false);
        $text = strtolower(($plugin_data['Name'] ?? '') . ' ' . ($plugin_data['Description'] ?? ''));
        $score = min(30, 10 * $count_in(self::$critical_keywords, $text));
        $score -= min(20, 5 * $count_in(self::$conditional_keywords, $text));

        // What the main file does
        $content = file_get_contents($plugin_file);
        if (strlen($content) > 500000) {
            $content = substr($content, 0, 100000);
        }
        $score += min(20, 5 * count(array_filter(self::$critical_hooks, function ($hook) use ($content) {
            return preg_match('/add_(action|filter)\s*\(\s*[\'"]' . preg_quote($hook, '/') . '[\'"]/', $content);
        })));
        $score += $count_in(['wp_enqueue_style', 'wp_enqueue_script'], $content) ? 15 : 0;
        $score += $count_in(['register_post_type', 'register_taxonomy'], $content) ? 10 : 0;

        // Size
        $file_count = count(glob(dirname($plugin_file) . '/*.php') ?: []);
        foreach ([50 => 10, 20 => 7, 10 => 4, 5 => 2] as $more_than => $points) {
            if ($file_count > $more_than) {
                $score += $points;
                break;
            }
        }

        return max(0, min(100, $score));
    }

    /**
     * Plugins the user chose to load on every page ("never restrict").
     *
     * Up to 6.1.11 the "Rescan" button filled the same option by itself with every
     * plugin that scored as critical. Until the list has been saved on the current
     * tab, entries that may have come from such a scan are left out: honouring one
     * whose parent is WooCommerce would silently stop filtering for the whole shop.
     *
     * @return array Plugin slugs
     */
    public static function get_essential_plugins() {
        $essential = array_diff(self::get_saved_essential_plugins(), self::get_unconfirmed_essential_plugins());
        $essential = apply_filters('shypdr_essential_plugins', array_values($essential));
        return is_array($essential) ? $essential : [];
    }

    /**
     * Saved "essential" entries that an automatic scan may have added.
     *
     * @return array Plugin slugs
     */
    public static function get_unconfirmed_essential_plugins() {
        $saved = self::get_saved_essential_plugins();
        if (empty($saved) || get_option('shypdr_essential_confirmed', false)) {
            return [];
        }

        // The scan stored its results together with the list it filled.
        $analysis = get_option('shypdr_plugin_analysis', false);
        if (is_array($analysis) && isset($analysis['critical']) && is_array($analysis['critical'])) {
            return array_values(array_intersect($saved, array_column($analysis['critical'], 'slug')));
        }

        $unconfirmed = [];
        foreach (SHYPDR_Active_Plugins::get_paths() as $plugin_path) {
            $slug = SHYPDR_Active_Plugins::get_slug($plugin_path);
            if (in_array($slug, $saved, true) && self::get_legacy_score($plugin_path) >= 80) {
                $unconfirmed[] = $slug;
            }
        }
        return $unconfirmed;
    }

    /**
     * @return array Plugin slugs
     */
    private static function get_saved_essential_plugins() {
        $saved = get_option('shypdr_essential_plugins', []);
        return is_array($saved) ? array_values(array_filter($saved, 'is_string')) : [];
    }

    /**
     * Store the choice made on the Essential Plugins page.
     *
     * @param array $chosen Slugs switched to "never restrict"
     * @param array $offered Slugs the tab offered a switch for. Saved entries for
     *                       other plugins, inactive ones for example, are kept.
     */
    public static function save_essential_plugins(array $chosen, array $offered) {
        $kept = array_diff(self::get_saved_essential_plugins(), self::get_unconfirmed_essential_plugins(), $offered);
        update_option('shypdr_essential_plugins', array_values(array_unique(array_merge($kept, array_intersect($offered, $chosen)))));
        update_option('shypdr_essential_confirmed', 1);
        delete_option('shypdr_plugin_analysis'); // only told which entries were not a choice
        self::rebuild_restrictable_data();
    }

    /**
     * Get or build the restrictable plugins set
     *
     * @param bool $force_rebuild Force a rebuild
     * @return array Restrictable plugin slugs
     */
    public static function get_restrictable_plugins($force_rebuild = false) {
        if (!$force_rebuild) {
            $cached = get_option('shypdr_restrictable_plugins', false);
            if ($cached !== false) {
                return $cached;
            }
        }

        $result = self::build_restrictable_set();
        update_option('shypdr_restrictable_plugins', $result, false);
        return $result;
    }

    /**
     * Get or build the restriction rules
     *
     * @param bool $force_rebuild Force a rebuild
     * @return array Ecosystem slug => rule definition
     */
    public static function get_restriction_rules($force_rebuild = false) {
        if (!$force_rebuild) {
            $cached = get_option('shypdr_restriction_rules', false);
            if ($cached !== false) {
                return $cached;
            }
        }

        $result = self::build_restriction_rules();
        update_option('shypdr_restriction_rules', $result, false);
        return $result;
    }

    /**
     * Build the set of plugins that CAN be conditionally restricted.
     *
     * Only heavy ecosystem plugins end up here. Lightweight utilities,
     * page builders, theme frameworks, and anything the user marked as
     * essential (with the plugins it requires) are never restrictable.
     *
     * @return array Plugin slugs that can be restricted
     */
    public static function build_restrictable_set() {
        $restrictable = array_keys(self::get_restrictable_candidates());

        // Allow admin overrides — remove any manually-excluded plugins
        $manual_exclusions = get_option('shypdr_manual_unrestricted', []);
        if (is_array($manual_exclusions)) {
            $restrictable = array_diff($restrictable, $manual_exclusions);
        }

        $restrictable = array_diff($restrictable, array_keys(self::get_always_loaded()));

        return array_values(array_unique($restrictable));
    }

    /**
     * Every plugin that would be restrictable if the user had not chosen
     * otherwise, and why.
     *
     * @return array Slug => ['reason' => 'ecosystem'|'dependency'|'name'|'manual', 'parent' => slug or '']
     */
    public static function get_restrictable_candidates() {
        $active_plugins = SHYPDR_Active_Plugins::get_paths();
        $candidates = [];

        // Get the dependency map so we can resolve ecosystem children
        $dep_map = SHYPDR_Dependency_Detector::get_dependency_map();

        // Build a set of all ecosystem parent slugs
        $ecosystem_parents = array_keys(SHYPDR_Ecosystems::get_all('keywords'));

        // Child slug => parent slug, from the dependency map (which includes the
        // detector's known ecosystems)
        $child_to_parent = [];
        foreach ($dep_map as $slug => $data) {
            if (!empty($data['depends_on'])) {
                foreach ($data['depends_on'] as $dep) {
                    if (in_array($dep, $ecosystem_parents, true)) {
                        $child_to_parent[$slug] = $dep;
                    }
                }
            }
        }

        // Analyze each active plugin
        foreach ($active_plugins as $plugin_path) {
            $slug = SHYPDR_Active_Plugins::get_slug($plugin_path);

            // Skip the hyperdrive plugin itself
            if ($slug === 'samybaxy-hyperdrive') {
                continue;
            }

            // Check if it's an ecosystem parent
            if (in_array($slug, $ecosystem_parents, true)) {
                $candidates[$slug] = ['reason' => 'ecosystem', 'parent' => ''];
                continue;
            }

            // Check if it's a known ecosystem child
            if (isset($child_to_parent[$slug])) {
                $candidates[$slug] = ['reason' => 'dependency', 'parent' => $child_to_parent[$slug]];
                continue;
            }

            // Heuristic: slug prefix matches an ecosystem parent
            // e.g., "woocommerce-subscriptions" starts with "woocommerce"
            foreach ($ecosystem_parents as $parent) {
                if (strpos($slug, $parent . '-') === 0 || strpos($slug, $parent . '_') === 0) {
                    $candidates[$slug] = ['reason' => 'name', 'parent' => $parent];
                    continue 2;
                }
            }

            // Other beginnings of names: "woo-", "wc-"
            $parent = SHYPDR_Ecosystems::find_by_prefix('slug_prefixes', $slug);
            if ($parent !== '') {
                $candidates[$slug] = ['reason' => 'name', 'parent' => $parent];
            }
        }

        // Allow admin overrides — merge in any manually-added restrictable plugins
        $manual_additions = get_option('shypdr_manual_restrictable', []);
        if (is_array($manual_additions)) {
            foreach (array_filter($manual_additions, 'is_string') as $slug) {
                $candidates += [$slug => ['reason' => 'manual', 'parent' => '']];
            }
        }

        return $candidates;
    }

    /**
     * Essential plugins and everything they cannot work without.
     *
     * @return array Slug => slug of the essential plugin that needs it, or '' for
     *               the essential plugins themselves
     */
    public static function get_always_loaded() {
        $dep_map = SHYPDR_Dependency_Detector::get_dependency_map();
        $candidates = self::get_restrictable_candidates();

        $always = [];
        foreach (self::get_essential_plugins() as $essential) {
            $queue = [$essential];
            while ($queue) {
                $slug = array_pop($queue);
                if (isset($always[$slug]) && !($slug === $essential && $always[$slug] !== '')) {
                    continue;
                }
                $always[$slug] = $slug === $essential ? '' : $essential;
                $queue = array_merge($queue, $dep_map[$slug]['depends_on'] ?? []);
                if (!empty($candidates[$slug]['parent'])) {
                    $queue[] = $candidates[$slug]['parent'];
                }
            }
        }
        return $always;
    }

    /**
     * Build restriction rules for each ecosystem.
     *
     * Rules define WHEN a restrictable ecosystem should be LOADED
     * (i.e., when not to restrict it). If any rule matches, the
     * ecosystem and all its children load.
     *
     * @return array Ecosystem slug => rule definition
     */
    public static function build_restriction_rules() {
        $rules = [];
        $active_slugs = SHYPDR_Active_Plugins::get_slugs();

        // Only build rules for ecosystems that have active plugins
        foreach (SHYPDR_Ecosystems::get_all('keywords') as $parent => $keywords) {
            if (in_array($parent, $active_slugs, true)) {
                $post_types = SHYPDR_Ecosystems::get($parent, 'post_types');
                $query_keys = SHYPDR_Ecosystems::get($parent, 'query_keys');
                if ($parent === 'affiliatewp' || $parent === 'affiliate-wp') {
                    $query_keys = array_values(array_unique(array_merge($query_keys, self::get_affiliate_referral_keys())));
                }

                // The English words stay as a fallback for data built before the
                // ecosystem has registered its post types.
                $keywords = array_merge(
                    $keywords,
                    self::get_live_url_words($post_types),
                    $parent === 'woocommerce' ? self::get_woocommerce_url_words() : []
                );

                $rules[$parent] = [
                    'keywords' => array_values(array_unique($keywords)),
                    'query_keys' => $query_keys,
                    'cookies' => SHYPDR_Ecosystems::get($parent, 'cookies'),
                    'post_types' => $post_types,
                    'shortcodes' => SHYPDR_Ecosystems::get($parent, 'shortcodes'),
                    'logged_in_only' => false,
                ];
            }
        }

        // Allow custom rules via filter
        $rules = apply_filters('shypdr_restriction_rules', $rules);

        return $rules;
    }

    /**
     * Addresses of an ecosystem as this site has them, translated or customised.
     *
     * @param array $post_types Post types of the ecosystem
     * @return array Path parts, in the form the MU-loader compares with
     */
    private static function get_live_url_words(array $post_types) {
        $words = [];
        foreach ($post_types as $post_type) {
            $object = get_post_type_object($post_type);
            if (!$object) {
                continue;
            }
            $words[] = is_array($object->rewrite ?? null) ? ($object->rewrite['slug'] ?? '') : '';
            $words[] = is_string($object->has_archive ?? null) ? $object->has_archive : '';
            foreach (get_object_taxonomies($post_type, 'objects') as $taxonomy) {
                $words[] = is_array($taxonomy->rewrite) ? ($taxonomy->rewrite['slug'] ?? '') : '';
            }
        }
        return self::to_url_words($words);
    }

    /**
     * WooCommerce addresses that are not registered with a post type.
     *
     * @return array
     */
    private static function get_woocommerce_url_words() {
        $words = [];
        foreach (self::get_woocommerce_page_ids() as $page_id) {
            $words[] = get_page_uri($page_id);
        }

        $permalinks = get_option('woocommerce_permalinks', []);
        if (is_array($permalinks)) {
            foreach (['product_base', 'category_base', 'tag_base', 'attribute_base'] as $key) {
                $words[] = $permalinks[$key] ?? '';
            }
        }

        if (function_exists('WC') && isset(WC()->query) && method_exists(WC()->query, 'get_query_vars')) {
            $words = array_merge($words, array_values((array) WC()->query->get_query_vars()));
        }

        return self::to_url_words($words);
    }

    /**
     * @return array IDs of the published shop, cart, checkout and account pages
     */
    private static function get_woocommerce_page_ids() {
        $page_ids = [];
        if (function_exists('wc_get_page_id')) {
            foreach (['shop', 'cart', 'checkout', 'myaccount'] as $page) {
                $page_id = (int) wc_get_page_id($page);
                if ($page_id > 0 && get_post($page_id)) {
                    $page_ids[] = $page_id;
                }
            }
        }
        return $page_ids;
    }

    /**
     * @return array Slugs of the shop, cart, checkout and account pages
     */
    public static function get_woocommerce_page_slugs() {
        return array_map(function ($page_id) {
            return get_post($page_id)->post_name;
        }, self::get_woocommerce_page_ids());
    }

    /**
     * Slugs found in the addresses of product archives: the shop page, product
     * categories, tags and attributes.
     *
     * @return array
     */
    public static function get_product_archive_slugs() {
        $words = ['shop', 'product-category', 'product-tag'];
        if (function_exists('wc_get_page_id')) {
            $shop = get_post((int) wc_get_page_id('shop'));
            $words[] = $shop ? $shop->post_name : '';
        }
        $permalinks = get_option('woocommerce_permalinks', []);
        if (is_array($permalinks)) {
            foreach (['category_base', 'tag_base', 'attribute_base'] as $key) {
                $words[] = $permalinks[$key] ?? '';
            }
        }
        foreach (get_object_taxonomies('product', 'objects') as $taxonomy) {
            $words[] = is_array($taxonomy->rewrite) ? ($taxonomy->rewrite['slug'] ?? '') : '';
        }

        return self::get_last_segments($words);
    }

    /**
     * Last path segments of slugs and permalink bases. The index is searched one
     * segment at a time.
     *
     * @param array $words Slugs or bases
     * @return array
     */
    public static function get_last_segments(array $words) {
        return array_values(array_unique(array_map(function ($word) {
            return (string) substr((string) strrchr('/' . $word, '/'), 1);
        }, self::to_url_words($words))));
    }

    /**
     * Bring slugs and permalink bases into the form they have in a request:
     * no placeholders ('shop/%product_cat%' becomes 'shop'), and percent-encoded.
     * Browsers send upper-case hex and WordPress prints lower-case, so both are
     * listed where they differ.
     *
     * @param array $words Slugs or bases
     * @return array
     */
    private static function to_url_words(array $words) {
        $result = [];
        foreach ($words as $word) {
            if (!is_string($word)) {
                continue;
            }
            $segments = [];
            foreach (explode('/', trim($word, '/')) as $segment) {
                if (preg_match('/^%[a-z_]+%$/i', $segment)) {
                    break;
                }
                $segments[] = rawurlencode(rawurldecode($segment));
            }
            $word = trim(implode('/', $segments), '/');
            if ($word === '') {
                continue;
            }
            $result[] = strtolower($word);
            if (strpos($word, '%') !== false) {
                $result[] = $word;
            }
        }
        return array_values(array_unique($result));
    }

    /**
     * Query variable AffiliateWP uses in referral links (?ref=12 by default).
     *
     * @return array
     */
    private static function get_affiliate_referral_keys() {
        $settings = get_option('affwp_settings', []);
        $custom = is_array($settings) ? ($settings['referral_var'] ?? '') : '';
        return is_string($custom) && $custom !== '' ? [$custom] : [];
    }

    /**
     * Rebuild all restrictable data (set + rules).
     * Called on plugin activation/deactivation and manual rescan.
     */
    public static function rebuild_restrictable_data() {
        self::get_restrictable_plugins(true);
        self::get_restriction_rules(true);
    }
}
