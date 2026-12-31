<?php

use PHPUnit\Framework\Attributes\DataProvider;

/** The current loader against older ones, with the same payload. */
final class OlderLoadersTest extends LoaderTestCase {

    /**
     * Ground rule: nothing an older loader loads may be restricted by the current one with the same payload.
     * ReleaseComparisonTest covers old and new payloads.
     */
    #[DataProvider('payloadsToCompare')]
    public function test_nothing_loaded_by_older_loaders_is_restricted_now($payload, $version) {
        $old = SHYPDR_TESTS_PLUGIN_ROOT . "/tests/fixtures/loader-$version.php";
        $uris = ['/', '/about/', '/shop', '/Shop/', '/SHOP/', '/x/shop.html', '/productivity-tips/', '/a/cart/b/c/', '/landing/', '/Landing', '/x/landing/', '/landing.html',
            '/services/offers/', '/services/offers', '//services//offers//', '/courses/?x=1', '/?s=a', '/search/a/', '/broken/', '/index.php', '/index.php/shop/', '/landing/2/', '/partner-x/', '/base/', '/base/landing/', '/ref/12/', '/addon/', '/about/?ref=1', '/archives/7/'];
        $started = [];
        foreach ($uris as $uri) {
            $started[$uri] = [$this->start($uri, $payload, [], $old), $this->start($uri, $payload)];
        }
        foreach ($started as $uri => [$before, $after]) {
            $was = $this->finish($before)['loaded'];
            $is  = $this->finish($after)['loaded'];
            $this->assertSame([], array_values(array_diff($was, $is)), "Newly restricted on $uri");
        }
    }

    public static function payloadsToCompare() {
        $payloads = [
            'home folder and add-on chains' => [['home' => 'base', 'lookup' => ['front:' => ['learnpress'], 'base' => ['affiliate-wp'], 'addon' => ['jet-woo-builder'], 'id:7' => ['woocommerce'], 'path:base/landing' => ['learnpress']],
                'dep_map' => ['learnpress' => ['depends_on' => ['jet-woo-builder']], 'jet-woo-builder' => ['depends_on' => ['woocommerce'], 'requires' => []], 'affiliate-wp' => ['depends_on' => ['learnpress']]]]],
            'content index' => [['lookup' => [
                'landing' => ['woocommerce'], 'Landing' => ['learnpress'], 'landing.html' => ['affiliate-wp'], 'path:services/offers' => ['learnpress'],
                'path:services//offers' => ['affiliate-wp'], 'home' => ['learnpress'], 'index.php' => ['affiliate-wp'], 'broken' => 'text',
            ]]],
            'custom keywords' => [['rules' => ['learnpress' => ['keywords' => ['Shop', 'LANDING']], 'woocommerce' => ['keywords' => ['shop']]]]],
        ];
        $cases = [];
        foreach ($payloads as $name => [$payload]) {
            foreach (['6.1.10', '6.1.11'] as $version) {
                $cases["$name, $version"] = [$payload, $version];
            }
        }
        return $cases;
    }
}
