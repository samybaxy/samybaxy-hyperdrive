<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/** Baseline: behaviour that was already correct in 6.1.10 and must stay. */
#[Group('baseline')]
final class LoaderTest extends LoaderTestCase {

    #[DataProvider('shopUrls')]
    public function test_shop_urls_load_woocommerce_and_its_addons($uri) {
        $this->assertRestrictableLoaded(self::WOO, $this->request($uri));
    }

    public static function shopUrls() {
        return self::named(['/shop/', '/product/x/', '/cart/', '/checkout/', '/my-account/orders/', '/shop', '/checkout/order-received/5/?key=k', '/product-category/shirts/']);
    }

    public function test_ordinary_page_restricts_only_restrictable_plugins() {
        $this->assertRestrictableLoaded([], $this->request('/about/'));
        $this->assertRestrictableLoaded([], $this->request('/'));
    }

    public function test_another_ecosystem_url_loads_only_that_ecosystem() {
        $this->assertRestrictableLoaded(self::LMS, $this->request('/courses/php/'));
    }

    #[DataProvider('bypassUrls')]
    public function test_bypass_urls_are_never_filtered($uri) {
        $r = $this->request($uri);
        $this->assertBypassed($r);
        $this->assertFullList($r);
    }

    public static function bypassUrls() {
        return self::named([
            '/wp-admin/', '/wp-admin/options.php', '/wp-login.php', '/wp-json/wp/v2/posts', '/?rest_route=/wp/v2/posts',
            '/wp-admin/admin-ajax.php', '/?wc-ajax=update_order_review', '/?wc-api=WC_Gateway_Test', '/wc-api/wc_gateway_test/',
            '/index.php?foo=1&wc-api=test&ref=9', '/xmlrpc.php', '/wp-activate.php', '/wp-signup.php',
            '/about/?action=activate', '/about/?action=deactivate-selected',
        ]);
    }

    #[DataProvider('bypassConstants')]
    public function test_bypass_constants($name) {
        $this->assertBypassed($this->request('/about/', [], ['constants' => [$name => true]]));
        $this->assertFalse($this->request('/about/', [], ['constants' => [$name => false]])['bypassed']);
    }

    public static function bypassConstants() {
        return self::named(['DOING_CRON', 'WP_CLI', 'DOING_AJAX', 'REST_REQUEST', 'WP_IMPORTING', 'WPSC_CACHE_PRELOAD_IN_PROGRESS', 'WP_ROCKET_PRELOAD', 'LSCACHE_IS_ESI']);
    }

    #[DataProvider('warmers')]
    public function test_cache_warmers_get_the_full_list($ua) {
        $this->assertBypassed($this->request('/about/', [], ['user_agent' => "Mozilla/5.0 ($ua; 1.0)"]));
    }

    public static function warmers() {
        return self::named(['WP Rocket/Preload', 'wprocket', 'lscache_runner', 'lscache_walker', 'lsrunner', 'Cache Crawler', 'cache-warmer', 'Super Cache Preload', 'NitroPack', 'ShortPixel']);
    }

    public function test_ordinary_browser_is_filtered() {
        $this->assertFalse($this->request('/about/', [], ['user_agent' => 'Mozilla/5.0 (X11; Linux x86_64)'])['bypassed']);
    }

    public function test_admin_request_is_not_filtered() {
        $this->assertBypassed($this->request('/about/', [], ['is_admin' => true]));
    }

    public function test_no_filtering_when_disabled_or_payload_missing_or_malformed() {
        $this->assertBypassed($this->request('/about/', ['enabled' => false]));
        $this->assertBypassed($this->request('/about/', [], ['options' => ['shypdr_mu_payload' => null]]));
        $this->assertBypassed($this->request('/about/', [], ['options' => ['shypdr_mu_payload' => 'garbage']]));
    }

    public function test_no_filtering_when_the_main_plugin_is_inactive() {
        $active = array_values(array_diff(self::active(), [self::HD]));
        $this->assertBypassed($this->request('/about/', [], ['options' => ['active_plugins' => $active]]));
    }

    public function test_legacy_separate_options_are_used_when_the_payload_is_missing() {
        $p = self::payload();
        $r = $this->request('/landing/', [], ['options' => [
            'shypdr_mu_payload'           => null,
            'shypdr_enabled'              => 1,
            'shypdr_restrictable_plugins' => $p['restrictable'],
            'shypdr_restriction_rules'    => $p['rules'],
            'shypdr_url_requirements'     => ['landing' => ['woocommerce']],
            'shypdr_dependency_map'       => $p['dep_map'],
        ]]);
        $this->assertRestrictableLoaded(self::WOO, $r);
    }

    public function test_empty_restrictable_set_returns_the_full_list() {
        $this->assertFullList($this->request('/about/', ['restrictable' => []]));
    }

    public function test_fewer_than_three_remaining_plugins_returns_the_full_list() {
        $active = [self::HD, 'woocommerce/woocommerce.php', 'elementor/elementor.php'];
        $r = $this->request('/about/', [], ['options' => ['active_plugins' => $active]]);
        $this->assertFalse($r['bypassed']);
        $this->assertSame(['samybaxy-hyperdrive', 'woocommerce', 'elementor'], $r['loaded']);
    }

    #[DataProvider('anyUrls')]
    public function test_sitewide_plugin_loads_everywhere($uri) {
        $this->assertContains('woocommerce', $this->request($uri, ['sitewide' => ['woocommerce']])['loaded']);
    }

    public static function anyUrls() {
        return self::named(['/', '/about/', '/courses/', '/a/b/c/']);
    }

    public function test_search_loads_every_ecosystem() {
        $this->assertFullList($this->request('/?s=term'));
        $this->assertFullList($this->request('/search/term/'));
    }

    public function test_index_hit_by_slug_and_by_path() {
        $lookup = ['landing' => ['woocommerce'], 'path:services/offers' => ['learnpress']];
        $this->assertRestrictableLoaded(self::WOO, $this->request('/landing/', ['lookup' => $lookup]));
        $this->assertRestrictableLoaded(self::WOO, $this->request('/deep/landing/?utm_source=x', ['lookup' => $lookup]));
        $this->assertRestrictableLoaded(self::LMS, $this->request('/services/offers/', ['lookup' => $lookup]));
        $this->assertRestrictableLoaded([], $this->request('/elsewhere/offers/', ['lookup' => $lookup]));
    }

    #[DataProvider('frontNames')]
    public function test_legacy_front_page_names_apply_to_the_home_page($name) {
        $this->assertRestrictableLoaded(self::WOO, $this->request('/', ['lookup' => [$name => ['woocommerce']]]));
    }

    public static function frontNames() {
        return self::named(['home', 'front-page', 'homepage', 'frontpage']);
    }

    public function test_logged_in_only_rule() {
        $rules = ['learnpress' => ['keywords' => ['courses'], 'logged_in_only' => true]];
        $this->assertRestrictableLoaded([], $this->request('/courses/', ['rules' => $rules]));
        $this->assertRestrictableLoaded(self::LMS, $this->request('/courses/', ['rules' => $rules], ['cookies' => ['wordpress_logged_in_abc' => 'x']]));
    }

    public function test_uppercase_custom_keyword_still_matches() {
        $rules = ['learnpress' => ['keywords' => ['Academy'], 'logged_in_only' => false]];
        $this->assertRestrictableLoaded(self::LMS, $this->request('/Academy/', ['rules' => $rules]));
    }

    public function test_exception_inside_the_filter_returns_the_full_list() {
        // A string where a list is expected makes array_merge() throw.
        $r = $this->request('/broken/', ['lookup' => ['broken' => 'woocommerce']]);
        $this->assertFalse($r['bypassed']);
        $this->assertFullList($r);
    }

    public function test_second_call_returns_the_same_list() {
        $r = $this->request('/about/', [], ['call_twice' => true]);
        $this->assertSame($r['loaded'], $r['loaded_again']);
        $this->assertRestrictableLoaded([], $r);
    }

    #[DataProvider('payloadKeys')]
    public function test_payload_with_missing_or_wrong_typed_keys($key) {
        foreach (['text', 5, null] as $bad) {
            $r = $this->request('/shop/', [$key => $bad]);
            $this->assertContains('seo-plugin', $r['loaded']);
            if ($key === 'restrictable') {
                $this->assertFullList($r);
            }
        }
    }

    public static function payloadKeys() {
        return self::named(['restrictable', 'rules', 'lookup', 'dep_map', 'sitewide']);
    }

    public function test_payload_holding_only_the_enabled_flag_returns_the_full_list() {
        $this->assertFullList($this->request('/about/', [], ['options' => ['shypdr_mu_payload' => ['enabled' => true]]]));
    }

    public function test_constants_are_defined_even_when_the_loader_steps_aside() {
        $this->assertTrue($this->request('/wp-admin/')['constants_defined']);
    }

    public function test_plugin_and_loader_declare_one_version() {
        // B-16 compares the two at runtime; a mismatch would make every site reinstall the loader over and over.
        $main = file_get_contents(SHYPDR_TESTS_PLUGIN_ROOT . '/samybaxy-hyperdrive.php');
        $mu   = file_get_contents(SHYPDR_TESTS_PLUGIN_ROOT . '/mu-loader/shypdr-mu-loader.php');
        preg_match("/define\('SHYPDR_VERSION', '([^']+)'\)/", $main, $a);
        preg_match("/define\('SHYPDR_MU_LOADER_VERSION', '([^']+)'\)/", $mu, $b);
        preg_match('/^ \* Version: (.+)$/m', $main, $c);
        preg_match('/^ \* Version: (.+)$/m', $mu, $d);
        $this->assertSame([$a[1], $a[1], $a[1]], [$b[1], trim($c[1]), trim($d[1])]);
    }
}
