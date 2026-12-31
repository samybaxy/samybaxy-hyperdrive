<?php

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/** P-06, P-08, P-11, P-12: work that need not be done at all, or not every time. */
final class SmallCostsTest extends UnitTestCase {

    private static function loadedClasses() {
        $files = array_filter(get_included_files(), static fn($file) => strpos($file, SHYPDR_TESTS_PLUGIN_ROOT . '/includes/') === 0);
        sort($files);
        return array_values(array_map(static fn($file) => basename($file, '.php'), $files));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_p06_front_end_request_loads_the_small_runtime_class_only() {
        define('SHYPDR_MU_LOADER_ACTIVE', true);
        define('SHYPDR_MU_LOADER_VERSION', '6.1.11');
        $GLOBALS['OPT'] += ['shypdr_enabled' => 1, 'shypdr_debug_enabled' => 1];
        $GLOBALS['shypdr_mu_filter_data'] = ['filtered' => true, 'filtered_count' => 1, 'original_count' => 2, 'loaded_plugins' => ['a/a.php'], 'original_plugins' => ['a/a.php', 'b/b.php'], 'reduction_percent' => 50];
        $this->boot([], false);
        do_action('wp_loaded');
        ob_start();
        do_action('wp_footer');
        $this->assertStringContainsString('shypdr-debug-widget', ob_get_clean());
        $this->assertSame(['class-runtime', 'debug-widget'], self::loadedClasses());
        $this->assertSame([], hooked('admin_menu'));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_p06_admin_pages_are_registered_in_wp_admin() {
        $this->boot([], true);
        $this->assertContains('register_admin_menu', hooked('admin_menu'));
        $this->assertContains('handle_request', hooked('admin_init'));
    }

    public function test_p08_old_analysis_is_no_longer_autoloaded_and_goes_once_it_has_served() {
        $this->boot(['learnpress/learnpress.php']);
        $GLOBALS['OPT']['shypdr_plugin_analysis'] = ['critical' => []];
        $GLOBALS['OPT_AUTOLOAD']['shypdr_plugin_analysis'] = true;
        $GLOBALS['OPT']['shypdr_version'] = '6.1.9';
        shypdr_check_version_upgrade();
        $this->assertFalse($GLOBALS['OPT_AUTOLOAD']['shypdr_plugin_analysis']);
        SHYPDR_Plugin_Scanner::save_essential_plugins([], []);
        $this->assertArrayNotHasKey('shypdr_plugin_analysis', $GLOBALS['OPT']);
    }

    public function test_c10_upgrade_removes_what_nothing_reads_and_keeps_settings() {
        $this->boot();
        $old = ['shypdr_scan_completed', 'shypdr_post_type_requirements', 'shypdr_frontend_optimizations'];
        $settings = ['shypdr_enabled' => 1, 'shypdr_essential_plugins' => ['a'], 'shypdr_manual_restrictable' => ['b'], 'shypdr_manual_unrestricted' => ['c']];
        $GLOBALS['OPT'] = array_fill_keys($old, 1) + $settings + ['shypdr_version' => '6.1.9'] + $GLOBALS['OPT'];
        set_transient('shypdr_logs', [1]);
        shypdr_check_version_upgrade();
        $this->assertSame([], array_intersect($old, array_keys($GLOBALS['OPT'])));
        $this->assertFalse(get_transient('shypdr_logs'));
        foreach ($settings as $option => $value) {
            $this->assertSame($value, $GLOBALS['OPT'][$option], $option);
        }
    }

    public function test_p11_unchanged_plugin_files_are_not_searched_again() {
        $this->boot(['woocommerce/woocommerce.php', 'learnpress/learnpress.php', 'learnpress-woo-bridge/learnpress-woo-bridge.php']);
        SHYPDR_Dependency_Detector::rebuild_dependency_map();
        $file = 'learnpress-woo-bridge/learnpress-woo-bridge.php';
        $found = $GLOBALS['OPT']['shypdr_code_mentions'][$file];
        $this->assertContains('woocommerce', $found[1]);
        $this->assertFalse($GLOBALS['OPT_AUTOLOAD']['shypdr_code_mentions']);

        // A marker in place of the result shows whether it is used
        $GLOBALS['OPT']['shypdr_code_mentions'][$file][1] = [];
        SHYPDR_Dependency_Detector::rebuild_dependency_map();
        $this->assertArrayNotHasKey('mentions', array_filter(SHYPDR_Dependency_Detector::get_dependency_map()['learnpress-woo-bridge']));

        foreach ([['another state', []], 'garbage', [$found[0], 'text']] as $stored) {
            $GLOBALS['OPT']['shypdr_code_mentions'][$file] = $stored;
            SHYPDR_Dependency_Detector::rebuild_dependency_map();
            $this->assertSame(['woocommerce'], SHYPDR_Dependency_Detector::get_dependency_map()['learnpress-woo-bridge']['mentions']);
        }
        $this->assertSame($found, $GLOBALS['OPT']['shypdr_code_mentions'][$file]);

        $GLOBALS['OPT']['active_plugins'] = [self::HD, 'woocommerce/woocommerce.php'];
        SHYPDR_Dependency_Detector::rebuild_dependency_map();
        $this->assertArrayNotHasKey($file, $GLOBALS['OPT']['shypdr_code_mentions']);
    }

    public function test_p12_switching_a_plugin_runs_no_query() {
        $this->boot();
        $before = calls('db_queries');
        do_action('activated_plugin', 'x/x.php', false);
        do_action('deactivated_plugin', 'x/x.php', false);
        $this->assertSame(0, calls('db_queries') - $before);
    }

    public function test_p12_clearing_the_caches_leaves_a_payload_that_restricts_nothing() {
        $this->boot();
        update_option('shypdr_enabled', 1);
        mkpost(1, 'page', 'landing', '[products]');
        shypdr_run_full_rebuild(true);
        $this->assertSame(['woocommerce'], $this->written()['slugs']);
        $_POST = ['shypdr_clear_caches_nonce' => 'nonce'];
        try {
            SHYPDR_Admin_Actions::clear_all_rebuild_caches();
            $this->fail('No redirect');
        } catch (ShypdrTestRedirect $e) {
            $_POST = [];
        }
        $payload = $GLOBALS['OPT']['shypdr_mu_payload'];
        $this->assertTrue($payload['enabled'], 'Otherwise the loader looks for the options of earlier versions');
        $this->assertSame([], $this->written()['slugs']);
        $this->assertTrue(SHYPDR_Requirements_Cache::is_payload_stale());
        $r = $this->request('/about/', $payload, ['options' => ['active_plugins' => self::active(), 'shypdr_mu_payload' => $payload]]);
        $this->assertFullList($r);
    }
}
