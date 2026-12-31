<?php

/** S-01: what the runtime log contains, where it lives and how long it runs. */
final class RuntimeLogTest extends UnitTestCase {

    private function dir() {
        return SHYPDR_TESTS_TMP . '/uploads/shypdr-logs';
    }

    private function files() {
        return is_dir($this->dir()) ? array_values(array_diff(scandir($this->dir()), ['.', '..'])) : [];
    }

    private function logs() {
        return array_values(preg_grep('/^runtime.*\.log/', $this->files()));
    }

    private function logRequest($uri) {
        $_SERVER['REQUEST_URI'] = $uri;
        $GLOBALS['WP_RAND'] = 1;
        $GLOBALS['shypdr_mu_filter_data'] = [
            'filtered' => true, 'original_count' => 5, 'filtered_count' => 1, 'loaded_plugins' => ['a/a.php'],
            'restricted_plugins' => ['b'], 'needed_plugins' => [], 'original_plugins' => ['a/a.php', 'b/b.php'], 'reduction_percent' => 20,
        ];
        shypdr_install_mu_loader();
        (new SHYPDR_Main())->log_mu_filter_results();
    }

    public function test_s01_entry_holds_the_path_but_nothing_from_the_query_string() {
        $this->boot([], false);
        update_option('shypdr_runtime_logging', 1);
        $this->logRequest('/checkout/order-received/5/?key=wc_order_x&email=someone%40example.test');
        $raw = file_get_contents($this->dir() . '/' . $this->logs()[0]);
        $this->assertStringNotContainsString('wc_order_x', $raw);
        $this->assertStringNotContainsString('example.test', $raw);
        $this->assertStringNotContainsString('?', $raw);
        $this->assertSame('/checkout/order-received/5/', SHYPDR_Main::get_runtime_logs()[0]['url']);
    }

    public function test_s01_file_name_is_random_and_stable() {
        $this->boot([], false);
        update_option('shypdr_runtime_logging', 1);
        $this->logRequest('/a/');
        $this->logRequest('/b/');
        $this->assertCount(1, $this->logs());
        $this->assertMatchesRegularExpression('/^runtime-[A-Za-z0-9]{20}\.log$/', $this->logs()[0]);
        $this->assertFalse($GLOBALS['OPT_AUTOLOAD']['shypdr_runtime_log_suffix']);
        $this->assertCount(2, SHYPDR_Main::get_runtime_logs());
    }

    public function test_s01_folder_is_guarded_for_other_servers_even_if_it_already_exists() {
        $this->boot([], false);
        mkdir($this->dir(), 0777, true);
        update_option('shypdr_runtime_logging', 1);
        $this->logRequest('/a/');
        foreach (['.htaccess', 'index.html', 'index.php', 'web.config'] as $name) {
            $this->assertContains($name, $this->files());
        }
        $this->assertNotFalse(simplexml_load_file($this->dir() . '/web.config'));
    }

    public function test_s01_logging_turns_itself_off_after_seven_days() {
        $this->boot([], false);
        update_option('shypdr_runtime_logging', 1);
        $this->logRequest('/a/');
        $this->assertSame(1, get_option('shypdr_runtime_logging'));

        $GLOBALS['OPT']['shypdr_runtime_logging_since'] = time() - 7 * 86400 - 1;
        $this->logRequest('/b/');
        $this->assertSame(0, get_option('shypdr_runtime_logging'));
        $this->assertCount(1, SHYPDR_Main::get_runtime_logs(), 'The expired request must not be logged');

        update_option('shypdr_runtime_logging', 1);
        $this->logRequest('/c/');
        $this->assertSame(1, get_option('shypdr_runtime_logging'), 'Switching it on again starts a new period');
    }

    public function test_s01_logging_already_on_before_the_update_gets_seven_days_from_now() {
        $this->boot();
        $GLOBALS['OPT']['shypdr_runtime_logging'] = 1;
        $this->assertFalse(shypdr_maybe_expire_runtime_logging());
        $this->assertGreaterThan(time() - 10, get_option('shypdr_runtime_logging_since'));
        $this->assertSame(1, get_option('shypdr_runtime_logging'));
    }

    public function test_s01_settings_page_mentions_the_time_limit() {
        $this->boot();
        ob_start();
        (new SHYPDR_Main())->render_settings_page();
        $this->assertStringContainsString('after 7 days', ob_get_clean());
    }

    public function test_s01_upgrade_deletes_the_old_public_logs() {
        $this->boot();
        mkdir($this->dir(), 0777, true);
        foreach (['runtime.log', 'runtime.log.1', 'runtime-abc.log'] as $name) {
            file_put_contents($this->dir() . '/' . $name, 'x');
        }
        update_option('shypdr_version', '6.0.0');
        shypdr_check_version_upgrade();
        $this->assertSame(['runtime-abc.log'], $this->logs());
    }

    public function test_s01_logging_also_removes_the_old_public_logs() {
        // Covers a background update that no admin has followed up on yet.
        $this->boot([], false);
        mkdir($this->dir(), 0777, true);
        file_put_contents($this->dir() . '/runtime.log', 'x');
        update_option('shypdr_runtime_logging', 1);
        $this->logRequest('/a/');
        $this->assertNotContains('runtime.log', $this->logs());
    }

    public function test_s01_clear_logs_and_uninstall_remove_every_log_file() {
        $this->boot();
        $this->logRequest('/a/');
        file_put_contents($this->dir() . '/' . $this->logs()[0] . '.1', 'x');
        file_put_contents($this->dir() . '/runtime.log', 'x');
        $_POST['shypdr_clear_logs_nonce'] = 'nonce';
        try {
            (new SHYPDR_Main())->clear_performance_logs();
        } catch (ShypdrTestRedirect $e) {
            $this->assertSame([], $this->logs());
        }
        $this->logRequest('/a/');
        shypdr_uninstall_handler();
        $this->assertDirectoryDoesNotExist($this->dir());
        $this->assertSame([], array_values(preg_grep('/^shypdr_/', array_keys($GLOBALS['OPT']))));
    }
}
