<?php

/** C-03: everything known about plugins by name is in includes/ecosystems.php. */
final class EcosystemsTest extends UnitTestCase {

    private function plugins() {
        return (require SHYPDR_TESTS_PLUGIN_ROOT . '/includes/ecosystems.php')['plugins'];
    }

    public function test_c03_copies_in_the_loader_are_the_same() {
        $this->boot();
        require_once SHYPDR_TESTS_PLUGIN_ROOT . '/mu-loader/shypdr-mu-loader.php'; // steps aside in wp-admin, only defines its class
        $loader = new ReflectionClass('SHYPDR_Early_Filter');

        $signals = $aliases = [];
        foreach ($this->plugins() as $slug => $plugin) {
            if ($found = array_intersect_key($plugin, ['query_keys' => 1, 'cookies' => 1])) {
                $signals[$slug] = $found;
            }
            if (isset($plugin['alias'])) {
                $aliases[$slug] = $plugin['alias'];
            }
        }
        $this->assertEquals($signals, $loader->getProperty('default_signals')->getDefaultValue());
        $this->assertEquals($aliases, $loader->getProperty('slug_aliases')->getDefaultValue());
    }

    public function test_c03_entries_can_be_found() {
        $kinds = ['keywords', 'query_keys', 'cookies', 'alias', 'children', 'slug_prefixes', 'classes', 'constants', 'hooks', 'post_types', 'taxonomies',
            'shortcodes', 'blocks', 'widgets', 'widget_prefixes', 'sidebar_widgets', 'page_templates', 'tables'];
        foreach ($this->plugins() as $slug => $plugin) {
            $this->assertSame([], array_diff(array_keys($plugin), $kinds), "$slug has a member that nothing reads");
            foreach (array_intersect_key($plugin, array_flip(['shortcodes', 'blocks', 'widgets', 'widget_prefixes', 'sidebar_widgets', 'keywords', 'tables'])) as $kind => $names) {
                $this->assertSame(array_map('strtolower', $names), $names, "$slug: $kind are looked up in lower case");
                $this->assertSame(array_values(array_unique($names)), $names, "$slug: $kind");
            }
            foreach ($plugin['blocks'] ?? [] as $namespace) {
                $this->assertStringEndsWith('/', $namespace, $slug);
            }
        }
    }

    public function test_c03_longest_beginning_counts_and_the_first_plugin_has_a_shared_name() {
        $this->assertSame('jet-woo-product-gallery', SHYPDR_Ecosystems::find_by_prefix('widget_prefixes', 'jet-woo-product-gallery-grid-'));
        $this->assertSame('jet-woo-builder', SHYPDR_Ecosystems::find_by_prefix('widget_prefixes', 'jet-woo-products-'));
        $this->assertSame('', SHYPDR_Ecosystems::find_by_prefix('widget_prefixes', 'heading-'));
        $this->assertSame('affiliatewp', SHYPDR_Ecosystems::get_map('post_types')['affiliate']);
        $this->assertSame([], SHYPDR_Ecosystems::get('unknown-plugin', 'keywords'));
    }

    public function test_rebuilding_the_dependency_map_reports_how_many_plugins_it_looked_at() {
        $this->boot(['woocommerce/woocommerce.php', 'woocommerce-gateway-stripe/woocommerce-gateway-stripe.php', 'learnpress/learnpress.php', 'learnpress-woo-bridge/learnpress-woo-bridge.php']);
        $_GET = ['tab' => 'dependencies'];
        $_POST = ['shypdr_rebuild_dependencies' => '1', 'shypdr_rebuild_deps_nonce' => 'nonce'];
        ob_start();
        (new SHYPDR_Main())->render_settings_page();
        $this->assertMatchesRegularExpression('/It holds 4 plugins\\./', ob_get_clean());
    }
}
