<?php

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/** Baseline: admin-side behaviour that was already correct in 6.1.10 and must stay. */
#[Group('baseline')]
final class BaselineTest extends UnitTestCase {

    public function test_first_save_is_indexed_by_slug_id_and_path() {
        $this->boot();
        mkpost(1, 'page', 'services');
        $this->save(mkpost(2, 'page', 'offers', '[products]', '2026-01-01 00:00:00', 1));
        foreach (['offers', 'id:2', 'path:services/offers'] as $key) {
            $this->assertSame(['woocommerce'], $this->lookup()[$key]);
        }
    }

    public function test_drafts_revisions_and_private_types_are_not_indexed() {
        $this->boot();
        $GLOBALS['POST_TYPES_PRIVATE'] = ['shop_order'];
        $this->save(mkpost(1, 'page', 'draft', '[products]', '2026-01-01 00:00:00', 0, 'draft'));
        $this->save(mkpost(2, 'revision', '1-revision-v1', '[products]', '2026-01-01 00:00:00', 1));
        $this->save(mkpost(3, 'shop_order', 'order-3', ''));
        $this->assertSame([], $this->lookup());
    }

    public function test_deleting_an_indexed_post_removes_its_entries() {
        $this->boot();
        mkpost(1, 'page', 'services');
        $this->save(mkpost(2, 'page', 'offers', '[products]', '2026-01-01 00:00:00', 1));
        SHYPDR_Requirements_Cache::remove_post_requirements(2);
        $this->assertArrayNotHasKey('offers', $this->lookup());
        $this->assertArrayNotHasKey('id:2', $this->lookup());
    }

    public function test_every_source_option_change_reaches_the_payload() {
        $this->boot();
        update_option('shypdr_enabled', 1);
        update_option('shypdr_last_rebuild_at', time()); // without an index nothing is restrictable
        update_option('shypdr_restrictable_plugins', ['woocommerce']);
        update_option('shypdr_url_requirements', ['landing' => ['woocommerce']]);
        $payload = $GLOBALS['OPT']['shypdr_mu_payload'];
        $this->assertTrue($payload['enabled']);
        $this->assertSame(['woocommerce'], $payload['restrictable']);
        $this->assertSame(['landing' => ['woocommerce']], $payload['lookup']);
        $this->assertTrue($GLOBALS['OPT_AUTOLOAD']['shypdr_mu_payload']);
    }

    public function test_full_rebuild_builds_every_data_source() {
        $this->boot(['woocommerce/woocommerce.php', 'shop-addon/shop-addon.php', 'elementor/elementor.php']);
        update_option('shypdr_enabled', 1);
        mkpost(1, 'page', 'landing', '[products]');
        mkpost(2, 'page', 'about', 'plain text');
        mkpost(3, 'elementor_library', 'site-header');
        $GLOBALS['META'][3] = ['_elementor_template_type' => 'header', '_elementor_conditions' => ['include/general'], '_elementor_data' => el(['woocommerce-menu-cart'])];
        shypdr_run_full_rebuild(true);
        $payload = $GLOBALS['OPT']['shypdr_mu_payload'];
        $this->assertEqualsCanonicalizing(['woocommerce', 'shop-addon'], $payload['restrictable']);
        $this->assertSame(['woocommerce'], $payload['sitewide']);
        $this->assertSame(['woocommerce'], $payload['lookup']['landing']);
        $this->assertContains('shop', $payload['rules']['woocommerce']['keywords']);
        $this->assertFalse(SHYPDR_Requirements_Cache::is_payload_stale());
    }

    public function test_known_widgets_blocks_and_shortcodes_are_mapped() {
        $this->boot(['woocommerce/woocommerce.php', 'jet-woo-builder/jet-woo-builder.php']);
        $GLOBALS['META'][1]['_elementor_data'] = el(['woocommerce-products', 'jet-single-title', 'heading']);
        $this->assertSame(['woocommerce', 'jet-woo-builder'], SHYPDR_Content_Analyzer::detect_elementor_widgets(1));
        $this->assertSame(['woocommerce'], SHYPDR_Content_Analyzer::detect_gutenberg_blocks('<!-- wp:woocommerce/cart --><!-- wp:paragraph -->'));
        $this->assertSame(['woocommerce'], SHYPDR_Content_Analyzer::detect_shortcodes('[products limit="4"]'));
    }

    public function test_plugin_change_queues_one_rebuild() {
        $this->boot();
        do_action('activated_plugin', 'x/x.php', false);
        $this->assertArrayHasKey('shypdr_deferred_rebuild', $GLOBALS['CRON']);
    }

    public function test_installing_and_removing_the_mu_loader() {
        $this->boot();
        $file = WPMU_PLUGIN_DIR . '/shypdr-mu-loader.php';
        $this->assertFalse(shypdr_is_mu_loader_active());
        $this->assertTrue(shypdr_install_mu_loader());
        $this->assertFileEquals(SHYPDR_TESTS_PLUGIN_ROOT . '/mu-loader/shypdr-mu-loader.php', $file);
        $this->assertTrue(shypdr_is_mu_loader_active());
        shypdr_uninstall_mu_loader();
        $this->assertFileDoesNotExist($file);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_settings_page_renders_when_the_loader_is_running() {
        define('SHYPDR_MU_LOADER_ACTIVE', true);
        define('SHYPDR_MU_LOADER_VERSION', '6.1.10');
        $this->boot();
        ob_start();
        (new SHYPDR_Main())->render_settings_page();
        $this->assertStringContainsString('Active (v6.1.10)', ob_get_clean());
    }
}
