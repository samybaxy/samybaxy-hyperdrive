<?php
/**
 * Content Analyzer for Samybaxy's Hyperdrive
 *
 * Intelligently detects which plugins are required for each page by analyzing:
 * - Post content (shortcodes, blocks)
 * - Elementor widget data
 * - Page builder elements
 * - Post type and taxonomy context
 *
 * @package SamybaxyHyperdrive
 */

if (!defined('ABSPATH')) {
    exit;
}

class SHYPDR_Content_Analyzer {

    /**
     * Shortcode to plugin mapping
     */
    private static $shortcode_map = [
        // WooCommerce
        'woocommerce_cart' => 'woocommerce',
        'woocommerce_checkout' => 'woocommerce',
        'woocommerce_my_account' => 'woocommerce',
        'woocommerce_order_tracking' => 'woocommerce',
        'products' => 'woocommerce',
        'product' => 'woocommerce',
        'product_page' => 'woocommerce',
        'product_category' => 'woocommerce',
        'product_categories' => 'woocommerce',
        'add_to_cart' => 'woocommerce',
        'add_to_cart_url' => 'woocommerce',
        'shop_messages' => 'woocommerce',
        'recent_products' => 'woocommerce',
        'sale_products' => 'woocommerce',
        'best_selling_products' => 'woocommerce',
        'top_rated_products' => 'woocommerce',
        'featured_products' => 'woocommerce',
        'related_products' => 'woocommerce',

        // LearnPress
        'learn_press_profile' => 'learnpress',
        'learn_press_become_teacher_form' => 'learnpress',
        'learn_press_checkout' => 'learnpress',
        'learn_press_courses' => 'learnpress',
        'learn_press_popular_courses' => 'learnpress',
        'learn_press_featured_courses' => 'learnpress',
        'learn_press_recent_courses' => 'learnpress',

        // Fluent Forms
        'fluentform' => 'fluentform',
        'fluentform_modal' => 'fluentform',
        'fluentform_info' => 'fluentform',

        // JetFormBuilder
        'jet_fb_form' => 'jetformbuilder',

        // Contact Form 7
        'contact-form-7' => 'contact-form-7',
        'contact-form' => 'contact-form-7',

        // Restrict Content Pro
        'register_form' => 'restrict-content-pro',
        'login_form' => 'restrict-content-pro',
        'rcp_registration_form' => 'restrict-content-pro',
        'rcp_login_form' => 'restrict-content-pro',
        'restrict' => 'restrict-content-pro',

        // AffiliateWP
        'affiliate_area' => 'affiliatewp',
        'affiliate_login' => 'affiliatewp',
        'affiliate_registration' => 'affiliatewp',
        'affiliate_referral_url' => 'affiliatewp',
        'affiliate_creatives' => 'affiliatewp',

        // FluentCRM
        'fluentcrm_forms' => 'fluent-crm',
        'fluentcrm_subscriber_info' => 'fluent-crm',

        // JetEngine
        'jet_engine' => 'jet-engine',
        'jet_listing_grid' => 'jet-engine',
        'jet_listing' => 'jet-engine',

        // JetSmartFilters
        'jet_smart_filters' => 'jet-smart-filters',

        // JetSearch
        'jet_ajax_search' => 'jet-search',

        // JetTabs
        'jet_tabs' => 'jet-tabs',

        // JetPopup
        'jet_popup' => 'jet-popup',

        // JetCompareWishlist
        'jet_compare' => 'jet-compare-wishlist',
        'jet_wishlist' => 'jet-compare-wishlist',

        // JetReviews
        'jet_reviews' => 'jet-reviews',

        // JetBlog
        'jet_blog_posts' => 'jet-blog',
        'jet_blog_smart_posts' => 'jet-blog',

        // Gallery plugins
        'gallery' => null, // Standard WP gallery
        'envira-gallery' => 'envira-gallery-lite',
        'foo-gallery' => 'foogallery',

        // Presto Player
        'presto_player' => 'presto-player',
        'presto_video' => 'presto-player',
        'presto-player' => 'presto-player',

        // EmbedPress
        'embedpress' => 'embedpress',
        'embed_press' => 'embedpress',
    ];

    /**
     * Elementor widget to plugin mapping, exact names
     */
    private static $elementor_widget_map = [
        // WooCommerce widgets
        'woocommerce-products' => 'woocommerce',
        'woocommerce-product-add-to-cart' => 'woocommerce',
        'wc-add-to-cart' => 'woocommerce',
        'wc-categories' => 'woocommerce',
        'wc-products' => 'woocommerce',
        'woocommerce-cart' => 'woocommerce',
        'woocommerce-checkout' => 'woocommerce',
        'woocommerce-my-account' => 'woocommerce',
        'woocommerce-purchase-summary' => 'woocommerce',
        'woocommerce-menu-cart' => 'woocommerce',
        'wc-mini-cart' => 'woocommerce',
        'woocommerce-mini-cart' => 'woocommerce',
        'woocommerce-product-images' => 'woocommerce',
        'woocommerce-product-title' => 'woocommerce',
        'woocommerce-product-price' => 'woocommerce',
        'woocommerce-product-rating' => 'woocommerce',
        'woocommerce-product-stock' => 'woocommerce',
        'woocommerce-product-meta' => 'woocommerce',
        'woocommerce-product-short-description' => 'woocommerce',
        'woocommerce-product-content' => 'woocommerce',
        'woocommerce-product-data-tabs' => 'woocommerce',
        'woocommerce-product-additional-information' => 'woocommerce',
        'woocommerce-product-related' => 'woocommerce',
        'woocommerce-product-upsell' => 'woocommerce',
        'woocommerce-archive-products' => 'woocommerce',
        'woocommerce-archive-description' => 'woocommerce',
        'woocommerce-product-categories' => 'woocommerce',
        'woocommerce-breadcrumb' => 'woocommerce',
        'woocommerce-notices' => 'woocommerce',

        // JetEngine widgets
        'jet-listing-grid' => 'jet-engine',
        'jet-listing-dynamic-field' => 'jet-engine',
        'jet-listing-dynamic-image' => 'jet-engine',
        'jet-listing-dynamic-link' => 'jet-engine',
        'jet-listing-dynamic-meta' => 'jet-engine',
        'jet-listing-dynamic-terms' => 'jet-engine',
        'jet-listing-dynamic-repeater' => 'jet-engine',
        'jet-engine-maps-listing' => 'jet-engine',
        'jet-engine-booking-form' => 'jet-engine',

        // JetElements widgets
        'jet-elements' => 'jet-elements',
        'jet-carousel' => 'jet-elements',
        'jet-slider' => 'jet-elements',
        'jet-team-member' => 'jet-elements',
        'jet-testimonials' => 'jet-elements',
        'jet-pricing-table' => 'jet-elements',
        'jet-progress-bar' => 'jet-elements',
        'jet-circle-progress' => 'jet-elements',

        // JetBlocks widgets
        'jet-blocks' => 'jet-blocks',
        'jet-nav-menu' => 'jet-blocks',
        'jet-breadcrumbs' => 'jet-blocks',
        'jet-hamburger-panel' => 'jet-blocks',
        'jet-search' => 'jet-blocks',
        'jet-login' => 'jet-blocks',
        'jet-register' => 'jet-blocks',

        // JetMenu widgets
        'jet-menu' => 'jet-menu',
        'jet-mega-menu' => 'jet-menu',
        'jet-custom-menu' => 'jet-menu',
        'jet-mobile-menu' => 'jet-menu',

        // JetSmartFilters widgets
        'jet-smart-filters' => 'jet-smart-filters',

        // JetSearch widgets
        'jet-ajax-search' => 'jet-search',

        // JetTabs widgets
        'jet-tabs' => 'jet-tabs',
        'jet-accordion' => 'jet-tabs',
        'jet-switcher' => 'jet-tabs',

        // JetPopup
        'jet-popup' => 'jet-popup',

        // JetTricks widgets
        'jet-tricks' => 'jet-tricks',
        'jet-unfold' => 'jet-tricks',
        'jet-view-more' => 'jet-tricks',
        'jet-hotspots' => 'jet-tricks',

        // JetBlog widgets
        'jet-blog-posts' => 'jet-blog',
        'jet-smart-tiles' => 'jet-blog',
        'jet-text-ticker' => 'jet-blog',
        'jet-video-playlist' => 'jet-blog',

        // JetReviews
        'jet-reviews' => 'jet-reviews',

        // Fluent Forms
        'fluentform' => 'fluentform',
        'fluent-form-widget' => 'fluentform',

        // Presto Player (Video Player)
        'presto_video' => 'presto-player',
        'presto-player' => 'presto-player',
        'presto_player' => 'presto-player',

        // EmbedPress
        'embedpress' => 'embedpress',
        'embed-press' => 'embedpress',
        'embedpress_document' => 'embedpress',
        'embedpress_pdf' => 'embedpress',

        // Video Players
        'video' => null, // Standard WP video
        'video-player' => null,
    ];

    /**
     * Beginnings of Elementor widget names. Longer ones come first, because the
     * first match wins. The name without the trailing dash matches too.
     */
    private static $elementor_widget_prefixes = [
        'jet-woo-product-gallery-' => 'jet-woo-product-gallery',
        'jet-smart-filters-' => 'jet-smart-filters',
        'jet-myaccount-' => 'jet-woo-builder',
        'jet-checkout-' => 'jet-woo-builder',
        'jet-thankyou-' => 'jet-woo-builder',
        'jet-animated-' => 'jet-elements',
        'jet-wishlist-' => 'jet-compare-wishlist',
        'woocommerce-' => 'woocommerce',
        'jet-compare-' => 'jet-compare-wishlist',
        'jet-reviews-' => 'jet-reviews',
        'jet-single-' => 'jet-woo-builder',
        'jet-popup-' => 'jet-popup',
        'fluentcrm-' => 'fluent-crm',
        'jet-cart-' => 'jet-woo-builder',
        'jet-auth-' => 'jet-blocks',
        'jet-woo-' => 'jet-woo-builder',
        'wc-' => 'woocommerce',
    ];

    /**
     * Gutenberg block to plugin mapping
     */
    private static $block_map = [
        // WooCommerce blocks
        'woocommerce/' => 'woocommerce',

        // LearnPress blocks
        'learnpress/' => 'learnpress',
        'developer/' => 'learnpress', // LP developer blocks

        // JetEngine blocks
        'jet-engine/' => 'jet-engine',

        // JetFormBuilder blocks
        'jet-forms/' => 'jetformbuilder',

        // FluentForms blocks
        'fluentform/' => 'fluentform',

        // Contact Form 7
        'contact-form-7/' => 'contact-form-7',

        // Presto Player blocks
        'presto-player/' => 'presto-player',

        // EmbedPress blocks
        'embedpress/' => 'embedpress',
    ];

    /**
     * Post type to plugin mapping
     */
    private static $post_type_map = [
        // WooCommerce
        'product' => 'woocommerce',
        'shop_order' => 'woocommerce',
        'shop_coupon' => 'woocommerce',
        'product_variation' => 'woocommerce',

        // LearnPress
        'lp_course' => 'learnpress',
        'lp_lesson' => 'learnpress',
        'lp_quiz' => 'learnpress',
        'lp_question' => 'learnpress',
        'lp_order' => 'learnpress',

        // JetEngine
        'jet-engine' => 'jet-engine',
        'jet-menu' => 'jet-menu',
        'jet-popup' => 'jet-popup',

        // JetFormBuilder
        'jet-form-builder' => 'jetformbuilder',

        // JetSmartFilters
        'jet-smart-filters' => 'jet-smart-filters',

        // JetReviews
        'jet-reviews' => 'jet-reviews',

        // FluentForms
        'fluentform' => 'fluentform',

        // Fluent CRM
        'fc_campaign' => 'fluent-crm',
        'fc_list' => 'fluent-crm',

        // Restrict Content Pro
        'rcp_subscription' => 'restrict-content-pro',
        'rcp_payment' => 'restrict-content-pro',

        // AffiliateWP
        'affiliate' => 'affiliatewp',

        // Forum
        'forum' => 'bbpress',
        'topic' => 'bbpress',
        'reply' => 'bbpress',

        // Events
        'tribe_events' => 'the-events-calendar',
        'tribe_venue' => 'the-events-calendar',
        'tribe_organizer' => 'the-events-calendar',

        // Presto Player
        'pp_video_block' => 'presto-player',
        'presto_player' => 'presto-player',

        // EmbedPress
        'embedpress' => 'embedpress',
    ];

    /**
     * Analyze a post and return required plugins
     *
     * @param int $post_id Post ID
     * @return array Required plugin slugs
     */
    public static function analyze_post($post_id) {
        $post = get_post($post_id);
        if (!$post) {
            return [];
        }

        return self::finish_list(array_merge(self::analyze_content($post), self::get_shared_requirements($post)));
    }

    /**
     * Plugins that a post needs because of what is in it, including the saved
     * templates it embeds.
     *
     * @param WP_Post $post Post object
     * @return array Required plugin slugs
     */
    public static function analyze_content($post) {
        $document = self::get_document($post);

        $required = array_merge(
            $document['plugins'],
            self::detect_from_template($post->ID),
            self::get_template_plugins($document['references'])
        );

        return self::finish_list($required);
    }

    /**
     * Plugins that a post needs because of its post type and the theme-builder
     * templates that are displayed for it.
     *
     * @param WP_Post $post Post object
     * @return array Required plugin slugs
     */
    public static function get_shared_requirements($post) {
        return self::finish_list(array_merge(
            self::detect_from_post_type($post->post_type),
            self::detect_from_theme_builder_templates($post->ID, $post->post_type)
        ));
    }

    /**
     * Turn collected plugin slugs into a clean list. Plugins with two possible
     * folder names are listed under both: the maps above know only one.
     *
     * @param array $plugins Plugin slugs, possibly with duplicates and empty values
     * @return array
     */
    public static function finish_list($plugins) {
        return SHYPDR_Dependency_Detector::with_aliases(array_values(array_unique(array_filter($plugins))));
    }

    /**
     * Published templates by ID: ['kind' => post type, 'type' => Elementor
     * template type, 'scope' => see get_template_scope()]. Built once per request.
     *
     * @var array|null
     */
    private static $templates = null;

    /**
     * Results of scan_document() for templates, by ID
     *
     * @var array
     */
    private static $template_documents = [];

    /**
     * Forget everything read about templates, after one of them changed.
     */
    public static function flush_templates() {
        self::$templates = null;
        self::$template_documents = [];
    }

    /**
     * Detect plugins from theme builder templates
     * Handles JetThemeCore, Elementor Pro Theme Builder, etc.
     *
     * Templates without display conditions (saved sections, listing items) are not
     * shown by themselves. They count for the posts that embed them, see
     * scan_document().
     *
     * @param int $post_id Post ID
     * @param string $post_type Post type
     * @return array Required plugins
     */
    public static function detect_from_theme_builder_templates($post_id, $post_type) {
        $matching = [];
        foreach (self::get_templates() as $template_id => $template) {
            if (self::template_applies($template, (int) $post_id, $post_type)) {
                $matching[] = $template_id;
            }
        }
        return self::get_template_plugins($matching);
    }

    /**
     * Plugins of templates that can show up on any URL, or on URLs that cannot
     * be told from the address.
     *
     * @return array Required plugins
     */
    public static function get_sitewide_template_plugins() {
        // Single post templates are found through the post's slug. A structure like
        // /archives/123/ has none in it.
        $posts_have_slugs = strpos((string) get_option('permalink_structure', ''), '%postname%') !== false;

        // A loader up to 6.1.10 looks up only the last part of the address, so it
        // cannot tell a product category. It can still be running when the
        // mu-plugins folder is read-only.
        $loader_finds_archives = !defined('SHYPDR_MU_LOADER_VERSION') || version_compare(SHYPDR_MU_LOADER_VERSION, '6.1.11', '>=');

        $matching = self::get_references_outside_posts();
        foreach (self::get_templates() as $template_id => $template) {
            $scope = $template['scope'];
            if ($scope['sitewide'] ||
                (!$loader_finds_archives && $scope['product_archive']) ||
                ($template['kind'] === 'elementor_library' && in_array($template['type'], ['header', 'footer'], true)) ||
                (!$posts_have_slugs && ($scope['singular'] || isset($scope['types']['post']) || $scope['taxonomies'] || $scope['posts']))) {
                $matching[] = $template_id;
            }
        }
        return self::get_template_plugins($matching);
    }

    /**
     * Plugins of templates displayed in one of the places that have no post.
     *
     * @param string $place 'front' or 'product_archive'
     * @return array Required plugins
     */
    public static function get_template_plugins_for($place) {
        $matching = [];
        foreach (self::get_templates() as $template_id => $template) {
            if ($template['scope'][$place]) {
                $matching[] = $template_id;
            }
        }
        return self::get_template_plugins($matching);
    }

    /**
     * Plugins needed by templates, including the templates embedded in them.
     *
     * @param array $template_ids Post IDs; those that are not templates are ignored
     * @return array Required plugins
     */
    private static function get_template_plugins(array $template_ids) {
        if (empty($template_ids)) {
            return [];
        }

        $templates = self::get_templates();
        $plugins = [];
        $seen = [];
        while ($template_ids) {
            $template_id = array_pop($template_ids);
            if (isset($seen[$template_id]) || !isset($templates[$template_id])) {
                continue;
            }
            $seen[$template_id] = true;

            $post = get_post($template_id);
            if ($post) {
                $document = self::get_document($post);
                $plugins = array_merge($plugins, $document['plugins']);
                $template_ids = array_merge($template_ids, $document['references']);
            }
        }
        return array_values(array_unique($plugins));
    }

    /**
     * Load the list of published templates and where they are displayed.
     *
     * @return array
     */
    private static function get_templates() {
        global $wpdb;

        if (self::$templates !== null) {
            return self::$templates;
        }
        self::$templates = [];

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Theme builder template detection, custom post types not available via WP_Query in this context
        $rows = $wpdb->get_results(
            "SELECT ID, post_type FROM {$wpdb->posts}
             WHERE post_type IN ('elementor_library', 'jet-theme-core', 'jet-engine')
             AND post_status = 'publish'",
            ARRAY_A
        );

        // Only the small meta values: a template's own data can be megabytes, and
        // most templates turn out not to matter.
        $meta = [];
        foreach (array_chunk(array_map('intval', array_column($rows, 'ID')), 500) as $ids) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- IDs are integers
            $values = $wpdb->get_results(
                "SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta}
                 WHERE meta_key IN ('_conditions', '_elementor_conditions', '_elementor_template_type')
                 AND post_id IN (" . implode(',', $ids) . ")",
                ARRAY_A
            );
            foreach ($values as $value) {
                $meta[(int) $value['post_id']][$value['meta_key']] = maybe_unserialize($value['meta_value']);
            }
        }

        foreach ($rows as $row) {
            $template_id = (int) $row['ID'];
            // JetThemeCore stores conditions in '_conditions'
            $conditions = $meta[$template_id]['_conditions'] ?? '';
            if (!$conditions) {
                $conditions = $meta[$template_id]['_elementor_conditions'] ?? '';
            }
            $scope = self::get_template_scope($conditions);
            if (empty($conditions) && $row['post_type'] === 'jet-theme-core') {
                // JetThemeCore also keeps assignments elsewhere, so no conditions
                // here does not prove that the template is unused.
                $scope['singular'] = true;
            }
            self::$templates[$template_id] = [
                'kind'  => $row['post_type'],
                'type'  => $meta[$template_id]['_elementor_template_type'] ?? '',
                'scope' => $scope,
            ];
        }

        return self::$templates;
    }

    /**
     * Read a template's display conditions.
     *
     * Elementor Pro stores strings: include/general, include/singular/page,
     * include/singular/post/12, include/singular/in_category/7,
     * include/archive/category, include/product_archive, exclude/... Exclusions
     * are ignored and what is not recognised counts for more pages, never for
     * fewer: a wrong answer then only loads a plugin too many.
     *
     * @param mixed $conditions Conditions, or empty
     * @return array {
     *     sitewide:        displayed on URLs that cannot be told in advance
     *     singular:        displayed on posts of every type
     *     types:           post types as keys
     *     posts:           post IDs as keys
     *     taxonomies:      taxonomy names as keys: posts of the types they belong to
     *     hierarchical:    displayed on posts of hierarchical types
     *     front:           displayed on the front page
     *     product_archive: displayed on the shop page and product categories
     *     unreadable:      conditions in an unknown format, as text
     * }
     */
    private static function get_template_scope($conditions) {
        $scope = [
            'sitewide'        => false,
            'singular'        => false,
            'types'           => [],
            'posts'           => [],
            'taxonomies'      => [],
            'hierarchical'    => false,
            'front'           => false,
            'product_archive' => false,
            'unreadable'      => '',
        ];

        if (empty($conditions)) {
            return $scope;
        }

        foreach ((array) $conditions as $condition) {
            $parts = is_string($condition) ? explode('/', trim($condition, '/')) : [];
            $verb = $parts[0] ?? '';
            if ($verb === 'exclude') {
                continue;
            }
            if ($verb !== 'include') {
                $scope['unreadable'] = (string) wp_json_encode($conditions);
                continue;
            }

            $group = $parts[1] ?? '';
            $name = $parts[2] ?? '';
            $id = (int) ($parts[3] ?? 0);

            if ($group === 'product_archive') {
                $scope['product_archive'] = true;
            } elseif ($group !== 'singular') {
                // 'product' and other groups named after a post type
                if ($group !== 'general' && $group !== 'archive' && post_type_exists($group)) {
                    $scope['types'][$group] = true;
                } else {
                    $scope['sitewide'] = true;
                }
            } elseif ($name === 'front_page') {
                $scope['front'] = true;
            } elseif ($name === 'not_found404') {
                $scope['sitewide'] = true;
            } elseif ($name === 'child_of' || $name === 'any_child_of') {
                $scope['hierarchical'] = true;
            } elseif ($name !== '' && post_type_exists($name)) {
                if ($id > 0) {
                    $scope['posts'][$id] = true;
                } else {
                    $scope['types'][$name] = true;
                }
            } else {
                $taxonomy = strpos($name, 'in_') === 0 ? preg_replace('/_children$/', '', substr($name, 3)) : '';
                if ($taxonomy !== '' && taxonomy_exists($taxonomy)) {
                    $scope['taxonomies'][$taxonomy] = true;
                } else {
                    $scope['singular'] = true;
                }
            }
        }

        return $scope;
    }

    /**
     * Check if a template is displayed for a post
     *
     * @param array $template Entry of get_templates()
     * @param int $post_id Post ID
     * @param string $post_type Post type
     * @return bool
     */
    private static function template_applies(array $template, $post_id, $post_type) {
        $scope = $template['scope'];

        if ($scope['singular'] || isset($scope['types'][$post_type]) || isset($scope['posts'][$post_id])) {
            return true;
        }
        if ($scope['taxonomies'] && array_intersect(array_keys($scope['taxonomies']), get_object_taxonomies($post_type))) {
            return true;
        }
        if ($scope['hierarchical'] && is_post_type_hierarchical($post_type)) {
            return true;
        }

        // Conditions of other plugins: look for the post type or 'all' in the text
        $text = $scope['unreadable'];
        return $text !== '' && (
            strpos($text, 'all') !== false ||
            strpos($text, $post_type) !== false ||
            ($post_type === 'page' && strpos($text, 'shop') !== false)
        );
    }

    /**
     * Templates embedded in something other than a post: classic and block
     * widgets, theme settings, menu items (mega menus), block theme templates and
     * JetThemeCore's own list of assignments. These can be on any page.
     *
     * @return array Template IDs
     */
    private static function get_references_outside_posts() {
        global $wpdb;

        if (empty(self::get_templates())) {
            return [];
        }

        $found = ['widgets' => [], 'texts' => [], 'numbers' => []];
        foreach (['widget_elementor-library', 'widget_text', 'widget_custom_html', 'widget_block', 'theme_mods_' . get_stylesheet()] as $option) {
            self::collect_values(get_option($option, []), '', $found);
        }
        foreach (['jet_site_conditions', 'jet_page_template_conditions'] as $option) {
            $assignments = get_option($option, []);
            self::collect_values($assignments, '', $found);
            if (is_array($assignments)) {
                // Template IDs are the keys here, below the type of the template
                array_walk($assignments, function ($templates, $key) use (&$found) {
                    foreach (array_merge([$key], is_array($templates) ? array_keys($templates) : []) as $id) {
                        $found['numbers'][(int) $id] = true;
                    }
                });
            }
        }

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Rebuild only, source for the cache being built
        $menu_settings = $wpdb->get_col(
            "SELECT pm.meta_value FROM {$wpdb->postmeta} pm
             INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
             WHERE p.post_type = 'nav_menu_item' AND pm.meta_key NOT LIKE '\\_menu\\_item\\_%'
             LIMIT 5000"
        );
        $block_templates = $wpdb->get_col(
            "SELECT post_content FROM {$wpdb->posts}
             WHERE post_type IN ('wp_template', 'wp_template_part', 'wp_block', 'wp_navigation')
             AND post_status = 'publish'
             LIMIT 500"
        );
        // phpcs:enable
        foreach ($menu_settings as $value) {
            self::collect_values(maybe_unserialize($value), '', $found);
        }
        foreach ($block_templates as $content) {
            self::collect_values($content, '', $found);
        }

        return self::get_references($found);
    }

    /**
     * scan_document(), remembering the result for templates: they are asked for
     * again with every post that shows them.
     *
     * @param WP_Post $post Post object
     * @return array See scan_document()
     */
    private static function get_document($post) {
        $post_id = (int) $post->ID;
        if (!isset(self::get_templates()[$post_id])) {
            return self::scan_document($post);
        }
        if (!isset(self::$template_documents[$post_id])) {
            self::$template_documents[$post_id] = self::scan_document($post);
        }
        return self::$template_documents[$post_id];
    }

    /**
     * Read everything a post or template consists of.
     *
     * @param WP_Post $post Post object
     * @return array ['plugins' => detected plugin slugs, 'references' => IDs of embedded templates]
     */
    private static function scan_document($post) {
        $found = self::read_elementor_data($post->ID);
        $plugins = array_merge(
            self::detect_shortcodes($post->post_content),
            self::detect_gutenberg_blocks($post->post_content),
            self::map_widgets_to_plugins(array_keys($found['widgets']))
        );

        // Shortcodes typed into a widget. '[elementor-tag' is Elementor's own
        // notation for dynamic values.
        foreach ($found['texts'] as $text) {
            $plugins = array_merge($plugins, self::detect_shortcodes(str_replace('[elementor-tag', '', $text)));
        }

        self::collect_values($post->post_content, '', $found);

        return [
            'plugins'    => self::finish_list($plugins),
            'references' => array_diff(self::get_references($found), [(int) $post->ID]),
        ];
    }

    /**
     * Setting names that hold sizes, not post IDs
     */
    private static $size_settings = [
        'size' => 1, 'sizes' => 1, 'top' => 1, 'right' => 1, 'bottom' => 1, 'left' => 1, 'width' => 1, 'height' => 1,
        'horizontal' => 1, 'vertical' => 1, 'blur' => 1, 'spread' => 1, 'speed' => 1, 'duration' => 1, 'delay' => 1,
        'columns' => 1, 'rows' => 1, '_column_size' => 1, '_inline_size' => 1, 'z_index' => 1, '_z_index' => 1,
    ];

    /**
     * Collect texts and numbers from a value of any shape. Every widget names its
     * template setting differently (template_id, lisitng_id, item_template_id), so
     * any number that is the ID of a template is taken for a reference to it.
     *
     * @param mixed $value Value
     * @param string $name Setting name
     * @param array &$found Collected 'texts' and 'numbers' (as keys)
     */
    private static function collect_values($value, $name, array &$found) {
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                self::collect_values($item, is_int($key) ? $name : $key, $found);
            }
        } elseif (is_int($value) || (is_string($value) && ctype_digit($value))) {
            if (!isset(self::$size_settings[$name])) {
                $found['numbers'][(int) $value] = true;
            }
        } elseif (is_string($value)) {
            if (strpos($value, '[') !== false) {
                $found['texts'][] = $value;
            }
            // Attributes of blocks: <!-- wp:jet-engine/listing-grid {"lisitng_id":"55"} -->
            if (strpos($value, '<!-- wp:') !== false && preg_match_all('/<!-- wp:[a-zA-Z0-9_\/-]+ (\{.*?\}) \/?-->/s', $value, $matches)) {
                foreach ($matches[1] as $attributes) {
                    self::collect_values(json_decode($attributes, true), '', $found);
                }
            }
        }
    }

    /**
     * Pick the template IDs out of collected values.
     *
     * @param array $found Result of collect_values()
     * @return array Template IDs
     */
    private static function get_references(array $found) {
        $numbers = $found['numbers'];
        foreach ($found['texts'] as $text) {
            // [elementor-template id="55"], and dynamic tags with URL-encoded settings
            if (preg_match_all('/\[[a-zA-Z][^\]]*\]/', $text, $shortcodes)) {
                preg_match_all('/\d+/', rawurldecode(implode(' ', $shortcodes[0])), $matches);
                $numbers += array_flip(array_map('intval', $matches[0]));
            }
        }
        if (empty($numbers)) {
            return [];
        }
        return array_keys(array_intersect_key($numbers, self::get_templates()));
    }

    /**
     * Detect plugins from post type
     *
     * @param string $post_type Post type slug
     * @return array Required plugins
     */
    public static function detect_from_post_type($post_type) {
        $plugins = [];

        if (isset(self::$post_type_map[$post_type])) {
            $plugins[] = self::$post_type_map[$post_type];
        }

        return $plugins;
    }

    /**
     * Detect shortcodes in content
     *
     * @param string $content Post content
     * @return array Required plugins
     */
    public static function detect_shortcodes($content) {
        $plugins = [];

        if (empty($content)) {
            return $plugins;
        }

        // Find all shortcodes
        preg_match_all('/\[([a-zA-Z0-9_-]+)/', $content, $matches);

        if (!empty($matches[1])) {
            foreach ($matches[1] as $shortcode) {
                $shortcode_lower = strtolower($shortcode);

                // Strategy 1: Check exact match in known mapping
                if (isset(self::$shortcode_map[$shortcode_lower]) && self::$shortcode_map[$shortcode_lower] !== null) {
                    $plugins[] = self::$shortcode_map[$shortcode_lower];
                    continue;
                }

                // Strategy 2: Intelligent prefix matching against active plugins
                $discovered = self::discover_plugin_from_widget($shortcode);
                if ($discovered) {
                    $plugins[] = $discovered;
                }
            }
        }

        return $plugins;
    }

    /**
     * Detect Elementor widgets used in a post
     *
     * @param int $post_id Post ID
     * @return array Required plugins
     */
    public static function detect_elementor_widgets($post_id) {
        return self::map_widgets_to_plugins(array_keys(self::read_elementor_data($post_id)['widgets']));
    }

    /**
     * Read widget types and setting values from a post's Elementor data
     *
     * @param int $post_id Post ID
     * @return array ['widgets' => widget types as keys, 'texts' => [], 'numbers' => [] as keys]
     */
    private static function read_elementor_data($post_id) {
        $found = ['widgets' => [], 'texts' => [], 'numbers' => []];

        $elementor_data = get_post_meta($post_id, '_elementor_data', true);

        // Decode if JSON string
        if (is_string($elementor_data) && $elementor_data !== '') {
            $elementor_data = json_decode($elementor_data, true);
        }

        if (is_array($elementor_data)) {
            self::collect_elements($elementor_data, $found);
        }

        return $found;
    }

    /**
     * Recursively collect widget types and settings from Elementor data
     *
     * @param array $elements Elementor elements array
     * @param array &$found See read_elementor_data()
     */
    private static function collect_elements(array $elements, array &$found) {
        foreach ($elements as $element) {
            if (!is_array($element)) {
                continue;
            }
            if (isset($element['widgetType']) && is_string($element['widgetType'])) {
                $found['widgets'][$element['widgetType']] = true;
            }
            if (isset($element['elements']) && is_array($element['elements'])) {
                self::collect_elements($element['elements'], $found);
            }
            // The rest holds the settings and, for global widgets, 'templateID'
            unset($element['id'], $element['elType'], $element['widgetType'], $element['elements']);
            self::collect_values($element, '', $found);
        }
    }

    /**
     * Map widget types to the plugins that provide them
     *
     * @param array $widget_types Widget types
     * @return array Required plugins
     */
    private static function map_widgets_to_plugins(array $widget_types) {
        $plugins = [];

        foreach ($widget_types as $widget_type) {
            $widget_type_lower = strtolower($widget_type);

            // Strategy 1: Check exact match in known mapping
            if (isset(self::$elementor_widget_map[$widget_type_lower])) {
                $plugins[] = self::$elementor_widget_map[$widget_type_lower];
                continue;
            }

            // Strategy 2: Check known beginnings of widget names
            foreach (self::$elementor_widget_prefixes as $prefix => $plugin) {
                if (strpos($widget_type_lower . '-', $prefix) === 0) {
                    $plugins[] = $plugin;
                    break;
                }
            }

            // Strategy 3: Intelligent prefix matching against active plugins
            // Extract potential plugin prefix from widget name (e.g., "presto_video" → "presto").
            // Also after a known beginning, which can be shared by several plugins.
            $discovered = self::discover_plugin_from_widget($widget_type_lower);
            if ($discovered) {
                $plugins[] = $discovered;
            }
        }

        return array_values(array_unique($plugins));
    }

    /**
     * Active plugin slugs and their spelling variations, built once per request
     *
     * @var array|null
     */
    private static $active_plugins_cache = null;

    /**
     * Active plugin paths, including the ones the MU-loader hid from this request.
     *
     * Posts can be saved on a filtered front-end request, where the active_plugins
     * option is shortened. Analyzing against that list would record a page as not
     * needing a plugin that it does need.
     *
     * @return array
     */
    public static function get_active_plugin_paths() {
        $active = (array) get_option('active_plugins', []);
        $original = $GLOBALS['shypdr_mu_filter_data']['original_plugins'] ?? [];
        return array_values(array_unique(array_merge($active, (array) $original)));
    }

    /**
     * Intelligently discover which plugin provides a widget
     * Uses prefix matching against active plugins
     *
     * @param string $widget_type Widget type name
     * @return string|null Plugin slug or null if not found
     */
    private static function discover_plugin_from_widget($widget_type) {
        // Get active plugins list (cached)
        if (self::$active_plugins_cache === null) {
            $active_plugins_cache = [];
            foreach (self::get_active_plugin_paths() as $plugin_path) {
                $slug = explode('/', $plugin_path)[0];
                $active_plugins_cache[$slug] = $slug;
                // Also store variations
                $active_plugins_cache[str_replace('-', '_', $slug)] = $slug;
                $active_plugins_cache[str_replace('_', '-', $slug)] = $slug;
            }
            self::$active_plugins_cache = $active_plugins_cache;
        }
        $active_plugins_cache = self::$active_plugins_cache;

        // Normalize widget type
        $widget_lower = strtolower($widget_type);

        // Extract prefix parts from widget name
        // "presto_video" → ["presto", "presto_video"]
        // "jet-woo-builder" → ["jet", "jet-woo", "jet-woo-builder"]
        $prefixes = [];

        // Handle underscore separators
        $parts = explode('_', $widget_lower);
        $prefix = '';
        foreach ($parts as $part) {
            $prefix = $prefix ? $prefix . '_' . $part : $part;
            $prefixes[] = $prefix;
            $prefixes[] = str_replace('_', '-', $prefix);
        }

        // Handle dash separators
        $parts = explode('-', $widget_lower);
        $prefix = '';
        foreach ($parts as $part) {
            $prefix = $prefix ? $prefix . '-' . $part : $part;
            $prefixes[] = $prefix;
            $prefixes[] = str_replace('-', '_', $prefix);
        }

        // Check if any prefix matches an active plugin
        foreach ($prefixes as $prefix) {
            if (isset($active_plugins_cache[$prefix])) {
                return $active_plugins_cache[$prefix];
            }

            // Also check with common suffixes
            foreach (['-pro', '-premium', '-addon', '-extension'] as $suffix) {
                $with_suffix = $prefix . $suffix;
                if (isset($active_plugins_cache[$with_suffix])) {
                    return $active_plugins_cache[$with_suffix];
                }
            }
        }

        return null;
    }

    /**
     * Detect Gutenberg blocks in content
     *
     * @param string $content Post content
     * @return array Required plugins
     */
    public static function detect_gutenberg_blocks($content) {
        $plugins = [];

        if (empty($content)) {
            return $plugins;
        }

        // Find all block comments (format: <!-- wp:namespace/block-name -->)
        preg_match_all('/<!-- wp:([a-zA-Z0-9_-]+)(?:\/[a-zA-Z0-9_-]+)?/', $content, $matches);

        if (!empty($matches[1])) {
            foreach ($matches[1] as $block_namespace) {
                $block_namespace = strtolower($block_namespace);

                // Skip core WordPress blocks
                if ($block_namespace === 'core' || $block_namespace === 'wp') {
                    continue;
                }

                // Strategy 1: Check known block mapping
                $found = false;
                foreach (self::$block_map as $prefix => $plugin) {
                    if (strpos($block_namespace . '/', $prefix) === 0 || $block_namespace === rtrim($prefix, '/')) {
                        $plugins[] = $plugin;
                        $found = true;
                        break;
                    }
                }

                if ($found) {
                    continue;
                }

                // Strategy 2: Intelligent prefix matching against active plugins
                // Block namespace often matches plugin slug (e.g., "woocommerce/..." → woocommerce)
                $discovered = self::discover_plugin_from_widget($block_namespace);
                if ($discovered) {
                    $plugins[] = $discovered;
                }
            }
        }

        return $plugins;
    }

    /**
     * Detect plugins from page template
     *
     * @param int $post_id Post ID
     * @return array Required plugins
     */
    public static function detect_from_template($post_id) {
        $plugins = [];

        $template = get_page_template_slug($post_id);
        if (empty($template)) {
            return $plugins;
        }

        // Template-specific plugin requirements
        $template_map = [
            'woocommerce' => 'woocommerce',
            'learnpress' => 'learnpress',
            'jet-theme' => 'jet-theme-core',
            'elementor' => 'elementor',
        ];

        foreach ($template_map as $keyword => $plugin) {
            if (stripos($template, $keyword) !== false) {
                $plugins[] = $plugin;
            }
        }

        return $plugins;
    }

    /**
     * Analyze URL and return required plugins (for MU-loader)
     * This method can be called before WordPress is fully loaded
     *
     * @param string $request_uri Request URI
     * @param object $wpdb WordPress database object
     * @return array Required plugins
     */
    public static function detect_from_url_early($request_uri, $wpdb) {
        $detected = [];

        // Normalize URI
        $uri = strtok($request_uri, '?');
        $uri = rtrim($uri, '/');

        // Extract slug from URI
        $parts = explode('/', trim($uri, '/'));
        $slug = end($parts);

        // Direct URL pattern matching (enhanced)
        $url_patterns = [
            // WooCommerce
            '#/(shop|products?|cart|checkout|my-account|order-received|order-pay|view-order)(/|$|\?)#i' => [
                'woocommerce', 'woocommerce-memberships', 'woocommerce-subscriptions',
                'woocommerce-stripe-gateway', 'woocommerce-gateway-stripe',
                'jet-woo-builder', 'jet-woo-product-gallery'
            ],

            // LearnPress
            '#/(courses?|lessons?|quiz|quizzes|lp-|learn-press|instructor|become-instructor)(/|$|\?)#i' => [
                'learnpress'
            ],

            // Membership / Account
            '#/(members?|account|subscription|register|login|profile|dashboard)(/|$|\?)#i' => [
                'restrict-content-pro', 'rcp-content-filter-utility'
            ],

            // Affiliates
            '#/(affiliate|referral|partner)(/|$|\?)#i' => [
                'affiliatewp', 'affiliate-wp'
            ],

            // Forms / Contact
            '#/(contact|form|apply|submit|booking|appointment|schedule)(/|$|\?)#i' => [
                'fluentform', 'fluentformpro', 'fluent-forms', 'fluent-forms-pro',
                'contact-form-7', 'jetformbuilder'
            ],

            // Blog / News
            '#/(blog|news|articles?|posts?|category/|tag/|author/)#i' => [
                'jet-blog', 'jet-smart-filters'
            ],

            // Events
            '#/(events?|calendar|tribe-events)(/|$|\?)#i' => [
                'the-events-calendar'
            ],

            // Forums
            '#/(forums?|topics?|community|discussion)(/|$|\?)#i' => [
                'bbpress'
            ],
        ];

        foreach ($url_patterns as $pattern => $plugins) {
            if (preg_match($pattern, $request_uri)) {
                $detected = array_merge($detected, $plugins);
            }
        }

        // Search pages
        if (strpos($request_uri, '?s=') !== false || strpos($request_uri, '/search/') !== false) {
            $detected[] = 'jet-search';
            $detected[] = 'jet-smart-filters';
        }

        // Query parameter based detection
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only detection, no actions performed
        if (isset($_GET['post_type'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only detection, no actions performed
            $post_type = sanitize_key($_GET['post_type']);
            if (isset(self::$post_type_map[$post_type])) {
                $detected[] = self::$post_type_map[$post_type];
            }
        }

        // Try to detect from cached page requirements
        if (!empty($slug) && $wpdb) {
            $cached = self::get_cached_page_requirements($slug, $wpdb);
            if (!empty($cached)) {
                $detected = array_merge($detected, $cached);
            }
        }

        return array_unique($detected);
    }

    /**
     * Get cached page requirements from database
     *
     * @param string $slug Page/post slug
     * @param object $wpdb Database object
     * @return array Required plugins
     */
    private static function get_cached_page_requirements($slug, $wpdb) {
        // Query for cached requirements by slug
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Early detection before WP fully loaded, called from MU-loader
        $result = $wpdb->get_var($wpdb->prepare(
            "SELECT pm.meta_value
             FROM {$wpdb->postmeta} pm
             INNER JOIN {$wpdb->posts} p ON pm.post_id = p.ID
             WHERE p.post_name = %s
             AND pm.meta_key = '_shypdr_required_plugins'
             AND p.post_status = 'publish'
             LIMIT 1",
            $slug
        ));

        if ($result) {
            $required = maybe_unserialize($result);
            if (is_array($required)) {
                return $required;
            }
        }

        return [];
    }

    /**
     * Cache page requirements after analysis
     *
     * @param int $post_id Post ID
     * @return bool Success
     */
    public static function cache_page_requirements($post_id) {
        $required = self::analyze_post($post_id);

        if (!empty($required)) {
            update_post_meta($post_id, '_shypdr_required_plugins', $required);
            update_post_meta($post_id, '_shypdr_analyzed_at', current_time('timestamp'));
            return true;
        }

        return false;
    }

    /**
     * Build URL to plugins map for common pages
     *
     * @return array URL slug => plugins mapping
     */
    public static function build_url_requirements_map() {
        global $wpdb;

        $map = [];

        // Get all published posts/pages with cached requirements
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bulk operation building URL map, direct query more efficient than multiple WP_Query calls
        $results = $wpdb->get_results(
            "SELECT p.post_name, pm.meta_value
             FROM {$wpdb->postmeta} pm
             INNER JOIN {$wpdb->posts} p ON pm.post_id = p.ID
             WHERE pm.meta_key = '_shypdr_required_plugins'
             AND p.post_status = 'publish'
             AND p.post_name != ''",
            ARRAY_A
        );

        foreach ($results as $row) {
            $plugins = maybe_unserialize($row['meta_value']);
            if (is_array($plugins) && !empty($plugins)) {
                $map[$row['post_name']] = $plugins;
            }
        }

        return $map;
    }

    /**
     * Get all detectable plugins from content (for debugging/display)
     *
     * @param int $post_id Post ID
     * @return array Detection results with sources
     */
    public static function get_detailed_analysis($post_id) {
        $post = get_post($post_id);
        if (!$post) {
            return [];
        }

        return [
            'post_type' => [
                'type' => $post->post_type,
                'plugins' => self::detect_from_post_type($post->post_type)
            ],
            'shortcodes' => [
                'found' => self::find_shortcodes_in_content($post->post_content),
                'plugins' => self::detect_shortcodes($post->post_content)
            ],
            'elementor_widgets' => [
                'found' => array_keys(self::read_elementor_data($post_id)['widgets']),
                'plugins' => self::detect_elementor_widgets($post_id)
            ],
            'gutenberg_blocks' => [
                'found' => self::find_blocks_in_content($post->post_content),
                'plugins' => self::detect_gutenberg_blocks($post->post_content)
            ],
            'template' => [
                'name' => get_page_template_slug($post_id),
                'plugins' => self::detect_from_template($post_id)
            ],
            'combined' => self::analyze_post($post_id)
        ];
    }

    /**
     * Find all shortcodes in content
     *
     * @param string $content Post content
     * @return array Shortcode names found
     */
    private static function find_shortcodes_in_content($content) {
        preg_match_all('/\[([a-zA-Z0-9_-]+)/', $content, $matches);
        return array_unique($matches[1] ?? []);
    }

    /**
     * Find all blocks in content
     *
     * @param string $content Post content
     * @return array Block names found
     */
    private static function find_blocks_in_content($content) {
        preg_match_all('/<!-- wp:([a-zA-Z0-9_-]+\/[a-zA-Z0-9_-]+)/', $content, $matches);
        return array_unique($matches[1] ?? []);
    }
}
