<?php

/** B-10, B-11, P-05: when and how a saved post reaches the index. */
final class SaveHooksTest extends UnitTestCase {

    public function test_b10_save_and_delete_hooks_exist_on_non_admin_requests() {
        $this->boot(['woocommerce/woocommerce.php'], false);
        $this->assertContains('analyze_post_requirements', hooked('save_post'));
        $this->assertContains('remove_post_requirements', hooked('delete_post'));
        $this->assertContains('maybe_schedule_sitewide_rebuild_on_delete', hooked('delete_post'));
        $this->assertContains('schedule_sitewide_rebuild', hooked('save_post_elementor_library'));
        $this->assertNotContains('register_admin_menu', hooked('admin_menu'));
    }

    public function test_plugins_switched_outside_the_admin_queue_a_rebuild() {
        $this->boot(['woocommerce/woocommerce.php'], false); // WP-CLI
        foreach (['activated_plugin', 'deactivated_plugin'] as $hook) {
            $this->assertCount(1, hooked($hook));
            $GLOBALS['CRON'] = [];
            do_action($hook, 'x/x.php', false);
            $this->assertArrayHasKey('shypdr_deferred_rebuild', $GLOBALS['CRON']);
        }
        $this->setUp();
        $this->boot();
        $this->assertCount(1, hooked('activated_plugin'));
    }

    public function test_b10_hooks_are_registered_once_in_the_admin() {
        $this->boot();
        $this->assertSame(['analyze_post_requirements', 'handle_post_change'], hooked('save_post'));
        $this->assertCount(3, hooked('delete_post'));
    }

    public function test_b10_block_editor_save_is_indexed() {
        $this->boot(['woocommerce/woocommerce.php'], false);
        $GLOBALS['OPT']['shypdr_enabled'] = 1;
        shypdr_run_full_rebuild(true);
        $this->save(mkpost(1, 'page', 'offers', '<!-- wp:woocommerce/cart /-->'));
        $this->assertSame(['woocommerce'], $this->written()['needs']['offers']);
    }

    public function test_b10_template_set_after_save_post_by_the_rest_api_is_seen() {
        $this->boot(['woocommerce/woocommerce.php'], false);
        $post = mkpost(1, 'page', 'offers', 'plain');
        do_action('save_post', 1, $post, true);
        $GLOBALS['META'][1]['_wp_page_template'] = 'woocommerce-wide.php';
        do_action('wp_after_insert_post', 1, $post, true, null);
        $this->assertSame(['woocommerce'], $this->lookup()['offers']);
    }

    public function test_b10_save_on_a_filtered_request_still_sees_the_hidden_plugins() {
        // The analyzer recognises unknown shortcodes by active plugin slug, and the loader shortened that list.
        $this->boot([], false);
        $GLOBALS['shypdr_mu_filter_data'] = ['filtered' => true, 'original_plugins' => [self::HD, 'learnpress/learnpress.php']];
        $this->save(mkpost(1, 'page', 'academy', '[learnpress_catalogue]'));
        $this->assertSame(['learnpress'], array_values($this->lookup()['academy']));
    }

    public function test_b11_second_save_within_a_minute_is_indexed_and_an_identical_third_does_nothing() {
        $this->boot();
        $post = mkpost(9, 'page', 'offers', '<p>coming soon</p>', '2026-12-31 10:00:00');
        $this->save($post);
        $this->assertSame([], $this->lookup()['offers']);

        $post->post_content = '[products limit="4"]';
        $post->post_modified_gmt = '2026-12-31 10:00:20';
        $this->save($post);
        $this->assertSame(['woocommerce'], $this->lookup()['offers']);

        $GLOBALS['N'] = [];
        $post->post_modified_gmt = '2026-12-31 10:00:40';
        $this->save($post);
        $this->assertSame(0, calls('update_post_meta'));
        $this->assertSame(0, calls('update_option:shypdr_url_requirements'));
        $this->assertSame(0, calls('db_queries'));
    }

    public function test_b11_elementor_data_change_alone_is_noticed() {
        $this->boot();
        $post = mkpost(9, 'page', 'offers');
        $this->save($post);
        $GLOBALS['META'][9]['_elementor_data'] = el(['woocommerce-products']);
        $this->save($post);
        $this->assertSame(['woocommerce'], $this->lookup()['offers']);
    }

    public function test_b11_unchanged_content_is_indexed_again_when_the_result_could_differ() {
        $this->boot();
        $post = mkpost(9, 'page', 'offers', '[products]');
        $this->save($post);

        $post->post_name = 'new-slug';
        $this->save($post);
        $this->assertSame(['woocommerce'], $this->lookup()['new-slug'], 'renamed');

        delete_option('shypdr_url_requirements');
        $this->save($post);
        $this->assertSame(['woocommerce'], $this->lookup()['new-slug'], 'index was cleared');

        $post->post_content = '[newgallery]';
        $this->save($post);
        $this->assertSame([], $this->lookup()['new-slug']);
        $GLOBALS['OPT']['active_plugins'][] = 'newgallery/newgallery.php';
        (new ReflectionProperty('SHYPDR_Content_Analyzer', 'active_plugins_cache'))->setValue(null, null); // the next request
        $this->save($post);
        $this->assertSame(['newgallery'], array_values($this->lookup()['new-slug']), 'plugin activated');

        $template = mkpost(50, 'elementor_library', 'single-page');
        $GLOBALS['META'][50] = ['_elementor_conditions' => ['include/singular/page'], '_elementor_data' => el(['woocommerce-products'])];
        $this->save($template);
        $this->save($post);
        $this->assertContains('woocommerce', $this->lookup()['new-slug'], 'theme-builder template changed');
    }

    public function test_p05_saving_does_not_delete_meta_nothing_writes() {
        $this->boot();
        $this->save(mkpost(1, 'page', 'offers', 'x'));
        $this->assertSame(0, calls('delete_post_meta'));
        $this->assertFalse(method_exists('SHYPDR_Detection_Cache', 'clear_post_cache'));
    }
}
