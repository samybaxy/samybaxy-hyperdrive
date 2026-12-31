<?php

/** An add-on with several parents loads with the parent that makes it restrictable, not with one that always loads. */
final class AddonParentsTest extends UnitTestCase {

    private function build(array $extra = []) {
        $this->boot(array_merge(['elementor/elementor.php', 'jet-engine/jet-engine.php', 'seo-plugin/seo.php', 'woocommerce/woocommerce.php', 'jet-woo-builder/jet-woo-builder.php', 'jetformbuilder/jetformbuilder.php'], $extra));
        update_option('shypdr_enabled', 1);
        mkpost(1, 'page', 'listing');
        $GLOBALS['META'][1]['_elementor_data'] = el(['jet-listing-grid']);
        mkpost(2, 'page', 'bundle');
        $GLOBALS['META'][2]['_elementor_data'] = el(['jet-woo-products']);
        mkpost(3, 'page', 'about', 'plain');
        shypdr_run_full_rebuild(true);
        return $GLOBALS['OPT']['shypdr_mu_payload'];
    }

    private function loaded($uri, $payload, $version = '') {
        $loader = SHYPDR_TESTS_PLUGIN_ROOT . ($version ? "/tests/fixtures/loader-$version.php" : '/mu-loader/shypdr-mu-loader.php');
        return $this->request($uri, $payload, ['options' => ['active_plugins' => $GLOBALS['OPT']['active_plugins']]], $loader)['loaded'];
    }

    public function test_jetengine_page_does_not_bring_woocommerce_with_any_loader() {
        $payload = $this->build();
        foreach (['', '6.1.11', '6.1.10'] as $version) {
            $this->assertNotContains('woocommerce', $this->loaded('/listing/', $payload, $version), $version);
            $this->assertNotContains('jet-woo-builder', $this->loaded('/listing/', $payload, $version), $version);
            $this->assertContains('jet-engine', $this->loaded('/listing/', $payload, $version));
            foreach (['/bundle/', '/shop/', '/product/x/', '/cart/'] as $uri) {
                $this->assertContains('jet-woo-builder', $this->loaded($uri, $payload, $version), "$version $uri");
                $this->assertContains('woocommerce', $this->loaded($uri, $payload, $version), "$version $uri");
            }
        }
    }

    public function test_jetengine_still_brings_an_addon_that_has_no_other_parent() {
        $this->assertContains('jetformbuilder', $this->loaded('/listing/', $this->build()));
    }

    public function test_header_with_a_jetengine_widget_does_not_make_woocommerce_site_wide() {
        $this->boot();
        mkpost(100, 'elementor_library', 'header');
        $GLOBALS['META'][100] = ['_elementor_template_type' => 'header', '_elementor_data' => el(['jet-listing-grid'])];
        $payload = $this->build();
        $this->assertSame(['jet-engine'], $payload['sitewide']);
        foreach (['', '6.1.11', '6.1.10'] as $version) {
            $this->assertNotContains('woocommerce', $this->loaded('/about/', $payload, $version));
        }
    }

    public function test_addon_comes_with_jetengine_when_its_other_parent_is_never_restricted() {
        update_option('shypdr_manual_unrestricted', ['woocommerce']);
        $loaded = $this->loaded('/listing/', $this->build());
        $this->assertContains('jet-woo-builder', $loaded);
        $this->assertContains('woocommerce', $loaded);
    }

    /** Payloads of older versions do not tell a requirement from a mention, so nothing changes for them. */
    public function test_older_payload_is_read_as_before() {
        $payload = ['lookup' => ['listing' => ['jet-engine']]];
        $this->assertContains('jet-woo-builder', $this->request('/listing/', $payload)['loaded']);
    }

    /** JetEngine cannot list products without the plugin that registers them. */
    public function test_listing_of_products_brings_woocommerce() {
        $this->boot(['jet-engine/jet-engine.php', 'woocommerce/woocommerce.php']);
        mkpost(100, 'jet-engine', 'item');
        $GLOBALS['META'][100] = ['_listing_data' => ['source' => 'posts', 'post_type' => 'product', 'tax' => 'category'], '_elementor_data' => el(['jet-listing-dynamic-field'])];
        $GLOBALS['META'][1]['_elementor_data'] = json_encode([['elType' => 'widget', 'widgetType' => 'jet-listing-grid', 'settings' => ['lisitng_id' => '100'], 'elements' => []]]);
        mkpost(1, 'page', 'a');
        $GLOBALS['META'][2]['_elementor_data'] = json_encode([['elType' => 'widget', 'widgetType' => 'posts', 'settings' => ['posts_post_type' => 'product'], 'elements' => []]]);
        mkpost(2, 'page', 'b');
        $GLOBALS['META'][3]['_elementor_data'] = json_encode([['elType' => 'widget', 'widgetType' => 'jet-listing-grid', 'settings' => ['terms_tax' => 'product_cat'], 'elements' => []]]);
        mkpost(3, 'page', 'c');
        $GLOBALS['META'][4]['_elementor_data'] = json_encode([['elType' => 'widget', 'widgetType' => 'jet-listing-grid', 'settings' => ['title' => 'product', 'listing_post_type' => 'topic'], 'elements' => []]]);
        mkpost(4, 'page', 'd');
        shypdr_run_full_rebuild(true);
        $this->assertEqualsCanonicalizing(['jet-engine', 'woocommerce'], $this->lookup()['a']);
        $this->assertSame(['woocommerce'], $this->lookup()['b']);
        $this->assertEqualsCanonicalizing(['jet-engine', 'woocommerce'], $this->lookup()['c']);
        $this->assertSame(['jet-engine'], $this->lookup()['d']);
    }
}
