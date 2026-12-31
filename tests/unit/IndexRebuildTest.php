<?php

/** B-13, B-14, B-15, P-01, P-10: when and how the index is rebuilt. */
final class IndexRebuildTest extends UnitTestCase {

    private function posts($from, $to, $content = 'plain', $type = 'page', $modified = '2026-01-01 00:00:00') {
        for ($i = $from; $i <= $to; $i++) {
            mkpost($i, $type, "$type-$i", $content, $modified);
        }
    }

    private function payload_() {
        return $GLOBALS['OPT']['shypdr_mu_payload'];
    }

    /** What the next request starts with: no static state. */
    private function nextRequest() {
        foreach (['SHYPDR_Content_Analyzer', 'SHYPDR_Dependency_Detector', 'SHYPDR_Requirements_Cache'] as $class) {
            foreach ((new ReflectionClass($class))->getProperties(ReflectionProperty::IS_STATIC) as $property) {
                $property->setValue(null, $property->getDefaultValue());
            }
        }
    }

    /* B-13 ------------------------------------------------------------------ */

    public function test_b13_light_rebuild_leaves_the_index_alone_and_stays_stale() {
        $this->boot();
        mkpost(1, 'page', 'landing', '[products]');
        shypdr_run_full_rebuild(false);
        $this->assertArrayNotHasKey('shypdr_url_requirements', $GLOBALS['OPT']);
        $this->assertArrayNotHasKey('shypdr_last_rebuild_at', $GLOBALS['OPT']);
        $this->assertTrue(SHYPDR_Requirements_Cache::is_payload_stale());
    }

    public function test_b13_staleness_comes_from_missing_data_and_not_from_age() {
        $this->boot();
        shypdr_run_full_rebuild(true);
        $GLOBALS['OPT']['shypdr_last_rebuild_at'] = 1;
        $this->assertFalse(SHYPDR_Requirements_Cache::is_payload_stale(), 'old is not stale');
        foreach (['shypdr_mu_payload', 'shypdr_restrictable_plugins', 'shypdr_restriction_rules', 'shypdr_sitewide_plugins', 'shypdr_data_version'] as $option) {
            $kept = $GLOBALS['OPT'][$option];
            unset($GLOBALS['OPT'][$option]);
            $this->assertTrue(SHYPDR_Requirements_Cache::is_payload_stale(), $option);
            $GLOBALS['OPT'][$option] = $kept;
        }
        $GLOBALS['OPT']['shypdr_data_version'] = 'older';
        $this->assertTrue(SHYPDR_Requirements_Cache::is_payload_stale());
    }

    public function test_b13_admin_page_load_reads_no_post_and_no_plugin_file_but_says_so() {
        $this->boot();
        update_option('shypdr_enabled', 1);
        $this->posts(1, 30, '[products]');
        foreach ($GLOBALS['POSTS'] as $p) {
            $GLOBALS['META'][$p->ID]['_elementor_data'] = el(['heading']);
        }
        $GLOBALS['N'] = [];
        shypdr_admin_init_safety_net();
        $this->assertSame(0, calls('elementor_data_reads'));
        $this->assertArrayNotHasKey('shypdr_url_requirements', $GLOBALS['OPT']);
        $this->assertArrayNotHasKey('shypdr_dependency_map', $GLOBALS['OPT']);
        $this->assertArrayHasKey('shypdr_deferred_rebuild', $GLOBALS['CRON']);
        for ($i = 0; $i < 2; $i++) {
            ob_start();
            do_action('admin_notices');
            $html = ob_get_clean();
            $this->assertStringContainsString('value="rebuild_all"', $html, 'The notice stays until the data is there');
            $this->assertStringContainsString('shypdr_rebuild_all_nonce', $html);
        }
        shypdr_run_full_rebuild(true);
        ob_start();
        do_action('admin_notices');
        $this->assertStringNotContainsString('value="rebuild_all"', ob_get_clean());
    }

    public function test_b13_daily_refresh_is_scheduled_and_removed() {
        $this->boot();
        update_option('shypdr_enabled', 1);
        shypdr_admin_init_safety_net();
        $this->assertArrayHasKey('shypdr_periodic_rebuild', $GLOBALS['CRON']);
        $this->assertContains('shypdr_run_deferred_rebuild', hooked('shypdr_periodic_rebuild'));
        shypdr_deactivation_handler();
        $this->assertSame([], array_filter(array_keys($GLOBALS['CRON']), static fn($h) => strpos($h, 'shypdr') === 0));
    }

    /* Nothing is restricted on the strength of an index that is not there ---- */

    public function test_nothing_is_restricted_before_the_first_index_exists() {
        $this->boot();
        update_option('shypdr_enabled', 1);
        $this->posts(1, 250, '[products]');
        shypdr_run_full_rebuild(true, 0);
        $this->assertSame([], $this->payload_()['restrictable']);
        $this->save(mkpost(999, 'page', 'one-save', '[products]'));
        $this->assertSame([], $this->payload_()['restrictable'], 'One saved post is not an index');
        $this->finishInBackground();
        $this->assertSame(['woocommerce'], $this->payload_()['restrictable']);
    }

    public function test_a_plugin_activated_later_is_restricted_only_once_an_index_knows_it() {
        $this->boot(['woocommerce/woocommerce.php']);
        update_option('shypdr_enabled', 1);
        $this->posts(1, 250, '[learnpress_catalogue]');
        shypdr_run_full_rebuild(true);
        $this->assertSame(['woocommerce'], $this->payload_()['restrictable']);

        $GLOBALS['OPT']['active_plugins'][] = 'learnpress/learnpress.php';
        $this->nextRequest();
        shypdr_run_full_rebuild(true, 0);
        $this->assertSame(['woocommerce'], $this->payload_()['restrictable']);
        $this->finishInBackground();
        $this->assertSame(['woocommerce', 'learnpress'], $this->payload_()['restrictable']);
        $this->assertSame(['learnpress'], $this->lookup()['page-1']);
    }

    /* B-14 ------------------------------------------------------------------ */

    public function test_b14_custom_post_type_survives_a_rebuild() {
        $this->boot(['contact-form-7/wp-contact-form-7.php']);
        $GLOBALS['POST_TYPES_PRIVATE'] = ['shop_order'];
        $this->save(mkpost(5, 'portfolio', 'case-study', '[contact-form-7 id="1"]'));
        mkpost(6, 'shop_order', 'order', '[contact-form-7 id="1"]');
        mkpost(7, 'attachment', 'photo', '[contact-form-7 id="1"]');
        SHYPDR_Requirements_Cache::rebuild_lookup_table();
        $this->assertSame(['contact-form-7'], $this->lookup()['case-study']);
        $this->assertArrayNotHasKey('order', $this->lookup());
        $this->assertArrayNotHasKey('photo', $this->lookup());
    }

    public function test_b14_filter_applies_to_rebuilds_and_saves() {
        $this->boot();
        add_filter('shypdr_indexed_post_types', static fn($types) => array_diff($types, ['portfolio']));
        $post = mkpost(5, 'portfolio', 'case-study', '[products]');
        SHYPDR_Requirements_Cache::rebuild_lookup_table();
        $this->assertArrayNotHasKey('case-study', $this->lookup());
        $this->save($post);
        $this->assertArrayNotHasKey('case-study', $this->lookup());
    }

    /* B-15 ------------------------------------------------------------------ */

    public function test_b15_old_page_is_indexed_whatever_was_edited_since() {
        $this->boot();
        mkpost(1, 'page', 'old-landing', '[products]', '2019-01-01 00:00:00');
        $this->posts(2, 700, 'plain', 'post');
        shypdr_run_full_rebuild(true);
        $this->assertSame(['woocommerce'], $this->lookup()['old-landing']);
        $this->assertArrayNotHasKey('post-9', $this->lookup());
        $this->assertFalse(SHYPDR_Requirements_Cache::get_index_status()['truncated']);
    }

    public function test_b15_cap_keeps_what_the_url_rules_cannot_know_and_is_reported() {
        $this->boot(['woocommerce/woocommerce.php', 'fluentform/fluentform.php']);
        mkpost(1, 'page', 'old-landing', '[products]', '2019-01-01 00:00:00');
        $GLOBALS['OPT']['show_on_front'] = 'page';
        $GLOBALS['OPT']['page_on_front'] = 1;
        mkpost(2, 'product', 'old-gift', '[fluentform id="1"]', '2019-01-01 00:00:00');
        $this->posts(10, 1200, 'plain', 'product');
        $GLOBALS['POSTS'][500]->post_modified_gmt = '2026-06-01 00:00:00';
        shypdr_run_full_rebuild(true);
        $table = $this->lookup();
        $this->assertLessThanOrEqual(SHYPDR_Requirements_Cache::LOOKUP_MAX_ENTRIES, count($table));
        $this->assertSame(['woocommerce'], $table['old-landing']);
        $this->assertSame(['woocommerce'], $table['front:']);
        $this->assertContains('fluentform', $table['old-gift']);
        $this->assertArrayHasKey('product-500', $table, 'Among plain products the last edited ones win');

        $status = SHYPDR_Requirements_Cache::get_index_status();
        $this->assertTrue($status['truncated']);
        $this->assertSame(1193, $status['needing']);
        $this->assertLessThan(1193, $status['stored']);
        ob_start();
        (new SHYPDR_Main())->render_settings_page();
        $this->assertStringContainsString("Index truncated: {$status['stored']} of 1193", ob_get_clean());

        // The next save drops the least useful entry, not a landing page.
        $this->save(mkpost(5000, 'page', 'brand-new', '[products]'));
        $this->assertArrayHasKey('old-landing', $this->lookup());
        $this->assertArrayHasKey('brand-new', $this->lookup());
    }

    public function test_b15_saves_without_requirements_do_not_push_out_useful_entries() {
        $this->boot();
        $table = [];
        for ($i = 1; $i <= SHYPDR_Requirements_Cache::LOOKUP_MAX_ENTRIES; $i++) {
            $table["page-$i"] = ['woocommerce'];
        }
        $GLOBALS['OPT']['shypdr_url_requirements'] = $table;
        $this->save(mkpost(5000, 'post', 'chat', 'plain'));
        $this->assertArrayHasKey('page-1', $this->lookup());
    }

    public function test_plugins_of_a_template_load_everywhere_when_its_posts_did_not_all_fit() {
        $this->boot(['woocommerce/woocommerce.php', 'fluentform/fluentform.php']);
        $this->posts(10, 1200, 'plain', 'product');
        mkpost(5000, 'elementor_library', 'single-product');
        $GLOBALS['META'][5000] = ['_elementor_template_type' => 'product', '_elementor_conditions' => ['include/product'], '_elementor_data' => el(['fluent-form-widget'])];
        shypdr_run_full_rebuild(true);
        $this->assertSame(['fluentform'], $GLOBALS['OPT']['shypdr_sitewide_plugins']);
    }

    /* P-01 ------------------------------------------------------------------ */

    public function test_p01_rebuild_reads_each_document_once() {
        $this->boot(['elementor/elementor.php', 'woocommerce/woocommerce.php']);
        $this->posts(1, 100);
        for ($t = 1; $t <= 20; $t++) {
            mkpost(10000 + $t, 'elementor_library', "tpl-$t");
            $GLOBALS['META'][10000 + $t] = ['_elementor_template_type' => 'single-page', '_elementor_conditions' => ['include/singular/page'], '_elementor_data' => el([$t === 1 ? 'woocommerce-products' : 'heading'])];
        }
        $GLOBALS['N'] = [];
        SHYPDR_Requirements_Cache::rebuild_lookup_table();
        $this->assertSame(['woocommerce'], $this->lookup()['page-1']);
        $this->assertLessThanOrEqual(100 + 20 + 10, calls('elementor_data_reads'));
        $this->assertLessThanOrEqual(20, calls('db_queries'));
    }

    /* P-10 ------------------------------------------------------------------ */

    /** Runs the continuation event until it stops rescheduling itself. */
    private function finishInBackground() {
        for ($runs = 0; isset($GLOBALS['CRON']['shypdr_continue_index']) && $runs < 50; $runs++) {
            unset($GLOBALS['CRON']['shypdr_continue_index']);
            $this->nextRequest();
            shypdr_continue_index_build(0);
        }
        $this->assertLessThan(50, $runs);
        return $runs;
    }

    public function test_p10_unfinished_run_never_replaces_the_live_index() {
        $this->boot();
        update_option('shypdr_enabled', 1);
        $this->posts(1, 450, '[products]');
        shypdr_run_full_rebuild(true);
        $live = $this->lookup();
        $payload = $this->payload_();
        $done_at = $GLOBALS['OPT']['shypdr_last_rebuild_at'] = 1000;

        $results = shypdr_run_full_rebuild(true, 0);
        $this->assertStringContainsString('background', $results['lookup']);
        $this->assertSame($live, $this->lookup());
        $this->assertSame($payload, $this->payload_());
        $this->assertSame($done_at, $GLOBALS['OPT']['shypdr_last_rebuild_at']);
        $this->assertGreaterThan(0, $this->finishInBackground());
        $this->assertEqualsCanonicalizing(array_keys($live), array_keys($this->lookup()));
        $this->assertGreaterThan($done_at, $GLOBALS['OPT']['shypdr_last_rebuild_at']);
        $this->assertArrayNotHasKey('shypdr_index_build', $GLOBALS['OPT']);
        $this->assertArrayNotHasKey('shypdr_rebuild_lock', $GLOBALS['OPT']);
    }

    public function test_p10_changes_made_during_a_run_are_in_the_result() {
        $this->boot();
        $this->posts(1, 450, '[products]');
        shypdr_run_full_rebuild(true, 0);
        $now = gmdate('Y-m-d H:i:s');
        // Post 1 was already analysed: it changes, post 2 is unpublished, a new one appears.
        $GLOBALS['POSTS'][1]->post_content = '[fluentform id="1"]';
        $GLOBALS['POSTS'][1]->post_modified_gmt = $now;
        $this->save($GLOBALS['POSTS'][1]);
        $GLOBALS['POSTS'][2]->post_status = 'draft';
        $GLOBALS['POSTS'][2]->post_modified_gmt = $now;
        $this->save(mkpost(9000, 'page', 'fresh', '[products]', $now));
        $this->finishInBackground();
        $this->assertSame(['fluentform'], $this->lookup()['page-1']);
        $this->assertArrayNotHasKey('page-2', $this->lookup());
        $this->assertSame(['woocommerce'], $this->lookup()['fresh']);
    }

    public function test_p10_run_starts_over_when_the_active_plugins_change() {
        $this->boot(['woocommerce/woocommerce.php']);
        $this->posts(1, 450, '[newgallery]');
        shypdr_run_full_rebuild(true, 0);
        $GLOBALS['OPT']['active_plugins'][] = 'newgallery/newgallery.php';
        $this->finishInBackground();
        $this->assertSame(['newgallery'], $this->lookup()['page-1']);
        $this->assertSame(['newgallery'], $this->lookup()['page-450']);
    }

    public function test_p10_second_run_waits_for_the_first_and_an_abandoned_lock_expires() {
        $this->boot();
        $this->posts(1, 3, '[products]');
        $GLOBALS['OPT']['shypdr_rebuild_lock'] = time() . ':another-process';
        $results = shypdr_run_full_rebuild(true);
        $this->assertArrayNotHasKey('page-1', $this->lookup());
        $this->assertStringContainsString('another', $results['lookup']);
        $this->assertArrayHasKey('shypdr_deferred_rebuild', $GLOBALS['CRON'], 'Asked again later');
        $this->assertStringEndsWith(':another-process', $GLOBALS['OPT']['shypdr_rebuild_lock']);

        $GLOBALS['OPT']['shypdr_rebuild_lock'] = (time() - SHYPDR_Requirements_Cache::LOCK_SECONDS - 1) . ':another-process';
        shypdr_run_full_rebuild(true);
        $this->assertSame(['woocommerce'], $this->lookup()['page-1']);
        $this->assertArrayNotHasKey('shypdr_rebuild_lock', $GLOBALS['OPT']);
    }

    public function test_p10_a_killed_run_is_picked_up_again() {
        $this->boot();
        $this->posts(1, 250, '[products]');
        // The continuation is queued before any post is read, so it survives a time-out in the middle.
        $queued = null;
        $GLOBALS['POSTS'][5]->post_content = new class(static function () use (&$queued) {
            $queued = isset($GLOBALS['CRON']['shypdr_continue_index']);
        }) {
            private $on_read;
            public function __construct($on_read) { $this->on_read = $on_read; }
            public function __toString() { ($this->on_read)(); return ''; }
        };
        shypdr_run_full_rebuild(true);
        $this->assertTrue($queued);
        $this->assertArrayNotHasKey('shypdr_continue_index', $GLOBALS['CRON'], 'Not needed after a complete run');
    }

    public function test_p10_one_bad_post_does_not_lose_its_entry_or_stop_the_run() {
        $this->boot();
        $this->posts(1, 5, '[products]');
        shypdr_run_full_rebuild(true);
        $GLOBALS['POSTS'][3]->post_content = new class {
            public function __toString() { throw new Exception('unreadable'); }
        };
        $this->nextRequest();
        shypdr_run_full_rebuild(true);
        $this->assertSame(['woocommerce'], $this->lookup()['page-3'], 'kept from the previous index');
        $this->assertSame(['woocommerce'], $this->lookup()['page-5']);
    }

    public function test_rebuild_is_refused_on_a_filtered_request() {
        // ALTERNATE_WP_CRON runs events inside a front-end request, where some plugins are not loaded.
        $this->boot();
        mkpost(1, 'page', 'landing', '[products]');
        shypdr_run_full_rebuild(true);
        $before = $GLOBALS['OPT'];
        $GLOBALS['CRON'] = [];
        $GLOBALS['shypdr_mu_filter_data'] = ['filtered' => true, 'filtered_count' => 3, 'original_plugins' => []];
        $GLOBALS['OPT']['active_plugins'] = $before['active_plugins'] = [self::HD];
        shypdr_run_deferred_rebuild();
        $this->assertSame($before, $GLOBALS['OPT']);
        $this->assertArrayHasKey('shypdr_deferred_rebuild', $GLOBALS['CRON']);
    }

    public function test_p10_continuation_that_finds_the_lock_taken_tries_again() {
        $this->boot();
        $GLOBALS['OPT']['shypdr_rebuild_lock'] = time() . ':someone-else';
        $GLOBALS['CRON'] = [];
        shypdr_continue_index_build(20);
        $this->assertArrayHasKey('shypdr_continue_index', $GLOBALS['CRON'], 'the other process may be dead');
    }
}
