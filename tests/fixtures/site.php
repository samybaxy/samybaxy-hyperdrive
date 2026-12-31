<?php
/**
 * One invented site, used to compare what an older release loads per URL with what the current code loads.
 * Fills the in-memory WordPress stand-in; the plugin then builds its payload from it.
 */
function shypdr_tests_fixture_site() {
    $GLOBALS['OPT']['active_plugins'] = [
        'samybaxy-hyperdrive/samybaxy-hyperdrive.php', 'elementor/elementor.php', 'jet-engine/jet-engine.php', 'seo-plugin/seo.php',
        'cookie-banner/cookie-banner.php', 'woocommerce/woocommerce.php', 'jet-woo-builder/jet-woo-builder.php',
        'woocommerce-gateway-stripe/woocommerce-gateway-stripe.php', 'shop-addon/shop-addon.php', 'learnpress/learnpress.php',
        'learnpress-woo-bridge/learnpress-woo-bridge.php', 'fluentform/fluentform.php', 'jetformbuilder/jetformbuilder.php',
        'affiliate-wp/affiliate-wp.php', 'affiliatewp-extras/affiliatewp-extras.php',
    ];
    $GLOBALS['OPT']['shypdr_enabled'] = 1;
    $GLOBALS['OPT']['show_on_front'] = 'page';
    $GLOBALS['OPT']['page_on_front'] = 1;

    // Pages and posts.
    mkpost(1, 'page', 'welcome', 'plain');
    mkpost(2, 'page', 'about', 'plain');
    mkpost(3, 'page', 'offers', '[products]');
    mkpost(4, 'page', 'join', '[affiliate_area]');
    mkpost(5, 'page', 'bundle');
    $GLOBALS['META'][5]['_elementor_data'] = el(['jet-woo-products']);
    mkpost(6, 'page', 'listing');
    $GLOBALS['META'][6]['_elementor_data'] = el(['jet-listing-grid']);
    mkpost(7, 'page', 'embeds-by-shortcode', '[elementor-template id="101"]');
    mkpost(8, 'page', 'embeds-by-widget');
    $GLOBALS['META'][8]['_elementor_data'] = json_encode([['elType' => 'widget', 'widgetType' => 'template', 'settings' => ['template_id' => '101'], 'elements' => []]]);
    mkpost(9, 'page', 'talk-to-us', '[fluentform id="1"]');
    mkpost(20, 'post', 'news-item', 'plain');
    mkpost(21, 'product', 'blue-shirt', 'plain');
    mkpost(22, 'lp_course', 'php-basics', 'plain');

    // Theme-builder templates.
    $template = static function ($id, $type, $widgets, array $conditions = []) {
        mkpost($id, 'elementor_library', "tpl-$id");
        $GLOBALS['META'][$id] = ['_elementor_template_type' => $type, '_elementor_data' => el($widgets)];
        if ($conditions) {
            $GLOBALS['META'][$id]['_elementor_conditions'] = $conditions;
        }
    };
    $template(100, 'header', ['nav-menu'], ['include/general']);
    $template(101, 'section', ['woocommerce-products']);
    $template(102, 'single', ['heading', 'learnpress-progress'], ['include/singular/lp_course']);
    $template(103, 'archive', ['woocommerce-archive-products', 'fluent-form-widget'], ['include/product_archive']);
}

/**
 * Things on every page of that site which 6.1.11 did not look at. The plugins were loaded all the same, because of
 * templates 101 and 103; its payload for this site is the same with and without them. A menu link needs its plugin
 * unless its address can be stored, which $link_exists decides here.
 */
function shypdr_tests_fixture_widgets_and_menu($link_exists = false) {
    $GLOBALS['OPT']['sidebars_widgets'] = ['wp_inactive_widgets' => ['text-9'], 'footer' => ['text-2', 'block-3'], 'array_version' => 3];
    $GLOBALS['OPT']['widget_text'] = [2 => ['text' => 'Write to us: [fluentform id="1"]'], 9 => ['text' => '[learn_press_courses]'], '_multiwidget' => 1];
    $GLOBALS['OPT']['widget_block'] = [3 => ['content' => '<!-- wp:paragraph --><p>Hello</p><!-- /wp:paragraph -->'], '_multiwidget' => 1];
    mkpost(40, 'nav_menu_item', 'shirts');
    $GLOBALS['META'][40] = ['_menu_item_type' => 'taxonomy', '_menu_item_object' => 'product_cat', '_menu_item_object_id' => '5'];
    if ($link_exists) {
        $GLOBALS['TAXONOMIES']['product_cat'] = [['product'], 'product-category'];
        $GLOBALS['TERMS'][5] = ['product_cat', 'Shirts', 'shirts'];
    }
}

/** URLs that cover every kind of page on the fixture site. */
const SHYPDR_FIXTURE_URLS = [
    '/', '/about/', '/offers/', '/join/', '/bundle/', '/listing/', '/embeds-by-shortcode/', '/embeds-by-widget/', '/talk-to-us/', '/news-item/',
    '/product/blue-shirt/', '/product-category/shirts/', '/shop/', '/cart/', '/checkout/', '/courses/', '/courses/php-basics/', '/affiliate/',
    '/category/news/', '/author/editor/', '/not-a-page/', '/about/?add-to-cart=5', '/about/?ref=12', '/?s=x',
];
