<?php

use PHPUnit\Framework\Attributes\DataProvider;

/** Menu links to things that a plugin registers: visible without loading the plugin on every page. */
final class MenuLinksTest extends UnitTestCase {

    private function site(array $plugins = []) {
        $this->boot(array_merge(['elementor/elementor.php', 'woocommerce/woocommerce.php', 'learnpress/learnpress.php'], $plugins));
        update_option('shypdr_enabled', 1);
        $GLOBALS['TAXONOMIES']['product_cat'] = [['product'], 'product-category'];
        $GLOBALS['TERMS'][5] = ['product_cat', 'Shirts', 'shirts'];
        mkpost(3, 'product', 'blue-shirt', 'plain');
        mkpost(4, 'page', 'about', 'plain');
    }

    private function item($type, $object, $object_id, $title = '', $id = 81) {
        mkpost($id, 'nav_menu_item', "item-$id")->post_title = $title;
        $GLOBALS['META'][$id] = ['_menu_item_type' => $type, '_menu_item_object' => $object, '_menu_item_object_id' => (string) $object_id];
    }

    private function sitewide() {
        shypdr_run_full_rebuild(true);
        return $GLOBALS['OPT']['shypdr_sitewide_plugins'];
    }

    /** A page view on which the loader left these plugins out. */
    private function filteredRequest(array $restricted = ['woocommerce', 'learnpress']) {
        $GLOBALS['shypdr_mu_filter_data'] = ['filtered_count' => count($restricted), 'restricted_plugins' => $restricted, 'original_plugins' => $GLOBALS['OPT']['active_plugins']];
        $GLOBALS['UNREGISTERED'] = ['product', 'lp_course'];
        unset($GLOBALS['TAXONOMIES']['product_cat']);
        (new ReflectionProperty('SHYPDR_Runtime', 'instance'))->setValue(null, null);
        $this->boot(['elementor/elementor.php'], false);
    }

    /** What the visitor sees: core drops invalid items. */
    private static function shown($id = 81) {
        $item = wp_setup_nav_menu_item(clone get_post($id));
        return empty($item->_invalid) ? [$item->title, $item->url] : null;
    }

    #[DataProvider('links')]
    public function test_link_is_shown_without_its_plugin($type, $object, $object_id, $title, array $expected) {
        $this->site();
        $this->item($type, $object, $object_id, $title);
        $this->assertSame([], $this->sitewide());
        $before = self::shown();
        $this->assertSame($expected, $before);
        $this->filteredRequest();
        $this->assertSame($before, self::shown());
    }

    public static function links() {
        return [
            'product category'             => ['taxonomy', 'product_cat', 5, '', ['Shirts', 'http://example.test/product-category/shirts/']],
            'product category, own title'  => ['taxonomy', 'product_cat', 5, 'Our shirts', ['Our shirts', 'http://example.test/product-category/shirts/']],
            'product'                      => ['post_type', 'product', 3, '', ['blue-shirt', 'http://example.test/product/blue-shirt/']],
            'course archive'               => ['post_type_archive', 'lp_course', -2, '', ['All lp_course', 'http://example.test/lp_course-archive/']],
            'course archive, own title'    => ['post_type_archive', 'lp_course', -2, 'Learn', ['Learn', 'http://example.test/lp_course-archive/']],
        ];
    }

    #[DataProvider('hiddenTargets')]
    public function test_link_to_something_not_published_is_neither_shown_nor_a_reason_to_load($type, $object, $id, $status) {
        $this->site();
        if ($status) {
            mkpost($id, $object, 'x', 'plain', '2026-01-01 00:00:00', 0, $status);
        }
        $this->item($type, $object, $id);
        $this->assertSame([], $this->sitewide());
        $this->filteredRequest();
        $this->assertNull(self::shown());
    }

    public static function hiddenTargets() {
        return [
            'trash' => ['post_type', 'product', 9, 'trash'], 'draft' => ['post_type', 'product', 9, 'draft'], 'private' => ['post_type', 'product', 9, 'private'],
            'deleted post' => ['post_type', 'product', 9, ''], 'deleted term' => ['taxonomy', 'product_cat', 9, ''],
        ];
    }

    public function test_status_of_the_target_counts_even_before_the_stored_link_is_updated() {
        $this->site();
        $this->item('post_type', 'product', 3);
        $this->sitewide();
        $this->filteredRequest();
        $GLOBALS['POSTS'][3]->post_status = 'draft';
        $this->assertNull(self::shown());
    }

    #[DataProvider('untrusted')]
    public function test_plugin_loads_everywhere_when_the_address_cannot_be_trusted($plugin, $prepare) {
        $this->site($plugin ? ["$plugin/$plugin.php"] : []);
        $this->item('taxonomy', 'product_cat', 5);
        $prepare();
        $this->assertSame(['woocommerce'], $this->sitewide());
        $this->assertSame([], $GLOBALS['OPT']['shypdr_menu_links'] ?? []);
    }

    public static function untrusted() {
        $nothing = static function () {};
        return [
            'translation plugin'            => ['polylang', $nothing],
            'filtered home address'         => ['', static fn() => add_filter('home_url', static fn($url) => $url)],
            'another plugin changes it'     => ['', static fn() => add_filter('wp_setup_nav_menu_item', static function ($item) { $item->url .= '?member=1'; return $item; })],
            'another plugin hides it'       => ['', static fn() => add_filter('wp_setup_nav_menu_item', static function ($item) { $item->_invalid = true; return $item; })],
            'taxonomy is not registered'    => ['', static function () { unset($GLOBALS['TAXONOMIES']['product_cat']); }],
        ];
    }

    /** Nothing that core or another plugin hides for a reason of its own may appear. */
    public function test_only_the_missing_plugin_is_a_reason_to_put_a_link_back() {
        $this->site();
        $this->item('taxonomy', 'product_cat', 5);
        $this->item('taxonomy', 'gone', 5, 'Gone', 82);
        $this->sitewide();

        $this->filteredRequest(['learnpress']); // WooCommerce is not active any more
        $this->assertNull(self::shown());

        $this->filteredRequest();
        $this->assertNull(self::shown(82));
        $GLOBALS['META'][81]['_menu_item_object_id'] = '6'; // links to another category since
        $this->assertNull(self::shown());
        $GLOBALS['META'][81]['_menu_item_object_id'] = '5';
        $this->assertNotNull(self::shown());

        add_filter('wp_setup_nav_menu_item', static function ($item) { $item->_invalid = true; return $item; });
        $this->assertNull(self::shown(), 'hidden by another plugin');
    }

    public function test_type_that_is_registered_is_left_to_core() {
        $this->site();
        $this->item('taxonomy', 'product_cat', 5);
        $this->sitewide();
        $this->filteredRequest();
        $GLOBALS['TAXONOMIES']['product_cat'] = [['product'], 'product-category'];
        unset($GLOBALS['TERMS'][5]);
        $this->assertNull(self::shown());
    }

    public function test_nothing_is_hooked_when_every_plugin_is_loaded() {
        $this->site();
        $this->assertSame([], hooked('wp_setup_nav_menu_item'));
        $this->assertSame([], hooked('pre_update_option_rewrite_rules'));
    }

    public function test_links_are_stored_outside_the_autoloaded_options() {
        $this->site();
        $this->item('taxonomy', 'product_cat', 5);
        $this->sitewide();
        $this->assertFalse($GLOBALS['OPT_AUTOLOAD']['shypdr_menu_links']);
        $this->assertSame('/product-category/shirts/', $GLOBALS['OPT']['shypdr_menu_links'][81]['url']);
        $this->assertStringNotContainsString('Shirts', serialize($GLOBALS['OPT']['shypdr_mu_payload']));
        $GLOBALS['HOME'] = 'https://new.test/shop';
        $this->filteredRequest();
        $this->assertSame('https://new.test/shop/product-category/shirts/', self::shown()[1]);
    }

    #[DataProvider('changes')]
    public function test_stored_link_follows_a_change($change, $expected) {
        $this->site();
        $this->item('taxonomy', 'product_cat', 5);
        $this->item('post_type', 'product', 3, '', 82);
        $this->sitewide();
        $change();
        do_action('shutdown');
        $links = $GLOBALS['OPT']['shypdr_menu_links'];
        $this->assertSame($expected, [$links[81]['title'], $links[81]['url'], $links[82]['url']]);
    }

    public static function changes() {
        $term = static function () { do_action('saved_term', 5, 5, 'product_cat', true, []); };
        return [
            'term renamed'     => [static function () use ($term) { $GLOBALS['TERMS'][5] = ['product_cat', 'Tops', 'tops']; $term(); }, ['Tops', '/product-category/tops/', '/product/blue-shirt/']],
            'term deleted'     => [static function () { unset($GLOBALS['TERMS'][5]); do_action('delete_term', 5, 5, 'product_cat', null, []); }, ['', '', '/product/blue-shirt/']],
            'product renamed'  => [static function () { $p = get_post(3); $p->post_name = 'red'; do_action('save_post', 3, $p, true); }, ['Shirts', '/product-category/shirts/', '/product/red/']],
            'product trashed'  => [static function () { $p = get_post(3); $p->post_status = 'trash'; do_action('save_post', 3, $p, true); }, ['Shirts', '/product-category/shirts/', '']],
            'product deleted'  => [static function () { do_action('delete_post', 3, get_post(3)); unset($GLOBALS['POSTS'][3]); }, ['Shirts', '/product-category/shirts/', '']],
            'new permalinks'   => [static function () { $GLOBALS['TAXONOMIES']['product_cat'][1] = 'c'; update_option('rewrite_rules', ['x' => 'y']); }, ['Shirts', '/c/shirts/', '/product/blue-shirt/']],
            'other post'       => [static function () { do_action('save_post', 4, get_post(4), true); }, ['Shirts', '/product-category/shirts/', '/product/blue-shirt/']],
        ];
    }

    public function test_new_and_removed_menu_items_are_followed_without_cron() {
        $this->site();
        $this->item('taxonomy', 'product_cat', 5);
        $this->sitewide();
        $this->item('post_type', 'product', 3, '', 82);
        do_action('wp_update_nav_menu_item', 1, 82, []);
        do_action('shutdown');
        $this->assertSame([81, 82], array_keys($GLOBALS['OPT']['shypdr_menu_links']));
        unset($GLOBALS['POSTS'][81]);
        do_action('wp_update_nav_menu_item', 1, 82, []);
        do_action('shutdown');
        $this->assertSame([82], array_keys($GLOBALS['OPT']['shypdr_menu_links']));
    }

    public function test_change_in_a_filtered_request_waits_for_a_complete_one() {
        $this->site();
        $this->item('taxonomy', 'product_cat', 5);
        $this->sitewide();
        $stored = $GLOBALS['OPT']['shypdr_menu_links'];
        $this->filteredRequest();
        $GLOBALS['CRON'] = [];
        do_action('saved_term', 5, 5, 'product_cat', true, []);
        do_action('shutdown');
        $this->assertSame($stored, $GLOBALS['OPT']['shypdr_menu_links']);
        $this->assertArrayHasKey('shypdr_refresh_sitewide', $GLOBALS['CRON']);
    }

    /* Rewrite rules made by a request that has not loaded every plugin -------- */

    public function test_filtered_request_does_not_store_incomplete_rewrite_rules() {
        $this->site();
        $GLOBALS['OPT']['rewrite_rules'] = '';
        $this->filteredRequest();
        $GLOBALS['CRON'] = [];
        update_option('rewrite_rules', ['only' => 'pages']);
        $this->assertSame('', $GLOBALS['OPT']['rewrite_rules']);
        $this->assertArrayHasKey('shypdr_make_rewrite_rules', $GLOBALS['CRON']);
        do_action('shypdr_make_rewrite_rules');
        $this->assertSame(0, calls('flush_rewrite_rules'), 'still filtered');

        unset($GLOBALS['shypdr_mu_filter_data']);
        do_action('shypdr_make_rewrite_rules');
        $this->assertSame(1, calls('flush_rewrite_rules'));

        $GLOBALS['OPT']['rewrite_rules'] = ['all' => 'rules'];
        update_option('rewrite_rules', ['only' => 'pages']);
        $this->assertSame(['all' => 'rules'], $GLOBALS['OPT']['rewrite_rules']);
        update_option('rewrite_rules', '');
        $this->assertSame('', $GLOBALS['OPT']['rewrite_rules'], 'a flush goes through');
    }
}
