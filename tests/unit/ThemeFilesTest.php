<?php

/** What header.php and its like print themselves is in no post, widget or menu. */
final class ThemeFilesTest extends UnitTestCase {

    private function theme(array $files, $name = 'child') {
        $folder = SHYPDR_TESTS_TMP . "/themes/$name";
        foreach ($files as $path => $code) {
            @mkdir(dirname("$folder/$path"), 0777, true);
            file_put_contents("$folder/$path", "<?php\n" . $code);
        }
        clearstatcache();
        $GLOBALS['THEME_DIRS'] = array_values(array_unique(array_merge($GLOBALS['THEME_DIRS'], [$folder])));
    }

    /** Plugin => files that need it */
    private function found() {
        SHYPDR_Content_Analyzer::flush_templates();
        SHYPDR_Requirements_Cache::rebuild_sitewide_plugins();
        return array_map(static fn($sources) => array_column($sources, 'name'), $GLOBALS['OPT']['shypdr_sitewide_sources']);
    }

    private function site() {
        $this->boot(['woocommerce/woocommerce.php', 'learnpress/learnpress.php', 'fluentform/fluentform.php', 'contact-form-7/contact-form-7.php', 'elementor/elementor.php']);
        $GLOBALS['OPT']['shypdr_enabled'] = 1;
    }

    public function test_shortcodes_in_every_spelling() {
        $this->site();
        $this->theme([
            'footer.php'     => 'echo do_shortcode( \'[fluentform id="3"]\' );',
            'inc/promo.php'  => 'echo apply_shortcodes("[products ids=\"" . $ids . "\"]");',
            'inc/course.php' => 'echo do_shortcode( sprintf( \'[learn_press_courses limit="%d"]\', 3 ) );',
        ]);
        $this->assertSame(['fluentform' => ['child/footer.php'], 'learnpress' => ['child/inc/course.php'], 'woocommerce' => ['child/inc/promo.php']], array_map(static fn($n) => $n, $this->sorted($this->found())));
    }

    private function sorted(array $found) {
        ksort($found);
        return $found;
    }

    public function test_code_that_prints_nothing_is_ignored() {
        $this->site();
        $this->theme([
            'header.php'                         => '// echo do_shortcode( "[products]" );' . "\n/* WC()->cart */ echo do_shortcode( \$content ); \$x = '[products]';",
            'inc/customizer.php'                 => 'echo WC()->cart->get_cart_contents_count();', // off unless the owner turns it on
            'woocommerce/cart/mini-cart.php'     => 'woocommerce_mini_cart();',
            'vendor/lib/header.php'              => 'echo do_shortcode( "[products]" );',
            'single-product.php'                 => 'echo do_shortcode( "[products]" );',
            'readme.txt'                         => 'do_shortcode("[products]")',
        ]);
        $this->assertSame([], $this->found());
    }

    public function test_cart_in_a_file_of_every_page() {
        foreach (['header.php' => 'echo WC()->cart->get_cart_contents_count();', 'functions.php' => 'function x() { woocommerce_mini_cart(); }', 'template-parts/top-bar.php' => 'echo wc_get_cart_url();', 'sidebar.php' => 'the_widget("WC_Widget_Cart");'] as $path => $code) {
            $this->setUp();
            $this->site();
            $this->theme([$path => $code]);
            $this->assertSame(['woocommerce' => ["child/$path"]], $this->found(), $path);
            $this->tearDown();
        }
    }

    public function test_elementor_template_of_the_parent_theme() {
        $this->site();
        mkpost(55, 'elementor_library', 'bar');
        $GLOBALS['META'][55]['_elementor_data'] = el(['woocommerce-products']);
        $this->theme(['style.php' => '']);
        $this->theme(['footer.php' => 'echo \Elementor\Plugin::instance()->frontend->get_builder_content_for_display( 55 );'], 'parent');
        $this->assertSame(['woocommerce'], array_keys($this->found()));
        $source = $GLOBALS['OPT']['shypdr_sitewide_sources']['woocommerce'][0];
        $this->assertSame(['file', 'parent/footer.php'], [$source['in']['type'], $source['in']['name']]);
    }

    public function test_files_are_read_again_only_after_a_change() {
        $this->site();
        $this->theme(['footer.php' => 'echo do_shortcode("[products]");']);
        $this->found();
        $GLOBALS['OPT']['shypdr_theme_files']['files'] = [];
        $this->assertSame([], $this->found(), 'the stored result is used');
        $this->assertFalse($GLOBALS['OPT_AUTOLOAD']['shypdr_theme_files']);
        $this->theme(['footer.php' => 'echo do_shortcode("[fluentform id=1]") . 1;']);
        $this->assertSame(['fluentform'], array_keys($this->found()));
    }

    public function test_limits() {
        $this->site();
        $files = ['footer.php' => 'echo do_shortcode("[products]");', 'big.php' => 'echo do_shortcode("[fluentform id=1]");' . str_repeat(' ', SHYPDR_Theme_Files::MAX_FILE_SIZE), 'a/b/c/d/e/f/g/h.php' => 'echo do_shortcode("[fluentform id=1]");'];
        for ($i = 0; $i < SHYPDR_Theme_Files::MAX_FILES + 20; $i++) {
            $files["parts/p$i.php"] = '';
        }
        $files['parts/z.php'] = 'echo do_shortcode("[fluentform id=1]");';
        $this->theme($files);
        $this->assertSame(['woocommerce'], array_keys($this->found()));
    }

    public function test_settings_page_names_the_file() {
        $this->site();
        $this->theme(['footer.php' => 'echo do_shortcode("[products]");']);
        shypdr_run_full_rebuild(true);
        ob_start();
        (new SHYPDR_Main())->render_settings_page();
        $this->assertStringContainsString('Theme file: child/footer.php', ob_get_clean());
        $this->assertContains('woocommerce', $this->written()['always']);
    }
}
