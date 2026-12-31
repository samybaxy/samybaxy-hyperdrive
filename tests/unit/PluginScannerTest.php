<?php

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

final class PluginScannerTest extends UnitTestCase {

    public function test_b04_rules_carry_query_keys_and_cookies() {
        $this->boot(['woocommerce/woocommerce.php', 'learnpress/learnpress.php', 'affiliate-wp/affiliate-wp.php']);
        $rules = SHYPDR_Plugin_Scanner::build_restriction_rules();
        foreach (['add-to-cart', 'download_file', 'remove_item', 'undo_item', 'order_again', 'pay_for_order'] as $key) {
            $this->assertContains($key, $rules['woocommerce']['query_keys']);
        }
        $this->assertSame(['woocommerce_items_in_cart'], $rules['woocommerce']['cookies']);
        $this->assertSame(['lp-ajax'], $rules['learnpress']['query_keys']);
        $this->assertSame(['ref'], $rules['affiliate-wp']['query_keys']);
    }

    public function test_b04_affiliate_referral_variable_comes_from_its_settings() {
        $this->boot(['affiliate-wp/affiliate-wp.php']);
        $GLOBALS['OPT']['affwp_settings'] = ['referral_var' => 'partner_id'];
        $this->assertContains('partner_id', SHYPDR_Plugin_Scanner::build_restriction_rules()['affiliate-wp']['query_keys']);
        $GLOBALS['OPT']['affwp_settings'] = 'garbage';
        $this->assertSame(['ref'], SHYPDR_Plugin_Scanner::build_restriction_rules()['affiliate-wp']['query_keys']);
    }

    public function test_payload_written_by_the_plugin_works_with_both_loaders() {
        $this->boot(['elementor/elementor.php', 'woocommerce/woocommerce.php', 'jet-woo-builder/jet-woo-builder.php', 'woocommerce-gateway-stripe/woocommerce-gateway-stripe.php', 'affiliate-wp/affiliate-wp.php', 'learnpress/learnpress.php']);
        update_option('shypdr_enabled', 1);
        $GLOBALS['OPT']['affwp_settings'] = ['referral_var' => 'partner_id'];
        mkpost(1, 'post', 'news', '[products]');
        shypdr_run_full_rebuild(true);
        $payload = $GLOBALS['OPT']['shypdr_mu_payload'];
        $old = SHYPDR_TESTS_PLUGIN_ROOT . '/tests/fixtures/loader-6.1.10.php';
        $this->assertRestrictableLoaded(self::WOO, $this->request('/news/', $payload, [], $old));
        $this->assertRestrictableLoaded(self::WOO, $this->request('/news/', $payload));
        $this->assertRestrictableLoaded(self::WOO, $this->request('/', $payload));
        $this->assertRestrictableLoaded(self::AFFILIATE, $this->request('/about/?partner_id=4', $payload));
    }

    /* B-08 ------------------------------------------------------------------ */

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_b08_rules_use_the_addresses_of_this_site() {
        eval('function wc_get_page_id($page) { return ["shop" => 11, "cart" => 12, "checkout" => -1, "myaccount" => 13][$page]; }
            function WC() { return (object) ["query" => new class { public function get_query_vars() { return ["orders" => "bestellungen", "downloads" => "", "view-order" => "bestellung"]; } }]; }');
        $this->boot(['woocommerce/woocommerce.php', 'learnpress/learnpress.php', 'elementor/elementor.php']);
        update_option('shypdr_enabled', 1);
        mkpost(10, 'page', 'laden');
        mkpost(11, 'page', 'alles', '', '2026-01-01 00:00:00', 10);
        mkpost(12, 'page', 'warenkorb');
        mkpost(13, 'page', 'mein-konto');
        $GLOBALS['OPT']['woocommerce_permalinks'] = ['product_base' => '/laden/%product_cat%', 'category_base' => 'warengruppe', 'tag_base' => 'магазин', 'attribute_base' => ''];
        $GLOBALS['POST_TYPE_ARGS'] = [
            'product'   => ['rewrite' => ['slug' => 'laden/%product_cat%'], 'has_archive' => 'laden/alles'],
            'lp_course' => ['rewrite' => ['slug' => 'kurse'], 'has_archive' => 'alle-kurse'],
        ];
        $GLOBALS['TAXONOMIES'] = ['product_cat' => [['product'], 'warengruppe'], 'course_category' => [['lp_course'], 'kursthema'], 'hidden' => [['lp_course'], '']];

        shypdr_run_full_rebuild(true);
        $payload = $GLOBALS['OPT']['shypdr_mu_payload'];
        $shop = $payload['rules']['woocommerce']['keywords'];
        foreach (['shop', 'my-account', 'laden', 'laden/alles', 'warenkorb', 'mein-konto', 'warengruppe', 'bestellungen', 'bestellung', rawurlencode('магазин'), strtolower(rawurlencode('магазин'))] as $word) {
            $this->assertContains($word, $shop);
        }
        $this->assertNotContains('', $shop);
        $courses = $payload['rules']['learnpress']['keywords'];
        $this->assertSame(['courses', 'kurse', 'alle-kurse', 'kursthema'], array_values(array_intersect($courses, ['courses', 'kurse', 'alle-kurse', 'kursthema'])));
        $this->assertNotContains('', $courses);

        $options = ['options' => ['active_plugins' => $GLOBALS['OPT']['active_plugins']]];
        foreach (['/warengruppe/hemden/', '/laden/hemden/blaues-hemd/', '/mein-konto/bestellungen/', '/warenkorb/', '/' . rawurlencode('магазин') . '/x/'] as $uri) {
            foreach ([null, SHYPDR_TESTS_PLUGIN_ROOT . '/tests/fixtures/loader-6.1.11.php'] as $loader) {
                $this->assertContains('woocommerce', $this->request($uri, $payload, $options, $loader)['loaded'], $uri);
            }
        }
        $this->assertContains('learnpress', $this->request('/kursthema/php/', $payload, $options)['loaded']);
        $this->assertNotContains('woocommerce', $this->request('/kursthema/php/', $payload, $options)['loaded']);
        $this->assertSame(['woocommerce', 'woocommerce-stripe-gateway'], $payload['lookup']['warenkorb']);
    }

    public function test_b08_rules_survive_missing_or_odd_settings() {
        $this->boot(['woocommerce/woocommerce.php']);
        $GLOBALS['OPT']['woocommerce_permalinks'] = 'garbage';
        $GLOBALS['POST_TYPE_ARGS']['product'] = ['rewrite' => true, 'has_archive' => true];
        $english = SHYPDR_Plugin_Scanner::build_restriction_rules()['woocommerce']['keywords'];
        $this->assertSame(['shop', 'product', 'products', 'cart', 'checkout', 'my-account', 'order-received', 'order-pay'], $english);
        $GLOBALS['OPT']['woocommerce_permalinks'] = ['category_base' => '/', 'tag_base' => ['x'], 'product_base' => '%product_cat%'];
        $this->assertSame($english, SHYPDR_Plugin_Scanner::build_restriction_rules()['woocommerce']['keywords']);
    }

    public function test_b08_changed_addresses_queue_a_rebuild() {
        foreach (['woocommerce_permalinks', 'woocommerce_shop_page_id', 'woocommerce_myaccount_orders_endpoint', 'affwp_settings', 'permalink_structure'] as $option) {
            $this->setUp();
            $this->boot();
            $GLOBALS['OPT']['shypdr_enabled'] = 1;
            update_option('woocommerce_currency', 'EUR');
            $this->assertSame([], $GLOBALS['CRON']);
            update_option($option, 'new');
            $this->assertArrayHasKey('shypdr_deferred_rebuild', $GLOBALS['CRON'], $option);
        }
    }

    /* B-09 ------------------------------------------------------------------ */

    public function test_b09_payload_holds_the_home_folder() {
        $this->boot();
        foreach (['http://example.test' => '', 'http://example.test/' => '', 'http://example.test/blog' => 'blog', 'https://example.test/a/b/' => 'a/b'] as $home => $expected) {
            update_option('home', $home);
            SHYPDR_Requirements_Cache::write_mu_payload();
            $this->assertSame($expected, $GLOBALS['OPT']['shypdr_mu_payload']['home']);
        }
    }
}
