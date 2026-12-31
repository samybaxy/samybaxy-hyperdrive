<?php

final class RequirementsCacheTest extends UnitTestCase {

    /** All four that the tests below have pages for. */
    private function bootShop() {
        $this->boot(['woocommerce/woocommerce.php', 'contact-form-7/contact-form-7.php', 'fluentform/fluentform.php']);
        $GLOBALS['OPT']['shypdr_enabled'] = 1;
        SHYPDR_Plugin_Scanner::rebuild_restrictable_data();
    }

    /* B-06 ------------------------------------------------------------------ */

    public function test_b06_payload_records_plain_permalinks_and_follows_the_setting() {
        $this->boot();
        update_option('shypdr_enabled', 1);
        $this->assertFalse($this->written()['plain']);
        update_option('permalink_structure', '');
        $this->assertTrue($this->written()['plain']);
        update_option('permalink_structure', '/%postname%/');
        $this->assertFalse($this->written()['plain']);
    }

    /* B-07 ------------------------------------------------------------------ */

    public function test_b07_static_front_page_is_stored_under_a_reserved_key() {
        $this->bootShop();
        $GLOBALS['OPT']['show_on_front'] = 'page';
        $GLOBALS['OPT']['page_on_front'] = 7;
        $post = mkpost(7, 'page', 'welcome', '[products]');
        SHYPDR_Requirements_Cache::rebuild_lookup_table();
        $this->assertSame(['woocommerce'], $this->written()['needs']['front:']);
        $this->assertContains('woocommerce', $this->request('/', $this->written(), ['options' => ['active_plugins' => $GLOBALS['OPT']['active_plugins']]])['loaded']);

        $post->post_content = '[contact-form-7 id="1"]';
        $this->save($post);
        $this->assertSame(['contact-form-7'], $this->written()['needs']['front:']);
    }

    public function test_b07_latest_posts_front_page_stores_the_union_of_the_newest_posts() {
        $this->boot();
        $GLOBALS['OPT']['posts_per_page'] = 2;
        mkpost(1, 'post', 'sticky', '[contact-form-7 id="1"]', '2020-01-01 00:00:00');
        $GLOBALS['OPT']['sticky_posts'] = [1];
        mkpost(2, 'post', 'old', '[fluentform id="1"]', '2020-01-02 00:00:00');
        foreach ([3, 4, 5] as $id) {
            mkpost($id, 'post', "filler-$id", 'text', "2025-01-0$id 00:00:00");
        }
        mkpost(6, 'post', 'newest', '[products]', '2026-01-02 00:00:00');
        SHYPDR_Requirements_Cache::rebuild_lookup_table();
        $this->assertEqualsCanonicalizing(['woocommerce', 'contact-form-7'], $this->lookup()['front:']);

        $this->save(mkpost(7, 'post', 'latest', '[learn_press_courses]', '2026-02-01 00:00:00'));
        $this->assertEqualsCanonicalizing(['woocommerce', 'contact-form-7', 'learnpress'], $this->lookup()['front:']);
    }

    public function test_b07_changing_the_front_page_setting_refreshes_the_key() {
        $this->bootShop();
        mkpost(7, 'page', 'welcome', '[products]');
        mkpost(8, 'page', 'other', '[fluentform id="1"]');
        SHYPDR_Requirements_Cache::rebuild_lookup_table();
        $this->assertSame([], $this->lookup()['front:'] ?? []);
        update_option('show_on_front', 'page');
        update_option('page_on_front', 7);
        $this->assertSame(['woocommerce'], $this->written()['needs']['front:']);
        update_option('page_on_front', 8);
        $this->assertSame(['fluentform'], $this->written()['needs']['front:']);
        $this->assertSame(['woocommerce'], $this->lookup()['welcome']);
    }

    public function test_b07_front_key_survives_the_size_cap() {
        $this->boot();
        $GLOBALS['OPT']['show_on_front'] = 'page';
        $GLOBALS['OPT']['page_on_front'] = 7;
        mkpost(7, 'page', 'welcome', '[products]');
        $table = ['front:' => ['woocommerce']];
        for ($i = 1; $i <= SHYPDR_Requirements_Cache::LOOKUP_MAX_ENTRIES; $i++) {
            $table["page-$i"] = ['woocommerce'];
        }
        $GLOBALS['OPT']['shypdr_url_requirements'] = $table;
        $this->save(mkpost(99, 'page', 'new', '[products]'));
        $this->assertCount(SHYPDR_Requirements_Cache::LOOKUP_MAX_ENTRIES, $this->lookup());
        $this->assertSame(['woocommerce'], $this->lookup()['front:']);
    }

    /* B-12 ------------------------------------------------------------------ */

    public function test_b12_plugin_change_then_one_save_keeps_the_index() {
        $this->bootShop();
        for ($i = 1; $i <= 40; $i++) {
            mkpost($i, 'page', "landing-$i", '[products]');
        }
        SHYPDR_Requirements_Cache::rebuild_lookup_table();
        $before = count($this->written()['needs']);
        $this->assertGreaterThanOrEqual(44, $before);
        do_action('activated_plugin', 'x/x.php', false);
        $this->save(mkpost(99, 'post', 'hello-world', 'hi'));
        $this->assertGreaterThanOrEqual($before, count($this->written()['needs']));
        $this->assertSame(['woocommerce'], $this->written()['needs']['landing-1']);
        $this->assertArrayHasKey('shypdr_deferred_rebuild', $GLOBALS['CRON']);
    }

    /* P-04 ------------------------------------------------------------------ */

    public function test_p04_deleting_an_unrelated_post_is_free() {
        $this->boot();
        $table = [];
        for ($i = 1; $i <= 300; $i++) {
            $table["path:parent/child-$i"] = ['woocommerce'];
        }
        $GLOBALS['OPT']['shypdr_url_requirements'] = $table;
        mkpost(77, 'revision', 'x');
        mkpost(78, 'customize_changeset', 'y');
        do_action('delete_post', 77, get_post(77));
        do_action('delete_post', 78, get_post(78));
        $this->assertSame(0, calls('url_to_postid'));
        $this->assertSame($table, $this->lookup());
    }

    public function test_p04_deleting_a_child_page_removes_all_three_keys() {
        $this->boot();
        mkpost(1, 'page', 'services');
        $this->save(mkpost(2, 'page', 'offers', '[products]', '2026-01-01 00:00:00', 1));
        $this->save(mkpost(3, 'page', 'keep', '[products]', '2026-01-01 00:00:00', 1));
        do_action('delete_post', 2, get_post(2));
        $this->assertSame(['keep', 'id:3', 'path:services/keep'], array_values(array_diff(array_keys($this->lookup()), ['front:'])));
        $this->assertSame(0, calls('url_to_postid'));
    }

    /* Two posts, one slug: B-10 runs these paths far more often than before --- */

    public function test_saving_or_deleting_a_post_does_not_drop_the_needs_of_another_with_its_slug() {
        $this->boot();
        $this->save(mkpost(1, 'page', 'offers', '[products]'));
        $twin = mkpost(2, 'portfolio', 'offers', 'plain');
        $this->save($twin);
        $this->assertContains('woocommerce', $this->lookup()['offers']);
        do_action('delete_post', 2, $twin);
        $this->assertContains('woocommerce', $this->lookup()['offers']);
    }

    public function test_removing_the_shortcode_removes_the_requirement() {
        $this->boot();
        $post = mkpost(1, 'page', 'offers', '[products]');
        $this->save($post);
        $post->post_content = 'plain';
        $this->save($post);
        $this->assertSame([], $this->lookup()['offers']);
    }
}
