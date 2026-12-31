<?php

/** B-24: one rule for the name of a plugin. */
final class PluginSlugTest extends UnitTestCase {

    public function test_b24_loader_and_plugin_have_the_same_rule() {
        $this->boot();
        $GLOBALS['IS_ADMIN'] = true; // the loader steps aside and only defines its class
        require_once SHYPDR_TESTS_PLUGIN_ROOT . '/mu-loader/shypdr-mu-loader.php';
        $rule = new ReflectionMethod('SHYPDR_Early_Filter', 'get_plugin_slug');
        foreach (['woocommerce/woocommerce.php' => 'woocommerce', 'seo-plugin/seo.php' => 'seo-plugin', 'hello.php' => 'hello.php', 'a/b/c.php' => 'a', 'UPPER/x.php' => 'UPPER', '123/x.php' => '123', 'jet_menu/jet-menu.php' => 'jet_menu', 'no-extension' => 'no-extension', '/x.php' => '', 'a/' => 'a', '' => ''] as $path => $slug) {
            $this->assertSame($slug, SHYPDR_Active_Plugins::get_slug($path), $path);
            $this->assertSame($slug, $rule->invoke(null, $path), $path);
        }
    }

    public function test_b24_requirement_of_a_plugin_without_a_folder_finds_it() {
        $this->boot(['hello.php', 'greeting-addon/greeting-addon.php']);
        SHYPDR_Dependency_Detector::rebuild_dependency_map();
        $map = SHYPDR_Dependency_Detector::get_dependency_map();
        $this->assertSame(['hello.php'], $map['greeting-addon']['depends_on']);
        $this->assertSame(['greeting-addon'], $map['hello.php']['plugins_depending']);
        $this->assertSame('hello-dolly', SHYPDR_Active_Plugins::from_wporg_slug('hello-dolly', ['hello-dolly', 'hello.php']), 'installed in a folder');
        $this->assertSame('other', SHYPDR_Active_Plugins::from_wporg_slug('other', []));
    }

    public function test_b24_restricted_plugin_without_a_folder_is_left_out_and_comes_with_its_addon() {
        $active = [self::HD, 'a/a.php', 'b/b.php', 'c/c.php', 'hello.php', 'greeting-addon/greeting-addon.php'];
        $payload = ['v' => 3, 'slugs' => ['hello.php', 'greeting-addon'], 'sets' => [['greeting-addon', 'hello.php']], 'pages' => ['welcome' => 0]];
        $options = ['options' => ['active_plugins' => $active]];
        $this->assertNotContains('hello.php', $this->request('/about/', $payload, $options)['loaded']);
        $this->assertContains('hello.php', $this->request('/welcome/', $payload, $options)['loaded']);
    }
}
