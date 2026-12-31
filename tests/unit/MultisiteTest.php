<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/** B-02 and S-02: the plugin on a multisite network. The loader's part is in MultisiteLoaderTest. */
final class MultisiteTest extends UnitTestCase {

    private function site() {
        $GLOBALS['MULTISITE'] = true;
        $GLOBALS['NETWORK_OPT']['active_sitewide_plugins'] = ['woocommerce/woocommerce.php' => 11, 'jet-engine/jet-engine.php' => 12];
        $this->boot(['jet-woo-builder/jet-woo-builder.php', 'fluentform/fluentform.php']);
        update_option('shypdr_enabled', 1);
        mkpost(1, 'page', 'offers', '[products]');
    }

    private function loader() {
        return WPMU_PLUGIN_DIR . '/shypdr-mu-loader.php';
    }

    /* The network's plugins count like the site's ------------------------------ */

    public function test_network_plugins_are_scanned_mapped_and_indexed() {
        $this->site();
        shypdr_run_full_rebuild(true);
        $this->assertEqualsCanonicalizing(['woocommerce', 'jet-woo-builder', 'fluentform'], $GLOBALS['OPT']['shypdr_restrictable_plugins']);
        $this->assertContains('woocommerce', $GLOBALS['OPT']['shypdr_dependency_map']['jet-woo-builder']['depends_on']);
        $this->assertArrayHasKey('woocommerce', $GLOBALS['OPT']['shypdr_restriction_rules']);
        $this->assertSame(['woocommerce'], $this->lookup()['offers']);
        $this->assertContains('woocommerce', $this->written()['slugs']);

        ob_start();
        (new SHYPDR_Main())->render_essential_plugins_page();
        $this->assertStringContainsString('value="woocommerce"', ob_get_clean());
    }

    public function test_network_activation_marks_the_index_as_outdated() {
        $this->site();
        shypdr_run_full_rebuild(true);
        $hash = $GLOBALS['OPT']['shypdr_mu_payload']['network'];
        $this->assertSame(SHYPDR_Active_Plugins::get_network_hash(), $hash);
        $GLOBALS['CRON'] = [];
        shypdr_follow_network_plugins();
        $this->assertSame([], $GLOBALS['CRON']);

        $GLOBALS['NETWORK_OPT']['active_sitewide_plugins']['woocommerce/woocommerce.php'] = 99; // switched off and on again
        shypdr_follow_network_plugins();
        $this->assertArrayHasKey('shypdr_deferred_rebuild', $GLOBALS['CRON']);
        update_option('shypdr_sitewide_plugins', ['x']);
        $this->assertSame($hash, $GLOBALS['OPT']['shypdr_mu_payload']['network'], 'writing the payload does not make the index newer');
        shypdr_run_full_rebuild(true);
        $this->assertNotSame($hash, $GLOBALS['OPT']['shypdr_mu_payload']['network']);
    }

    public function test_payload_of_a_single_site_has_no_network_entry() {
        $this->boot();
        update_option('shypdr_enabled', 1);
        $this->assertArrayNotHasKey('network', $GLOBALS['OPT']['shypdr_mu_payload']);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_loader_that_would_filter_a_network_unasked_gets_nothing_to_restrict() {
        define('SHYPDR_MU_LOADER_VERSION', '6.1.10');
        $this->site();
        shypdr_run_full_rebuild(true);
        $this->assertSame([], $GLOBALS['OPT']['shypdr_mu_payload']['restrictable']);
    }

    /* The MU-loader file --------------------------------------------------------- */

    public function test_only_network_administrators_install_the_loader() {
        $this->site();
        $GLOBALS['CAN'] = ['manage_network_plugins', 'activate_plugins'];
        shypdr_activation_handler();
        shypdr_check_version_upgrade();
        shypdr_first_time_setup();
        $this->assertFileDoesNotExist($this->loader());
        $_GET = ['shypdr_install_mu' => '1', '_wpnonce' => 'nonce'];
        try {
            shypdr_handle_mu_install();
            $this->fail('Installed');
        } catch (ShypdrTestDie $e) {
            $this->assertSame('Access denied', $e->getMessage());
        }
        ob_start();
        shypdr_admin_notices();
        $html = ob_get_clean();
        $this->assertStringContainsString('ask an administrator of the network', $html);
        $this->assertStringNotContainsString('shypdr_install_mu=1', $html);

        $GLOBALS['CAN'] = true;
        shypdr_activation_handler();
        $this->assertFileExists($this->loader());
        $GLOBALS['CAN'] = ['manage_network_plugins'];
        file_put_contents($this->loader(), 'old');
        $GLOBALS['OPT']['shypdr_version'] = '6.0.0';
        shypdr_check_version_upgrade();
        $this->assertNotSame('old', file_get_contents($this->loader()), 'an installed one is kept up to date');
    }

    public function test_deactivation_on_one_site_leaves_the_loader_and_the_other_sites_alone() {
        $this->site();
        shypdr_install_mu_loader();
        shypdr_run_full_rebuild(true);
        $GLOBALS['SITES'][2] = ['OPT' => ['shypdr_mu_payload' => ['x']], 'CRON' => ['shypdr_periodic_rebuild' => 1]];
        shypdr_deactivation_handler(false);
        $this->assertFileExists($this->loader());
        $this->assertArrayNotHasKey('shypdr_mu_payload', $GLOBALS['OPT']);
        $this->assertSame(['x'], $GLOBALS['SITES'][2]['OPT']['shypdr_mu_payload']);
    }

    #[DataProvider('networks')]
    public function test_network_deactivation($prepare, $file_is_removed) {
        $this->site();
        $GLOBALS['OPT']['active_plugins'] = ['fluentform/fluentform.php'];
        shypdr_install_mu_loader();
        for ($id = 2; $id <= 150; $id++) {
            $GLOBALS['SITES'][$id] = ['OPT' => ['active_plugins' => [], 'shypdr_mu_payload' => ['x'], 'shypdr_enabled' => 1], 'CRON' => ['shypdr_periodic_rebuild' => 1, 'other' => 1]];
        }
        $prepare();
        shypdr_deactivation_handler(true);
        $this->assertSame($file_is_removed, !file_exists($this->loader()));
        $this->assertSame(1, get_current_blog_id());
        if ($file_is_removed) {
            $this->assertSame(['other' => 1], $GLOBALS['SITES'][150]['CRON']);
            $this->assertSame(['active_plugins', 'shypdr_enabled'], array_keys($GLOBALS['SITES'][150]['OPT']));
        }
    }

    public static function networks() {
        return [
            'no site uses it by itself'  => [static function () {}, true],
            'a late site does'           => [static function () { $GLOBALS['SITES'][140]['OPT']['active_plugins'] = [self::HD]; }, false],
            'another network does'       => [static function () { $GLOBALS['OTHER_NETWORKS'][2] = ['active_sitewide_plugins' => [self::HD => 1]]; }, false],
            'another network does not'   => [static function () { $GLOBALS['OTHER_NETWORKS'][2] = []; }, true],
        ];
    }

    public function test_time_limit_on_a_large_network_keeps_the_file() {
        $this->site();
        $GLOBALS['SITES'] += array_fill(2, 50, ['OPT' => []]);
        $this->assertFalse(shypdr_stop_network(0));
        $this->assertSame(0, calls('switch_to_blog'));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_uninstall_cleans_every_site() {
        $this->site();
        shypdr_install_mu_loader();
        $GLOBALS['SITES'][2] = ['OPT' => ['shypdr_mu_payload' => ['x'], 'shypdr_enabled' => 1, 'blogname' => 'Two'], 'CRON' => ['shypdr_periodic_rebuild' => 1]];
        define('WP_UNINSTALL_PLUGIN', self::HD);
        require SHYPDR_TESTS_PLUGIN_ROOT . '/uninstall.php';
        $this->assertFileDoesNotExist($this->loader());
        $this->assertSame(['blogname' => 'Two'], $GLOBALS['SITES'][2]['OPT']);
        $this->assertSame([], $GLOBALS['SITES'][2]['CRON']);
        $this->assertSame([], preg_grep('/^shypdr_/', array_keys($GLOBALS['OPT'])));
        $this->assertArrayHasKey('active_plugins', $GLOBALS['OPT']);
    }

    /* switch_to_blog() ------------------------------------------------------------ */

    public function test_post_saved_on_another_site_is_recorded_there() {
        $this->site();
        shypdr_run_full_rebuild(true);
        mkpost(70, 'wp_block', 'promo', '[products]');
        $GLOBALS['shypdr_mu_filter_data'] = ['filtered_count' => 0, 'site_id' => 1, 'original_plugins' => ['only-here/only-here.php']];
        $this->assertContains('only-here', SHYPDR_Active_Plugins::get_slugs());
        SHYPDR_Content_Analyzer::analyze_post(1); // fills what is kept in memory
        $own = $GLOBALS['OPT'];

        $GLOBALS['SITES'][2] = ['OPT' => ['active_plugins' => [self::HD], 'shypdr_enabled' => 1, 'permalink_structure' => '/%postname%/']];
        switch_to_blog(2);
        $this->assertNotContains('only-here', SHYPDR_Active_Plugins::get_slugs());
        mkpost(70, 'wp_block', 'promo', '[fluentform id="1"]');
        $post = mkpost(71, 'page', 'contact', '<!-- wp:block {"ref":70} /-->');
        $this->save($post);
        $this->assertSame(['fluentform'], $this->lookup()['contact']);
        $this->assertArrayHasKey('shypdr_deferred_rebuild', $GLOBALS['CRON']);
        restore_current_blog();
        $this->assertSame($own, $GLOBALS['OPT']);
    }

    public function test_site_that_does_not_use_the_plugin_is_not_written_to() {
        $this->site();
        $GLOBALS['SITES'][2] = ['OPT' => ['active_plugins' => []]];
        switch_to_blog(2);
        update_option('permalink_structure', '/%postname%/');
        update_option('posts_per_page', 5);
        $this->save(mkpost(71, 'page', 'contact', '[products]'));
        restore_current_blog();
        $this->assertSame(['active_plugins', 'permalink_structure', 'posts_per_page'], array_keys($GLOBALS['SITES'][2]['OPT']));
        $this->assertSame([], $GLOBALS['SITES'][2]['CRON']);
    }

    /* Settings page ---------------------------------------------------------------- */

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_settings_page_says_that_filtering_is_on_with_the_constant() {
        define('SHYPDR_MULTISITE', true);
        $this->site();
        shypdr_install_mu_loader();
        ob_start();
        (new SHYPDR_Main())->render_settings_page();
        $this->assertStringContainsString('Real Filtering Enabled', ob_get_clean());
    }
}
