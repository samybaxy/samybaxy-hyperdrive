<?php

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Loader fixes from audit phase 1. Unless a test says otherwise the payload is the one 6.1.10 writes, so
 * these also prove that the new loader protects a site before its payload has been rebuilt.
 */
final class LoaderFindingsTest extends LoaderTestCase {

    /* B-01: saving active_plugins on a filtered request --------------------- */

    public function test_b01_front_end_deactivation_keeps_restricted_plugins_stored() {
        $r = $this->request('/about/', [], ['deactivate' => ['seo-plugin/seo.php']]);
        $this->assertSame(['samybaxy-hyperdrive', 'elementor', 'woocommerce', 'jet-woo-builder', 'woocommerce-gateway-stripe', 'affiliate-wp', 'learnpress'], $r['stored']);
        $this->assertEqualsCanonicalizing(['samybaxy-hyperdrive', 'elementor'], $r['loaded_after_write']);
    }

    public function test_b01_two_deactivations_in_one_request_both_stick() {
        $r = $this->request('/about/', [], ['deactivate' => ['seo-plugin/seo.php', 'elementor/elementor.php']]);
        $this->assertSame(array_merge(['samybaxy-hyperdrive'], self::WOO, self::AFFILIATE, self::LMS), $r['stored']);
    }

    public function test_b01_activation_is_stored_and_hides_nothing_for_good() {
        $r = $this->request('/about/', [], ['activate' => ['new-plugin/new.php'], 'deactivate' => ['seo-plugin/seo.php']]);
        $this->assertContains('new-plugin', $r['stored']);
        $this->assertNotContains('seo-plugin', $r['stored']);
        $this->assertSame([], array_diff(self::WOO, $r['stored']));
        $this->assertContains('new-plugin', $r['loaded_after_write']);
        $this->assertNotContains('woocommerce', $r['loaded_after_write']);
    }

    public function test_b01_unfiltered_request_saves_exactly_what_was_asked() {
        $r = $this->request('/?s=x', [], ['deactivate' => ['woocommerce/woocommerce.php']]);
        $this->assertNotContains('woocommerce', $r['stored']);
        $this->assertCount(count(self::active()) - 1, $r['stored']);
    }

    public function test_b01_two_deactivations_stick_even_when_nothing_is_hidden() {
        $r = $this->request('/?s=x', [], ['deactivate' => ['seo-plugin/seo.php', 'elementor/elementor.php']]);
        $this->assertNotContains('seo-plugin', $r['stored']);
        $this->assertNotContains('elementor', $r['stored']);
    }

    /* B-02 and the kill switch ---------------------------------------------- */

    public function test_b02_multisite_is_left_alone() {
        $r = $this->request('/about/', [], [
            'multisite'    => true,
            'site_options' => ['active_sitewide_plugins' => ['net-a/a.php' => 1, 'net-b/b.php' => 1, 'net-c/c.php' => 1]],
        ]);
        $this->assertBypassed($r);
        $this->assertFullList($r);
        $this->assertSame(['net-a', 'net-b', 'net-c'], $r['network']);
        $this->assertTrue($r['constants_defined']);
    }

    public function test_kill_switch() {
        $r = $this->request('/about/', [], ['constants' => ['SHYPDR_DISABLE' => true]]);
        $this->assertBypassed($r);
        $this->assertTrue($r['constants_defined']);
        $this->assertFalse($this->request('/about/', [], ['constants' => ['SHYPDR_DISABLE' => false]])['bypassed']);
    }

    /* B-04: features triggered by a query key or cookie --------------------- */

    #[DataProvider('queryKeys')]
    public function test_b04_query_key_loads_its_ecosystem($uri, $expected) {
        $this->assertRestrictableLoaded($expected, $this->request($uri));
    }

    public static function queryKeys() {
        $cases = [
            'download link from an order email' => ['/?download_file=12&order=wc_order_abc&email=a%40b.c&key=k', self::WOO],
            'affiliate referral'                => ['/pricing/?ref=12', self::AFFILIATE],
            'learnpress ajax'                   => ['/any/?lp-ajax=load', self::LMS],
        ];
        foreach (['add-to-cart', 'download_file', 'remove_item', 'undo_item', 'order_again', 'pay_for_order', 'product_cat', 'product_tag'] as $key) {
            $cases[$key] = ["/about/?$key=5", self::WOO];
        }
        return $cases;
    }

    public function test_b04_add_to_cart_form_posted_to_an_ordinary_page() {
        $this->assertRestrictableLoaded(self::WOO, $this->request('/about/', [], ['post' => ['add-to-cart' => '5']]));
    }

    public function test_b04_cart_cookie_loads_woocommerce_everywhere() {
        $this->assertRestrictableLoaded(self::WOO, $this->request('/about/', [], ['cookies' => ['woocommerce_items_in_cart' => '1']]));
        $this->assertRestrictableLoaded([], $this->request('/about/', [], ['cookies' => ['woocommerce_items_in_cart' => '0', 'other' => '1']]));
    }

    public function test_b04_payload_keys_and_cookies_add_to_the_built_in_ones() {
        $rules = self::payload()['rules'];
        $rules['affiliate-wp']['query_keys'] = ['partner_id'];
        $rules['learnpress']['cookies'] = ['lms_session'];
        $this->assertRestrictableLoaded(self::AFFILIATE, $this->request('/pricing/?partner_id=3', ['rules' => $rules]));
        $this->assertRestrictableLoaded(self::AFFILIATE, $this->request('/pricing/?ref=3', ['rules' => $rules]));
        $this->assertRestrictableLoaded(self::LMS, $this->request('/pricing/', ['rules' => $rules], ['cookies' => ['lms_session' => 'abc']]));
    }

    public function test_b04_wrong_typed_rule_members_are_ignored() {
        $rules = self::payload()['rules'];
        $rules['woocommerce']['query_keys'] = 'text';
        $rules['woocommerce']['cookies'] = [['nested'], null, 7];
        $rules['learnpress']['post_types'] = 5;
        $this->assertRestrictableLoaded(self::AFFILIATE, $this->request('/pricing/?ref=3', ['rules' => $rules]));
    }

    #[DataProvider('editorKeys')]
    public function test_b04_editors_and_previews_bypass_filtering($query) {
        $this->assertBypassed($this->request("/about/?$query"));
    }

    public static function editorKeys() {
        return self::named([
            'preview=true', 'customize_changeset_uuid=abc', 'wp_customize=on', 'elementor-preview=12', 'fl_builder', 'et_fb=1',
            'ct_builder=true', 'bricks=run', 'breakdance_iframe=true', 'vc_editable=true', 'tve=true', 'brizy-edit-iframe', 'fb-edit=1', 'siteorigin_panels_live_editor=true',
        ]);
    }

    public function test_b04_constant_adds_site_specific_bypass_keys() {
        foreach ([['my_key', 'other'], 'other, my_key'] as $value) {
            $constants = ['constants' => ['SHYPDR_BYPASS_QUERY_KEYS' => $value]];
            $this->assertBypassed($this->request('/about/?my_key=1', [], $constants));
            $this->assertRestrictableLoaded([], $this->request('/about/?unrelated=1', [], $constants));
        }
        foreach ([true, 5, '', [['nested'], null]] as $value) {
            $this->assertRestrictableLoaded([], $this->request('/about/?my_key=1', [], ['constants' => ['SHYPDR_BYPASS_QUERY_KEYS' => $value]]));
        }
    }

    /* B-05: sitemaps and feeds ---------------------------------------------- */

    #[DataProvider('sitemapsAndFeeds')]
    public function test_b05_sitemaps_and_feeds_bypass_filtering($uri) {
        $this->assertBypassed($this->request($uri));
    }

    public static function sitemapsAndFeeds() {
        return self::named([
            '/wp-sitemap.xml', '/wp-sitemap-posts-product-1.xml', '/sitemap_index.xml', '/product-sitemap.xml?x=1', '/main-sitemap.xsl',
            '/wp-sitemap.xsl', '/sitemap.xml.gz', '/Sitemap.xml', '/?sitemap=index', '/?sitemap-stylesheet=index',
            '/feed/', '/shop/feed/', '/about/feed', '/feed/atom/', '/about/rss2/', '/atom/', '/?feed=rss2',
        ]);
    }

    #[DataProvider('notFeeds')]
    public function test_b05_similar_looking_pages_are_still_filtered($uri) {
        $this->assertRestrictableLoaded([], $this->request($uri));
    }

    public static function notFeeds() {
        return self::named(['/feedback/', '/sitemap/', '/about/?x=feed', '/news/atomic/']);
    }

    /* B-06: finding the page in the index ----------------------------------- */

    #[DataProvider('indexedPages')]
    public function test_b06_page_is_found_in_the_index($uri, $key) {
        $this->assertRestrictableLoaded(self::WOO, $this->request($uri, ['lookup' => [$key => ['woocommerce']]]));
    }

    public static function indexedPages() {
        return [
            'non-Latin slug, upper-case hex' => ['/%D0%BC%D0%B0%D0%B3/', '%d0%bc%d0%b0%d0%b3'],
            'non-Latin slug, lower-case hex' => ['/%d0%bc%d0%b0%d0%b3/', '%d0%bc%d0%b0%d0%b3'],
            'account endpoint'               => ['/mi-cuenta/orders/', 'mi-cuenta'],
            'account endpoint with a value'  => ['/mi-cuenta/view-order/55/', 'mi-cuenta'],
            'paginated page'                 => ['/landing/2/', 'landing'],
            'amp'                            => ['/landing/amp/', 'landing'],
            '.html permalink'                => ['/my-offer.html', 'my-offer'],
            '.htm permalink with a query'    => ['/my-offer.htm?a=b', 'my-offer'],
            '.php permalink'                 => ['/my-offer.php', 'my-offer'],
            'index.php permalink'            => ['/index.php/services/offers/', 'path:services/offers'],
            'path key below a page'          => ['/services/offers/2/', 'path:services/offers'],
            'path key, upper case'           => ['/Services/Offers/', 'path:services/offers'],
            'key stored in mixed case'       => ['/MyPage/', 'MyPage'],
            'numeric slug'                   => ['/2026/', '2026'],
        ];
    }

    public function test_b06_plain_permalinks_are_not_filtered() {
        foreach (['/?product=blue-shirt', '/?p=12', '/?page_id=4', '/'] as $uri) {
            $this->assertBypassed($this->request($uri, ['plain' => true]));
            // A 6.1.10 payload has no 'plain' key; the loader then looks at the permalink option itself.
            $this->assertBypassed($this->request($uri, [], ['options' => ['permalink_structure' => '']]));
        }
        $this->assertRestrictableLoaded([], $this->request('/about/', ['plain' => false]));
    }

    public function test_b06_post_requested_by_number_is_not_filtered() {
        foreach (['p', 'page_id', 'attachment_id'] as $key) {
            $this->assertBypassed($this->request("/?$key=12"));
        }
    }

    public function test_b06_post_type_query_vars_use_the_rule_post_types() {
        $this->assertRestrictableLoaded(self::WOO, $this->request('/?product=blue-shirt'));
        $this->assertRestrictableLoaded(self::WOO, $this->request('/?post_type=product'));
        $this->assertRestrictableLoaded(array_merge(self::WOO, self::LMS), $this->request('/?post_type[]=product&post_type[]=lp_course'));
        $this->assertRestrictableLoaded([], $this->request('/?post_type=portfolio'));
    }

    /* B-07: home page ------------------------------------------------------- */

    public function test_b07_front_key_applies_to_the_home_page_only() {
        $lookup = ['lookup' => ['front:' => ['woocommerce'], 'welcome' => ['woocommerce']]];
        foreach (['/', '/?utm_source=x', '/index.php', '/page/2/'] as $uri) {
            $this->assertRestrictableLoaded(self::WOO, $this->request($uri, $lookup));
        }
        $this->assertRestrictableLoaded([], $this->request('/about/', $lookup));
    }

    /* B-03: parents, add-ons and their order --------------------------------- */

    /** A site of addon-x plugins, all restrictable, with the given "slug => depends_on" map. */
    private function closure(array $depends_on, array $needed, array $over = [], $restrictable = null) {
        $slugs = array_unique(array_merge(array_keys($depends_on), ...array_values($depends_on)));
        $map = [];
        foreach ($depends_on as $slug => $parents) {
            $map[$slug] = ['depends_on' => $parents];
        }
        $r = $this->request('/landing/', $over + ['restrictable' => $restrictable ?? $slugs, 'dep_map' => $map, 'lookup' => ['landing' => $needed]], ['options' => [
            'active_plugins' => array_merge([self::HD, 'x/x.php', 'y/y.php'], array_map(static fn($s) => "$s/$s.php", $slugs)),
        ]]);
        return array_values(array_diff($r['loaded'], ['samybaxy-hyperdrive', 'x', 'y']));
    }

    public function test_b03_parent_of_a_needed_addon_loads() {
        $r = $this->request('/landing/', ['lookup' => ['landing' => ['jet-woo-builder']]]);
        $this->assertRestrictableLoaded(self::WOO, $r);
    }

    public function test_b03_order_of_the_dependency_map_does_not_matter() {
        $map = ['b' => ['a'], 'c' => ['b'], 'd' => ['c'], 'e' => ['d'], 'other' => []];
        foreach ([$map, array_reverse($map, true)] as $ordered) {
            foreach (['a', 'c', 'e'] as $needed) {
                $this->assertEqualsCanonicalizing(['a', 'b', 'c', 'd', 'e'], $this->closure($ordered, [$needed]), "starting at $needed");
            }
        }
    }

    public function test_b03_cycles_end() {
        $this->assertEqualsCanonicalizing(['a', 'b', 'c'], $this->closure(['a' => ['c'], 'b' => ['a'], 'c' => ['b', 'c'], 'other' => []], ['b']));
    }

    public function test_b03_a_parent_that_always_loads_does_not_pull_in_its_other_addons() {
        // "base" is never restricted, so needing one of its add-ons says nothing about the others.
        $map = ['gallery' => ['base'], 'forms' => ['base']];
        $this->assertEqualsCanonicalizing(['base', 'gallery'], $this->closure($map, ['gallery'], [], ['gallery', 'forms']));
        $this->assertEqualsCanonicalizing(['base', 'gallery', 'forms'], $this->closure($map, ['base'], [], ['gallery', 'forms']));
    }

    public function test_b18_a_plugin_that_only_mentions_another_loads_with_it_but_does_not_pull_it_in() {
        $map = ['bridge' => ['depends_on' => ['lms', 'shop'], 'requires' => ['lms']]];
        $restrictable = ['bridge', 'lms', 'shop'];
        $this->assertEqualsCanonicalizing(['lms', 'bridge'], $this->closure(['bridge' => ['lms', 'shop']], ['lms'], ['dep_map' => $map], $restrictable));
        $this->assertEqualsCanonicalizing(['lms', 'bridge', 'shop'], $this->closure(['bridge' => ['lms', 'shop']], ['shop'], ['dep_map' => $map], $restrictable));
    }

    public function test_b03_malformed_dependency_entries_are_ignored() {
        $r = $this->request('/shop/', ['dep_map' => ['jet-woo-builder' => 'text', 'learnpress' => ['depends_on' => 'woocommerce'], 'seo-plugin' => ['depends_on' => [['nested'], null]], 'x' => []]]);
        $this->assertRestrictableLoaded(self::WOO, $r);
    }

    public function test_affiliatewp_is_one_plugin_under_two_folder_names() {
        $active = [self::HD, 'x/x.php', 'y/y.php', 'affiliate-wp/affiliate-wp.php', 'affiliatewp-extras/affiliatewp-extras.php'];
        $payload = ['restrictable' => ['affiliate-wp', 'affiliatewp-extras'], 'lookup' => ['join' => ['affiliatewp'], 'extra' => ['affiliatewp-extras']],
            'dep_map' => ['affiliatewp-extras' => ['depends_on' => ['affiliatewp']]]];
        foreach (['/join/', '/extra/', '/affiliate/', '/about/?ref=3'] as $uri) {
            $r = $this->request($uri, $payload, ['options' => ['active_plugins' => $active]]);
            $this->assertCount(5, $r['loaded'], $uri);
        }
        $this->assertCount(3, $this->request('/about/', $payload, ['options' => ['active_plugins' => $active]])['loaded']);
    }

    /* B-08, B-09, referral links, posts addressed by number ------------------- */

    public function test_b08_translated_keyword_matches_whatever_case_the_browser_encodes_it_in() {
        $rules = ['woocommerce' => ['keywords' => ['shop', 'kategoriya-tovara', '%d0%bc%d0%b0%d0%b3', 'tienda/producto']]];
        foreach (['/kategoriya-tovara/shirts/', '/%D0%BC%D0%B0%D0%B3/shirts/', '/%d0%bc%d0%b0%d0%b3/', '/tienda/producto/shirt/'] as $uri) {
            $this->assertRestrictableLoaded(self::WOO, $this->request($uri, ['rules' => $rules]));
        }
        $this->assertRestrictableLoaded([], $this->request('/tienda/', ['rules' => $rules]));
    }

    public function test_b09_site_in_a_subdirectory() {
        $payload = ['home' => 'blog', 'lookup' => ['front:' => ['woocommerce'], 'path:services/offers' => ['learnpress']]];
        foreach (['/blog/', '/blog', '/blog/?utm_source=x', '/blog/page/2/', '/Blog/index.php'] as $uri) {
            $this->assertRestrictableLoaded(self::WOO, $this->request($uri, $payload));
        }
        $this->assertRestrictableLoaded(self::LMS, $this->request('/blog/services/offers/', $payload));
        $this->assertRestrictableLoaded([], $this->request('/blog/about/', $payload));
        $this->assertRestrictableLoaded([], $this->request('/blogging/', $payload));
        $deep = ['home' => 'a/b'] + $payload;
        $this->assertRestrictableLoaded(self::WOO, $this->request('/a/b/', $deep));
        $this->assertRestrictableLoaded([], $this->request('/a/', $deep));
        foreach ([5, ['x'], ''] as $bad) {
            $this->assertRestrictableLoaded([], $this->request('/about/', ['home' => $bad]));
        }
    }

    public function test_referral_link_written_as_a_path() {
        $lookup = ['front:' => ['learnpress'], 'offers' => ['learnpress']];
        $this->assertRestrictableLoaded(self::AFFILIATE, $this->request('/pricing/ref/12/'));
        $this->assertRestrictableLoaded(array_merge(self::AFFILIATE, self::LMS), $this->request('/ref/some-name/', ['lookup' => $lookup]), 'also the home page');
        $this->assertRestrictableLoaded(array_merge(self::AFFILIATE, self::LMS), $this->request('/offers/ref/12', ['lookup' => $lookup]));
        $this->assertRestrictableLoaded([], $this->request('/refund/', ['lookup' => $lookup]));
        $rules = self::payload()['rules'];
        $rules['affiliate-wp']['query_keys'] = ['partner_id'];
        $this->assertRestrictableLoaded(self::AFFILIATE, $this->request('/pricing/partner_id/12/', ['rules' => $rules]));
        // Only referral variables are used this way.
        $this->assertRestrictableLoaded([], $this->request('/pricing/download_file/12/'));
    }

    public function test_post_addressed_by_its_number() {
        $this->assertRestrictableLoaded(self::WOO, $this->request('/archives/123', ['lookup' => ['id:123' => ['woocommerce']]]));
    }

    /* S-04 ------------------------------------------------------------------- */

    #[DataProvider('bypassWordsInValues')]
    public function test_s04_a_bypass_word_in_a_value_or_part_of_a_key_does_not_switch_filtering_off($uri) {
        $this->assertRestrictableLoaded([], $this->request($uri));
    }

    public static function bypassWordsInValues() {
        return self::named([
            '/about/?x=/wp-admin', '/about/?redirect_to=/wp-login.php', '/about/?u=/wp-json/wp/v2/posts', '/about/?x=admin-ajax.php', '/about/?x=/wc-api/', '/about/?x=xmlrpc.php',
            '/about/?x=wp-activate.php', '/about/?x=wp-signup.php', '/about/?x=rest_route=1', '/about/?x=wc-ajax=1', '/about/?x=wc-api=1',
            '/about/?my-wc-api=1', '/about/?xrest_route=/', '/about/?not-wc-ajax=1', '/about/?x=/wp-sitemap.xml',
        ]);
    }

    #[DataProvider('endpointsInEveryForm')]
    public function test_s04_real_endpoints_still_bypass($uri, $post = []) {
        $this->assertBypassed($this->request($uri, [], ['post' => $post]));
    }

    public static function endpointsInEveryForm() {
        return self::named([
            '/?rest_route=/', '/index.php?rest_route=%2Fwc%2Fv3', '/shop/?wc-ajax=get_refreshed_fragments', '/?wc-ajax=%%endpoint%%', '/?wc%2Dapi=x', '/?a=1&wc-api=WC_Gateway',
            '/wp-json', '/wp-json/', '/blog/wp-json/x', '/blog/wp-admin/', '/wp-admin', '/wc-auth/v1/authorize?app_name=x', '/blog/wc-api/x/', '/index.php/wp-json/wp/v2/',
            '/?elementor-preview=4', '/about/?fl_builder', '/about/?et_fb=1',
        ]) + ['posted' => ['/', ['wc-api' => 'x']]];
    }

    /* P-09 ------------------------------------------------------------------- */

    public function test_p09_keyword_is_a_whole_part_of_the_address() {
        $payload = ['v' => 3, 'slugs' => ['woocommerce', 'learnpress'], 'home' => 'store', 'sets' => [['learnpress']], 'pages' => ['lessons-list' => 0],
            'rules' => ['woocommerce' => ['keywords' => ['shop', 'product', '%d0%bc', 'a/b']]]];
        foreach (['/store/shop', '/store/SHOP/', '/store/x/product/y/', '/store/product.html', '/store/%D0%BC/x', '/store/index.php/shop/', '/store/x/a/b/', '/store/ref/1/shop/'] as $uri) {
            $this->assertContains('woocommerce', $this->request($uri, $payload)['loaded'], $uri);
        }
        foreach (['/store/', '/store/shops/', '/store/workshop/', '/store/productivity/', '/store/a/x/b/', '/store/ab/', '/store/?x=/shop/'] as $uri) {
            $this->assertNotContains('woocommerce', $this->request($uri, $payload)['loaded'], $uri);
        }
        $this->assertContains('learnpress', $this->request('/store/lessons-list/', $payload)['loaded']);
    }

    /* Old loader, new payload ------------------------------------------------ */

    public function test_6110_loader_reads_a_new_payload_without_errors() {
        $payload = ['plain' => false, 'lookup' => ['front:' => ['woocommerce'], 'landing' => ['woocommerce']], 'rules' => self::payload()['rules']];
        $payload['rules']['woocommerce'] += ['query_keys' => ['add-to-cart'], 'cookies' => ['woocommerce_items_in_cart']];
        $old = SHYPDR_TESTS_PLUGIN_ROOT . '/tests/fixtures/loader-6.1.10.php';
        $this->assertRestrictableLoaded(self::WOO, $this->request('/landing/', $payload, [], $old));
        $this->assertRestrictableLoaded(self::WOO, $this->request('/shop/', $payload, [], $old));
        $this->assertRestrictableLoaded([], $this->request('/?add-to-cart=5', $payload, [], $old));
    }
}
