<?php

require_once __DIR__ . '/../fixtures/site.php';
require_once __DIR__ . '/../fixtures/payload-v2.php';

/** P-03, P-07, P-09: format 3 of the data for the MU-loader. */
final class MuPayloadTest extends UnitTestCase {

    // Whole parts of an address are compared since format 3; before, the beginning or end of one was enough.
    const WORD_PARTS = [
        '/productivity-tips/'    => 'begins like "product"',
        '/shopify-alternatives/' => 'begins like "shop"',
        '/cartoon-gallery/'      => 'begins like "cart"',
        '/my-workshop/2/'        => 'ends like "shop"',
        '/partnerships/'         => 'begins like "partner"',
        '/coursework/'           => 'begins like "course"',
        '/information/'          => 'contains no keyword at all',
        '/platform/'             => 'ends like "form"',
        '/production/line/'      => 'begins like "product"',
    ];

    const STILL_FOUND = ['/product-tag/red/', '/product-category/shirts/page/2/', '/PRODUCT/x/', '/a/cart/b/', '/course-category/php/', '/become-an-affiliate/', '/affiliate-area/', '/contact-us/',
        '/booking-form/', '/my-account/orders/', '/index.php/shop/', '/shop.html', '/checkout/order-received/7/?key=x', '/partner-program/', '/offers/2/', '/search/x/', '/?s=x', '/ref/12/', '/?product=x'];

    private function buildSite() {
        $this->boot();
        shypdr_tests_fixture_site();
        shypdr_run_full_rebuild(true);
        return $GLOBALS['OPT']['shypdr_mu_payload'];
    }

    /** URL => what the second payload leaves out and the first does not, and the other way round. */
    private function differences(array $uris, array $first, array $second) {
        $options = ['options' => ['active_plugins' => $GLOBALS['OPT']['active_plugins'], 'shypdr_mu_payload' => null]];
        $started = [];
        foreach ($uris as $uri) {
            foreach ([$first, $second] as $payload) {
                $options['options']['shypdr_mu_payload'] = $payload;
                $started[$uri][] = $this->start($uri, [], $options);
            }
        }
        $result = [];
        foreach ($started as $uri => $pair) {
            [$a, $b] = array_map(fn($s) => $this->finish($s)['loaded'], $pair);
            $this->assertNotEmpty($a);
            if ($a !== $b) {
                $result[$uri] = [array_values(array_diff($a, $b)), array_values(array_diff($b, $a))];
            }
        }
        return $result;
    }

    public function test_p03_both_formats_lead_to_the_same_decisions() {
        $payload = $this->buildSite();
        $uris = array_merge(SHYPDR_FIXTURE_URLS, self::STILL_FOUND, array_keys(self::WORD_PARTS));
        $this->assertSame([], $this->differences($uris, shypdr_tests_payload_v2(), $payload + ['loose' => true]));
    }

    public function test_p09_only_parts_of_words_are_no_longer_found() {
        $payload = $this->buildSite();
        $differences = $this->differences(array_merge(SHYPDR_FIXTURE_URLS, self::STILL_FOUND, array_keys(self::WORD_PARTS)), shypdr_tests_payload_v2(), $payload);
        $this->assertSame([], array_diff(array_keys($differences), array_keys(self::WORD_PARTS)));
        $this->assertSame(['/information/', '/platform/'], array_values(array_diff(array_keys(self::WORD_PARTS), array_keys($differences))), 'Not found before either, or needed by nothing');
        foreach ($differences as $uri => [$no_longer, $new]) {
            $this->assertNotEmpty($no_longer, $uri);
            $this->assertSame([], $new, $uri);
        }
    }

    public function test_p09_rules_of_an_earlier_release_are_read_as_before() {
        $payload = $this->buildSite();
        $this->assertArrayNotHasKey('loose', $payload);
        update_option('shypdr_data_version', 'older');
        SHYPDR_Mu_Payload::write();
        $this->assertTrue($GLOBALS['OPT']['shypdr_mu_payload']['loose']);
    }

    public function test_p03_front_page_names_of_an_earlier_release_are_kept_until_the_rebuild() {
        $this->buildSite();
        $GLOBALS['OPT']['shypdr_data_version'] = 'older';
        update_option('shypdr_url_requirements', ['home' => ['learnpress']]);
        $this->assertContains('learnpress', $this->written()['needs']['front:']);
    }

    public function test_p03_payload_holds_nothing_the_loader_cannot_act_on() {
        $payload = $this->buildSite();
        $text = serialize($payload);
        foreach (['id:', 'path:', 'shortcodes', 'elementor', 'jet-engine', 'plugins_depending', 'seo-plugin'] as $useless) {
            $this->assertStringNotContainsString($useless, $text);
        }
        $this->assertSame(array_unique($payload['sets'], SORT_REGULAR), $payload['sets']);
        $this->assertSame([], $payload['restrictable'], 'All that older loaders look at');

        update_option('permalink_structure', '/archives/%post_id%');
        $this->assertStringContainsString('id:', serialize($GLOBALS['OPT']['shypdr_mu_payload']));
    }

    public function test_p03_inactive_plugin_is_not_listed_so_that_it_loads_when_it_comes_back() {
        $this->buildSite();
        $active = $GLOBALS['OPT']['active_plugins'];
        $GLOBALS['OPT']['active_plugins'] = array_values(array_diff($active, ['jet-woo-builder/jet-woo-builder.php']));
        SHYPDR_Mu_Payload::write();
        $loaded = $this->request('/shop/', $GLOBALS['OPT']['shypdr_mu_payload'], ['options' => ['active_plugins' => $active]])['loaded'];
        $this->assertContains('jet-woo-builder', $loaded);
    }

    public function test_p03_old_loaders_and_payloads_from_the_future_leave_nothing_out() {
        $payload = $this->buildSite();
        $options = ['options' => ['active_plugins' => $GLOBALS['OPT']['active_plugins'], 'shypdr_mu_payload' => $payload]];
        foreach (['6.1.10', '6.1.11'] as $version) {
            foreach (['/', '/about/', '/shop/', '/?s=x', '/not-a-page/'] as $uri) {
                $this->assertCount(count($options['options']['active_plugins']), $this->request($uri, [], $options, SHYPDR_TESTS_PLUGIN_ROOT . "/tests/fixtures/loader-$version.php")['loaded'], "$version $uri");
            }
        }
        $options['options']['shypdr_mu_payload']['v'] = 4;
        $this->assertBypassed($this->request('/about/', [], $options));
    }

    public function test_p03_damaged_members_never_restrict_more() {
        $payload = $this->buildSite();
        $all = count($GLOBALS['OPT']['active_plugins']);
        foreach (['sets' => [], 'pages' => ['about' => 'x'], 'with' => ['woocommerce' => 'x']] as $member => $value) {
            $options = ['options' => ['active_plugins' => $GLOBALS['OPT']['active_plugins'], 'shypdr_mu_payload' => [$member => $value] + $payload]];
            $uri = ['sets' => '/offers/', 'pages' => '/about/', 'with' => '/shop/'][$member];
            $this->assertCount($all, $this->request($uri, [], $options)['loaded'], $member);
        }
    }

    public function test_p07_rebuild_writes_the_payload_and_empties_the_page_cache_once() {
        $this->buildSite();
        mkpost(900, 'page', 'added-since', '[products]');
        foreach (['shypdr_restrictable_plugins', 'shypdr_restriction_rules', 'shypdr_dependency_map', 'shypdr_url_requirements', 'shypdr_sitewide_plugins'] as $option) {
            $GLOBALS['OPT'][$option] = ['x' => []]; // each will be stored again
        }
        $purged = 0;
        add_action('litespeed_purge_all', static function () use (&$purged) {
            $purged++;
        });
        defined('LSCWP_V') || define('LSCWP_V', '1');
        $before = calls('update_option:shypdr_mu_payload');
        shypdr_run_full_rebuild(true);
        $this->assertSame(1, calls('update_option:shypdr_mu_payload') - $before);
        $this->assertSame(1, $purged);
    }
}
