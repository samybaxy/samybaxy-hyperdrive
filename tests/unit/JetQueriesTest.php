<?php

use Jet_Engine\Query_Builder\Manager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/** Queries saved in JetEngine's Query Builder, against a stand-in: see tests/fixtures/jet-query-builder.php. */
final class JetQueriesTest extends UnitTestCase {

    const PLUGINS = ['jet-engine/jet-engine.php', 'woocommerce/woocommerce.php', 'learnpress/learnpress.php', 'fluentform/fluentform.php'];
    const EVERYTHING = ['fluentform', 'jet-engine', 'learnpress', 'samybaxy-hyperdrive', 'woocommerce'];

    protected function tearDown(): void {
        unset($_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI'], $_REQUEST['action']);
        parent::tearDown();
    }

    private function start_with(array $queries, $plugins = self::PLUGINS) {
        require_once SHYPDR_TESTS_PLUGIN_ROOT . '/tests/fixtures/jet-query-builder.php';
        Manager::$queries = $queries;
        Manager::$hidden = [];
        Manager::$fails = false;
        $this->boot($plugins);
        update_option('shypdr_enabled', 1);
    }

    private static function grid(array $settings) {
        return json_encode([['elType' => 'widget', 'widgetType' => 'jet-listing-grid', 'settings' => $settings, 'elements' => []]]);
    }

    private function page_with($query_id, $id = 1) {
        mkpost($id, 'page', "page-$id");
        $GLOBALS['META'][$id]['_elementor_data'] = self::grid(['custom_query' => 'yes', 'custom_query_id' => (string) $query_id]);
    }

    private function needs($name = 'page-1') {
        shypdr_run_full_rebuild(true);
        $plugins = $this->lookup()[$name] ?? [];
        sort($plugins);
        return $plugins;
    }

    public static function queries() {
        $shop = ['jet-engine', 'woocommerce'];
        $none = ['jet-engine'];
        $all = self::EVERYTHING;
        return [
            'posts'                  => [['posts', ['post_type' => ['post']]], $none],
            'products as posts'      => [['posts', ['post_type' => ['product'], 'posts_per_page' => 12]], $shop],
            'courses'                => [['posts', ['post_type' => ['lp_course']]], ['jet-engine', 'learnpress']],
            'product category'       => [['posts', ['tax_query' => [['taxonomy' => 'product_cat', 'terms' => '%current_terms%']]]], $shop],
            'terms'                  => [['terms', ['taxonomy' => ['product_tag']]], $shop],
            'post categories'        => [['terms', ['taxonomy' => ['category']]], $none],
            'any type'               => [['posts', ['post_type' => ['any']]], $all],
            'placeholder for a type' => [['posts', [], ['post_type' => '%query_var|type%']], $all],
            'placeholder elsewhere'  => [['posts', ['post_type' => ['post']], ['meta_query' => [['value' => '%current_id%']]]], $none],
            'woocommerce'            => [['wc-product-query', ['status' => 'publish']], $shop],
            'users'                  => [['users', ['role' => ['editor']]], $none],
            'current query'          => [['current-wp-query', []], $none],
            'content type'           => [['custom-content-type', ['content_type' => 'houses']], $none],
            'rest'                   => [['rest-api', ['endpoint' => 3]], $none],
            'sql post type'          => [['sql', ['manual_query' => "SELECT * FROM {prefix}posts WHERE post_type = 'product'"]], $shop],
            'sql table'              => [['sql', ['manual_query' => 'SELECT * FROM wp_wc_orders']], $shop],
            'sql class'              => [['sql', ['table' => 'things', 'cast_object_to' => 'WC_Product']], $shop],
            'sql other'              => [['sql', ['manual_query' => 'SELECT ID, post_title FROM wp_posts']], $none],
            'sql placeholder'        => [['sql', ['manual_query' => "SELECT * FROM wp_posts WHERE post_type = '%query_var|x%'"]], $all],
            'relation'               => [['relations', ['rel_id' => 4]], $all],
            'type of another plugin' => [['my-source', []], $all],
            'merged, not readable'   => [['merged-query', ['base_query_type' => 'posts']], $all],
        ];
    }

    #[DataProvider('queries')]
    public function test_query_brings_the_plugins_of_what_it_lists(array $query, array $expected) {
        $this->start_with([12 => $query]);
        $this->page_with(12);
        $this->assertSame($expected, $this->needs());
    }

    public function test_merged_query_brings_the_plugins_of_each_part_and_a_loop_ends() {
        $this->start_with([
            1 => ['merged-query', ['queries' => [['query_id' => '2'], ['query_id' => '3']]]],
            2 => ['posts', ['post_type' => ['product']]],
            3 => ['merged-query', ['queries' => [['query_id' => '4'], ['query_id' => '1']]]],
            4 => ['posts', ['post_type' => ['lp_course']]],
        ]);
        $this->page_with(1);
        $this->assertSame(['jet-engine', 'learnpress', 'woocommerce'], $this->needs());
    }

    public static function places() {
        return [
            'block'       => ['<!-- wp:jet-engine/listing-grid {"lisitng_id":"55","custom_query":true,"custom_query_id":"12"} /-->', null],
            'block, number' => ['<!-- wp:jet-engine/maps-listing {"custom_query_id":12} /-->', null],
            'shortcode'   => ['[jet_engine component="query" query_id="12"]', null],
            'dynamic tag' => ['', ['title' => 'x', '__dynamic__' => ['title' => '[elementor-tag id="a" name="count" settings="' . rawurlencode('{"query_id":"12"}') . '"]']]],
            'listing item' => ['', ['lisitng_id' => '100']],
        ];
    }

    #[DataProvider('places')]
    public function test_query_is_found_wherever_it_is_used($content, $settings) {
        $this->start_with([12 => ['posts', ['post_type' => ['product']]]]);
        mkpost(100, 'jet-engine', 'item');
        $GLOBALS['META'][100] = ['_listing_data' => ['source' => 'query', '_query_id' => '12']];
        mkpost(1, 'page', 'page-1', $content);
        if ($settings) {
            $GLOBALS['META'][1]['_elementor_data'] = self::grid($settings);
        }
        $this->assertSame(['jet-engine', 'woocommerce'], $this->needs());
    }

    public function test_other_numbers_are_not_taken_for_queries() {
        $this->start_with([12 => ['posts', ['post_type' => ['product']]]]);
        mkpost(1, 'page', 'loop', '<!-- wp:query {"queryId":12,"query":{"perPage":12,"offset":12}} --><!-- /wp:query -->');
        mkpost(2, 'page', 'columns');
        $GLOBALS['META'][2]['_elementor_data'] = self::grid(['posts_num' => '12']);
        $this->assertSame([], $this->needs('loop'));
        $this->assertSame(['jet-engine'], $this->needs('columns'));
    }

    public function test_deleted_query_needs_nothing_and_one_that_cannot_be_read_needs_everything() {
        $this->start_with([12 => ['posts', ['post_type' => ['post']]], 13 => (object) ['settings' => []]]);
        $this->page_with(99);
        $this->page_with(12, 2);
        $this->page_with(13, 3);
        $this->assertSame(['jet-engine'], $this->needs('page-1'));
        $this->assertSame(self::EVERYTHING, $this->needs('page-3'), 'other member names');
        Manager::$hidden = [12];
        $this->assertSame(self::EVERYTHING, $this->needs('page-2'), 'listed, but not given');
        Manager::$hidden = [];
        Manager::$fails = true;
        $this->assertSame(self::EVERYTHING, $this->needs('page-2'), 'an error');
        Manager::$fails = false;
        $GLOBALS['INIT'] = 'doing';
        $this->assertSame(self::EVERYTHING, $this->needs('page-2'), 'too early');
        $GLOBALS['INIT'] = 'done';
        $this->assertSame(['jet-engine'], $this->needs('page-2'));
    }

    #[RunInSeparateProcess, PreserveGlobalState(false)]
    public function test_query_builder_that_is_not_there_counts_as_unknown() {
        $this->boot(self::PLUGINS);
        update_option('shypdr_enabled', 1);
        $this->page_with(12);
        $this->assertSame(self::EVERYTHING, $this->needs());
    }

    public function test_without_jetengine_nothing_is_looked_up() {
        $this->start_with([12 => ['posts', ['post_type' => ['product']]]], ['woocommerce/woocommerce.php']);
        mkpost(1, 'page', 'page-1', '[x query_id="12"]');
        $this->assertSame([], $this->needs());
        do_action('shutdown');
        $this->assertArrayNotHasKey('shypdr_jet_queries', $GLOBALS['OPT']);
    }

    public function test_plugins_load_on_the_page_and_a_header_names_the_query() {
        // The loader never leaves fewer than three plugins
        $this->start_with([12 => ['posts', ['post_type' => ['product']]]], array_merge(self::PLUGINS, ['elementor/elementor.php', 'seo-plugin/seo.php']));
        $this->page_with(12);
        mkpost(2, 'page', 'about', 'plain');
        shypdr_run_full_rebuild(true);
        $options = ['options' => ['active_plugins' => $GLOBALS['OPT']['active_plugins']]];
        $this->assertContains('woocommerce', $this->request('/page-1/', $this->written(), $options)['loaded']);
        $this->assertNotContains('woocommerce', $this->request('/about/', $this->written(), $options)['loaded']);

        mkpost(100, 'elementor_library', 'header');
        $GLOBALS['META'][100] = ['_elementor_template_type' => 'header', '_elementor_data' => self::grid(['custom_query_id' => '12'])];
        shypdr_run_full_rebuild(true);
        $this->assertSame([['type' => 'query', 'name' => 'Query 12', 'in' => ['type' => 'elementor_library', 'name' => 'header']]], $GLOBALS['OPT']['shypdr_sitewide_sources']['woocommerce']);
    }

    public function test_edited_query_reaches_the_pages_that_use_it() {
        $this->start_with([12 => ['posts', ['post_type' => ['post']]]]);
        $this->page_with(12);
        $this->assertSame(['jet-engine'], $this->needs());
        $GLOBALS['CRON'] = [];
        do_action('shutdown');
        $this->assertSame([], $GLOBALS['CRON'], 'nothing changed');

        // The request that saves it still has the old settings
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI'] = '/wp-json/jet-engine/v2/edit-query/12/';
        do_action('shutdown');
        $this->assertSame(['shypdr_check_queries'], array_keys($GLOBALS['CRON']));

        Manager::$queries[12][1] = ['post_type' => ['product']];
        $GLOBALS['CRON'] = [];
        do_action('shypdr_check_queries');
        $this->assertSame(['shypdr_rebuild_sitewide'], array_keys($GLOBALS['CRON']));
        $GLOBALS['CRON'] = [];
        do_action('shypdr_rebuild_sitewide');
        $this->assertEqualsCanonicalizing(['jet-engine', 'woocommerce'], $this->lookup()['page-1']);

        // Changed again at once: looked at later, not forgotten
        Manager::$queries[12][1] = ['post_type' => ['lp_course']];
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $GLOBALS['CRON'] = [];
        do_action('shutdown');
        $this->assertSame(['shypdr_check_queries'], array_keys($GLOBALS['CRON']));
        $GLOBALS['OPT']['shypdr_jet_queries']['changed'] -= 200;
        $GLOBALS['CRON'] = [];
        do_action('shypdr_check_queries');
        $this->assertSame(['shypdr_rebuild_sitewide'], array_keys($GLOBALS['CRON']));
    }

    public function test_settings_pages_say_when_never_restrict_is_needed() {
        foreach ([[self::PLUGINS, true], [['woocommerce/woocommerce.php'], false]] as [$plugins, $expected]) {
            foreach (['', 'scanner'] as $tab) {
                $this->start_with([], $plugins);
                $_GET = ['tab' => $tab];
                ob_start();
                (new SHYPDR_Main())->render_settings_page();
                $page = ob_get_clean();
                $this->assertStringContainsString('When you need &quot;Never restrict&quot;', $page, "tab '$tab'");
                $this->assertSame($expected, strpos($page, 'Custom code changes what a JetEngine query lists.') !== false, "tab '$tab'");
            }
        }
        $_GET = [];
    }

    public function test_visitors_and_other_requests_queue_nothing() {
        $this->start_with([12 => ['posts', ['post_type' => ['post']]]]);
        $this->needs();
        Manager::$queries[12][1] = ['post_type' => ['product']];
        $GLOBALS['CRON'] = [];
        $GLOBALS['CAN'] = false;
        do_action('shutdown');
        $GLOBALS['CAN'] = true;
        $GLOBALS['AJAX'] = true;
        do_action('shutdown');
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_REQUEST['action'] = 'heartbeat';
        do_action('shutdown');
        $this->assertSame([], $GLOBALS['CRON']);

        $_SERVER['REQUEST_METHOD'] = 'GET';
        $this->boot(self::PLUGINS, false);
        $this->assertNotContains('handle_request_end', hooked('shutdown'));
    }
}
