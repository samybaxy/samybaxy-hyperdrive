<?php

use PHPUnit\Framework\Attributes\DataProvider;

/** B-21, B-22, B-23: what the analyzer finds and where it applies. */
final class TemplateDetectionTest extends UnitTestCase {

    private function template($id, $widgets, $conditions = '', $type = 'section', $post_type = 'elementor_library') {
        mkpost($id, $post_type, "tpl-$id");
        $GLOBALS['META'][$id] = ['_elementor_template_type' => $type, '_elementor_data' => el($widgets)];
        if ($conditions !== '') {
            $GLOBALS['META'][$id]['_elementor_conditions'] = $conditions;
        }
    }

    /** URL keys that ended up needing WooCommerce (templates' own previews aside), or 'everywhere'. */
    private function build() {
        shypdr_run_full_rebuild(true);
        if (in_array('woocommerce', $GLOBALS['OPT']['shypdr_sitewide_plugins'], true)) {
            return 'everywhere';
        }
        $keys = [];
        foreach ($this->lookup() as $key => $plugins) {
            if (in_array('woocommerce', $plugins, true) && strpos($key, 'id:') !== 0 && strpos($key, 'tpl-') !== 0 && !in_array($key, ['shop', 'cart', 'checkout', 'my-account', 'product-category', 'product-tag'], true)) {
                $keys[] = $key;
            }
        }
        sort($keys);
        return $keys;
    }

    private function site() {
        $this->boot(['elementor/elementor.php', 'woocommerce/woocommerce.php', 'learnpress/learnpress.php']);
        mkpost(1, 'page', 'about', 'plain');
        mkpost(2, 'page', 'team', 'plain');
        mkpost(3, 'post', 'news', 'plain');
        mkpost(4, 'lp_course', 'php', 'plain');
    }

    /* B-21 ------------------------------------------------------------------ */

    #[DataProvider('conditions')]
    public function test_b21_conditions($conditions, $type, $expected) {
        $this->site();
        $this->template(100, ['woocommerce-products'], $conditions, $type);
        $this->assertSame($expected, $this->build());
    }

    public static function conditions() {
        return [
            'saved section, no conditions'   => ['', 'section', []],
            'single without conditions'      => ['', 'single', []],
            'header without conditions'      => ['', 'header', 'everywhere'],
            'footer'                         => [['include/singular/page'], 'footer', 'everywhere'],
            'everything'                     => [['include/general'], 'popup', 'everywhere'],
            'pages'                          => [['include/singular/page'], 'single-page', ['about', 'team']],
            'one page'                       => [['include/singular/page/2'], 'single-page', ['team']],
            'courses'                        => [['include/singular/lp_course'], 'single', ['php']],
            'all singular'                   => [['include/singular'], 'single', ['about', 'front:', 'news', 'php', 'team']],
            'posts in a category'            => [['include/singular/in_category/7'], 'single', ['front:', 'news']],
            'children of a page'             => [['include/singular/child_of/2'], 'single', ['about', 'team']],
            'by author, cannot be told'      => [['include/singular/by_author/3'], 'single', ['about', 'front:', 'news', 'php', 'team']],
            'an exclusion alone'             => [['exclude/singular/page'], 'single', []],
            'exclusion loads more, not less' => [['include/singular/page', 'exclude/singular/page/2'], 'single', ['about', 'team']],
            'front page'                     => [['include/singular/front_page'], 'single', ['front:']],
            'product archive'                => [['include/product_archive'], 'product-archive', []],
            'any archive, URL unknown'       => [['include/archive'], 'archive', 'everywhere'],
            'category archive'               => [['include/archive/category/3'], 'archive', 'everywhere'],
            'not-found page, any URL'        => [['include/singular/not_found404'], 'error-404', 'everywhere'],
            'unknown group'                  => [['include/something_new/x'], 'single', 'everywhere'],
            'unknown format, contains type'  => [[['group' => 'singular', 'args' => 'page']], 'single', ['about', 'team']],
        ];
    }

    public function test_b21_product_archive_template_reaches_shop_and_category_urls() {
        $this->boot(['woocommerce/woocommerce.php', 'fluentform/fluentform.php']);
        $GLOBALS['TAXONOMIES']['product_cat'] = [['product'], 'warengruppe'];
        $this->template(100, ['fluent-form-widget'], ['include/product_archive'], 'product-archive');
        mkpost(1, 'product', 'shirt');
        $this->build();
        foreach (['shop', 'warengruppe', 'product-category', 'product-tag'] as $key) {
            $this->assertContains('fluentform', $this->lookup()[$key]);
        }
        $this->assertNotContains('fluentform', $this->lookup()['shirt']);
        $this->assertNotContains('fluentform', $GLOBALS['OPT']['shypdr_sitewide_plugins']);
    }

    public function test_b21_single_templates_apply_everywhere_when_urls_do_not_carry_the_slug() {
        $this->site();
        $GLOBALS['OPT']['permalink_structure'] = '/archives/%post_id%';
        $this->template(100, ['woocommerce-products'], ['include/singular/post'], 'single');
        $this->assertSame('everywhere', $this->build());
    }

    #[DataProvider('references')]
    public function test_b21_referenced_template_counts_for_the_page($content, $elementor) {
        $this->site();
        $this->template(101, ['woocommerce-products']);
        $GLOBALS['POSTS'][1]->post_content = $content;
        if ($elementor) {
            $GLOBALS['META'][1]['_elementor_data'] = json_encode($elementor);
        }
        $this->assertSame(['about'], $this->build());
    }

    public static function references() {
        $widget = static fn($type, $settings, $more = []) => [['id' => 'a1b2c3d', 'elType' => 'section', 'settings' => [], 'elements' => [['id' => '9f', 'elType' => 'widget', 'widgetType' => $type, 'settings' => $settings, 'elements' => []] + $more]]];
        return [
            'shortcode'            => ['[elementor-template id="101"]', null],
            'shortcode, no quotes' => ['x [elementor-template id=101] y', null],
            'other shortcode'      => ['[INSERT_ELEMENTOR id="101"]', null],
            'template widget'      => ['', $widget('template', ['template_id' => '101'])],
            'integer id'           => ['', $widget('template', ['template_id' => 101])],
            'global widget'        => ['', $widget('global', [], ['templateID' => 101])],
            'repeater (tabs)'      => ['', $widget('jet-tabs', ['tabs' => [['item_template_id' => '101']]])],
            'listing grid'         => ['', $widget('jet-listing-grid', ['lisitng_id' => '101'])],
            'shortcode widget'     => ['', $widget('shortcode', ['shortcode' => '[elementor-template id="101"]'])],
            'popup link'           => ['', $widget('button', ['__dynamic__' => ['link' => '[elementor-tag id="x1" name="popup" settings="%7B%22popup%22%3A%22101%22%7D"]']])],
            'block attribute'      => ['<!-- wp:jet-engine/listing-grid {"lisitng_id":"101","columns":3} /-->', null],
        ];
    }

    public function test_b21_references_are_followed_through_templates_and_end() {
        $this->site();
        $this->template(101, ['woocommerce-products']);
        $this->template(102, ['heading']);
        $GLOBALS['POSTS'][102]->post_content = '[elementor-template id="101"][elementor-template id="103"]';
        $this->template(103, ['heading']);
        $GLOBALS['POSTS'][103]->post_content = '[elementor-template id="102"]';
        $GLOBALS['POSTS'][1]->post_content = '[elementor-template id="103"]';
        $GLOBALS['POSTS'][2]->post_content = '[elementor-template id="102"]';
        $this->assertSame(['about', 'team'], $this->build());
    }

    public function test_b21_a_size_is_not_a_reference() {
        $this->site();
        $this->template(101, ['woocommerce-products']);
        $GLOBALS['META'][1]['_elementor_data'] = json_encode([['elType' => 'widget', 'widgetType' => 'heading', 'settings' => ['gap' => ['size' => 101, 'unit' => 'px'], '_padding' => ['top' => '101']], 'elements' => []]]);
        $this->assertSame([], $this->build());
    }

    #[DataProvider('siteWideReferences')]
    public function test_b21_template_placed_outside_the_content_loads_everywhere(callable $place) {
        $this->site();
        $this->template(101, ['woocommerce-products']);
        $place();
        $this->assertSame('everywhere', $this->build());
    }

    public static function siteWideReferences() {
        return [
            'sidebar widget'      => [static function () { $GLOBALS['OPT']['sidebars_widgets'] = ['footer' => ['elementor-library-2']]; $GLOBALS['OPT']['widget_elementor-library'] = [2 => ['title' => '', 'template_id' => '101'], '_multiwidget' => 1]; }],
            'text widget'         => [static function () { $GLOBALS['OPT']['sidebars_widgets'] = ['footer' => ['text-2']]; $GLOBALS['OPT']['widget_text'] = [2 => ['text' => '[elementor-template id="101"]']]; }],
            'block widget'        => [static function () { $GLOBALS['OPT']['sidebars_widgets'] = ['footer' => ['block-2']]; $GLOBALS['OPT']['widget_block'] = [2 => ['content' => '<!-- wp:shortcode -->[elementor-template id="101"]<!-- /wp:shortcode -->']]; }],
            'theme setting'       => [static function () { $GLOBALS['OPT']['theme_mods_test-theme'] = ['footer_template' => '101']; }],
            'mega menu item'      => [static function () { mkpost(60, 'nav_menu_item', 'item'); $GLOBALS['META'][60] = ['_menu_item_type' => 'custom', 'mega_settings' => ['template' => '101']]; }],
            'block theme part'    => [static function () { mkpost(61, 'wp_template_part', 'footer', '[elementor-template id="101"]'); }],
        ];
    }

    public function test_b21_jet_templates() {
        $this->site();
        // A listing item is only shown by a widget that names it.
        $this->template(101, ['woocommerce-products'], '', 'x', 'jet-engine');
        $this->assertSame([], $this->build());
        // Where a JetThemeCore template without readable conditions is shown cannot be told, so it still counts everywhere.
        $this->template(102, ['woocommerce-products'], '', 'x', 'jet-theme-core');
        $this->assertSame(['about', 'front:', 'news', 'php', 'team'], $this->build());
    }

    public function test_b21_changing_a_template_refreshes_the_pages_that_use_it() {
        $this->site();
        $this->template(101, ['heading']);
        $GLOBALS['POSTS'][1]->post_content = '[elementor-template id="101"]';
        $this->assertSame([], $this->build());
        $GLOBALS['META'][101]['_elementor_data'] = el(['woocommerce-products']);
        $this->save($GLOBALS['POSTS'][101]);
        $this->assertArrayHasKey('shypdr_rebuild_sitewide', $GLOBALS['CRON']);
        shypdr_run_sitewide_rebuild();
        $this->assertContains('woocommerce', $this->lookup()['about']);
    }

    /** B-21 stops loading everything by accident, so a shortcode typed into a widget has to be seen. */
    public function test_shortcode_inside_an_elementor_widget() {
        $this->site();
        $GLOBALS['META'][1]['_elementor_data'] = json_encode([['elType' => 'widget', 'widgetType' => 'shortcode', 'settings' => ['shortcode' => '[products limit="3"]'], 'elements' => []]]);
        $this->assertSame(['about'], $this->build());
    }

    /* B-22 ------------------------------------------------------------------ */

    #[DataProvider('widgets')]
    public function test_b22_widget_names($widget, $plugin) {
        $this->boot(['woocommerce/woocommerce.php', 'jet-woo-builder/jet-woo-builder.php', 'jet-woo-product-gallery/jet-woo-product-gallery.php']);
        $GLOBALS['META'][1]['_elementor_data'] = el([$widget]);
        $found = SHYPDR_Content_Analyzer::detect_elementor_widgets(1);
        $plugin === null ? $this->assertSame([], $found) : $this->assertContains($plugin, $found);
    }

    public static function widgets() {
        $cases = [
            'jet-woo-products' => 'jet-woo-builder', 'jet-woo-categories' => 'jet-woo-builder', 'wc-archive-products' => 'woocommerce', 'jet-single-title' => 'jet-woo-builder',
            'jet-woo' => 'jet-woo-builder', 'jet-myaccount-orders' => 'jet-woo-builder', 'jet-thankyou-order' => 'jet-woo-builder', 'jet-cart-table' => 'jet-woo-builder',
            'woocommerce-something-new' => 'woocommerce', 'Woocommerce-Products' => 'woocommerce', 'jet-woo-product-gallery-grid' => 'jet-woo-product-gallery',
            'fluentcrm' => 'fluent-crm', 'jet-popup-x' => 'jet-popup', 'jet-smart-filters-range' => 'jet-smart-filters', 'heading' => null, 'video' => null,
        ];
        return array_combine(array_keys($cases), array_map(static fn($w, $p) => [$w, $p], array_keys($cases), $cases));
    }

    /* B-23 ------------------------------------------------------------------ */

    public function test_b23_same_slug_merges_in_a_rebuild() {
        foreach ([[1, 2], [2, 1]] as [$a, $b]) {
            $this->setUp();
            $this->boot();
            mkpost($a, 'page', 'offers', '[products]');
            mkpost($b, 'post', 'offers', '[fluentform id="1"]');
            mkpost(3, 'portfolio', 'offers', 'plain');
            SHYPDR_Requirements_Cache::rebuild_lookup_table();
            $this->assertEqualsCanonicalizing(['woocommerce', 'fluentform'], $this->lookup()['offers']);
            $this->assertSame(['woocommerce'], $this->lookup()["id:$a"]);
        }
    }

    public function test_b23_two_posts_with_one_slug_and_equal_needs() {
        $this->boot();
        $this->save(mkpost(1, 'page', 'offers', '[products]'));
        $twin = mkpost(2, 'portfolio', 'offers', '[products]');
        $this->save($twin);
        do_action('delete_post', 2, $twin);
        $this->assertSame(['woocommerce'], $this->lookup()['offers']);

        $twin->post_content = 'plain';
        $this->save($twin);
        $this->assertSame(['woocommerce'], $this->lookup()['offers']);
        unset($GLOBALS['POSTS'][2]);

        $GLOBALS['POSTS'][1]->post_content = 'plain';
        $this->save($GLOBALS['POSTS'][1]);
        $this->assertSame([], $this->lookup()['offers']);
    }

    public function test_b23_another_post_that_is_not_in_the_index_is_looked_at() {
        $this->boot();
        mkpost(1, 'page', 'offers', '[products]');
        $twin = mkpost(2, 'portfolio', 'offers', 'plain');
        $this->save($twin);
        $this->assertSame(['woocommerce'], $this->lookup()['offers']);
    }
}
