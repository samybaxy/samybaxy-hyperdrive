<?php

/** B-02: filtering on a multisite network, switched on with SHYPDR_MULTISITE. */
final class MultisiteLoaderTest extends LoaderTestCase {

    const NETWORK = ['woocommerce/woocommerce.php' => 11, 'net-tools/net-tools.php' => 12, 'learnpress/learnpress.php' => 13];
    const SITE    = [self::HD, 'elementor/elementor.php', 'seo-plugin/seo.php', 'affiliate-wp/affiliate-wp.php', 'jet-woo-builder/jet-woo-builder.php'];

    private function visit($uri, array $scenario = [], array $payload = []) {
        $network = $scenario['site_options']['active_sitewide_plugins'] ?? self::NETWORK;
        ksort($network);
        return $this->request($uri, $payload + ['network' => md5(serialize($network))], $scenario + [
            'multisite'    => true,
            'constants'    => ['SHYPDR_MULTISITE' => true],
            'options'      => ['active_plugins' => self::SITE],
            'site_options' => ['active_sitewide_plugins' => self::NETWORK],
        ]);
    }

    public function test_both_lists_are_filtered_and_neither_replaces_the_other() {
        $r = $this->visit('/about/', ['call_twice' => true]);
        $this->assertFalse($r['bypassed']);
        $this->assertSame(['net-tools'], $r['network']);
        $this->assertSame(['samybaxy-hyperdrive', 'elementor', 'seo-plugin'], $r['loaded']);
        $this->assertSame($r['loaded'], $r['loaded_again']);
        $this->assertSame([8, 4], [$r['data']['original_count'], $r['data']['filtered_count']]);
        $this->assertEqualsCanonicalizing(['woocommerce', 'learnpress', 'affiliate-wp', 'jet-woo-builder'], $r['data']['restricted_plugins']);
    }

    public function test_need_of_one_list_counts_for_the_other() {
        $r = $this->visit('/shop/');
        $this->assertSame(['woocommerce', 'net-tools'], $r['network']);
        $this->assertContains('jet-woo-builder', $r['loaded'], 'add-on active on the site, WooCommerce on the network');
        $this->assertNotContains('affiliate-wp', $r['loaded']);
        $r = $this->visit('/bundle/', [], ['lookup' => ['bundle' => ['jet-woo-builder']]]);
        $this->assertContains('woocommerce', $r['network'], 'required by the site\'s plugin');
    }

    public function test_guard_counts_both_lists_together() {
        $few = ['options' => ['active_plugins' => ['affiliate-wp/affiliate-wp.php']], 'site_options' => ['active_sitewide_plugins' => [self::HD => 1, 'learnpress/learnpress.php' => 2, 'a/a.php' => 3]]];
        $r = $this->visit('/about/', $few);
        $this->assertSame(['samybaxy-hyperdrive', 'learnpress', 'a'], $r['network'], 'two would be left');
        $this->assertSame(['affiliate-wp'], $r['loaded']);

        $few['site_options']['active_sitewide_plugins']['b/b.php'] = 4;
        $r = $this->visit('/about/', $few);
        $this->assertSame(['samybaxy-hyperdrive', 'a', 'b'], $r['network']);
        $this->assertSame([], $r['loaded'], 'three are left, none of them in this list');
    }

    public function test_saving_either_list_keeps_the_hidden_plugins() {
        $r = $this->visit('/about/', [
            'deactivate'         => ['elementor/elementor.php', 'seo-plugin/seo.php'],
            'activate'           => ['new/new.php'],
            'network_deactivate' => ['net-tools/net-tools.php'],
            'network_activate'   => ['more/more.php'],
        ]);
        $this->assertSame(['samybaxy-hyperdrive', 'affiliate-wp', 'jet-woo-builder', 'new'], $r['stored']);
        $this->assertEqualsCanonicalizing(['samybaxy-hyperdrive', 'new'], $r['loaded_after_write']);
        $this->assertEquals(['woocommerce/woocommerce.php' => 11, 'learnpress/learnpress.php' => 13, 'more/more.php' => 99], $r['network_stored']);
        $this->assertSame(['more'], $r['network_after_write']);
    }

    public function test_another_site_or_network_is_seen_and_saved_as_it_is() {
        $r = $this->visit('/about/', ['other_site' => ['x/x.php', 'woocommerce/woocommerce.php', 'learnpress/learnpress.php']]);
        $this->assertSame(['x', 'woocommerce', 'learnpress'], $r['other_loaded']);
        $this->assertSame(['woocommerce', 'learnpress'], $r['other_stored']);
        $this->assertSame(['other-network', 'woocommerce'], $r['other_network']);
        $this->assertSame(['samybaxy-hyperdrive', 'elementor', 'seo-plugin'], $r['loaded']);
    }

    public function test_hyperdrive_active_on_the_network_only() {
        $r = $this->visit('/about/', ['options' => ['active_plugins' => ['elementor/elementor.php', 'affiliate-wp/affiliate-wp.php']], 'site_options' => ['active_sitewide_plugins' => [self::HD => 1] + self::NETWORK]]);
        $this->assertSame(['samybaxy-hyperdrive', 'net-tools'], $r['network']);
        $this->assertSame(['elementor'], $r['loaded']);
        $this->assertBypassed($this->visit('/about/', ['options' => ['active_plugins' => ['elementor/elementor.php']]]));
    }

    /** The network switched something on or off since this site was scanned. */
    public function test_network_change_stops_filtering_until_the_site_is_rebuilt() {
        $this->assertBypassed($this->visit('/about/', [], ['network' => 'other']));
        $this->assertBypassed($this->visit('/about/', [], ['network' => '']));
    }

    public function test_off_unless_the_constant_is_true() {
        foreach ([[], ['SHYPDR_MULTISITE' => false], ['SHYPDR_MULTISITE' => true, 'SHYPDR_DISABLE' => true]] as $constants) {
            $r = $this->visit('/about/', ['constants' => $constants]);
            $this->assertBypassed($r);
            $this->assertSame(['woocommerce', 'net-tools', 'learnpress'], $r['network']);
        }
    }

    public function test_constant_changes_nothing_on_a_single_site() {
        $this->assertRestrictableLoaded([], $this->request('/about/', [], ['constants' => ['SHYPDR_MULTISITE' => true]]));
    }
}
