<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/** B-20: what is on every page because of widgets, menus, block templates and reusable blocks. */
final class SitewideCoverageTest extends UnitTestCase {

    const CART = '<!-- wp:woocommerce/mini-cart /-->';

    private function site() {
        $this->boot(['elementor/elementor.php', 'woocommerce/woocommerce.php', 'fluentform/fluentform.php', 'learnpress/learnpress.php']);
        update_option('shypdr_enabled', 1);
        mkpost(1, 'page', 'about', 'plain');
        mkpost(2, 'page', 'team', 'plain');
        mkpost(3, 'product', 'shirt', 'plain');
    }

    private function everywhere() {
        shypdr_run_full_rebuild(true);
        $plugins = $GLOBALS['OPT']['shypdr_sitewide_plugins'];
        sort($plugins);
        return $plugins;
    }

    private static function widget($id, array $instance = [], $sidebar = 'footer') {
        preg_match('/^(.+)-(\d+)$/', $id, $m);
        $GLOBALS['OPT']['sidebars_widgets'][$sidebar][] = $id;
        $GLOBALS['OPT']['widget_' . $m[1]][(int) $m[2]] = $instance;
    }

    /* Widgets ---------------------------------------------------------------- */

    #[DataProvider('widgets')]
    public function test_widget_in_a_sidebar($id, array $instance, array $expected) {
        $this->site();
        self::widget($id, $instance);
        $this->assertSame($expected, $this->everywhere());
    }

    public static function widgets() {
        $encoded = base64_encode(serialize(['text' => 'call us [fluentform id="1"]']));
        return [
            'text, shortcode'        => ['text-2', ['text' => 'a [fluentform id="3"] b'], ['fluentform']],
            'custom html'            => ['custom_html-2', ['content' => '<p>[products]</p>'], ['woocommerce']],
            'block'                  => ['block-7', ['content' => self::CART], ['woocommerce']],
            'plugin widget by name'  => ['woocommerce_widget_cart-3', ['title' => ''], ['woocommerce']],
            'form widget by name'    => ['fluentform_widget-3', ['title' => ''], ['fluentform']],
            'legacy widget block'    => ['block-2', ['content' => '<!-- wp:legacy-widget {"idBase":"woocommerce_products"} /-->'], ['woocommerce']],
            'legacy block, instance' => ['block-2', ['content' => '<!-- wp:legacy-widget {"idBase":"text","instance":{"encoded":"' . $encoded . '","hash":"x"}} /-->'], ['fluentform']],
            'query for products'     => ['block-2', ['content' => '<!-- wp:query {"query":{"postType":"product"}} --><!-- /wp:query -->'], ['woocommerce']],
            'nothing special'        => ['text-2', ['text' => 'plain [gallery ids="1"]'], []],
        ];
    }

    public function test_inactive_widgets_do_not_count() {
        $this->site();
        self::widget('text-2', ['text' => '[products]'], 'wp_inactive_widgets');
        self::widget('text-3', ['text' => '[fluentform]'], 'orphaned_widgets_1');
        $GLOBALS['OPT']['widget_text'][4] = ['text' => '[products]']; // in no sidebar at all
        $GLOBALS['OPT']['sidebars_widgets']['array_version'] = 3;
        $this->assertSame([], $this->everywhere());
    }

    public function test_widget_with_a_name_that_says_nothing_is_found_by_the_plugin_that_registered_it() {
        $this->site();
        $GLOBALS['OPT']['active_plugins'][] = 'shop-addon/shop-addon.php';
        require_once SHYPDR_TESTS_PLUGIN_ROOT . '/tests/fixtures/plugins/shop-addon/widget.php';
        $GLOBALS['wp_registered_widgets']['teaser-2'] = ['callback' => [new Shop_Addon_Teaser_Widget(), 'display_callback']];
        $GLOBALS['wp_registered_widgets']['old_teaser'] = ['callback' => 'shop_addon_old_teaser'];
        self::widget('teaser-2');
        $this->assertSame(['shop-addon'], $this->everywhere());
        $GLOBALS['OPT']['sidebars_widgets'] = ['footer' => ['old_teaser']];
        $this->assertSame(['shop-addon'], $this->everywhere());
    }

    /* Reusable blocks and patterns -------------------------------------------- */

    public function test_reusable_block_counts_for_what_embeds_it() {
        $this->site();
        mkpost(50, 'wp_block', 'promo', '[products]');
        $this->assertSame([], $this->everywhere());
        $this->assertArrayNotHasKey('about', $this->lookup());

        $GLOBALS['POSTS'][1]->post_content = '<!-- wp:block {"ref":50} /-->';
        $this->assertSame([], $this->everywhere());
        $this->assertSame(['woocommerce'], $this->lookup()['about']);
        $this->assertArrayNotHasKey('team', $this->lookup());

        self::widget('block-2', ['content' => '<!-- wp:block {"ref":50} /-->']);
        $this->assertSame(['woocommerce'], $this->everywhere());
    }

    public function test_reusable_blocks_and_patterns_are_followed_in_circles() {
        $this->site();
        mkpost(50, 'wp_block', 'one', '<!-- wp:block {"ref":51} /--><!-- wp:block {"ref":50} /-->');
        mkpost(51, 'wp_block', 'two', '<!-- wp:pattern {"slug":"theme/promo"} /-->');
        $GLOBALS['PATTERNS'] = ['theme/promo' => '<!-- wp:block {"ref":50} /--><!-- wp:pattern {"slug":"theme/promo"} /-->[fluentform id="1"]', 'theme/unused' => '[products]'];
        $GLOBALS['POSTS'][1]->post_content = '<!-- wp:block {"ref":50} /-->';
        $GLOBALS['POSTS'][2]->post_content = '<!-- wp:block {"ref":999} /--><!-- wp:pattern {"slug":"no/such"} /-->';
        $this->assertSame([], $this->everywhere());
        $this->assertSame(['fluentform'], $this->lookup()['about']);
        $this->assertArrayNotHasKey('team', $this->lookup());
    }

    public function test_a_number_that_is_the_id_of_a_reusable_block_is_not_a_reference() {
        $this->site();
        mkpost(50, 'wp_block', 'promo', '[products]');
        $GLOBALS['POSTS'][1]->post_content = '<!-- wp:spacer {"count":50} /--><!-- wp:image {"id":50} /-->';
        $this->everywhere();
        $this->assertArrayNotHasKey('about', $this->lookup());
    }

    public function test_elementor_template_holding_a_reusable_block() {
        $this->site();
        mkpost(50, 'wp_block', 'promo', '[products]');
        mkpost(100, 'elementor_library', 'footer', '<!-- wp:block {"ref":50} /-->');
        $GLOBALS['META'][100] = ['_elementor_template_type' => 'footer'];
        $this->assertSame(['woocommerce'], $this->everywhere());
    }

    /* Block themes ------------------------------------------------------------ */

    #[DataProvider('blockTemplates')]
    public function test_block_template($slug, array $sitewide, array $keys) {
        $this->site();
        $GLOBALS['BLOCK_THEME'] = true;
        $GLOBALS['TAXONOMIES']['product_cat'] = [['product'], 'product-category'];
        $GLOBALS['TAXONOMIES']['course_category'] = [['lp_course'], 'learn/topics'];
        $GLOBALS['POST_TYPE_ARGS'] = ['lp_course' => ['rewrite' => ['slug' => 'courses'], 'has_archive' => true]];
        mkpost(4, 'lp_course', 'php', 'plain');
        $GLOBALS['BLOCK_FILES']['wp_template'][$slug] = '<!-- wp:fluentform/form /-->';
        $this->assertSame($sitewide, $this->everywhere());
        $found = [];
        foreach ($this->lookup() as $key => $plugins) {
            if (in_array('fluentform', $plugins, true) && strpos($key, 'id:') !== 0) {
                $found[] = $key;
            }
        }
        sort($found);
        $this->assertSame($keys, $found);
    }

    public static function blockTemplates() {
        $everywhere = [['fluentform'], []];
        $products = ['product-category', 'product-tag', 'shop'];
        return array_map(static fn($slug, $row) => [$slug, ...$row], array_keys($cases = [
            'index'                   => $everywhere,
            'page'                    => $everywhere,
            'single'                  => $everywhere,
            'archive'                 => $everywhere,
            'home'                    => $everywhere,
            '404'                     => $everywhere,
            'search'                  => $everywhere,
            'category-news'           => $everywhere,
            'page-wide'               => $everywhere, // a custom template, there is no such page
            'single-unknown'          => $everywhere,
            'front-page'              => [[], ['front:']],
            'page-about'              => [[], ['about']],
            'page-2'                  => [[], ['team']],
            'page-cart'               => [[], ['cart']],
            'page-checkout'           => [[], ['checkout']],
            'order-confirmation'      => [[], ['checkout']],
            'single-product'          => [[], ['shirt']],
            'single-product-shirt'    => [[], ['shirt']],
            'single-lp_course'        => [[], ['php']],
            'archive-lp_course'       => [[], ['courses']],
            'taxonomy-course_category' => [[], ['topics']],
            'archive-product'         => [[], $products],
            'taxonomy-product_cat'    => [[], $products],
            'taxonomy-product_cat-shirts' => [[], $products],
            'product-search-results'  => [[], $products],
        ]), $cases);
    }

    public function test_block_template_assigned_to_a_page_counts_for_it() {
        $this->site();
        $GLOBALS['BLOCK_THEME'] = true;
        $GLOBALS['BLOCK_FILES']['wp_template']['page-about'] = '<!-- wp:fluentform/form /-->';
        $GLOBALS['META'][2]['_wp_page_template'] = 'page-about';
        $this->assertSame([], $this->everywhere());
        $this->assertSame(['fluentform'], $this->lookup()['team']);
    }

    public function test_template_parts() {
        $this->site();
        $GLOBALS['BLOCK_THEME'] = true;
        $templates = &$GLOBALS['BLOCK_FILES']['wp_template'];
        $parts = &$GLOBALS['BLOCK_FILES']['wp_template_part'];
        $templates['index'] = '<!-- wp:template-part {"slug":"header"} /-->';
        $templates['single-product'] = '<!-- wp:template-part {"slug":"product-extras"} /-->';
        $parts['header'] = 'plain';
        $parts['product-extras'] = '<!-- wp:fluentform/form /-->';
        $this->assertSame([], $this->everywhere(), 'a part that only the product template uses');
        $this->assertContains('fluentform', $this->lookup()['shirt']);

        $parts['header'] = self::CART;
        $this->assertSame(['woocommerce'], $this->everywhere());

        $parts['header'] = 'plain';
        $parts['sidebar'] = '[learn_press_courses]'; // no template names it: PHP code may
        $this->assertSame(['learnpress'], $this->everywhere());
    }

    public function test_customised_template_replaces_the_file() {
        $this->site();
        $GLOBALS['BLOCK_THEME'] = true;
        $GLOBALS['BLOCK_FILES']['wp_template']['index'] = '[products]';
        mkpost(70, 'wp_template', 'index', '[fluentform id="1"]');
        $this->assertSame(['fluentform'], $this->everywhere());
    }

    public function test_woocommerce_templates_do_not_put_it_on_every_page() {
        $this->site();
        $GLOBALS['BLOCK_THEME'] = true;
        $own = ['content' => '<!-- wp:woocommerce/product-price /-->', 'source' => 'plugin'];
        $GLOBALS['BLOCK_FILES'] = [
            'wp_template'      => ['index' => 'plain', 'page-cart' => $own, 'archive-product' => $own, 'coming-soon' => $own, 'made-by-a-plugin' => $own],
            'wp_template_part' => ['mini-cart' => ['source' => 'theme', 'area' => 'mini-cart'] + $own, 'checkout-header' => $own],
        ];
        $this->assertSame([], $this->everywhere());
        // The store's "coming soon" page can be shown at any address.
        update_option('woocommerce_coming_soon', 'yes');
        $this->assertSame(['woocommerce'], $this->everywhere());
    }

    public function test_form_in_the_mini_cart_goes_where_the_mini_cart_goes() {
        $this->site();
        $GLOBALS['BLOCK_FILES']['wp_template_part']['mini-cart'] = ['content' => '[fluentform id="1"]', 'area' => 'mini-cart'];
        $GLOBALS['POSTS'][1]->post_content = self::CART;
        $this->assertSame([], $this->everywhere());
        $this->assertEqualsCanonicalizing(['woocommerce', 'fluentform'], $this->lookup()['about']);
    }

    public function test_classic_theme_does_not_use_block_templates() {
        $this->site();
        $GLOBALS['BLOCK_FILES']['wp_template']['index'] = '[products]'; // registered by a plugin
        $GLOBALS['BLOCK_FILES']['wp_template_part']['footer'] = '[fluentform id="1"]'; // block_template_part() works in any theme
        $this->assertSame(['fluentform'], $this->everywhere());
    }

    #[DataProvider('oldLoaders')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_archive_templates_load_everywhere_for_a_loader_that_cannot_find_them($version, array $expected) {
        define('SHYPDR_MU_LOADER_VERSION', $version);
        $this->site();
        $GLOBALS['BLOCK_THEME'] = true;
        $GLOBALS['TAXONOMIES']['product_cat'] = [['product'], 'product-category'];
        $GLOBALS['BLOCK_FILES']['wp_template']['taxonomy-product_cat'] = '<!-- wp:fluentform/form /-->';
        $this->assertSame($expected, $this->everywhere());
    }

    public static function oldLoaders() {
        return ['6.1.10' => ['6.1.10', ['fluentform']], '6.1.11' => ['6.1.11', []]];
    }

    /* Menus, popups, theme settings ------------------------------------------- */

    public function test_navigation_and_menus() {
        $this->site();
        mkpost(80, 'wp_navigation', 'main', self::CART);
        $this->assertSame(['woocommerce'], $this->everywhere());
        $GLOBALS['POSTS'][80]->post_content = 'plain';
        mkpost(81, 'nav_menu_item', 'item', 'Text [fluentform_modal form_id="1"]');
        $this->assertSame(['fluentform'], $this->everywhere());
    }

    /** Core drops a menu item from the page when its post type or taxonomy is not registered. */
    #[DataProvider('menuItems')]
    public function test_menu_item_that_disappears_without_its_plugin($type, $object, array $expected) {
        $this->site();
        mkpost(81, 'nav_menu_item', 'item');
        $GLOBALS['META'][81] = ['_menu_item_type' => $type, '_menu_item_object' => $object, '_menu_item_object_id' => '7'];
        $this->assertSame($expected, $this->everywhere());
    }

    public static function menuItems() {
        return [
            'product category' => ['taxonomy', 'product_cat', ['woocommerce']],
            'product'          => ['post_type', 'product', ['woocommerce']],
            'course archive'   => ['post_type_archive', 'lp_course', ['learnpress']],
            'page'             => ['post_type', 'page', []],
            'custom link'      => ['custom', 'custom', []],
        ];
    }

    #[DataProvider('popups')]
    public function test_popup($kind, $conditions, array $expected) {
        $this->site();
        mkpost(100, $kind, 'popup');
        $GLOBALS['META'][100] = ['_elementor_template_type' => 'popup', '_elementor_data' => el(['fluent-form-widget']), '_elementor_conditions' => $conditions];
        $this->assertSame($expected, $this->everywhere());
    }

    public static function popups() {
        return [
            'on the entire site'         => ['elementor_library', ['include/general'], ['fluentform']],
            'on one page'                => ['elementor_library', ['include/singular/page/2'], []],
            'opened by a link only'      => ['elementor_library', '', []],
            'JetPopup, place not known'  => ['jet-popup', '', ['fluentform']],
            'JetMenu content'            => ['jet-menu', '', ['fluentform']],
        ];
    }

    public function test_shortcode_in_a_theme_setting() {
        $this->site();
        $GLOBALS['OPT']['theme_mods_test-theme'] = ['header_html' => 'Call us [fluentform id="1"]', 'search_post_type' => 'product'];
        $GLOBALS['OPT']['theme_mods_other-theme'] = ['header_html' => '[products]'];
        $this->assertSame(['fluentform'], $this->everywhere());
    }

    /* When it is refreshed ------------------------------------------------------ */

    #[DataProvider('savedTypes')]
    public function test_saving_and_deleting_a_source_queues_a_rebuild($type, $event) {
        $this->site();
        $post = mkpost(90, $type, 'x', 'plain');
        $GLOBALS['CRON'] = [];
        $queries = calls('db_queries');
        do_action("save_post_$type", 90, $post, true);
        $this->assertSame([$event], array_keys($GLOBALS['CRON']));
        $GLOBALS['CRON'] = [];
        do_action('delete_post', 90, $post);
        $this->assertContains($event, array_keys($GLOBALS['CRON']));
        $this->assertSame(0, calls('get_block_templates'), 'no scan inside the save');
    }

    public static function savedTypes() {
        $index = ['elementor_library', 'jet-theme-core', 'jet-engine', 'jet-popup', 'wp_block', 'wp_template', 'wp_template_part'];
        $list = ['wp_navigation', 'nav_menu_item', 'jet-menu'];
        return self::pairs(array_fill_keys($index, 'shypdr_rebuild_sitewide') + array_fill_keys($list, 'shypdr_refresh_sitewide'));
    }

    private static function pairs(array $map) {
        return array_combine(array_keys($map), array_map(null, array_keys($map), array_values($map)));
    }

    public function test_changed_reusable_block_reaches_the_pages_that_embed_it() {
        $this->site();
        $block = mkpost(50, 'wp_block', 'promo', 'plain');
        $GLOBALS['POSTS'][1]->post_content = '<!-- wp:block {"ref":50} /-->';
        $this->everywhere();
        $block->post_content = '[products]';
        $this->save($block);
        shypdr_run_sitewide_rebuild();
        $this->assertSame(['woocommerce'], $this->lookup()['about']);
    }

    public function test_option_changes_queue_a_refresh_only_when_the_outcome_can_differ() {
        $this->site();
        self::widget('text-2', ['text' => 'plain']);
        self::widget('text-3', ['text' => '[products]'], 'wp_inactive_widgets');
        $this->everywhere();
        $queued = static function ($option, $value) {
            $GLOBALS['CRON'] = [];
            update_option($option, $value);
            return isset($GLOBALS['CRON']['shypdr_refresh_sitewide']);
        };
        $this->assertFalse($queued('widget_text', [2 => ['text' => 'other words', 'views' => 17]]));
        $this->assertTrue($queued('widget_text', [2 => ['text' => '[products]']]));
        $this->assertFalse($queued('widget_text', [2 => ['text' => 'now with title [products]']]));
        $this->assertFalse($queued('widget_text', [2 => ['text' => '[products]'], 3 => ['text' => '[fluentform]']]), 'not in a sidebar');
        $this->assertTrue($queued('sidebars_widgets', ['footer' => ['text-2', 'text-3']]));
        $this->assertTrue($queued('widget_text', [2 => ['text' => 'plain'], 3 => ['text' => '[fluentform]']]));
        $this->assertFalse($queued('sidebars_widgets', ['aside' => ['text-3'], 'footer' => ['text-2'], 'wp_inactive_widgets' => ['search-2']]), 'moved around');
        $this->assertTrue($queued('theme_mods_test-theme', ['x' => '[products]']));
        $this->assertFalse($queued('theme_mods_test-theme', ['x' => '[products]', 'color' => 'red', 'count' => 12]));
        $this->assertFalse($queued('theme_mods_other-theme', ['x' => '[fluentform]']));
        $this->assertTrue($queued('widget_woocommerce_widget_cart', [2 => ['title' => 'Cart']]) || $queued('sidebars_widgets', ['footer' => ['woocommerce_widget_cart-2']]));
        $this->assertTrue($queued('woocommerce_coming_soon', 'yes'));
        $this->assertFalse($queued('some_counter', 5));
        update_option('shypdr_enabled', 0);
        $this->assertFalse($queued('widget_text', [2 => ['text' => '[fluentform]']]));
    }

    public function test_refresh_updates_the_list_and_nothing_else_and_does_not_queue_itself() {
        $this->site();
        $this->everywhere();
        self::widget('text-2', ['text' => '[products]']);
        $GLOBALS['CRON'] = [];
        $index = calls('update_option:shypdr_url_requirements');
        do_action('shypdr_refresh_sitewide');
        $this->assertSame(['woocommerce'], $GLOBALS['OPT']['shypdr_mu_payload']['sitewide']);
        $this->assertSame($index, calls('update_option:shypdr_url_requirements'));
        $this->assertSame([], $GLOBALS['CRON']);
    }

    public function test_refresh_waits_when_the_request_was_filtered() {
        $this->site();
        $this->everywhere();
        self::widget('text-2', ['text' => '[products]']);
        $GLOBALS['shypdr_mu_filter_data'] = ['filtered_count' => 2, 'original_plugins' => []];
        $GLOBALS['CRON'] = [];
        do_action('shypdr_refresh_sitewide');
        $this->assertSame([], $GLOBALS['OPT']['shypdr_sitewide_plugins']);
        $this->assertArrayHasKey('shypdr_refresh_sitewide', $GLOBALS['CRON']);
    }

    public function test_theme_switch_and_theme_update_queue_a_rebuild() {
        $this->site();
        $GLOBALS['CRON'] = [];
        do_action('switch_theme', 'New', null, null);
        $this->assertSame(['shypdr_rebuild_sitewide'], array_keys($GLOBALS['CRON']));
        $GLOBALS['CRON'] = [];
        do_action('upgrader_process_complete', null, ['type' => 'translation', 'action' => 'update']);
        $this->assertSame([], $GLOBALS['CRON']);
        do_action('upgrader_process_complete', null, ['type' => 'theme', 'action' => 'update']);
        $this->assertSame(['shypdr_rebuild_sitewide'], array_keys($GLOBALS['CRON']));
    }

    public function test_deactivation_removes_the_event() {
        $this->site();
        $GLOBALS['CRON'] = ['shypdr_refresh_sitewide' => 1];
        shypdr_deactivation_handler();
        $this->assertArrayNotHasKey('shypdr_refresh_sitewide', $GLOBALS['CRON']);
    }

    /* Settings page -------------------------------------------------------------- */

    public function test_settings_page_says_why_a_plugin_loads_everywhere() {
        $this->site();
        $GLOBALS['BLOCK_THEME'] = true;
        mkpost(50, 'wp_block', 'promo', '[products]');
        $GLOBALS['POSTS'][50]->post_title = 'Promo <script>x</script>';
        self::widget('block-2', ['content' => '<!-- wp:block {"ref":50} /-->']);
        $GLOBALS['BLOCK_FILES']['wp_template_part']['header'] = '<!-- wp:fluentform/form /-->[elementor_x]';
        $GLOBALS['BLOCK_FILES']['wp_template'] = ['index' => '<!-- wp:template-part {"slug":"header"} /-->', 'page' => '<!-- wp:template-part {"slug":"header"} /-->'];
        add_filter('shypdr_sitewide_plugins', static fn($list) => array_merge($list, ['learnpress']));
        shypdr_run_full_rebuild(true);

        ob_start();
        (new SHYPDR_Main())->render_settings_page();
        $html = ob_get_clean();
        $this->assertStringNotContainsString('<script>x', $html);
        $table = substr($html, strpos($html, 'shypdr-sitewide'));
        $table = substr($table, 0, strpos($table, '</table>'));
        $text = preg_replace('/\s+/', ' ', strip_tags(str_replace('<', ' <', $table)));
        $this->assertStringContainsString('Reusable block: Promo &lt;script&gt;x&lt;/script&gt; (in Widget: block-2)', $text);
        $this->assertSame(1, substr_count($text, 'Template part: header'), 'named once, not once per template');
        $this->assertStringContainsString('learnpress Added by code (shypdr_sitewide_plugins filter)', $text);
        $this->assertStringNotContainsString(' elementor ', $text, 'loads everywhere anyway');
    }

    public function test_settings_page_when_nothing_is_site_wide() {
        $this->site();
        $this->everywhere();
        ob_start();
        (new SHYPDR_Main())->render_settings_page();
        $this->assertStringContainsString('No plugin has to load on every page', ob_get_clean());
    }
}
