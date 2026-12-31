<?php

use PHPUnit\Framework\TestCase;

/**
 * Sends one request through the real MU-loader in its own PHP process.
 * Set SHYPDR_LOADER=/path/to/loader.php to run the loader tests against another copy.
 */
abstract class LoaderTestCase extends TestCase {

    const HD       = 'samybaxy-hyperdrive/samybaxy-hyperdrive.php';
    const ALWAYS   = ['samybaxy-hyperdrive', 'elementor', 'seo-plugin'];
    const WOO      = ['woocommerce', 'jet-woo-builder', 'woocommerce-gateway-stripe'];
    const AFFILIATE = ['affiliate-wp'];
    const LMS      = ['learnpress'];

    protected static function active() {
        return [
            self::HD,
            'elementor/elementor.php',
            'woocommerce/woocommerce.php',
            'jet-woo-builder/jet-woo-builder.php',
            'woocommerce-gateway-stripe/woocommerce-gateway-stripe.php',
            'affiliate-wp/affiliate-wp.php',
            'learnpress/learnpress.php',
            'seo-plugin/seo.php',
        ];
    }

    /** A payload exactly as 6.1.10 writes it. */
    protected static function payload(array $over = []) {
        return $over + [
            'v'            => 2,
            'enabled'      => true,
            'restrictable' => array_merge(self::WOO, self::AFFILIATE, self::LMS),
            'rules'        => [
                'woocommerce'  => [
                    'keywords'   => ['shop', 'product', 'products', 'cart', 'checkout', 'my-account', 'order-received', 'order-pay'],
                    'post_types' => ['product', 'shop_order', 'shop_coupon', 'product_variation'],
                    'shortcodes' => ['products'],
                    'logged_in_only' => false,
                ],
                'affiliate-wp' => [
                    'keywords'   => ['affiliate', 'affiliates', 'referral', 'partner', 'partner-dashboard'],
                    'post_types' => ['affiliate'],
                    'shortcodes' => [],
                    'logged_in_only' => false,
                ],
                'learnpress'   => [
                    'keywords'   => ['courses', 'course', 'lessons', 'lesson', 'quiz', 'quizzes', 'instructor', 'become-instructor'],
                    'post_types' => ['lp_course', 'lp_lesson', 'lp_quiz'],
                    'shortcodes' => [],
                    'logged_in_only' => false,
                ],
            ],
            'lookup'       => [],
            'dep_map'      => [
                'jet-woo-builder'            => ['depends_on' => ['jet-engine', 'woocommerce'], 'plugins_depending' => []],
                'woocommerce-gateway-stripe' => ['depends_on' => ['woocommerce'], 'plugins_depending' => []],
            ],
            'sitewide'     => [],
        ];
    }

    /**
     * @param string $uri      Request URI.
     * @param array  $payload  Overrides for the payload.
     * @param array  $scenario Extra scenario members (see probe.php); 'options' is merged.
     */
    protected function request($uri, array $payload = [], array $scenario = [], $loader = null) {
        return $this->finish($this->start($uri, $payload, $scenario, $loader));
    }

    /** Starts a request without waiting for it, so that many can run side by side. */
    protected function start($uri, array $payload = [], array $scenario = [], $loader = null) {
        $scenario['uri'] = $uri;
        $scenario['options'] = ($scenario['options'] ?? []) + [
            'active_plugins'      => self::active(),
            'permalink_structure' => '/%postname%/',
            'shypdr_mu_payload'   => self::payload($payload),
        ];
        $loader = $loader ?: (getenv('SHYPDR_LOADER') ?: SHYPDR_TESTS_PLUGIN_ROOT . '/mu-loader/shypdr-mu-loader.php');
        // Without php.ini, a PHP that has ctype as a separate file (Debian, Ubuntu) does not load it
        $ctype = ini_get('extension_dir') . '/ctype.so';
        $cmd = array_merge([PHP_BINARY, '-n'], is_file($ctype) ? ['-d', "extension=$ctype"] : [], [__DIR__ . '/probe.php', $loader, json_encode($scenario)]);
        $process = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        return [$uri, $process, $pipes];
    }

    protected function finish(array $started) {
        [$uri, $process, $pipes] = $started;
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        $code = proc_close($process);

        $this->assertSame('', $err, "The loader printed an error for $uri");
        $this->assertSame(0, $code);
        return json_decode($out, true);
    }

    protected function assertBypassed(array $r) {
        $this->assertTrue($r['bypassed'], 'Expected no filtering at all; loaded: ' . implode(', ', $r['loaded']));
    }

    protected function assertFullList(array $r) {
        $this->assertSame(array_map(static fn($p) => explode('/', $p)[0], self::active()), $r['loaded']);
    }

    /** Exactly these restrictable plugins are loaded, plus everything that is never restricted. */
    protected function assertRestrictableLoaded(array $expected, array $r) {
        $this->assertFalse($r['bypassed'], 'Expected the request to be filtered');
        $this->assertEqualsCanonicalizing(array_merge(self::ALWAYS, $expected), $r['loaded']);
    }

    /** Data provider rows named after their single value. */
    protected static function named(array $values) {
        return array_combine($values, array_map(static fn($v) => [$v], $values));
    }
}
