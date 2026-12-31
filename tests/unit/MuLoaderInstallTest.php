<?php

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/** B-16, B-17, B-25, S-03: installing, updating and reporting on the MU-loader. */
final class MuLoaderInstallTest extends UnitTestCase {

    private function file() {
        return WPMU_PLUGIN_DIR . '/shypdr-mu-loader.php';
    }

    private function installOldLoader() {
        define('SHYPDR_MU_LOADER_ACTIVE', true);
        define('SHYPDR_MU_LOADER_VERSION', '6.0.0');
        mkdir(WPMU_PLUGIN_DIR, 0777, true);
        file_put_contents($this->file(), '<?php // old');
    }

    private function settingsPage() {
        ob_start();
        try {
            (new SHYPDR_Main())->render_settings_page();
        } finally {
            $html = ob_get_clean();
        }
        return $html;
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_b16_version_mismatch_reinstalls_on_a_front_end_request() {
        $this->installOldLoader();
        $this->boot([], false);
        $this->assertFileEquals(SHYPDR_TESTS_PLUGIN_ROOT . '/mu-loader/shypdr-mu-loader.php', $this->file());
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_b16_attempts_are_throttled() {
        // Stale OPcache can keep reporting the old version after a good copy, so successes count too.
        $this->installOldLoader();
        $this->boot([], false);
        file_put_contents($this->file(), 'marker');
        do_action('plugins_loaded');
        $this->assertSame('marker', file_get_contents($this->file()));
        $GLOBALS['TRANSIENT'] = [];
        do_action('plugins_loaded');
        $this->assertNotSame('marker', file_get_contents($this->file()));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_b16_matching_version_does_nothing() {
        preg_match("/define\('SHYPDR_VERSION', '([^']+)'\)/", file_get_contents(SHYPDR_TESTS_PLUGIN_ROOT . '/samybaxy-hyperdrive.php'), $m);
        define('SHYPDR_MU_LOADER_VERSION', $m[1]);
        define('SHYPDR_MU_LOADER_PAYLOAD', 3);
        $this->boot([], false);
        $this->assertFileDoesNotExist($this->file());
        $this->assertSame([], $GLOBALS['TRANSIENT']);
        $this->assertSame('', shypdr_get_filtering_blocker());
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_p03_loader_of_the_same_version_that_cannot_read_the_payload_is_replaced() {
        preg_match("/define\('SHYPDR_VERSION', '([^']+)'\)/", file_get_contents(SHYPDR_TESTS_PLUGIN_ROOT . '/samybaxy-hyperdrive.php'), $m);
        define('SHYPDR_MU_LOADER_ACTIVE', true);
        define('SHYPDR_MU_LOADER_VERSION', $m[1]);
        $this->boot([], false);
        $this->assertFileExists($this->file());
        $this->assertSame('outdated', shypdr_get_filtering_blocker());
        ob_start();
        (new SHYPDR_Main())->render_settings_page();
        $this->assertStringContainsString('cannot read the data of this one', ob_get_clean());
    }

    public function test_b16_install_replaces_the_file_in_one_step() {
        $this->boot();
        mkdir(WPMU_PLUGIN_DIR, 0777, true);
        file_put_contents($this->file(), '<?php // old');
        $open = fopen($this->file(), 'r'); // a request that has started reading the old file
        $this->assertTrue(shypdr_install_mu_loader());
        $this->assertSame('<?php // old', stream_get_contents($open), 'The old file was overwritten in place');
        fclose($open);
        $this->assertSame(1, calls('opcache_invalidate'));
        $this->assertSame(['shypdr-mu-loader.php'], array_values(array_diff(scandir(WPMU_PLUGIN_DIR), ['.', '..'])), 'Temporary file left behind');
    }

    public function test_b16_failed_install_reports_a_code_and_cleans_up() {
        $this->boot();
        mkdir($this->file(), 0777, true); // a directory in the way makes rename() fail
        $result = shypdr_install_mu_loader();
        $this->assertTrue(is_wp_error($result));
        $this->assertSame('copy_failed', $result->get_error_code());
        $this->assertSame(['shypdr-mu-loader.php'], array_values(array_diff(scandir(WPMU_PLUGIN_DIR), ['.', '..'])));
    }

    public function test_b17_successful_full_rebuild_clears_the_setup_flag() {
        $this->boot();
        update_option('shypdr_needs_setup', true);
        shypdr_run_full_rebuild(false);
        $this->assertTrue((bool) get_option('shypdr_needs_setup'), 'A light rebuild is not a full one');
        shypdr_run_full_rebuild(true);
        $this->assertFalse(get_option('shypdr_needs_setup'));
    }

    public function test_b17_failed_rebuild_keeps_the_setup_flag() {
        $this->boot();
        update_option('shypdr_needs_setup', true);
        add_filter('shypdr_restriction_rules', static function () {
            throw new RuntimeException('boom');
        });
        $this->assertStringContainsString('boom', shypdr_run_full_rebuild(true)['restrictable']);
        $this->assertTrue((bool) get_option('shypdr_needs_setup'));
    }

    public function test_b25_settings_page_renders_when_the_loader_was_installed_during_this_request() {
        $this->boot();
        $this->assertTrue(shypdr_install_mu_loader());
        $this->assertFalse(defined('SHYPDR_MU_LOADER_VERSION'));
        $this->assertStringContainsString('active from the next request', $this->settingsPage());
    }

    public function test_b25_installed_and_running_are_separate_questions() {
        $this->boot();
        $this->assertFalse(shypdr_is_mu_loader_installed());
        shypdr_install_mu_loader();
        $this->assertTrue(shypdr_is_mu_loader_installed());
        $this->assertFalse(shypdr_is_mu_loader_running());
        $this->assertTrue(shypdr_is_mu_loader_active());
    }

    public function test_settings_page_does_not_claim_filtering_on_multisite() {
        $this->boot();
        shypdr_install_mu_loader();
        $this->assertStringContainsString('Real Filtering Enabled', $this->settingsPage());
        $GLOBALS['MULTISITE'] = true;
        $html = $this->settingsPage();
        $this->assertStringNotContainsString('Real Filtering Enabled', $html);
        $this->assertStringContainsString('SHYPDR_MULTISITE', $html);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_settings_page_does_not_claim_filtering_with_the_kill_switch() {
        define('SHYPDR_DISABLE', true);
        $this->boot();
        shypdr_install_mu_loader();
        $html = $this->settingsPage();
        $this->assertStringNotContainsString('Real Filtering Enabled', $html);
        $this->assertStringContainsString('SHYPDR_DISABLE is set', $html);
    }

    public function test_s03_notice_shows_only_fixed_messages() {
        $this->boot();
        $_GET['shypdr_mu_error'] = 'Call 555-0100 to restore your site';
        ob_start();
        shypdr_admin_notices();
        $html = ob_get_clean();
        $this->assertStringContainsString('installation failed', $html);
        $this->assertStringNotContainsString('555-0100', $html);

        $_GET['shypdr_mu_error'] = 'not_writable';
        ob_start();
        shypdr_admin_notices();
        $this->assertStringContainsString('mu-plugins directory is not writable', ob_get_clean());

        $_GET['shypdr_mu_error'] = ['x'];
        ob_start();
        shypdr_admin_notices();
        $this->assertStringContainsString('installation failed', ob_get_clean());
    }

    public function test_s03_redirect_carries_the_error_code() {
        $this->boot();
        mkdir($this->file(), 0777, true);
        $_GET = ['shypdr_install_mu' => '1', '_wpnonce' => 'nonce'];
        try {
            shypdr_handle_mu_install();
            $this->fail('No redirect');
        } catch (ShypdrTestRedirect $e) {
            $this->assertStringContainsString('shypdr_mu_error=copy_failed', $e->getMessage());
        }
    }
}
