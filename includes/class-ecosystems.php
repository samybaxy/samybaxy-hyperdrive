<?php
/**
 * Access to the list of known plugins in ecosystems.php
 *
 * @package SamybaxyHyperdrive
 */

if (!defined('ABSPATH')) {
    exit;
}

class SHYPDR_Ecosystems {

    /**
     * Contents of ecosystems.php
     */
    private static $data = null;

    /**
     * Results of get_map()
     */
    private static $maps = [];

    /**
     * @param string $section 'plugins' or 'name_patterns'
     * @return array
     */
    private static function read($section) {
        if (self::$data === null) {
            self::$data = require __DIR__ . '/ecosystems.php';
        }
        return self::$data[$section];
    }

    /**
     * @param string $slug Plugin slug
     * @param string $kind Member of its entry
     * @return array Empty for an unknown plugin
     */
    public static function get($slug, $kind) {
        return (array) (self::read('plugins')[$slug][$kind] ?? []);
    }

    /**
     * Plugins with a member of this kind, for example every plugin that has children.
     *
     * @param string $kind Member of the entries
     * @return array Plugin slug => names
     */
    public static function get_all($kind) {
        return array_map(function ($plugin) use ($kind) {
            return (array) $plugin[$kind];
        }, array_filter(self::read('plugins'), function ($plugin) use ($kind) {
            return isset($plugin[$kind]);
        }));
    }

    /**
     * The other way round: find the plugin that a name belongs to.
     *
     * @param string $kind Member of the entries
     * @return array Name => plugin slug
     */
    public static function get_map($kind) {
        if (!isset(self::$maps[$kind])) {
            self::$maps[$kind] = [];
            foreach (self::get_all($kind) as $slug => $names) {
                self::$maps[$kind] += array_fill_keys($names, $slug);
            }
        }
        return self::$maps[$kind];
    }

    /**
     * Find the plugin whose names of this kind are the beginning of a text. The longest
     * one counts: 'jet-woo-product-gallery-' before 'jet-woo-'.
     *
     * @param string $kind Member of the entries
     * @param string $text Text to look at
     * @return string Plugin slug or ''
     */
    public static function find_by_prefix($kind, $text) {
        $found = '';
        $length = 0;
        foreach (self::get_map($kind) as $prefix => $slug) {
            if (strlen($prefix) > $length && strpos($text, $prefix) === 0) {
                $found = $slug;
                $length = strlen($prefix);
            }
        }
        return $found;
    }

    /**
     * @return array Regular expression for slugs of add-ons => slug of their plugin
     */
    public static function get_name_patterns() {
        return self::read('name_patterns');
    }
}
