<?php
/**
 * Not part of the suite. Builds the data for an invented site of 500 posts and 60 plugins with the plugin's own code and
 * prints what the MU-loader costs with it (P-03), then what the search through the plugin files costs (P-11).
 *
 *   php tests/tools/payload-bench.php [another loader]
 */
eval('namespace PHPUnit\Framework; class TestCase {}'); // the bootstrap loads the test base classes
require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../fixtures/payload-v2.php';
shypdr_tests_reset();

if (($argv[1] ?? '') === 'request') { // one request in a process of its own: loader, file with the options
    $GLOBALS['OPT'] = unserialize(file_get_contents($argv[3]));
    $_SERVER['REQUEST_URI'] = '/some/page/';
    $GLOBALS['IS_ADMIN'] = false;
    $_GET = $_POST = $_COOKIE = [];
    $start = hrtime(true);
    require $argv[2];
    $active = apply_filters('option_active_plugins', $GLOBALS['OPT']['active_plugins']);
    echo (hrtime(true) - $start) / 1e6, ' ', count($active);
    exit;
}

$median = static function (array $numbers) {
    sort($numbers);
    return $numbers[intdiv(count($numbers), 2)];
};

$restrictable = ['woocommerce', 'jet-woo-builder', 'woocommerce-gateway-stripe', 'woocommerce-subscriptions', 'learnpress', 'fluentform'];
$always = ['samybaxy-hyperdrive', 'elementor', 'jet-engine', 'jet-elements'];
$sets = [['woocommerce', 'jet-woo-builder', 'elementor', 'jet-engine'], ['elementor', 'jet-engine', 'jet-elements'], ['elementor'], ['learnpress', 'elementor'], ['fluentform', 'elementor', 'jet-engine']];
$lookup = $map = [];
for ($i = 1; $i <= 500; $i++) {
    $slug = "sample-product-or-page-title-$i";
    $lookup[$slug] = $lookup['id:' . (1000 + $i)] = $sets[$i % 5];
    if ($i % 4 === 0) {
        $lookup["path:services/$slug"] = $sets[$i % 5];
    }
}
$slugs = array_merge($always, $restrictable);
for ($i = 1; $i <= 50; $i++) {
    $slugs[] = "some-plugin-slug-$i";
}
foreach ($slugs as $slug) {
    $map[$slug] = ['depends_on' => strpos($slug, 'woo') !== false && $slug !== 'woocommerce' ? ['woocommerce'] : ['elementor'], 'plugins_depending' => ["child-of-$slug-a", "child-of-$slug-b"], 'source' => 'heuristic'];
}

$GLOBALS['OPT']['active_plugins'] = array_map(static fn($slug) => "$slug/$slug.php", $slugs);
require SHYPDR_TESTS_PLUGIN_ROOT . '/samybaxy-hyperdrive.php';
$GLOBALS['OPT'] += [
    'shypdr_enabled'              => 1,
    'shypdr_restrictable_plugins' => $restrictable,
    'shypdr_restriction_rules'    => SHYPDR_Plugin_Scanner::build_restriction_rules(),
    'shypdr_url_requirements'     => $lookup,
    'shypdr_dependency_map'       => $map,
    'shypdr_sitewide_plugins'     => ['fluentform'],
    'shypdr_index_status'         => ['slugs' => $slugs],
    'shypdr_data_version'         => SHYPDR_Requirements_Cache::DATA_VERSION,
];
SHYPDR_Mu_Payload::write();

$file = tempnam(sys_get_temp_dir(), 'shypdr');
$loaders = ['this loader' => SHYPDR_TESTS_PLUGIN_ROOT . '/mu-loader/shypdr-mu-loader.php'] + (isset($argv[1]) ? ['other loader' => $argv[1]] : []);
foreach (['format 2' => shypdr_tests_payload_v2(), 'format 3' => $GLOBALS['OPT']['shypdr_mu_payload']] as $name => $payload) {
    $text = serialize($payload);
    $times = [];
    for ($i = 0; $i < 300; $i++) {
        $start = hrtime(true);
        unserialize($text);
        $times[] = (hrtime(true) - $start) / 1e6;
    }
    printf("%s: %.1f KB autoloaded, decoded in %.3f ms\n", $name, strlen($text) / 1024, $median($times));
    file_put_contents($file, serialize(['shypdr_mu_payload' => $payload] + array_intersect_key($GLOBALS['OPT'], ['active_plugins' => 1, 'permalink_structure' => 1])));
    foreach ($loaders as $label => $loader) {
        $times = [];
        for ($i = 0; $i < 21; $i++) {
            [$times[], $count] = explode(' ', shell_exec(implode(' ', array_map('escapeshellarg', [PHP_BINARY, '-n', __FILE__, 'request', $loader, $file]))));
        }
        printf("    %s: %.2f ms per request without OPcache, %d of %d plugins loaded\n", $label, $median($times), $count, count($slugs));
    }
}
unlink($file);

// 60 main files of 50 KB
mkdir(SHYPDR_TESTS_TMP, 0777, true);
$source = "<?php\n" . str_repeat("function some_helper_name(\$value) { return class_exists('Another_Class') ? strtoupper(\$value) : \$value; }\n", 480);
$times = [];
for ($i = 0; $i < 60; $i++) {
    file_put_contents(SHYPDR_TESTS_TMP . "/$i.php", $source . "// $i");
}
$search = new ReflectionMethod('SHYPDR_Dependency_Detector', 'analyze_code_dependencies');
$start = hrtime(true);
for ($i = 0; $i < 60; $i++) {
    $search->invoke(null, SHYPDR_TESTS_TMP . "/$i.php");
}
printf("searching 60 plugin files of %d KB: %.0f ms, done again only for files that changed\n", strlen($source) / 1024, (hrtime(true) - $start) / 1e6);
