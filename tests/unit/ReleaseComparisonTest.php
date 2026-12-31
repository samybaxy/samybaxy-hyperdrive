<?php

use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__ . '/../fixtures/site.php';

/**
 * Compares what 6.1.11 loaded on every kind of page of one site with what the current code loads.
 * tests/fixtures/payload-6.1.11.json is what 6.1.11 built for tests/fixtures/site.php.
 */
final class ReleaseComparisonTest extends UnitTestCase {

    // Reasons. All but the last are finding B-21: 6.1.11 counted a template for pages that never display it.
    const SECTION = 'Template 101 is a saved section without display conditions. 6.1.11 counted it for every post, so WooCommerce was never unloaded. It is embedded in two pages only.';
    const COURSE  = 'Template 102 is displayed on single courses only (include/singular/lp_course). 6.1.11 counted every "single" template for the whole site.';
    const ARCHIVE = 'Template 103 is displayed on the shop page and product archives only (include/product_archive). 6.1.11 counted every "archive" template for the whole site.';

    const JET_ONLY = 'The page holds one JetEngine listing and nothing of a shop. JetWooBuilder is an add-on of WooCommerce and of JetEngine; it no longer comes with the latter alone. WooCommerce itself was loaded because of template 101 (B-21).';

    const SHOP_FAMILY   = ['woocommerce' => self::SECTION, 'jet-woo-builder' => self::SECTION, 'woocommerce-gateway-stripe' => self::SECTION, 'shop-addon' => self::SECTION];
    const COURSE_FAMILY = ['learnpress' => self::COURSE, 'learnpress-woo-bridge' => self::COURSE . ' ' . self::SECTION];
    const FORM          = ['fluentform' => self::ARCHIVE];
    const NOTHING_SPECIAL = self::SHOP_FAMILY + self::COURSE_FAMILY + self::FORM;

    /**
     * Every plugin that 6.1.11 loaded and the current code does not, with the reason. Anything else is a failure.
     */
    const NEWLY_RESTRICTED = [
        '/'                      => self::NOTHING_SPECIAL,
        '/about/'                => self::NOTHING_SPECIAL,
        '/about/?ref=12'         => self::NOTHING_SPECIAL,
        '/news-item/'            => self::NOTHING_SPECIAL,
        '/category/news/'        => self::NOTHING_SPECIAL,
        '/author/editor/'        => self::NOTHING_SPECIAL,
        '/not-a-page/'           => self::NOTHING_SPECIAL,
        '/join/'                 => self::NOTHING_SPECIAL, // AffiliateWP, which it needs, still loads
        '/affiliate/'            => self::NOTHING_SPECIAL,
        '/talk-to-us/'           => self::SHOP_FAMILY + self::COURSE_FAMILY, // has a form
        '/courses/'              => self::SHOP_FAMILY + self::FORM,
        '/courses/php-basics/'   => self::SHOP_FAMILY + self::FORM,
        '/offers/'               => self::FORM, // these need WooCommerce
        '/bundle/'               => self::FORM,
        '/listing/'              => ['jet-woo-builder' => self::JET_ONLY] + self::NOTHING_SPECIAL,
        '/embeds-by-shortcode/'  => self::FORM,
        '/embeds-by-widget/'     => self::FORM,
        '/product/blue-shirt/'   => self::FORM,
        '/cart/'                 => self::FORM,
        '/checkout/'             => self::FORM,
        '/about/?add-to-cart=5'  => self::FORM,
    ];

    /** URL => plugins missing from $new that were in $old; both are [loader file, payload]. */
    private function newlyRestricted(array $old, array $new) {
        $active = $GLOBALS['OPT']['active_plugins'];
        $started = [];
        foreach (SHYPDR_FIXTURE_URLS as $uri) {
            foreach ([$old, $new] as $i => [$loader, $payload]) {
                $started[$uri][$i] = $this->start($uri, $payload, ['options' => ['active_plugins' => $active]], $loader);
            }
        }
        $missing = [];
        foreach ($started as $uri => $pair) {
            [$was, $is] = array_map(fn($s) => $this->finish($s), $pair);
            if ($diff = array_values(array_diff($was['loaded'], $is['loaded']))) {
                sort($diff);
                $missing[$uri] = $diff;
            }
        }
        return $missing;
    }

    private function buildSite() {
        $this->boot();
        shypdr_tests_fixture_site();
        shypdr_run_full_rebuild(true);
        return $GLOBALS['OPT']['shypdr_mu_payload'];
    }

    private static function oldPayload() {
        return json_decode(file_get_contents(SHYPDR_TESTS_PLUGIN_ROOT . '/tests/fixtures/payload-6.1.11.json'), true);
    }

    private static function loader($version) {
        return SHYPDR_TESTS_PLUGIN_ROOT . ($version ? "/tests/fixtures/loader-$version.php" : '/mu-loader/shypdr-mu-loader.php');
    }

    private static function allowed() {
        return array_map(static function ($plugins) {
            sort($plugins);
            return $plugins;
        }, array_map('array_keys', self::NEWLY_RESTRICTED));
    }

    public function test_new_loader_with_a_6111_payload_restricts_nothing_more() {
        $this->buildSite();
        $this->assertSame([], $this->newlyRestricted([self::loader('6.1.11'), self::oldPayload()], [self::loader(''), self::oldPayload()]));
    }

    public function test_new_loader_with_a_new_payload_restricts_only_what_is_listed() {
        $payload = $this->buildSite();
        $this->assertEquals(self::allowed(), $this->newlyRestricted([self::loader('6.1.11'), self::oldPayload()], [self::loader(''), $payload]));
    }

    /**
     * What 6.1.11 loaded by accident (B-21) stays where a widget or menu needs it (B-20). LearnPress stays as well: its
     * WooCommerce bridge loads along with WooCommerce and requires it.
     */
    public function test_plugins_of_widgets_and_menus_stay_on_every_page() {
        $this->boot();
        shypdr_tests_fixture_site();
        shypdr_tests_fixture_widgets_and_menu();
        shypdr_run_full_rebuild(true);
        $payload = $GLOBALS['OPT']['shypdr_mu_payload'];
        $this->assertSame([], $this->newlyRestricted([self::loader('6.1.11'), self::oldPayload()], [self::loader(''), $payload]));
    }

    /** With a stored menu link nothing but the form in the footer is needed everywhere. */
    public function test_a_stored_menu_link_does_not_keep_its_plugin_on_every_page() {
        $this->boot();
        shypdr_tests_fixture_site();
        shypdr_tests_fixture_widgets_and_menu(true);
        shypdr_run_full_rebuild(true);
        $expected = array_filter(array_map(static fn($plugins) => array_values(array_diff($plugins, ['fluentform'])), self::allowed()));
        $diff = $this->newlyRestricted([self::loader('6.1.11'), self::oldPayload()], [self::loader(''), $GLOBALS['OPT']['shypdr_mu_payload']]);
        $this->assertEquals($expected, $diff);
    }

    /** S-04: 6.1.11 looked for these words anywhere in the address. The query string is not where the request goes. */
    const WORDS_IN_THE_QUERY = ['/about/?redirect_to=/wp-admin/profile.php', '/about/?from=/wp-login.php', '/about/?u=/wp-json/wp/v2/posts', '/about/?note=wc-api=1', '/about/?my-wc-ajax=1'];

    public function test_bypass_words_in_the_query_string_no_longer_load_everything() {
        $payload = $this->buildSite();
        $options = ['options' => ['active_plugins' => $GLOBALS['OPT']['active_plugins']]];
        $plain = $this->request('/about/', $payload, $options)['loaded'];
        foreach (self::WORDS_IN_THE_QUERY as $uri) {
            $this->assertTrue($this->request($uri, self::oldPayload(), $options, self::loader('6.1.11'))['bypassed'], $uri);
            $this->assertSame($plain, $this->request($uri, $payload, $options)['loaded'], $uri);
        }
    }

    /** They look for names that format 3 does not have, and then leave nothing out. */
    #[DataProvider('olderLoaders')]
    public function test_older_loader_with_a_new_payload_restricts_nothing($version) {
        $payload = $this->buildSite();
        $this->assertSame([], $this->newlyRestricted([self::loader($version), ['enabled' => true, 'restrictable' => []]], [self::loader($version), $payload]));
    }

    public static function olderLoaders() {
        return self::named(['6.1.10', '6.1.11']);
    }
}
