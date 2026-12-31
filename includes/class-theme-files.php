<?php
/**
 * What the theme's PHP files print by themselves
 *
 * A shortcode, a saved template or a cart in header.php is in no post, widget or
 * menu. This looks for the ways themes write them, during rebuilds only, and keeps
 * the result until a file changes.
 *
 * @package SamybaxyHyperdrive
 */

if (!defined('ABSPATH')) {
    exit;
}

class SHYPDR_Theme_Files {

    /**
     * ['state' => fingerprint of the files, 'files' => relative path => ['values' =>
     * texts and template IDs, 'cart' => bool]]
     */
    const OPTION = 'shypdr_theme_files';

    /**
     * Limits per theme. Larger files and further ones are not read.
     */
    const MAX_FILES = 600;
    const MAX_FILE_SIZE = 300000;
    const MAX_TOTAL_SIZE = 8000000;
    const MAX_DEPTH = 6;

    /**
     * Folders without files that a page is made of. A theme's woocommerce folder holds
     * templates that WooCommerce itself loads.
     */
    const SKIPPED_FOLDERS = ['node_modules', 'vendor', 'tests', 'test', 'woocommerce', 'languages', 'assets', 'dist', 'build'];

    /**
     * Files that take part in every page. Many themes have code for a cart that is
     * shown only if the owner turns it on; it counts in these files only.
     */
    const EVERY_PAGE = '/header|footer|sidebar|navigation|navbar|menu|top-?bar|(^|\/)functions\.php$/i';

    const CART_CODE = '/\bWC\s*\(\s*\)\s*->\s*cart\b|\bwoocommerce_mini_cart\s*\(|\bwc_get_cart_url\s*\(|\bthe_widget\s*\(\s*[\'"]WC_Widget_Cart\b/';

    /**
     * @return array Relative path => ['values' => ..., 'cart' => bool], see OPTION
     */
    public static function read() {
        $paths = self::list_files();
        $state = self::get_state($paths);

        $stored = get_option(self::OPTION, []);
        if (is_array($stored) && ($stored['state'] ?? '') === $state && is_array($stored['files'] ?? null)) {
            return $stored['files'];
        }

        $files = [];
        foreach ($paths as $path => $name) {
            $found = self::read_file($path, $name);
            if ($found) {
                $files[$name] = $found;
            }
        }
        update_option(self::OPTION, ['state' => $state, 'files' => $files], false);
        return $files;
    }

    /**
     * @return array Absolute path => path within the themes folder
     */
    private static function list_files() {
        $paths = [];
        foreach (array_unique([get_stylesheet_directory(), get_template_directory()]) as $folder) {
            if (!is_dir($folder)) {
                continue;
            }
            $filter = new RecursiveCallbackFilterIterator(
                new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS),
                function ($file) {
                    $name = $file->getFilename();
                    return $file->isDir()
                        ? $name[0] !== '.' && !in_array(strtolower($name), self::SKIPPED_FOLDERS, true)
                        : str_ends_with($name, '.php');
                }
            );
            $iterator = new RecursiveIteratorIterator($filter, RecursiveIteratorIterator::LEAVES_ONLY, RecursiveIteratorIterator::CATCH_GET_CHILD);
            $iterator->setMaxDepth(self::MAX_DEPTH);

            $found = [];
            foreach ($iterator as $file) {
                $found[$file->getPathname()] = basename($folder) . '/' . str_replace('\\', '/', substr($file->getPathname(), strlen($folder) + 1));
                if (count($found) >= 10 * self::MAX_FILES) {
                    break;
                }
            }
            // The files in the theme's own folder first, they matter most
            uasort($found, function ($a, $b) {
                return [substr_count($a, '/'), $a] <=> [substr_count($b, '/'), $b];
            });

            $total = 0;
            foreach (array_slice($found, 0, self::MAX_FILES, true) as $path => $name) {
                $size = (int) @filesize($path);
                if ($size <= self::MAX_FILE_SIZE && $total + $size <= self::MAX_TOTAL_SIZE) {
                    $total += $size;
                    $paths[$path] = $name;
                }
            }
        }
        return $paths;
    }

    private static function get_state(array $paths) {
        $state = [SHYPDR_VERSION];
        foreach ($paths as $path => $name) {
            $state[] = [$name, @filemtime($path), @filesize($path)];
        }
        return md5(serialize($state));
    }

    /**
     * @param string $path Absolute path
     * @param string $name Path within the themes folder
     * @return array|null See OPTION, null when there is nothing of interest
     */
    private static function read_file($path, $name) {
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file
        $code = (string) @file_get_contents($path);
        $may_have_cart = preg_match(self::EVERY_PAGE, (string) strstr($name, '/'));
        if (strpos($code, '_shortcode') === false && strpos($code, 'get_builder_content') === false && !($may_have_cart && stripos($code, 'cart') !== false)) {
            return null;
        }
        $code = self::strip_comments($code);

        $values = [];
        // do_shortcode('[products limit="4"]'), also with something around or behind the text
        if (preg_match_all('/\b(?:do|apply)_shortcodes?\s*\([^;\'"]{0,200}([\'"])(.*?)(?<!\\\\)\1/s', $code, $matches)) {
            foreach ($matches[2] as $text) {
                if (strpos($text, '[') !== false) {
                    // Closed, because its end can be in another string
                    $values[] = stripslashes($text) . ']';
                }
            }
        }
        // Elementor: ->frontend->get_builder_content_for_display( 123 )
        if (preg_match_all('/\bget_builder_content(?:_for_display)?\s*\(\s*[\'"]?(\d+)/', $code, $matches)) {
            $values = array_merge($values, array_map('intval', $matches[1]));
        }
        $cart = $may_have_cart && preg_match(self::CART_CODE, $code);

        return $values || $cart ? ['values' => array_values(array_unique($values)), 'cart' => (bool) $cart] : null;
    }

    private static function strip_comments($code) {
        if (!function_exists('token_get_all')) {
            return $code;
        }
        $result = '';
        foreach (token_get_all($code) as $token) {
            if (!is_array($token)) {
                $result .= $token;
            } elseif ($token[0] !== T_COMMENT && $token[0] !== T_DOC_COMMENT) {
                $result .= $token[1];
            } else {
                $result .= ' ';
            }
        }
        return $result;
    }
}
