<?php

/** B-18, B-19: which plugins may be restricted at all. */
final class RestrictableSetTest extends UnitTestCase {

    private function restrictable(array $active) {
        $this->boot(array_map(static function ($slug) {
            return $slug . '/' . basename(glob(WP_PLUGIN_DIR . "/$slug/*.php")[0]);
        }, $active));
        SHYPDR_Dependency_Detector::rebuild_dependency_map();
        return SHYPDR_Plugin_Scanner::build_restrictable_set();
    }

    /* B-18 ------------------------------------------------------------------ */

    public function test_b18_optional_hook_does_not_make_a_plugin_restrictable() {
        $this->assertSame(['woocommerce'], $this->restrictable(['woocommerce', 'cookie-banner']));
    }

    public function test_b18_declared_and_named_dependencies_still_do() {
        $this->assertEqualsCanonicalizing(
            ['woocommerce', 'shop-addon', 'woocommerce-gateway-stripe', 'jet-woo-builder'],
            $this->restrictable(['woocommerce', 'shop-addon', 'woocommerce-gateway-stripe', 'jet-woo-builder', 'cookie-banner'])
        );
    }

    public function test_b18_mentions_are_kept_apart_from_requirements() {
        $this->restrictable(['woocommerce', 'learnpress', 'learnpress-woo-bridge']);
        $entry = SHYPDR_Dependency_Detector::get_dependency_map()['learnpress-woo-bridge'];
        $this->assertSame(['learnpress'], $entry['depends_on']);
        $this->assertSame(['woocommerce'], $entry['mentions']);

        update_option('shypdr_enabled', 1);
        $entry = $GLOBALS['OPT']['shypdr_mu_payload']['dep_map']['learnpress-woo-bridge'];
        $this->assertEqualsCanonicalizing(['learnpress', 'woocommerce'], $entry['depends_on'], 'Older loaders read this member');
        $this->assertSame(['learnpress'], $entry['requires']);
    }

    /* B-19 ------------------------------------------------------------------ */

    private function tab(array $post = []) {
        $_POST = $post;
        ob_start();
        try {
            (new SHYPDR_Main())->render_essential_plugins_page();
        } finally {
            $html = ob_get_clean();
            $_POST = [];
        }
        return $html;
    }

    public function test_b19_essential_plugin_and_what_it_requires_are_not_restrictable() {
        $all = ['woocommerce', 'shop-addon', 'jet-woo-builder', 'learnpress'];
        $GLOBALS['OPT']['shypdr_essential_plugins'] = ['woocommerce'];
        $this->assertEqualsCanonicalizing(['shop-addon', 'jet-woo-builder', 'learnpress'], $this->restrictable($all));
        $GLOBALS['OPT']['shypdr_essential_plugins'] = ['jet-woo-builder'];
        $this->assertEqualsCanonicalizing(['shop-addon', 'learnpress'], $this->restrictable($all));
        $GLOBALS['OPT']['shypdr_essential_plugins'] = 'garbage';
        $this->assertCount(4, $this->restrictable($all));
    }

    public function test_b19_entries_the_old_scan_ticked_by_itself_are_not_taken_for_a_choice() {
        $all = ['woocommerce', 'shop-addon', 'learnpress'];
        $GLOBALS['OPT']['shypdr_essential_plugins'] = ['shop-addon', 'learnpress'];
        $GLOBALS['OPT']['shypdr_plugin_analysis'] = ['critical' => [['slug' => 'shop-addon', 'score' => 85]], 'conditional' => [], 'optional' => []];
        // shop-addon requires WooCommerce, so honouring it would switch filtering off for the shop everywhere.
        $this->assertEqualsCanonicalizing(['woocommerce', 'shop-addon'], $this->restrictable($all));
        SHYPDR_Plugin_Scanner::rebuild_restrictable_data();
        $this->assertStringContainsString('ticked by an earlier automatic scan', $this->tab());

        // Saved on the tab: from now on it is a choice.
        $this->tab(['shypdr_save_essential' => '1', 'shypdr_essential_nonce' => 'nonce', 'shypdr_essential' => ['shop-addon']]);
        $this->assertSame(['shop-addon'], $GLOBALS['OPT']['shypdr_essential_plugins']);
        $this->assertSame(['learnpress'], $GLOBALS['OPT']['shypdr_restrictable_plugins']);
        $this->assertStringNotContainsString('ticked by an earlier automatic scan', $this->tab());
    }

    public function test_b19_without_a_stored_analysis_the_score_decides() {
        $this->boot(['elementor/elementor.php', 'learnpress/learnpress.php']);
        $GLOBALS['OPT']['shypdr_essential_plugins'] = ['elementor', 'learnpress', 'not-installed'];
        $this->assertSame(['learnpress', 'not-installed'], SHYPDR_Plugin_Scanner::get_essential_plugins());
    }

    public function test_b19_saving_the_tab_reaches_the_loader() {
        $this->boot(['elementor/elementor.php', 'woocommerce/woocommerce.php', 'learnpress/learnpress.php']);
        update_option('shypdr_enabled', 1);
        shypdr_run_full_rebuild(true);
        $html = $this->tab();
        $this->assertStringContainsString('value="woocommerce"', $html);
        $this->assertStringNotContainsString('value="elementor"', $html, 'Never restricted, so there is nothing to choose');

        $GLOBALS['OPT']['shypdr_essential_plugins'] = ['some-other-plugin'];
        $this->tab(['shypdr_save_essential' => '1', 'shypdr_essential_nonce' => 'nonce', 'shypdr_essential' => ['woocommerce', '<script>', ['x']]]);
        $this->assertSame(['some-other-plugin', 'woocommerce'], $GLOBALS['OPT']['shypdr_essential_plugins']);
        $this->assertSame(['learnpress'], $GLOBALS['OPT']['shypdr_mu_payload']['restrictable']);

        $this->tab(['shypdr_save_essential' => '1', 'shypdr_essential_nonce' => 'nonce', 'shypdr_essential' => 'text']);
        $this->assertEqualsCanonicalizing(['woocommerce', 'learnpress'], $GLOBALS['OPT']['shypdr_mu_payload']['restrictable']);
    }

    public function test_b19_rescan_does_not_overwrite_the_choice() {
        $this->boot(['elementor/elementor.php', 'woocommerce/woocommerce.php', 'learnpress/learnpress.php']);
        $GLOBALS['OPT']['shypdr_essential_plugins'] = ['learnpress'];
        $this->tab(['shypdr_rescan' => '1', 'shypdr_rescan_nonce' => 'nonce']);
        $this->assertSame(['learnpress'], $GLOBALS['OPT']['shypdr_essential_plugins']);
        $this->assertSame(['woocommerce'], $GLOBALS['OPT']['shypdr_restrictable_plugins']);
    }

    public function test_b19_tab_checks_nonce_and_capability() {
        $this->boot();
        foreach (['shypdr_save_essential', 'shypdr_rescan'] as $button) {
            try {
                $this->tab([$button => '1', 'shypdr_essential' => ['woocommerce']]);
                $this->fail('No nonce check');
            } catch (ShypdrTestDie $e) {
                $this->assertArrayNotHasKey('shypdr_essential_plugins', $GLOBALS['OPT']);
            }
        }
        $GLOBALS['CAN'] = false;
        $this->expectException(ShypdrTestDie::class);
        $this->tab();
    }

    public function test_b19_tab_does_no_work_while_the_data_is_missing() {
        $this->boot();
        $this->assertStringContainsString('Scan pending', $this->tab());
        $this->assertArrayNotHasKey('shypdr_dependency_map', $GLOBALS['OPT']);
        $this->assertArrayHasKey('shypdr_deferred_rebuild', $GLOBALS['CRON']);
    }

    public function test_dependencies_added_by_filter_reach_the_payload() {
        // The scanner already used them to restrict the add-on; the loader has to know when to load it.
        $this->boot(['woocommerce/woocommerce.php', 'seo-plugin/seo.php']);
        add_filter('shypdr_dependency_map', static function ($map) {
            $map['seo-plugin'] = ['depends_on' => ['woocommerce'], 'plugins_depending' => []];
            return $map;
        });
        shypdr_run_full_rebuild(true);
        $payload = $GLOBALS['OPT']['shypdr_mu_payload'];
        $this->assertContains('seo-plugin', $payload['restrictable']);
        $this->assertSame(['woocommerce'], $payload['dep_map']['seo-plugin']['depends_on']);
    }
}
