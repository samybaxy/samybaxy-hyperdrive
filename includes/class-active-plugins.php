<?php
/**
 * The active plugins and their slugs
 *
 * @package SamybaxyHyperdrive
 */

if (!defined('ABSPATH')) {
    exit;
}

class SHYPDR_Active_Plugins {

    /**
     * Paths of the active plugins: the ones of this site, the ones of the network,
     * and the ones that the MU-loader hid from this request.
     *
     * Posts can be saved on a filtered front-end request, where the active_plugins
     * option is shortened. Analyzing against that list would record a page as not
     * needing a plugin that it does need.
     *
     * @return array
     */
    public static function get_paths() {
        $paths = array_merge(array_keys(self::get_network_state()), (array) get_option('active_plugins', []));

        // What was hidden belongs to the site the request started on
        $hidden_from = $GLOBALS['shypdr_mu_filter_data']['site_id'] ?? null;
        if (!is_multisite() || $hidden_from === get_current_blog_id()) {
            $paths = array_merge($paths, (array) ($GLOBALS['shypdr_mu_filter_data']['original_plugins'] ?? []));
        }
        return array_values(array_unique(array_filter($paths, 'is_string')));
    }

    /**
     * @return array Slugs of the active plugins
     */
    public static function get_slugs() {
        return array_values(array_unique(array_map([__CLASS__, 'get_slug'], self::get_paths())));
    }

    /**
     * Name of a plugin in all stored data: its folder, or the file name of a plugin
     * without one (hello.php). The MU-loader has to have the same rule.
     *
     * @param string $path Plugin path, e.g. "elementor/elementor.php"
     * @return string
     */
    public static function get_slug($path) {
        return explode('/', $path, 2)[0];
    }

    /**
     * Turn a slug in the notation of WordPress ("Requires Plugins: hello-dolly") into
     * ours. They differ only for plugins without a folder.
     *
     * @param string $slug WordPress.org slug
     * @param array  $active_slugs Result of get_slugs()
     * @return string
     */
    public static function from_wporg_slug($slug, array $active_slugs) {
        $file = $slug === 'hello-dolly' ? 'hello.php' : $slug . '.php';
        return !in_array($slug, $active_slugs, true) && in_array($file, $active_slugs, true) ? $file : $slug;
    }

    /**
     * Plugins active on the network, as path => time of activation.
     *
     * @return array Empty on a single site
     */
    private static function get_network_state() {
        return is_multisite() ? (array) get_site_option('active_sitewide_plugins', []) : [];
    }

    /**
     * Fingerprint of the network's plugins. The MU-loader compares it with the one
     * made when this site was scanned; it changes with every activation.
     *
     * @return string '' on a single site
     */
    public static function get_network_hash() {
        if (!is_multisite()) {
            return '';
        }
        $state = self::get_network_state();
        ksort($state);
        return md5(serialize($state));
    }
}
