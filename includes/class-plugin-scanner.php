<?php
/**
 * Intelligent Plugin Scanner for Samybaxy's Hyperdrive
 *
 * Analyzes installed plugins using heuristics to determine:
 * - Critical plugins (page builders, theme cores)
 * - Conditional plugins (WooCommerce, forms, courses)
 * - Optional plugins (analytics, SEO, utilities)
 *
 * @package SamybaxyHyperdrive
 */

if (!defined('ABSPATH')) {
    exit;
}

class SHYPDR_Plugin_Scanner {

    /**
     * Known patterns for critical plugin categories
     */
    private static $critical_patterns = [
        'page_builders' => [
            'elementor', 'elementor-pro', 'beaver-builder', 'divi-builder', 'wpbakery',
            'oxygen', 'bricks', 'breakdance'
        ],
        'theme_cores' => [
            'jet-engine', 'jet-theme-core', 'jetthemecore', 'astra-addon', 'kadence-blocks',
            'generatepress-premium', 'thim-elementor-kit'
        ],
        'framework_cores' => [
            'redux-framework', 'cmb2', 'acf-pro', 'advanced-custom-fields',
            'code-snippets'
        ],
        'essential_utilities' => [
            'header-footer-code-manager', 'nitropack'
        ],
        'media_players' => [
            'presto-player', 'presto-player-pro'
        ]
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
     * Analyze a single plugin using heuristics
     *
     * @param string $plugin_path Plugin file path (e.g., "elementor/elementor.php")
     * @return array Plugin analysis data
     */
    private static function analyze_plugin($plugin_path) {
        $plugin_file = WP_PLUGIN_DIR . '/' . $plugin_path;
        $slug = SHYPDR_Active_Plugins::get_slug($plugin_path);

        // Check if plugin file exists before analyzing
        if (!file_exists($plugin_file)) {
            return [
                'slug' => $slug,
                'path' => $plugin_path,
                'name' => $slug,
                'description' => '',
                'version' => '',
                'author' => '',
                'score' => 0,
                'category' => 'optional',
                'reasons' => ['Plugin file not found'],
                'hook_count' => 0
            ];
        }

        // Get plugin headers
        $plugin_data = get_plugin_data($plugin_file, false, false);

        $score = 0;
        $reasons = [];
        $is_known_critical = false;

        // Score 1: Check against known critical patterns (100 points - automatically critical)
        foreach (self::$critical_patterns as $category => $patterns) {
            if (in_array($slug, $patterns)) {
                $score = 100; // Known critical plugins get max score
                $reasons[] = "Known {$category} plugin (auto-critical)";
                $is_known_critical = true;
                break;
            }
        }

        // Only run heuristic analysis if not already known as critical
        if (!$is_known_critical) {
            // Score 2: Analyze plugin name and description (30 points max)
            $name = $plugin_data['Name'] ?? '';
            $description = $plugin_data['Description'] ?? '';
            $text = strtolower($name . ' ' . $description);

            $critical_matches = 0;
            foreach (self::$critical_keywords as $keyword) {
                if (strpos($text, $keyword) !== false) {
                    $critical_matches++;
                }
            }
            if ($critical_matches > 0) {
                $keyword_score = min(30, $critical_matches * 10);
                $score += $keyword_score;
                $reasons[] = "Contains {$critical_matches} critical keywords";
            }

            // Check for conditional keywords (reduces score if present)
            $conditional_matches = 0;
            foreach (self::$conditional_keywords as $keyword) {
                if (strpos($text, $keyword) !== false) {
                    $conditional_matches++;
                }
            }
            if ($conditional_matches > 0) {
                $score -= min(20, $conditional_matches * 5);
                $reasons[] = "Contains {$conditional_matches} conditional keywords";
            }

            // Score 3: Check for hooks registration (20 points max)
            $hook_analysis = self::analyze_plugin_hooks($plugin_file);
            if ($hook_analysis['critical_hooks'] > 0) {
                $hook_score = min(20, $hook_analysis['critical_hooks'] * 5);
                $score += $hook_score;
                $reasons[] = "Registers {$hook_analysis['critical_hooks']} critical hooks";
            }

            // Score 4: Check if it enqueues global assets (15 points)
            if ($hook_analysis['enqueues_assets']) {
                $score += 15;
                $reasons[] = "Enqueues global CSS/JS";
            }

            // Score 5: Check plugin size (larger = likely more critical) (10 points max)
            $size_score = self::estimate_plugin_importance_by_size($plugin_file);
            $score += $size_score;
            if ($size_score > 0) {
                $reasons[] = "Size indicates importance (+{$size_score} points)";
            }

            // Score 6: Check for custom post types/taxonomies (10 points)
            if ($hook_analysis['registers_cpt']) {
                $score += 10;
                $reasons[] = "Registers custom post types";
            }
        } else {
            // For known critical plugins, still analyze hooks for display purposes
            $hook_analysis = self::analyze_plugin_hooks($plugin_file);
        }

        // Ensure score is within 0-100
        $score = max(0, min(100, $score));

        return [
            'slug' => $slug,
            'path' => $plugin_path,
            'name' => $plugin_data['Name'] ?? $slug,
            'description' => substr($plugin_data['Description'] ?? '', 0, 150),
            'version' => $plugin_data['Version'] ?? '',
            'author' => $plugin_data['Author'] ?? '',
            'score' => $score,
            'category' => self::categorize_by_score($score),
            'reasons' => $reasons,
            'hook_count' => $hook_analysis['total_hooks']
        ];
    }

    /**
     * Analyze plugin file for hook registrations
     *
     * @param string $plugin_file Path to main plugin file
     * @return array Hook analysis data
     */
    private static function analyze_plugin_hooks($plugin_file) {
        if (!file_exists($plugin_file)) {
            return [
                'critical_hooks' => 0,
                'total_hooks' => 0,
                'enqueues_assets' => false,
                'registers_cpt' => false
            ];
        }

        $content = file_get_contents($plugin_file);
        if (strlen($content) > 500000) {
            // File too large, do basic check only
            $content = substr($content, 0, 100000);
        }

        $critical_hooks = 0;
        $enqueues_assets = false;
        $registers_cpt = false;

        // Check for critical hooks
        foreach (self::$critical_hooks as $hook) {
            if (preg_match('/add_(action|filter)\s*\(\s*[\'"]' . preg_quote($hook, '/') . '[\'"]/', $content)) {
                $critical_hooks++;
            }
        }

        // Check for asset enqueuing
        if (strpos($content, 'wp_enqueue_style') !== false ||
            strpos($content, 'wp_enqueue_script') !== false) {
            $enqueues_assets = true;
        }

        // Check for custom post type registration
        if (strpos($content, 'register_post_type') !== false ||
            strpos($content, 'register_taxonomy') !== false) {
            $registers_cpt = true;
        }

        // Count total add_action/add_filter calls
        preg_match_all('/add_(action|filter)\s*\(/', $content, $matches);
        $total_hooks = count($matches[0]);

        return [
            'critical_hooks' => $critical_hooks,
            'total_hooks' => $total_hooks,
            'enqueues_assets' => $enqueues_assets,
            'registers_cpt' => $registers_cpt
        ];
    }

    /**
     * Estimate plugin importance based on directory size
     * Larger plugins are often more critical (frameworks, page builders)
     *
     * @param string $plugin_file Plugin main file path
     * @return int Score (0-10)
     */
    private static function estimate_plugin_importance_by_size($plugin_file) {
        $plugin_dir = dirname($plugin_file);

        // Quick check: count files in directory
        $files = glob($plugin_dir . '/*.php');
        // glob() can return false on error
        $file_count = is_array($files) ? count($files) : 0;

        if ($file_count > 50) {
            return 10; // Very large plugin, likely critical
        } elseif ($file_count > 20) {
            return 7;
        } elseif ($file_count > 10) {
            return 4;
        } elseif ($file_count > 5) {
            return 2;
        }

        return 0;
    }

    /**
     * Categorize plugin by score
     *
     * @param int $score Plugin score (0-100)
     * @return string Category name
     */
    private static function categorize_by_score($score) {
        if ($score >= 80) {
            return 'critical';
        } elseif ($score >= 40) {
            return 'conditional';
        } else {
            return 'optional';
        }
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
            if (in_array($slug, $saved, true) && self::analyze_plugin($plugin_path)['score'] >= 80) {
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
     * Store the choice made on the Essential Plugins tab.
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
     * Known heavy ecosystems — parent slug => URL keywords that trigger loading.
     * Children are resolved via the dependency map automatically.
     *
     * A keyword is a whole part of the address: 'product' finds /product/x/ and not
     * /product-category/ or /productivity/. The addresses that a site really has are
     * added by build_restriction_rules(), and pages with content are in the index.
     *
     * 'query_keys' and 'cookies' trigger loading on any path. The MU-loader has
     * its own copy of the ones listed here ($default_signals), so that they work
     * with a payload written before they existed. Keep the two in step.
     */
    private static $heavy_ecosystems = [
        'woocommerce' => [
            'keywords' => [
                'shop', 'product', 'products', 'cart', 'checkout', 'my-account', 'order-received', 'order-pay',
                'product-category', 'product-categories', 'product-tag', 'product-tags', 'product-brand', 'product-brands',
                'product-search', 'product-list', 'product-page', 'products-page', 'shop-page', 'cart-page', 'checkout-page',
                'shopping-cart', 'my-cart',
            ],
            'query_keys' => ['add-to-cart', 'download_file', 'remove_item', 'undo_item', 'order_again', 'pay_for_order', 'product_cat', 'product_tag'],
            'cookies' => ['woocommerce_items_in_cart'],
            'post_types' => ['product', 'shop_order', 'shop_coupon', 'product_variation'],
            'logged_in_only' => false,
        ],
        'learnpress' => [
            'keywords' => [
                'courses', 'course', 'lessons', 'lesson', 'quiz', 'quizzes', 'instructor', 'become-instructor',
                'course-category', 'course-categories', 'course-tag', 'course-tags', 'course-list', 'course-archive',
                'all-courses', 'my-courses', 'instructors', 'instructor-profile', 'instructor-registration',
                'become-an-instructor', 'lp-profile', 'lp-checkout', 'become-a-teacher',
            ],
            'query_keys' => ['lp-ajax'],
            'post_types' => ['lp_course', 'lp_lesson', 'lp_quiz', 'lp_question', 'lp_order'],
            'logged_in_only' => false,
        ],
        'affiliatewp' => [
            'keywords' => [
                'affiliate', 'affiliates', 'referral', 'partner', 'partner-dashboard', 'affiliate-area', 'affiliate-login',
                'affiliate-register', 'affiliate-registration', 'affiliate-signup', 'affiliate-dashboard',
                'affiliate-portal', 'affiliate-program', 'affiliate-programme', 'affiliate-application', 'affiliate-terms',
                'become-an-affiliate', 'referrals', 'referral-program', 'partners', 'partner-area', 'partner-login',
                'partner-register', 'partner-registration', 'partner-portal', 'partner-program', 'become-a-partner',
            ],
            'query_keys' => ['ref'],
            'post_types' => ['affiliate'],
            'logged_in_only' => false,
        ],
        'affiliate-wp' => [
            'keywords' => [
                'affiliate', 'affiliates', 'referral', 'partner', 'partner-dashboard', 'affiliate-area', 'affiliate-login',
                'affiliate-register', 'affiliate-registration', 'affiliate-signup', 'affiliate-dashboard',
                'affiliate-portal', 'affiliate-program', 'affiliate-programme', 'affiliate-application', 'affiliate-terms',
                'become-an-affiliate', 'referrals', 'referral-program', 'partners', 'partner-area', 'partner-login',
                'partner-register', 'partner-registration', 'partner-portal', 'partner-program', 'become-a-partner',
            ],
            'query_keys' => ['ref'],
            'post_types' => ['affiliate'],
            'logged_in_only' => false,
        ],
        'bbpress' => [
            'keywords' => [
                'forums', 'forum', 'topics', 'topic', 'community', 'discussion', 'topic-tag', 'topic-tags', 'forum-category',
                'forum-topics', 'community-forum', 'community-forums', 'support-forum', 'support-forums', 'discussions',
                'discussion-board',
            ],
            'post_types' => ['forum', 'topic', 'reply'],
            'logged_in_only' => false,
        ],
        'the-events-calendar' => [
            'keywords' => [
                'events', 'event', 'calendar', 'tribe-events', 'event-category', 'event-categories', 'event-tag',
                'event-tags', 'event-list', 'events-list', 'event-calendar', 'events-calendar', 'event-details',
                'all-events', 'upcoming-events', 'past-events', 'our-events',
            ],
            'post_types' => ['tribe_events', 'tribe_venue', 'tribe_organizer'],
            'logged_in_only' => false,
        ],
        'restrict-content-pro' => [
            'keywords' => [
                'members', 'member', 'register', 'login', 'subscription', 'account', 'members-area', 'members-only',
                'member-area', 'member-login', 'member-register', 'member-registration', 'member-dashboard', 'membership',
                'memberships', 'membership-account', 'registration', 'subscriptions', 'subscription-details', 'accounts',
                'account-details', 'my-account', 'user-login', 'user-account', 'login-register',
            ],
            'post_types' => ['rcp_subscription', 'rcp_payment'],
            'logged_in_only' => false,
        ],
        'fluentform' => [
            'keywords' => [
                'contact', 'form', 'apply', 'submit', 'booking', 'appointment', 'schedule', 'contact-us', 'contact-me',
                'contact-page', 'contact-form', 'contacts', 'forms', 'application-form', 'registration-form', 'order-form',
                'quote-form', 'feedback-form', 'apply-now', 'apply-online', 'apply-here', 'submit-form', 'submit-request',
                'submit-a-request', 'submit-ticket', 'submit-a-ticket', 'booking-form', 'bookings', 'online-booking',
                'appointments', 'book-appointment', 'book-an-appointment', 'schedule-appointment', 'schedule-an-appointment',
                'schedule-a-call', 'schedule-a-demo',
            ],
            'post_types' => ['fluentform'],
            'logged_in_only' => false,
        ],
        'jetformbuilder' => [
            'keywords' => [
                'contact', 'form', 'apply', 'submit', 'booking', 'appointment', 'schedule', 'contact-us', 'contact-me',
                'contact-page', 'contact-form', 'contacts', 'forms', 'application-form', 'registration-form', 'order-form',
                'quote-form', 'feedback-form', 'apply-now', 'apply-online', 'apply-here', 'submit-form', 'submit-request',
                'submit-a-request', 'submit-ticket', 'submit-a-ticket', 'booking-form', 'bookings', 'online-booking',
                'appointments', 'book-appointment', 'book-an-appointment', 'schedule-appointment', 'schedule-an-appointment',
                'schedule-a-call', 'schedule-a-demo',
            ],
            'post_types' => ['jet-form-builder'],
            'logged_in_only' => false,
        ],
        'contact-form-7' => [
            'keywords' => [
                'contact', 'form', 'apply', 'submit', 'contact-us', 'contact-me', 'contact-page', 'contact-form', 'contacts',
                'forms', 'application-form', 'registration-form', 'order-form', 'quote-form', 'feedback-form', 'apply-now',
                'apply-online', 'apply-here', 'submit-form', 'submit-request', 'submit-a-request', 'submit-ticket',
                'submit-a-ticket', 'booking-form',
            ],
            'post_types' => [],
            'logged_in_only' => false,
        ],
    ];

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
        $ecosystem_parents = array_keys(self::$heavy_ecosystems);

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

            // Heuristic for "woo-" prefixed plugins (common WooCommerce pattern)
            // and for jet-woo plugins
            if (strpos($slug, 'woo-') === 0 || strpos($slug, 'wc-') === 0 || strpos($slug, 'jet-woo') === 0) {
                $candidates[$slug] = ['reason' => 'name', 'parent' => 'woocommerce'];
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
        foreach (self::$heavy_ecosystems as $parent => $rule) {
            if (in_array($parent, $active_slugs, true)) {
                // Get shortcodes that map to this ecosystem
                $shortcodes = self::get_shortcodes_for_plugin($parent);

                $query_keys = $rule['query_keys'] ?? [];
                if ($parent === 'affiliatewp' || $parent === 'affiliate-wp') {
                    $query_keys = array_values(array_unique(array_merge($query_keys, self::get_affiliate_referral_keys())));
                }

                // The English words stay as a fallback for data built before the
                // ecosystem has registered its post types.
                $keywords = array_merge(
                    $rule['keywords'],
                    self::get_live_url_words($rule['post_types']),
                    $parent === 'woocommerce' ? self::get_woocommerce_url_words() : []
                );

                $rules[$parent] = [
                    'keywords' => array_values(array_unique($keywords)),
                    'query_keys' => $query_keys,
                    'cookies' => $rule['cookies'] ?? [],
                    'post_types' => $rule['post_types'],
                    'shortcodes' => $shortcodes,
                    'logged_in_only' => $rule['logged_in_only'],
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
     * Get shortcodes that map to a given plugin slug.
     * Uses the content analyzer's shortcode map.
     *
     * @param string $plugin_slug Plugin slug
     * @return array Shortcode names
     */
    private static function get_shortcodes_for_plugin($plugin_slug) {
        $shortcodes = [];

        // Access the content analyzer's shortcode map
        if (!class_exists('SHYPDR_Content_Analyzer')) {
            return $shortcodes;
        }

        // The shortcode map is private, so we use reflection or a known list
        // For now, use the known mapping from the content analyzer
        $known_shortcode_map = [
            'woocommerce' => ['woocommerce_cart', 'woocommerce_checkout', 'woocommerce_my_account', 'woocommerce_order_tracking', 'products', 'product', 'product_page', 'product_category', 'product_categories', 'add_to_cart', 'add_to_cart_url', 'shop_messages', 'recent_products', 'sale_products', 'best_selling_products', 'top_rated_products', 'featured_products', 'related_products'],
            'learnpress' => ['learn_press_profile', 'learn_press_become_teacher_form', 'learn_press_checkout', 'learn_press_courses', 'learn_press_popular_courses', 'learn_press_featured_courses', 'learn_press_recent_courses'],
            'affiliatewp' => ['affiliate_area', 'affiliate_login', 'affiliate_registration', 'affiliate_referral_url', 'affiliate_creatives'],
            'restrict-content-pro' => ['register_form', 'login_form', 'rcp_registration_form', 'rcp_login_form', 'restrict'],
            'fluentform' => ['fluentform', 'fluentform_modal', 'fluentform_info'],
            'jetformbuilder' => ['jet_fb_form'],
            'contact-form-7' => ['contact-form-7', 'contact-form'],
            'bbpress' => [],
            'the-events-calendar' => [],
        ];

        return $known_shortcode_map[$plugin_slug] ?? [];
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
