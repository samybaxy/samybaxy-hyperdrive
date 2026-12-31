<?php

/** Base for tests of the plugin's own classes. Tests that define constants need #[RunInSeparateProcess]. */
abstract class UnitTestCase extends LoaderTestCase {

    /** Hooks registered while the main plugin file was being included. */
    private static $include_hooks = null;

    protected function setUp(): void {
        shypdr_tests_reset();
        foreach (get_declared_classes() as $class) {
            if (strpos($class, 'SHYPDR_') === 0) {
                foreach ((new ReflectionClass($class))->getProperties(ReflectionProperty::IS_STATIC) as $property) {
                    $property->setValue(null, $property->getDefaultValue());
                }
            }
        }
    }

    protected function tearDown(): void {
        shypdr_tests_rmdir(SHYPDR_TESTS_TMP);
    }

    /** Loads the plugin the way WordPress does and fires plugins_loaded. */
    protected function boot(array $active = ['woocommerce/woocommerce.php'], $is_admin = true) {
        $GLOBALS['IS_ADMIN'] = $is_admin;
        $GLOBALS['OPT']['active_plugins'] = array_merge([self::HD], $active);
        if (self::$include_hooks === null) {
            require_once SHYPDR_TESTS_PLUGIN_ROOT . '/samybaxy-hyperdrive.php';
            self::$include_hooks = $GLOBALS['wp_filter'];
        }
        $GLOBALS['wp_filter'] = self::$include_hooks;
        do_action('plugins_loaded');
    }

    /** What core does when a post is written: fires the save hooks in core's order. */
    protected function save($post) {
        do_action("save_post_{$post->post_type}", $post->ID, $post, true);
        do_action('save_post', $post->ID, $post, true);
        do_action('wp_after_insert_post', $post->ID, $post, true, null);
    }

    /** The payload with its page table written out: 'needs' is part of the address => plugins. */
    protected function written() {
        $payload = $GLOBALS['OPT']['shypdr_mu_payload'];
        $payload['needs'] = array_map(static fn($set) => $payload['sets'][$set], $payload['pages'] ?? []);
        return $payload + ['slugs' => [], 'always' => [], 'with' => [], 'rules' => []];
    }

    protected function lookup() {
        return $GLOBALS['OPT']['shypdr_url_requirements'] ?? [];
    }
}
