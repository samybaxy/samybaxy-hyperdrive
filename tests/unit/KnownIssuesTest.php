<?php

/**
 * Audit findings scheduled for later phases, ported from the audit's reproduction kit.
 *
 * Each test states the behaviour the audit asks for. While the finding is open it is reported as "incomplete";
 * once it is fixed the test passes by itself and should move next to the other tests of that class.
 */
final class KnownIssuesTest extends UnitTestCase {

    private function open($finding, callable $assertions) {
        try {
            $assertions();
        } catch (PHPUnit\Framework\AssertionFailedError $e) {
            $this->markTestIncomplete("$finding is still open: " . strtok($e->getMessage(), "\n"));
        }
    }

    public function test_b03_s1_parent_of_a_needed_addon_loads() {
        $r = $this->request('/landing/', ['lookup' => ['landing' => ['jet-woo-builder']]]);
        $this->open('B-03', fn() => $this->assertContains('woocommerce', $r['loaded']));
    }

    public function test_b03_s12_order_of_the_dependency_map_does_not_matter() {
        $a = ['addon-a' => ['depends_on' => ['woocommerce']]];
        $b = ['addon-b' => ['depends_on' => ['addon-a']]];
        $results = [];
        foreach ([$a + $b, $b + $a] as $map) {
            $results[] = $this->request('/shop/', ['restrictable' => ['woocommerce', 'addon-a', 'addon-b'], 'dep_map' => $map], ['options' => [
                'active_plugins' => [self::HD, 'woocommerce/woocommerce.php', 'addon-a/a.php', 'addon-b/b.php', 'x/x.php'],
            ]])['loaded'];
        }
        $this->open('B-03', fn() => $this->assertSame($results[0], $results[1]));
    }

    public function test_b22_p2_widget_name_prefixes() {
        $this->boot(['woocommerce/woocommerce.php', 'jet-woo-builder/jet-woo-builder.php']);
        $found = [];
        foreach (['jet-woo-products' => 'jet-woo-builder', 'jet-woo-categories' => 'jet-woo-builder', 'wc-archive-products' => 'woocommerce'] as $widget => $plugin) {
            $GLOBALS['META'][1]['_elementor_data'] = el([$widget]);
            $found[$widget] = in_array($plugin, SHYPDR_Content_Analyzer::detect_elementor_widgets(1), true);
        }
        $this->open('B-22', fn() => $this->assertNotContains(false, $found));
    }

    private function siteWithSavedSections($posts, $templates) {
        $this->boot(['elementor/elementor.php', 'woocommerce/woocommerce.php']);
        for ($i = 1; $i <= $posts; $i++) {
            mkpost($i, 'page', "page-$i", '<p>plain text</p>');
        }
        for ($t = 1; $t <= $templates; $t++) {
            mkpost(10000 + $t, 'elementor_library', "tpl-$t");
            $GLOBALS['META'][10000 + $t] = ['_elementor_template_type' => 'section', '_elementor_data' => el([$t === 1 ? 'woocommerce-products' : 'heading'])];
        }
        $GLOBALS['N'] = [];
        SHYPDR_Requirements_Cache::rebuild_lookup_table();
    }

    public function test_b21_p3_saved_section_without_conditions_affects_no_page() {
        $this->siteWithSavedSections(20, 2);
        $this->open('B-21', fn() => $this->assertNotContains('woocommerce', $this->lookup()['page-1'] ?? []));
    }

    public function test_p01_p3_rebuild_reads_each_document_once() {
        $this->siteWithSavedSections(100, 20);
        $this->open('P-01', fn() => $this->assertLessThanOrEqual(100 + 20 + 10, calls('elementor_data_reads')));
    }

    public function test_b18_p4_optional_hook_does_not_make_a_plugin_restrictable() {
        $this->boot(['woocommerce/woocommerce.php', 'cookie-banner/cookie-banner.php']);
        $GLOBALS['OPT']['shypdr_dependency_map'] = SHYPDR_Dependency_Detector::build_dependency_map();
        $this->open('B-18', fn() => $this->assertNotContains('cookie-banner', SHYPDR_Plugin_Scanner::build_restrictable_set()));
    }

    public function test_b19_p4_essential_plugin_is_not_restrictable() {
        $this->boot(['woocommerce/woocommerce.php']);
        $GLOBALS['OPT']['shypdr_essential_plugins'] = ['woocommerce'];
        $this->open('B-19', fn() => $this->assertNotContains('woocommerce', SHYPDR_Plugin_Scanner::build_restrictable_set()));
    }

    public function test_b14_p5_custom_post_type_survives_a_rebuild() {
        $this->boot(['contact-form-7/wp-contact-form-7.php']);
        $this->save(mkpost(5, 'portfolio', 'case-study', '[contact-form-7 id="1"]'));
        $this->assertArrayHasKey('case-study', $this->lookup());
        SHYPDR_Requirements_Cache::rebuild_lookup_table();
        $this->open('B-14', fn() => $this->assertArrayHasKey('case-study', $this->lookup()));
    }

    public function test_b13_p9_light_rebuild_leaves_the_index_alone_and_stays_stale() {
        $this->boot();
        mkpost(1, 'page', 'landing', '[products]');
        shypdr_run_full_rebuild(false);
        $this->open('B-13', function () {
            $this->assertArrayNotHasKey('shypdr_url_requirements', $GLOBALS['OPT']);
            $this->assertTrue(SHYPDR_Requirements_Cache::is_payload_stale());
        });
    }
}
