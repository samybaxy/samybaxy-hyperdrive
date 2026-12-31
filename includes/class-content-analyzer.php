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
     * Taxonomy to plugin mapping
     */
    private static $taxonomy_map = [
        'product_cat' => 'woocommerce',
        'product_tag' => 'woocommerce',
        'product_brand' => 'woocommerce',
        'course_category' => 'learnpress',
        'course_tag' => 'learnpress',
        'topic-tag' => 'bbpress',
        'tribe_events_cat' => 'the-events-calendar',
    ];

    /**
     * Menu links whose plugin need not be loaded, see SHYPDR_Menu_Links::OPTION.
     * Filled by get_sitewide_sources().
     *
     * @var array
     */
    private static $menu_links = [];

    /**
     * @return array
     */
    public static function get_menu_links() {
        return self::$menu_links;
    }

    /**
     * Find the active plugin that registers what a menu item links to.
     *
     * @param string $type 'post_type', 'post_type_archive' or 'taxonomy'
     * @param string $object Post type or taxonomy
     * @return string Plugin slug, or '' when it is none that can be missing
     */
    public static function get_plugin_of_menu_target($type, $object) {
        $map = ['post_type' => self::$post_type_map, 'post_type_archive' => self::$post_type_map, 'taxonomy' => self::$taxonomy_map][$type] ?? [];
        $slugs = isset($map[$object]) ? SHYPDR_Dependency_Detector::with_aliases([$map[$object]]) : [];
        return (string) current(array_intersect($slugs, SHYPDR_Active_Plugins::get_slugs()));
    }

    /**
     * Beginnings of widget names (id_base) of sidebar widgets
     */
    private static $sidebar_widget_prefixes = [
        'woocommerce_' => 'woocommerce',
        'fluentform' => 'fluentform',
        'learnpress' => 'learnpress',
        'lp-widget' => 'learnpress',
        'affwp' => 'affiliatewp',
        'tribe-' => 'the-events-calendar',
        'bbp_' => 'bbpress',
        'rcp_' => 'restrict-content-pro',
    ];

    /**
     * Post types of saved templates. SHYPDR_Runtime has the hooks for when one changes.
     */
    private static $template_types = ['elementor_library', 'jet-theme-core', 'jet-engine', 'jet-popup', 'jet-menu'];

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
        $document = self::get_document((int) $post->ID, $post);

        // A block template chosen for this post
        $references = $document['references'];
        $references[] = 'template:' . get_page_template_slug($post->ID);

        $required = array_merge(
            $document['plugins'],
            self::detect_from_template($post->ID),
            self::get_plugins_of($references)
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
     * Templates and where they are displayed: ['kind' => post type, 'type' =>
     * Elementor template type, 'scope' => see get_template_scope()]. The key is the
     * post ID, or 'template:<slug>' for a block template. Built once per request.
     *
     * @var array|null
     */
    private static $templates = null;

    /**
     * Block template parts: slug => ['content', 'own' => only shown by the plugin
     * that provides it]. Built once per request.
     *
     * @var array|null
     */
    private static $template_parts = null;

    /**
     * What has been read of the things that content can refer to, see get_document()
     *
     * @var array
     */
    private static $documents = [];

    /**
     * Forget everything read about templates, after one of them changed.
     */
    public static function flush_templates() {
        self::$templates = null;
        self::$template_parts = null;
        self::$documents = [];
        self::$active_plugins_cache = null;
    }

    /**
     * Detect plugins from theme builder templates
     * Handles JetThemeCore, Elementor Pro Theme Builder, etc.
     *
     * Templates without display conditions (saved sections, listing items) are not
     * shown by themselves. They count for the posts that embed them.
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
        return self::get_plugins_of($matching);
    }

    /**
     * Everything that can be on any page and needs a plugin: templates that are
     * displayed everywhere or at addresses that cannot be told in advance, widgets,
     * menus and theme settings.
     *
     * @return array Plugin slug => list of ['type' => ..., 'name' => ..., 'in' =>
     *               the same for what embeds it, or null]. SHYPDR_Runtime names the types.
     */
    public static function get_sitewide_sources() {
        $sources = [];
        foreach (self::get_sitewide_roots() as $root) {
            foreach (self::follow([$root]) as $key => $plugins) {
                $source = self::describe($key) + ['in' => $key === $root ? null : self::describe($root)];
                foreach (self::finish_list($plugins) as $plugin) {
                    // Named once, however many templates show the same header
                    if (count($sources[$plugin] ?? []) < 20) {
                        $sources[$plugin][$key] = $sources[$plugin][$key] ?? $source;
                    }
                }
            }
        }
        return array_map('array_values', $sources);
    }

    /**
     * Keys (see get_document()) of everything that can be on any page.
     *
     * @return array
     */
    private static function get_sitewide_roots() {
        global $wpdb;

        // Single post templates are found through the post's slug. A structure like
        // /archives/123/ has none in it.
        $posts_have_slugs = strpos((string) get_option('permalink_structure', ''), '%postname%') !== false;

        $roots = [];

        // Parts come first, so that a header is named as such.
        $templates = self::get_templates();
        $block_templates = array_filter(array_keys($templates), 'is_string');
        $parts = array_map(function ($slug) {
            return 'part:' . $slug;
        }, array_keys(array_filter(self::get_template_parts(), function ($part) {
            return !$part['own'];
        })));
        // A part that no template names can be printed by the theme's PHP code
        $roots = array_diff($parts, array_keys(self::follow($block_templates)));

        foreach ($templates as $template_id => $template) {
            $scope = $template['scope'];
            if ($scope['sitewide'] ||
                ($template['kind'] === 'elementor_library' && in_array($template['type'], ['header', 'footer'], true)) ||
                (!$posts_have_slugs && ($scope['singular'] || isset($scope['types']['post']) || $scope['taxonomies'] || $scope['posts']))) {
                $roots[] = $template_id;
            }
        }

        foreach (self::get_active_widgets(get_option('sidebars_widgets', [])) as $widget_id) {
            $roots[] = 'widget:' . $widget_id;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Rebuild only, source for the cache being built
        $navigations = $wpdb->get_col("SELECT ID FROM {$wpdb->posts} WHERE post_type = 'wp_navigation' AND post_status = 'publish'");

        return array_merge($roots, array_map('intval', $navigations), self::read_menu_items(), self::read_theme_files(), ['theme:', 'jet:']);
    }

    /**
     * IDs of the widgets that are in a sidebar.
     *
     * @param mixed $sidebars Value of the sidebars_widgets option
     * @return array Sorted
     */
    public static function get_active_widgets($sidebars) {
        $widget_ids = [];
        foreach (is_array($sidebars) ? $sidebars : [] as $sidebar => $widgets) {
            // 'array_version' is a number. Core moves widgets of vanished sidebars to
            // orphaned_widgets_1 and so on, which nothing displays.
            if (is_array($widgets) && $sidebar !== 'wp_inactive_widgets' && strpos((string) $sidebar, 'orphaned_widgets') !== 0) {
                $widget_ids = array_merge($widget_ids, array_filter($widgets, 'is_string'));
            }
        }
        $widget_ids = array_values(array_unique($widget_ids));
        sort($widget_ids);
        return $widget_ids;
    }

    /**
     * Read all menu items into self::$documents.
     *
     * An item needs a plugin for the shortcodes and templates in it, and also when
     * it links to a post type or taxonomy of that plugin: core leaves out items
     * whose type is not registered, so the link would be missing from the menu.
     *
     * @return array Keys of the items that need something
     */
    private static function read_menu_items() {
        global $wpdb;

        $keys = [];
        $last_id = 0;
        self::$menu_links = [];
        do {
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Rebuild only, source for the cache being built; IDs are integers
            $items = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT ID, post_title, post_content FROM {$wpdb->posts}
                     WHERE post_type = 'nav_menu_item' AND post_status = 'publish' AND ID > %d
                     ORDER BY ID
                     LIMIT 500",
                    $last_id
                ),
                ARRAY_A
            );
            if (empty($items)) {
                break;
            }
            $ids = array_map('intval', array_column($items, 'ID'));
            $last_id = max($ids);
            $rows = $wpdb->get_results(
                "SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta}
                 WHERE post_id IN (" . implode(',', $ids) . ")",
                ARRAY_A
            );
            // phpcs:enable

            $meta = [];
            foreach ($rows as $row) {
                $meta[(int) $row['post_id']][$row['meta_key']] = $row['meta_value'];
            }

            foreach ($items as $item) {
                $item_meta = $meta[(int) $item['ID']] ?? [];
                $type = $item_meta['_menu_item_type'] ?? '';
                $object = $item_meta['_menu_item_object'] ?? '';

                $values = [$item['post_title'], $item['post_content']];
                foreach ($item_meta as $name => $value) {
                    // Core's own values are IDs of other things
                    if (strpos($name, '_menu_item_') !== 0) {
                        $values[$name] = maybe_unserialize($value);
                    }
                }
                $document = self::read_value($values);
                $plugin = self::get_plugin_of_menu_target($type, $object);
                if ($plugin !== '') {
                    // The link can be shown without the plugin when its address is stored
                    $link = count(self::$menu_links) < SHYPDR_Menu_Links::MAX_LINKS ? SHYPDR_Menu_Links::resolve((int) $item['ID'], $plugin) : null;
                    if ($link) {
                        self::$menu_links[(int) $item['ID']] = $link;
                    } else {
                        $document['plugins'][] = $plugin;
                    }
                }
                $document['plugins'] = self::finish_list($document['plugins']);

                if ($document['plugins'] || $document['references']) {
                    $key = 'menu:' . $item['ID'];
                    self::$documents[$key] = $document + ['name' => $item['post_title'] !== '' ? $item['post_title'] : $object];
                    $keys[] = $key;
                }
            }
        } while (count($items) === 500);

        return $keys;
    }

    /**
     * Read what the theme's PHP files print into self::$documents.
     *
     * @return array Keys of the files that need something
     */
    private static function read_theme_files() {
        $keys = [];
        foreach (SHYPDR_Theme_Files::read() as $name => $file) {
            $base = basename($name, '.php');
            if (preg_match('/^(?:single|archive|taxonomy)-(.+)$/', $base, $matches) && (isset(self::$post_type_map[$matches[1]]) || isset(self::$taxonomy_map[$matches[1]]))) {
                continue; // on pages of a plugin, which is loaded there
            }
            $document = self::read_value($file['values']);
            if ($file['cart'] && self::is_plugin_active('woocommerce')) {
                $document['plugins'][] = 'woocommerce';
            }
            if ($document['plugins'] || $document['references']) {
                self::$documents['file:' . $name] = $document + ['name' => $name];
                $keys[] = 'file:' . $name;
            }
        }
        return $keys;
    }

    /**
     * Name a source for the settings page.
     *
     * @param int|string $key See get_document()
     * @return array ['type' => ..., 'name' => ...]
     */
    private static function describe($key) {
        if (is_int($key)) {
            $post = get_post($key);
            return [
                'type' => $post ? $post->post_type : '',
                'name' => $post && $post->post_title !== '' ? $post->post_title : '#' . $key,
            ];
        }
        list($type, $name) = explode(':', $key, 2);
        return ['type' => $type, 'name' => self::$documents[$key]['name'] ?? $name];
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
        return self::get_plugins_of($matching);
    }

    /**
     * Plugins of templates at addresses that are known but belong to no post, such
     * as the archive of a post type.
     *
     * @return array Path segment => plugins
     */
    public static function get_template_plugins_by_slug() {
        $templates = [];
        foreach (self::get_templates() as $template_id => $template) {
            foreach (array_keys($template['scope']['slugs']) as $slug) {
                $templates[$slug][] = $template_id;
            }
        }
        return array_map([__CLASS__, 'get_plugins_of'], $templates);
    }

    /**
     * Plugins needed by templates, reusable blocks and the like, including the ones
     * embedded in them.
     *
     * @param array $keys See get_document(); what does not exist is ignored
     * @return array Required plugins
     */
    private static function get_plugins_of(array $keys) {
        return array_values(array_unique(array_merge([], ...array_values(self::follow($keys)))));
    }

    /**
     * Collect documents and everything they refer to, each one once.
     *
     * @param array $keys See get_document()
     * @return array Key => plugins, for every document that exists
     */
    private static function follow(array $keys) {
        $found = [];
        $seen = [];
        while ($keys) {
            $key = array_shift($keys);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;

            $document = self::get_document($key);
            if ($document) {
                $found[$key] = $document['plugins'];
                $keys = array_merge($keys, $document['references']);
            }
        }
        return $found;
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
             WHERE post_type IN ('" . implode("', '", self::$template_types) . "')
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
            if (($row['post_type'] === 'jet-popup' && (empty($conditions) || $scope['unreadable'] !== '')) || $row['post_type'] === 'jet-menu') {
                // Popups can also be attached to a widget, and menu content is
                // shown wherever the menu is.
                $scope['sitewide'] = true;
            }
            self::$templates[$template_id] = [
                'kind'  => $row['post_type'],
                'type'  => $meta[$template_id]['_elementor_template_type'] ?? '',
                'scope' => $scope,
            ];
        }

        self::$templates += self::get_block_templates();

        return self::$templates;
    }

    /**
     * Block templates of the theme (and its parent), of plugins, and as customised in
     * the site editor. A classic theme has some too, registered by plugins, but does
     * not use them.
     *
     * @return array See self::$templates
     */
    private static function get_block_templates() {
        if (!function_exists('get_block_templates') || !(wp_is_block_theme() || current_theme_supports('block-templates'))) {
            return [];
        }

        $templates = [];
        foreach (get_block_templates() as $template) {
            $key = 'template:' . $template->slug;
            $templates[$key] = [
                'kind'  => 'wp_template',
                'type'  => '',
                'scope' => self::get_block_template_scope((string) $template->slug, $template->source === 'plugin'),
            ];
            self::$documents[$key] = self::read_value($template->content) + ['name' => $template->title ?: $template->slug];
        }
        return $templates;
    }

    /**
     * Where a block template is displayed, from its name in the template hierarchy.
     *
     * Only names that stand for a place the MU-loader can find are told apart. All
     * others count for every page: they are fallbacks for many kinds of pages.
     *
     * @param string $slug Template slug
     * @param bool   $is_plugins_own Provided by a plugin and not customised
     * @return array See get_template_scope()
     */
    private static function get_block_template_scope($slug, $is_plugins_own) {
        global $wpdb;

        $scope = self::get_template_scope('');
        list($kind, $rest) = explode('-', $slug, 2) + [1 => ''];

        if ($slug === 'front-page') {
            $scope['front'] = true;
            return $scope;
        }
        if ($slug === 'product-search-results') {
            // Addresses with ?s= load every plugin that has rules
            $scope['product_archive'] = true;
            return $scope;
        }
        if ($slug === 'coming-soon') {
            // WooCommerce shows it in place of any page, but only while this is on
            $scope['sitewide'] = get_option('woocommerce_coming_soon') === 'yes';
            return $scope;
        }

        // WooCommerce's pages have these templates whatever their own slug is
        $shop_page = ['page-cart' => 'cart', 'page-checkout' => 'checkout', 'order-confirmation' => 'checkout'][$slug] ?? '';
        if ($shop_page !== '') {
            $scope['slugs'][$shop_page] = true;
            $page = function_exists('wc_get_page_id') ? get_post((int) wc_get_page_id($shop_page)) : null;
            if ($page) {
                $scope['posts'][(int) $page->ID] = true;
                $scope['slugs'][$page->post_name] = true;
            }
        }

        if ($kind === 'page' && $rest !== '') {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read once per request, when posts are analyzed
            $page_ids = $wpdb->get_col($wpdb->prepare(
                "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND post_name = %s AND post_status = 'publish'",
                $rest
            ));
            if (ctype_digit($rest) && ($page = get_post((int) $rest)) && $page->post_type === 'page') {
                $page_ids[] = $rest;
            }
            foreach ($page_ids as $page_id) {
                $scope['posts'][(int) $page_id] = true;
            }
        } elseif ($kind === 'single' && $rest !== '') {
            // single-product, single-product-blue-shirt
            $type = self::find_leading_name($rest, 'post_type_exists');
            if ($type !== '') {
                $scope['types'][$type] = true;
            }
        } elseif ($kind === 'archive' && $rest === 'product') {
            $scope['product_archive'] = true;
        } elseif ($kind === 'archive' && $rest !== '' && post_type_exists($rest)) {
            $object = get_post_type_object($rest);
            $archive = $object->has_archive ?? false;
            if ($archive === true) {
                $archive = is_array($object->rewrite ?? null) ? ($object->rewrite['slug'] ?? $rest) : $rest;
            }
            $scope['slugs'] += array_flip(SHYPDR_Plugin_Scanner::get_last_segments([$archive]));
        } elseif ($kind === 'taxonomy' && $rest !== '') {
            // taxonomy-product_cat, taxonomy-product_cat-shirts
            $taxonomy = self::find_leading_name($rest, 'taxonomy_exists');
            if ($taxonomy !== '' && in_array($taxonomy, get_object_taxonomies('product'), true)) {
                $scope['product_archive'] = true;
            } elseif ($taxonomy !== '') {
                $rewrite = get_taxonomy($taxonomy)->rewrite;
                $scope['slugs'] += array_flip(SHYPDR_Plugin_Scanner::get_last_segments([is_array($rewrite) ? ($rewrite['slug'] ?? '') : '']));
            }
        }

        if (!$scope['posts'] && !$scope['types'] && !$scope['slugs'] && !$scope['product_archive']) {
            // A name of its own that a plugin gave its own template: that plugin
            // shows it where it is needed anyway.
            $is_core_name = in_array($kind, ['index', 'home', 'singular', 'single', 'page', 'archive', 'author', 'category', 'taxonomy', 'date', 'tag', 'attachment', 'search', 'privacy', '404'], true);
            $scope['sitewide'] = $is_core_name || !$is_plugins_own;
        }
        return $scope;
    }

    /**
     * Longest beginning of a dash-separated name that is the name of something.
     *
     * @param string   $name Name, such as product-blue-shirt
     * @param callable $exists Test for a name
     * @return string '' when there is none
     */
    private static function find_leading_name($name, callable $exists) {
        while ($name !== '' && !$exists($name)) {
            $name = (string) substr($name, 0, (int) strrpos($name, '-'));
        }
        return $name;
    }

    /**
     * Block template parts. Classic themes can print them as well, with
     * block_template_part().
     *
     * @return array See self::$template_parts
     */
    private static function get_template_parts() {
        if (self::$template_parts === null) {
            self::$template_parts = [];
            foreach (function_exists('get_block_templates') ? get_block_templates([], 'wp_template_part') : [] as $part) {
                self::$template_parts[$part->slug] = [
                    'content' => $part->content,
                    // WooCommerce's parts can also come from the theme or be customised;
                    // only its own blocks and pages show them.
                    'own'     => $part->source === 'plugin' ||
                        in_array($part->area ?? '', ['mini-cart', 'product-filters', 'add-to-cart-with-options'], true) ||
                        in_array($part->slug, ['mini-cart', 'checkout-header'], true),
                ];
            }
        }
        return self::$template_parts;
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
     *     slugs:           displayed at addresses with one of these path segments (as keys)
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
            'slugs'           => [],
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
     * Read one of the things that content can refer to, once per request.
     *
     * Keys are:
     * - a post ID: saved template, reusable block, navigation menu
     * - template:<slug>, part:<slug>, pattern:<slug>: block templates and patterns
     * - widget:<id>: a widget in a sidebar
     * - menu:<id>: a menu item, see read_menu_items()
     * - file:<path>: a PHP file of the theme, see read_theme_files()
     * - theme:, jet: the theme's settings, and JetThemeCore's list of assignments
     *
     * @param int|string   $key Key
     * @param WP_Post|null $post Post to analyze, for any other post
     * @return array|null ['plugins' => detected plugin slugs, 'references' => keys], or
     *                    null when there is no such thing
     */
    private static function get_document($key, $post = null) {
        if (is_int($key)) {
            $is_embedded = !$post;
            $post = $post ?: get_post($key);
            if (!$post) {
                return null;
            }
            $can_be_embedded = isset(self::get_templates()[$key]) || in_array($post->post_type, ['wp_block', 'wp_navigation'], true);
            if (!$can_be_embedded) {
                return self::scan_document($post);
            }
            if ($is_embedded && $post->post_status !== 'publish') {
                return null;
            }
        } else {
            // Block templates are added to self::$documents along with the list
            self::get_templates();
        }

        if (!array_key_exists($key, self::$documents)) {
            self::$documents[$key] = is_int($key) ? self::scan_document($post) : self::read_document($key);
        }
        return self::$documents[$key];
    }

    /**
     * Read something that is not a post, see get_document().
     *
     * @param string $key Key
     * @return array|null
     */
    private static function read_document($key) {
        list($type, $name) = explode(':', $key, 2);
        switch ($type) {
            case 'part':
                $part = self::get_template_parts()[$name] ?? null;
                return $part ? self::read_value($part['content']) : null;

            case 'pattern':
                $pattern = class_exists('WP_Block_Patterns_Registry') ? WP_Block_Patterns_Registry::get_instance()->get_registered($name) : null;
                return is_array($pattern) ? self::read_value($pattern['content'] ?? '') : null;

            case 'widget':
                return self::read_widget($name);

            case 'theme':
                return self::read_value(get_option('theme_mods_' . get_stylesheet(), []), false);

            case 'jet':
                $numbers = [];
                foreach (['jet_site_conditions', 'jet_page_template_conditions'] as $option) {
                    $assignments = get_option($option, []);
                    $numbers[] = $assignments;
                    // Template IDs are the keys here, below the type of the template
                    foreach (is_array($assignments) ? $assignments : [] as $id => $templates) {
                        $numbers[] = array_merge([$id], is_array($templates) ? array_keys($templates) : []);
                    }
                }
                return self::read_value($numbers);
        }
        return null;
    }

    /**
     * Read a widget: which plugin it belongs to and what its settings hold.
     *
     * @param string $widget_id Widget ID, such as text-2
     * @return array See get_document()
     */
    private static function read_widget($widget_id) {
        $id_base = $widget_id;
        $settings = get_option('widget_' . $widget_id, []);
        if (preg_match('/^(.+)-(\d+)$/', $widget_id, $matches)) {
            $id_base = $matches[1];
            $instances = get_option('widget_' . $id_base, []);
            $settings = is_array($instances) ? ($instances[(int) $matches[2]] ?? []) : [];
        }

        $document = self::read_value($settings);
        $document['plugins'] = self::finish_list(array_merge($document['plugins'], self::detect_sidebar_widget($id_base, $widget_id)));
        return $document;
    }

    /**
     * Find the plugin that provides a sidebar widget.
     *
     * @param string $id_base Widget type, such as woocommerce_widget_cart
     * @param string $widget_id Widget ID, or '' for a widget that is in a block
     * @return array Required plugins
     */
    private static function detect_sidebar_widget($id_base, $widget_id = '') {
        global $wp_registered_widgets;

        $plugins = [self::discover_plugin_from_widget($id_base)];
        foreach (self::$sidebar_widget_prefixes as $prefix => $plugin) {
            if (stripos($id_base, $prefix) === 0) {
                $plugins[] = $plugin;
            }
        }

        // The name need not say it, but the file the widget's code is in does.
        $callback = $wp_registered_widgets[$widget_id]['callback'] ?? null;
        try {
            if (is_array($callback)) {
                $file = (new ReflectionClass($callback[0]))->getFileName();
            } else {
                $file = $callback instanceof Closure || (is_string($callback) && function_exists($callback)) ? (new ReflectionFunction($callback))->getFileName() : '';
            }
        } catch (ReflectionException $e) {
            $file = '';
        }
        if ($file) {
            $folder = SHYPDR_Active_Plugins::get_slug(plugin_basename($file));
            if (in_array($folder, SHYPDR_Active_Plugins::get_slugs(), true)) {
                $plugins[] = $folder;
            }
        }

        return $plugins;
    }

    /**
     * Read everything a post consists of.
     *
     * @param WP_Post $post Post object
     * @return array See get_document()
     */
    private static function scan_document($post) {
        $post_id = (int) $post->ID;
        if (SHYPDR_Scan_Guard::is_skipped($post_id)) {
            return ['plugins' => SHYPDR_Scan_Guard::get_unknown_requirements(), 'references' => []];
        }
        $previous = SHYPDR_Scan_Guard::enter($post_id);

        $found = self::read_elementor_data($post->ID);
        self::collect_values((string) $post->post_content, '', $found);

        if (isset(self::get_templates()[$post_id])) {
            // What a listing item lists. JetEngine cannot do that without the plugin
            // that registers the post type.
            foreach (['_listing_data', '_elementor_page_settings'] as $name) {
                self::collect_values(get_post_meta($post->ID, $name, true), $name, $found);
            }
        }

        $document = self::to_document($found);
        $document['references'] = array_diff($document['references'], [$post_id]);
        SHYPDR_Scan_Guard::leave($post_id, $previous);
        return $document;
    }

    /**
     * Read a text or settings of any shape.
     *
     * @param mixed $value Text, or settings
     * @param bool  $with_types Whether naming a post type means showing its posts
     * @return array See get_document()
     */
    public static function read_value($value, $with_types = true) {
        $found = self::NOTHING_FOUND;
        self::collect_values($value, '', $found);
        if (!$with_types) {
            $found['types'] = [];
        }
        return self::to_document($found);
    }

    /**
     * What collect_values() and collect_elements() collect:
     * - widgets: Elementor widget types, as keys
     * - texts: texts with a '[' in them
     * - markup: texts with blocks in them
     * - numbers: possible template IDs, as keys
     * - references: keys for get_document(), as keys
     * - types: plugins of post types and taxonomies named in settings
     * - sidebar_widgets: types of sidebar widgets placed in blocks
     */
    const NOTHING_FOUND = ['widgets' => [], 'texts' => [], 'markup' => [], 'numbers' => [], 'references' => [], 'types' => [], 'sidebar_widgets' => []];

    /**
     * Turn collected values into plugins and references.
     *
     * @param array $found See NOTHING_FOUND
     * @return array See get_document()
     */
    private static function to_document(array $found) {
        $plugins = array_merge(self::map_widgets_to_plugins(array_keys($found['widgets'])), $found['types']);
        foreach ($found['texts'] as $text) {
            // '[elementor-tag' is Elementor's own notation for dynamic values
            $plugins = array_merge($plugins, self::detect_shortcodes(str_replace('[elementor-tag', '', $text)));
        }
        foreach ($found['markup'] as $markup) {
            $plugins = array_merge($plugins, self::detect_gutenberg_blocks($markup));
        }
        foreach ($found['sidebar_widgets'] as $id_base) {
            $plugins = array_merge($plugins, self::detect_sidebar_widget($id_base));
        }

        return [
            'plugins'    => self::finish_list($plugins),
            'references' => array_values(array_unique(array_merge(array_keys($found['references']), self::get_references($found)))),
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
     * @param array &$found See NOTHING_FOUND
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
            // A post type or taxonomy to list, wherever a widget keeps it: posts_post_type,
            // postType, listing_tax
            $plugin = self::$post_type_map[$value] ?? self::$taxonomy_map[$value] ?? '';
            if ($plugin !== '' && preg_match('/post_?type|tax/i', $name) && self::is_plugin_active($plugin)) {
                $found['types'][] = $plugin;
            }
            if (strpos($value, '<!-- wp:') !== false) {
                $found['markup'][] = $value;
                self::collect_blocks($value, $found);
            }
        }
    }

    /**
     * Collect the attributes of blocks, and what they refer to:
     * <!-- wp:jet-engine/listing-grid {"lisitng_id":"55"} /-->
     *
     * @param string $markup Text with blocks in it
     * @param array  &$found See NOTHING_FOUND
     */
    private static function collect_blocks($markup, array &$found) {
        if (strpos($markup, '<!-- wp:woocommerce/mini-cart') !== false) {
            $found['references']['part:mini-cart'] = true;
        }

        preg_match_all('/<!-- wp:([a-zA-Z0-9_\/-]+) (\{.*?\}) \/?-->/s', $markup, $matches, PREG_SET_ORDER);
        foreach ($matches as $match) {
            $attributes = json_decode($match[2], true);
            if (!is_array($attributes)) {
                continue;
            }

            $ref = is_numeric($attributes['ref'] ?? null) ? (int) $attributes['ref'] : 0;
            $slug = is_string($attributes['slug'] ?? null) ? $attributes['slug'] : '';
            switch ($match[1]) {
                case 'block':
                case 'navigation':
                    if ($ref > 0) {
                        $found['references'][$ref] = true;
                    }
                    break;
                case 'pattern':
                    $found['references']['pattern:' . $slug] = true;
                    break;
                case 'template-part':
                    $found['references']['part:' . $slug] = true;
                    break;
                case 'legacy-widget':
                    if (is_string($attributes['id'] ?? null)) {
                        $found['references']['widget:' . $attributes['id']] = true;
                    }
                    if (is_string($attributes['idBase'] ?? null)) {
                        $found['sidebar_widgets'][] = $attributes['idBase'];
                    }
                    // Serialized settings. Shortcodes and blocks are found in them as they are.
                    $encoded = $attributes['instance']['encoded'] ?? '';
                    self::collect_values(is_string($encoded) ? (string) base64_decode($encoded) : '', '', $found);
                    break;
            }

            self::collect_values($attributes, '', $found);
        }
    }

    /**
     * Pick the template IDs out of collected values.
     *
     * @param array $found See NOTHING_FOUND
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
     * @return array See NOTHING_FOUND
     */
    private static function read_elementor_data($post_id) {
        $found = self::NOTHING_FOUND;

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
     * @param array &$found See NOTHING_FOUND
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
     * @param string $slug Plugin slug
     * @return bool Whether the plugin is active, under any of its folder names
     */
    private static function is_plugin_active($slug) {
        return (bool) array_intersect(SHYPDR_Dependency_Detector::with_aliases([$slug]), SHYPDR_Active_Plugins::get_slugs());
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
            foreach (SHYPDR_Active_Plugins::get_slugs() as $slug) {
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
