<?php
/**
 * What Hyperdrive knows about plugins by name
 *
 * Read through SHYPDR_Ecosystems. To support another plugin, add an entry here. The
 * MU-loader does not read this file: what it needs is in its payload. It has copies of
 * 'query_keys', 'cookies' and 'alias' ($default_signals, $slug_aliases), so that they
 * work with a payload written before they existed. A test compares them.
 *
 * 'plugins': folder name of the plugin => any of:
 * - keywords:        makes it an ecosystem: it and its add-ons are left out of pages that
 *                    do not need them. A keyword is a whole part of the address: 'product'
 *                    finds /product/x/ and not /product-category/ or /productivity/. The
 *                    addresses that a site really has are added when the rules are built,
 *                    and pages with content are in the index.
 * - query_keys, cookies: what loads an ecosystem on any path
 * - alias:           the other folder name of the same plugin
 * - children:        add-ons that need it and may not say so in a header
 * - slug_prefixes:   beginnings of folder names that mark an add-on
 * - classes, constants, hooks: what a plugin that uses it has in its code
 * - post_types, taxonomies
 * - shortcodes:      lower case
 * - blocks:          namespace, with the slash
 * - widgets, widget_prefixes: Elementor widgets, exact names and beginnings
 * - sidebar_widgets: beginnings of widget IDs
 * - page_templates:  parts of file names of page templates
 * - tables:          beginnings of table and class names in SQL queries, lower case
 *
 * A name that is listed for two plugins counts for the first one.
 *
 * 'name_patterns': regular expression for folder names => plugin that the matching ones
 * are taken for an add-on of. The order is that of the dependencies found.
 *
 * @package SamybaxyHyperdrive
 */

if (!defined('ABSPATH')) {
    exit;
}

$affiliate_words = [
    'affiliate', 'affiliates', 'referral', 'partner', 'partner-dashboard', 'affiliate-area', 'affiliate-login',
    'affiliate-register', 'affiliate-registration', 'affiliate-signup', 'affiliate-dashboard', 'affiliate-portal',
    'affiliate-program', 'affiliate-programme', 'affiliate-application', 'affiliate-terms', 'become-an-affiliate',
    'referrals', 'referral-program', 'partners', 'partner-area', 'partner-login', 'partner-register',
    'partner-registration', 'partner-portal', 'partner-program', 'become-a-partner',
];
$form_words = [
    'contact', 'form', 'apply', 'submit', 'booking', 'appointment', 'schedule', 'contact-us', 'contact-me', 'contact-page',
    'contact-form', 'contacts', 'forms', 'application-form', 'registration-form', 'order-form', 'quote-form',
    'feedback-form', 'apply-now', 'apply-online', 'apply-here', 'submit-form', 'submit-request', 'submit-a-request',
    'submit-ticket', 'submit-a-ticket', 'booking-form', 'bookings', 'online-booking', 'appointments', 'book-appointment',
    'book-an-appointment', 'schedule-appointment', 'schedule-an-appointment', 'schedule-a-call', 'schedule-a-demo',
];
$booking_words = [
    'booking', 'appointment', 'schedule', 'bookings', 'online-booking', 'appointments', 'book-appointment',
    'book-an-appointment', 'schedule-appointment', 'schedule-an-appointment', 'schedule-a-call', 'schedule-a-demo',
];

return [
    'plugins' => [
        'elementor' => [
            'children' => [
                'elementor-pro', 'the-plus-addons-for-elementor-page-builder', 'jetelements-for-elementor', 'jetelementor',
            ],
            'classes' => ['Elementor\\Plugin', 'Elementor\\Core\\Base\\Module'],
            'constants' => ['ELEMENTOR_VERSION'],
            'hooks' => ['elementor/'],
            'page_templates' => ['elementor'],
        ],
        'elementor-pro' => [
            'classes' => ['ElementorPro\\Plugin'],
            'constants' => ['ELEMENTOR_PRO_VERSION'],
            'hooks' => ['elementor_pro/'],
        ],
        'woocommerce' => [
            'tables' => ['wc_', 'woocommerce_'],
            'keywords' => [
                'shop', 'product', 'products', 'cart', 'checkout', 'my-account', 'order-received', 'order-pay',
                'product-category', 'product-categories', 'product-tag', 'product-tags', 'product-brand', 'product-brands',
                'product-search', 'product-list', 'product-page', 'products-page', 'shop-page', 'cart-page', 'checkout-page',
                'shopping-cart', 'my-cart',
            ],
            'query_keys' => [
                'add-to-cart', 'download_file', 'remove_item', 'undo_item', 'order_again', 'pay_for_order', 'product_cat',
                'product_tag',
            ],
            'cookies' => ['woocommerce_items_in_cart'],
            'slug_prefixes' => ['woo-', 'wc-', 'jet-woo'],
            'children' => [
                'woocommerce-subscriptions', 'woocommerce-memberships', 'woocommerce-product-bundles',
                'woocommerce-smart-coupons', 'jet-woo-builder', 'jet-woo-product-gallery', 'woocommerce-gateway-stripe',
                'woocommerce-stripe-gateway', 'stripe', 'stripe-for-woocommerce', 'stripe-payments', 'woocommerce-payments',
                'woocommerce-paypal-payments', 'woo-paystack', 'paystack',
            ],
            'classes' => ['WooCommerce'],
            'constants' => ['WC_VERSION', 'WOOCOMMERCE_VERSION'],
            'hooks' => ['woocommerce_', 'woocommerce/'],
            'post_types' => ['product', 'shop_order', 'shop_coupon', 'product_variation'],
            'taxonomies' => ['product_cat', 'product_tag', 'product_brand'],
            'shortcodes' => [
                'woocommerce_cart', 'woocommerce_checkout', 'woocommerce_my_account', 'woocommerce_order_tracking', 'products',
                'product', 'product_page', 'product_category', 'product_categories', 'add_to_cart', 'add_to_cart_url',
                'shop_messages', 'recent_products', 'sale_products', 'best_selling_products', 'top_rated_products',
                'featured_products', 'related_products',
            ],
            'blocks' => ['woocommerce/'],
            'widgets' => [
                'woocommerce-products', 'woocommerce-product-add-to-cart', 'wc-add-to-cart', 'wc-categories', 'wc-products',
                'woocommerce-cart', 'woocommerce-checkout', 'woocommerce-my-account', 'woocommerce-purchase-summary',
                'woocommerce-menu-cart', 'wc-mini-cart', 'woocommerce-mini-cart', 'woocommerce-product-images',
                'woocommerce-product-title', 'woocommerce-product-price', 'woocommerce-product-rating',
                'woocommerce-product-stock', 'woocommerce-product-meta', 'woocommerce-product-short-description',
                'woocommerce-product-content', 'woocommerce-product-data-tabs', 'woocommerce-product-additional-information',
                'woocommerce-product-related', 'woocommerce-product-upsell', 'woocommerce-archive-products',
                'woocommerce-archive-description', 'woocommerce-product-categories', 'woocommerce-breadcrumb',
                'woocommerce-notices',
            ],
            'widget_prefixes' => ['woocommerce-', 'wc-'],
            'sidebar_widgets' => ['woocommerce_'],
            'page_templates' => ['woocommerce'],
        ],
        'jet-engine' => [
            'children' => [
                'jet-menu', 'jet-blocks', 'jet-elements', 'jet-tabs', 'jet-popup', 'jet-smart-filters', 'jet-blog',
                'jet-search', 'jet-reviews', 'jet-compare-wishlist', 'jet-tricks', 'jet-theme-core', 'jetformbuilder',
                'jet-woo-builder', 'jet-woo-product-gallery', 'jet-appointments-booking', 'jet-booking',
                'jet-engine-trim-callback', 'jet-engine-attachment-link-callback', 'jet-engine-custom-visibility-conditions',
                'jet-engine-dynamic-charts-module', 'jet-engine-dynamic-tables-module',
            ],
            'classes' => ['Jet_Engine', 'Jet_Engine_Base_Module'],
            'constants' => ['JET_ENGINE_VERSION'],
            'hooks' => ['jet-engine/', 'jet_engine/', 'jet_engine_'],
            'post_types' => ['jet-engine'],
            'shortcodes' => ['jet_engine', 'jet_listing_grid', 'jet_listing'],
            'blocks' => ['jet-engine/'],
            'widgets' => [
                'jet-listing-grid', 'jet-listing-dynamic-field', 'jet-listing-dynamic-image', 'jet-listing-dynamic-link',
                'jet-listing-dynamic-meta', 'jet-listing-dynamic-terms', 'jet-listing-dynamic-repeater',
                'jet-engine-maps-listing', 'jet-engine-booking-form',
            ],
        ],
        'learnpress' => [
            'tables' => ['learnpress_'],
            'keywords' => [
                'courses', 'course', 'lessons', 'lesson', 'quiz', 'quizzes', 'instructor', 'become-instructor',
                'course-category', 'course-categories', 'course-tag', 'course-tags', 'course-list', 'course-archive',
                'all-courses', 'my-courses', 'instructors', 'instructor-profile', 'instructor-registration',
                'become-an-instructor', 'lp-profile', 'lp-checkout', 'become-a-teacher',
            ],
            'query_keys' => ['lp-ajax'],
            'children' => [
                'learnpress-prerequisites', 'learnpress-course-review', 'learnpress-assignments', 'learnpress-gradebook',
                'learnpress-certificates',
            ],
            'classes' => ['LearnPress', 'LP_Course'],
            'constants' => ['LEARNPRESS_VERSION'],
            'hooks' => ['learnpress_', 'learnpress/', 'learn_press_', 'learn-press/'],
            'post_types' => ['lp_course', 'lp_lesson', 'lp_quiz', 'lp_question', 'lp_order'],
            'taxonomies' => ['course_category', 'course_tag'],
            'shortcodes' => [
                'learn_press_profile', 'learn_press_become_teacher_form', 'learn_press_checkout', 'learn_press_courses',
                'learn_press_popular_courses', 'learn_press_featured_courses', 'learn_press_recent_courses',
            ],
            'blocks' => ['learnpress/', 'developer/'],
            'sidebar_widgets' => ['learnpress', 'lp-widget'],
            'page_templates' => ['learnpress'],
        ],
        'affiliatewp' => [
            'tables' => ['affiliate_wp_'],
            'keywords' => $affiliate_words,
            'query_keys' => ['ref'],
            'alias' => 'affiliate-wp',
            'children' => ['affiliatewp-allowed-products', 'affiliatewp-recurring-referrals'],
            'classes' => ['AffiliateWP', 'Affiliate_WP'],
            'constants' => ['AFFILIATEWP_VERSION', 'AFFILIATE_WP_VERSION'],
            'hooks' => ['affiliatewp_', 'affiliate_wp_'],
            'post_types' => ['affiliate'],
            'shortcodes' => [
                'affiliate_area', 'affiliate_login', 'affiliate_registration', 'affiliate_referral_url', 'affiliate_creatives',
            ],
            'sidebar_widgets' => ['affwp'],
        ],
        'affiliate-wp' => [
            'keywords' => $affiliate_words,
            'query_keys' => ['ref'],
            'alias' => 'affiliatewp',
            'post_types' => ['affiliate'],
        ],
        'bbpress' => [
            'keywords' => [
                'forums', 'forum', 'topics', 'topic', 'community', 'discussion', 'topic-tag', 'topic-tags', 'forum-category',
                'forum-topics', 'community-forum', 'community-forums', 'support-forum', 'support-forums', 'discussions',
                'discussion-board',
            ],
            'classes' => ['bbPress'],
            'hooks' => ['bbp_', 'bbpress/'],
            'post_types' => ['forum', 'topic', 'reply'],
            'taxonomies' => ['topic-tag'],
            'sidebar_widgets' => ['bbp_'],
        ],
        'the-events-calendar' => [
            'keywords' => [
                'events', 'event', 'calendar', 'tribe-events', 'event-category', 'event-categories', 'event-tag', 'event-tags',
                'event-list', 'events-list', 'event-calendar', 'events-calendar', 'event-details', 'all-events',
                'upcoming-events', 'past-events', 'our-events',
            ],
            'classes' => ['Tribe__Events__Main'],
            'hooks' => ['tribe_events_'],
            'post_types' => ['tribe_events', 'tribe_venue', 'tribe_organizer'],
            'taxonomies' => ['tribe_events_cat'],
            'sidebar_widgets' => ['tribe-'],
        ],
        'restrict-content-pro' => [
            'keywords' => [
                'members', 'member', 'register', 'login', 'subscription', 'account', 'members-area', 'members-only',
                'member-area', 'member-login', 'member-register', 'member-registration', 'member-dashboard', 'membership',
                'memberships', 'membership-account', 'registration', 'subscriptions', 'subscription-details', 'accounts',
                'account-details', 'my-account', 'user-login', 'user-account', 'login-register',
            ],
            'children' => ['rcp-content-filter-utility', 'rcp-csv-user-import'],
            'classes' => ['RCP_Requirements_Check', 'Restrict_Content_Pro'],
            'constants' => ['RCP_PLUGIN_VERSION'],
            'hooks' => ['rcp_'],
            'post_types' => ['rcp_subscription', 'rcp_payment'],
            'shortcodes' => ['register_form', 'login_form', 'rcp_registration_form', 'rcp_login_form', 'restrict'],
            'sidebar_widgets' => ['rcp_'],
        ],
        'fluentform' => [
            'tables' => ['fluentform_'],
            'keywords' => $form_words,
            'children' => ['fluentformpro', 'fluent-forms-pro'],
            'classes' => ['FluentForm\\Framework\\Foundation\\Application'],
            'constants' => ['FLUENTFORM_VERSION'],
            'hooks' => ['fluentform_', 'fluentform/'],
            'post_types' => ['fluentform'],
            'shortcodes' => ['fluentform', 'fluentform_modal', 'fluentform_info'],
            'blocks' => ['fluentform/'],
            'widgets' => ['fluentform', 'fluent-form-widget'],
            'sidebar_widgets' => ['fluentform'],
        ],
        'jetformbuilder' => [
            'tables' => ['jet_fb_'],
            'keywords' => $form_words,
            'constants' => ['JETFORMBUILDER_VERSION'],
            'hooks' => ['jetformbuilder/', 'jet_form_builder/', 'jet_form_builder_'],
            'post_types' => ['jet-form-builder'],
            'shortcodes' => ['jet_fb_form'],
            'blocks' => ['jet-forms/'],
        ],
        'contact-form-7' => [
            'keywords' => array_values(array_diff($form_words, $booking_words)),
            'shortcodes' => ['contact-form-7', 'contact-form'],
            'blocks' => ['contact-form-7/'],
        ],
        'fluent-crm' => [
            'children' => ['fluentcrm-pro'],
            'classes' => ['FluentCrm\\App\\App'],
            'hooks' => ['fluentcrm_', 'fluentcrm/'],
            'post_types' => ['fc_campaign', 'fc_list'],
            'shortcodes' => ['fluentcrm_forms', 'fluentcrm_subscriber_info'],
            'widget_prefixes' => ['fluentcrm-'],
        ],
        'uncanny-automator' => [
            'children' => ['uncanny-automator-pro'],
        ],
        'buddypress' => [
            'classes' => ['BuddyPress'],
            'hooks' => ['bp_', 'buddypress/'],
        ],
        'gravityforms' => [
            'classes' => ['GravityForms', 'GFAPI'],
            'hooks' => ['gform_', 'gravityforms/'],
        ],
        'jet-blocks' => [
            'constants' => ['JET_BLOCKS_VERSION'],
            'hooks' => ['jet-blocks/', 'jet_blocks/', 'jet_blocks_'],
            'widgets' => [
                'jet-blocks', 'jet-nav-menu', 'jet-breadcrumbs', 'jet-hamburger-panel', 'jet-search', 'jet-login',
                'jet-register',
            ],
            'widget_prefixes' => ['jet-auth-'],
        ],
        'jet-blog' => [
            'shortcodes' => ['jet_blog_posts', 'jet_blog_smart_posts'],
            'widgets' => ['jet-blog-posts', 'jet-smart-tiles', 'jet-text-ticker', 'jet-video-playlist'],
        ],
        'jet-compare-wishlist' => [
            'shortcodes' => ['jet_compare', 'jet_wishlist'],
            'widget_prefixes' => ['jet-wishlist-', 'jet-compare-'],
        ],
        'jet-elements' => [
            'constants' => ['JETELEMENTS_VERSION'],
            'hooks' => ['jet-elements/', 'jet_elements/', 'jet_elements_'],
            'widgets' => [
                'jet-elements', 'jet-carousel', 'jet-slider', 'jet-team-member', 'jet-testimonials', 'jet-pricing-table',
                'jet-progress-bar', 'jet-circle-progress',
            ],
            'widget_prefixes' => ['jet-animated-'],
        ],
        'jet-menu' => [
            'constants' => ['JET_MENU_VERSION'],
            'hooks' => ['jet-menu/', 'jet_menu/', 'jet_menu_'],
            'post_types' => ['jet-menu'],
            'widgets' => ['jet-menu', 'jet-mega-menu', 'jet-custom-menu', 'jet-mobile-menu'],
        ],
        'jet-popup' => [
            'constants' => ['JET_POPUP_VERSION'],
            'hooks' => ['jet-popup/', 'jet_popup/', 'jet_popup_'],
            'post_types' => ['jet-popup'],
            'shortcodes' => ['jet_popup'],
            'widgets' => ['jet-popup'],
            'widget_prefixes' => ['jet-popup-'],
        ],
        'jet-reviews' => [
            'post_types' => ['jet-reviews'],
            'shortcodes' => ['jet_reviews'],
            'widgets' => ['jet-reviews'],
            'widget_prefixes' => ['jet-reviews-'],
        ],
        'jet-search' => [
            'shortcodes' => ['jet_ajax_search'],
            'widgets' => ['jet-ajax-search'],
        ],
        'jet-smart-filters' => [
            'constants' => ['JET_SMART_FILTERS_VERSION'],
            'hooks' => ['jet-smart-filters/', 'jet_smart_filters/', 'jet_smart_filters_'],
            'post_types' => ['jet-smart-filters'],
            'shortcodes' => ['jet_smart_filters'],
            'widgets' => ['jet-smart-filters'],
            'widget_prefixes' => ['jet-smart-filters-'],
        ],
        'jet-style-manager' => [
            'constants' => ['JET_SM_VERSION'],
            'hooks' => ['jet_style_manager_', 'jet-style-manager/'],
        ],
        'jet-tabs' => [
            'shortcodes' => ['jet_tabs'],
            'widgets' => ['jet-tabs', 'jet-accordion', 'jet-switcher'],
        ],
        'jet-tricks' => [
            'widgets' => ['jet-tricks', 'jet-unfold', 'jet-view-more', 'jet-hotspots'],
        ],
        'jet-woo-builder' => [
            'constants' => ['JETWOOBUILDER_VERSION', 'JETWOO_BUILDER'],
            'hooks' => ['jet-woo-builder/', 'jet_woo_builder/', 'jet_woo_builder_'],
            'widget_prefixes' => ['jet-myaccount-', 'jet-checkout-', 'jet-thankyou-', 'jet-single-', 'jet-cart-', 'jet-woo-'],
        ],
        'jet-woo-product-gallery' => [
            'constants' => ['JETWOOGALLERY_VERSION', 'JETWOO_PRODUCT_GALLERY'],
            'hooks' => ['jet-woo-product-gallery/', 'jet_woo_product_gallery/', 'jet_woo_product_gallery_'],
            'widget_prefixes' => ['jet-woo-product-gallery-'],
        ],
        'jetstylemanager' => [
            'classes' => ['Jetstylemanager'],
            'constants' => [
                'JETSTYLEMANAGER_VERSION', 'JETSTYLEMANAGER_ACTIVE', 'JETSTYLEMANAGER_PATH', 'JETSTYLEMANAGER_SLUG',
                'JETSTYLEMANAGER_NAME', 'JETSTYLEMANAGER_URL', 'JETSTYLEMANAGER_FILE', 'JETSTYLEMANAGER_PLUGIN_BASENAME',
                'JETSTYLEMANAGER_PLUGIN_DIR', 'JETSTYLEMANAGER_PLUGIN_URL', 'JETSTYLEMANAGER_PLUGIN_FILE',
                'JETSTYLEMANAGER_PLUGIN_SLUG', 'JETSTYLEMANAGER_PLUGIN_NAME', 'JETSTYLEMANAGER_PLUGIN_VERSION',
                'JETSTYLEMANAGER_PLUGIN_PREFIX',
            ],
            'hooks' => ['jetstylemanager_', 'jetstylemanager/'],
        ],
        'embedpress' => [
            'post_types' => ['embedpress'],
            'shortcodes' => ['embedpress', 'embed_press'],
            'blocks' => ['embedpress/'],
            'widgets' => ['embedpress', 'embed-press', 'embedpress_document', 'embedpress_pdf'],
        ],
        'envira-gallery-lite' => [
            'shortcodes' => ['envira-gallery'],
        ],
        'foogallery' => [
            'shortcodes' => ['foo-gallery'],
        ],
        'presto-player' => [
            'post_types' => ['pp_video_block', 'presto_player'],
            'shortcodes' => ['presto_player', 'presto_video', 'presto-player'],
            'blocks' => ['presto-player/'],
            'widgets' => ['presto_video', 'presto-player', 'presto_player'],
        ],
    ],
    'name_patterns' => [
        '/^jet-(?!engine$)/' => 'jet-engine',
        '/^elementor-pro$/' => 'elementor',
        '/-for-elementor/' => 'elementor',
        '/-elementor-/' => 'elementor',
        '/^woocommerce-(?!$)/' => 'woocommerce',
        '/^woo-/' => 'woocommerce',
        '/^wc-/' => 'woocommerce',
        '/^jet-woo/' => 'woocommerce',
        '/-for-woocommerce/' => 'woocommerce',
        '/-woocommerce$/' => 'woocommerce',
        '/^learnpress-/' => 'learnpress',
        '/^fluentformpro$/' => 'fluentform',
        '/^fluent-forms-pro$/' => 'fluentform',
        '/^fluentcrm-pro$/' => 'fluent-crm',
        '/^rcp-/' => 'restrict-content-pro',
        '/^affiliatewp-/' => 'affiliatewp',
        '/^affiliate-wp-/' => 'affiliatewp',
        '/^uncanny-automator-pro$/' => 'uncanny-automator',
        '/^bbpress-/' => 'bbpress',
        '/-for-bbpress/' => 'bbpress',
        '/^buddypress-/' => 'buddypress',
        '/-for-buddypress/' => 'buddypress',
        '/^gravityforms-/' => 'gravityforms',
        '/^gf-/' => 'gravityforms',
    ],
];
