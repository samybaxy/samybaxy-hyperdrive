<?php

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
}
