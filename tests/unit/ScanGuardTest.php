<?php

/** A post that makes PHP run out of memory cannot be caught; the process is just gone. */
final class ScanGuardTest extends UnitTestCase {

    /**
     * Runs the index build like cron does, once per process. Whenever one of $killers is read, the process "dies":
     * nothing it does afterwards reaches the database.
     *
     * @return int Number of processes until the index was complete
     */
    private function processes(array $killers, $limit = 30) {
        for ($run = 1; $run <= $limit; $run++) {
            foreach (get_declared_classes() as $class) {
                if (strpos($class, 'SHYPDR_') === 0 && $class !== 'SHYPDR_Runtime') {
                    foreach ((new ReflectionClass($class))->getProperties(ReflectionProperty::IS_STATIC) as $property) {
                        $property->setValue(null, $property->getDefaultValue());
                    }
                }
            }
            unset($GLOBALS['OPT']['shypdr_rebuild_lock']); // it has expired by then
            $database = null;
            $GLOBALS['ON_META_READ'] = static function ($id, $key) use ($killers, &$database) {
                if ($database === null && $key === '_elementor_data' && in_array($id, $killers, true)) {
                    $database = [$GLOBALS['OPT'], $GLOBALS['OPT_AUTOLOAD']];
                }
            };
            $this->run === null || ($this->run)();
            if ($this->run === null) {
                SHYPDR_Requirements_Cache::run_index_build(20, false);
            }
            $this->run = null;
            $GLOBALS['ON_META_READ'] = null;
            if ($database === null) {
                return $run;
            }
            [$GLOBALS['OPT'], $GLOBALS['OPT_AUTOLOAD']] = $database;
        }
        $this->fail('The index never completes');
    }

    private $run = null;

    private function site() {
        $this->boot(['woocommerce/woocommerce.php', 'learnpress/learnpress.php']);
        $GLOBALS['OPT']['shypdr_enabled'] = 1;
        for ($i = 1; $i <= 260; $i++) {
            mkpost($i, 'page', "page-$i", $i % 10 === 0 ? '[products]' : 'plain');
        }
    }

    public function test_index_completes_without_the_post_and_loads_everything_there() {
        $this->site();
        $this->run = static fn() => shypdr_run_full_rebuild(true);
        $this->assertSame(4, $this->processes([155]), 'died unnoted, died twice noted down, done');
        $needs = $this->written()['needs'];
        $this->assertEqualsCanonicalizing(['learnpress', 'woocommerce'], $needs['page-155']);
        $this->assertSame(['woocommerce'], $needs['page-10']);
        $this->assertSame(['woocommerce'], $needs['page-260']);
        $this->assertArrayNotHasKey('page-154', $needs);
        $this->assertSame(260, SHYPDR_Requirements_Cache::get_index_status()['posts']);
        $this->assertArrayNotHasKey('shypdr_index_build', $GLOBALS['OPT']);

        $this->assertSame([155 => 'page-155'], SHYPDR_Scan_Guard::get_skipped_posts());
        ob_start();
        (new SHYPDR_Main())->render_settings_page();
        $html = ob_get_clean();
        $this->assertStringContainsString('shypdr-skipped-posts', $html);
        $this->assertStringContainsString('post=155', $html);
    }

    public function test_next_rebuild_does_not_try_the_post_again_until_it_is_edited() {
        $this->site();
        $this->processes([155]);
        $restart = static fn() => SHYPDR_Requirements_Cache::run_index_build(null, true);
        $this->run = $restart;
        $this->assertSame(1, $this->processes([155]));

        $GLOBALS['POSTS'][155]->post_modified_gmt = '2026-02-02 00:00:00';
        $GLOBALS['POSTS'][155]->post_content = '[products]';
        $this->run = $restart;
        $this->assertSame(1, $this->processes([]));
        $this->assertSame(['woocommerce'], $this->lookup()['page-155']);
        $this->assertSame([], SHYPDR_Scan_Guard::get_skipped_posts());
    }

    public function test_several_such_posts_and_a_template_among_them() {
        $this->site();
        mkpost(900, 'elementor_library', 'header');
        $GLOBALS['META'][900] = ['_elementor_template_type' => 'header', '_elementor_conditions' => ['include/general'], '_elementor_data' => el(['heading'])];
        $this->processes([5, 6, 250, 900]);
        $this->assertEqualsCanonicalizing([5, 6, 250, 900], array_keys(SHYPDR_Scan_Guard::get_skipped_posts()));
        // Nobody knows what the header needs
        $this->assertEqualsCanonicalizing(['learnpress', 'woocommerce'], array_values(array_intersect($GLOBALS['OPT']['shypdr_sitewide_plugins'], ['learnpress', 'woocommerce'])));
    }

    public function test_one_death_for_another_reason_leaves_no_trace() {
        $this->site();
        $GLOBALS['OPT']['shypdr_index_build'] = ['running' => true];
        $GLOBALS['OPT']['shypdr_scan_failures'] = ['current' => 20, 'posts' => []];
        $this->assertSame(1, $this->processes([]));
        $this->assertSame([], SHYPDR_Scan_Guard::get_skipped_posts());
        $this->assertSame(['current' => 0, 'posts' => []], $GLOBALS['OPT']['shypdr_scan_failures']);
        $this->assertSame(['woocommerce'], $this->lookup()['page-20']);
    }

    public function test_posts_are_not_noted_down_as_long_as_nothing_happens() {
        $this->site();
        SHYPDR_Requirements_Cache::rebuild_lookup_table();
        $this->assertArrayNotHasKey('shypdr_scan_failures', $GLOBALS['OPT']);
        $GLOBALS['OPT']['shypdr_scan_failures'] = 'garbage';
        SHYPDR_Scan_Guard::flush();
        $this->assertFalse(SHYPDR_Scan_Guard::is_skipped(5));
    }
}
