<?php
/**
 * Menu links to content of plugins that are not loaded
 *
 * WordPress drops a menu item whose post type or taxonomy is not registered, so a
 * link to a product category disappears from pages without WooCommerce. The address
 * and title of such links are stored during a rebuild, when every plugin is loaded,
 * and put back where the plugin is missing.
 *
 * Navigation blocks need none of this: address and title are part of the block.
 *
 * @package SamybaxyHyperdrive
 */

if (!defined('ABSPATH')) {
    exit;
}

class SHYPDR_Menu_Links {

    /**
     * Menu item ID => ['type', 'object', 'object_id' => what it links to, 'plugin' =>
     * what registers that, 'url', 'title', 'label']. An empty URL means that the
     * target is not published. Not autoloaded: read only when a menu needs it.
     */
    const OPTION = 'shypdr_menu_links';

    /**
     * A menu with more links than this loads their plugins instead.
     */
    const MAX_LINKS = 1000;

    /**
     * Plugins that make the address or title of a link depend on the language.
     */
    const TRANSLATION_PLUGINS = [
        'sitepress-multilingual-cms', 'polylang', 'polylang-pro', 'translatepress-multilingual', 'qtranslate-xt',
        'qtranslate-xt-master', 'weglot', 'bogo', 'wpglobus', 'multilingualpress', 'multilingual-press', 'falang', 'sublanguage', 'linguise',
    ];

    /**
     * Whether to bring the stored links up to date at the end of the request
     */
    private static $is_outdated = false;

    /**
     * Menu items saved in this request
     */
    private static $changed_items = [];

    /**
     * Work out what to store about a menu item. Needs every plugin loaded.
     *
     * @param int    $item_id Menu item ID
     * @param string $plugin Plugin that registers what the item links to
     * @return array|null Null when a stored link cannot be trusted: the plugin has to
     *                    be loaded then
     */
    public static function resolve($item_id, $plugin) {
        $post = get_post($item_id);
        if (!$post || self::is_language_dependent()) {
            return null;
        }

        $link = [
            'type'      => (string) get_post_meta($item_id, '_menu_item_type', true),
            'object'    => (string) get_post_meta($item_id, '_menu_item_object', true),
            'object_id' => (int) get_post_meta($item_id, '_menu_item_object_id', true),
            'plugin'    => $plugin,
            'url'       => '',
            'title'     => '',
            'label'     => '',
        ];

        switch ($link['type']) {
            case 'post_type':
                if (!post_type_exists($link['object'])) {
                    return null;
                }
                $target = get_post($link['object_id']);
                if (!$target || $target->post_status !== 'publish') {
                    return $link;
                }
                if ($target->post_type !== $link['object']) {
                    return null;
                }
                $url = get_permalink($target->ID);
                break;

            case 'taxonomy':
                if (!taxonomy_exists($link['object'])) {
                    return null;
                }
                $target = get_term($link['object_id'], $link['object']);
                if (!$target || is_wp_error($target)) {
                    return $link;
                }
                $url = get_term_link($link['object_id'], $link['object']);
                $link['title'] = (string) $target->name;
                break;

            case 'post_type_archive':
                if (!post_type_exists($link['object'])) {
                    return null;
                }
                $url = get_post_type_archive_link($link['object']);
                $link['title'] = (string) (get_post_type_object($link['object'])->labels->archives ?? '');
                break;

            default:
                return null;
        }

        // Another plugin that hides the item, or writes another address into it, may
        // do so depending on the visitor. A copy, because core changes the object.
        $item = wp_setup_nav_menu_item(clone $post);
        if (!is_string($url) || $url === '' || !is_object($item) || !empty($item->_invalid) || ($item->url ?? '') !== $url) {
            return null;
        }

        // Relative to the home page, so that it follows a change of domain or scheme
        $home = home_url('/');
        $link['url'] = strpos($url, $home) === 0 ? '/' . substr($url, strlen($home)) : $url;
        $link['label'] = (string) ($item->type_label ?? '');
        return $link;
    }

    /**
     * Whether addresses can differ by language. TranslatePress and others filter
     * home_url(); whatever does that may be doing it for this reason.
     *
     * @return bool
     */
    private static function is_language_dependent() {
        if (has_filter('home_url')) {
            return true;
        }
        return (bool) array_intersect(self::TRANSLATION_PLUGINS, SHYPDR_Active_Plugins::get_slugs());
    }

    /**
     * Filter: put a link back that core has marked as invalid only because a plugin
     * was left out of this request.
     *
     * @param object $item Menu item as set up by core
     * @return object
     */
    public static function restore($item) {
        if (empty($item->_invalid) || empty($item->ID) || empty($item->type) || empty($item->object)) {
            return $item;
        }

        $link = self::get_links()[(int) $item->ID] ?? null;
        if (!is_array($link) || ($link['url'] ?? '') === '' ||
            $link['type'] !== $item->type || $link['object'] !== $item->object || $link['object_id'] !== (int) $item->object_id ||
            !in_array($link['plugin'], $GLOBALS['shypdr_mu_filter_data']['restricted_plugins'] ?? [], true)) {
            return $item;
        }

        if ($item->type === 'taxonomy' ? taxonomy_exists($item->object) : post_type_exists($item->object)) {
            return $item; // marked for another reason
        }

        if ($item->type === 'post_type') {
            $target = get_post($link['object_id']);
            if (!$target || $target->post_status !== 'publish' || $target->post_type !== $item->object) {
                return $item;
            }
        } else {
            // Core has set the title of a linked post already
            $item->title = ($item->post_title ?? '') !== '' ? $item->post_title : $link['title'];
        }

        $item->url = $link['url'][0] === '/' ? home_url($link['url']) : $link['url'];
        $item->type_label = $link['label'];
        unset($item->_invalid);
        return $item;
    }

    /**
     * @return array See OPTION
     */
    private static function get_links() {
        $links = get_option(self::OPTION, []);
        return is_array($links) ? $links : [];
    }

    /**
     * Store the links found by a rebuild.
     *
     * @param array $links See OPTION
     */
    public static function save(array $links) {
        if ($links || get_option(self::OPTION, false) !== false) {
            update_option(self::OPTION, $links, false);
        }
    }

    /**
     * A post was saved or deleted.
     *
     * @param int $post_id Post ID
     */
    public static function handle_post_change($post_id) {
        foreach (self::get_links() as $link) {
            if ($link['type'] === 'post_type' && $link['object_id'] === (int) $post_id) {
                self::mark_outdated();
                return;
            }
        }
    }

    /**
     * A term was saved or deleted. Its address can be part of the addresses of other
     * terms and of posts, so every link is looked at.
     *
     * @param int    $term_id Unused
     * @param int    $tt_id Unused
     * @param string $taxonomy Taxonomy
     */
    public static function handle_term_change($term_id, $tt_id, $taxonomy) {
        if (SHYPDR_Content_Analyzer::get_plugin_of_menu_target('taxonomy', $taxonomy) !== '') {
            self::mark_outdated();
        }
    }

    /**
     * A menu item was saved, its settings included.
     *
     * @param int $menu_id Unused
     * @param int $item_id Menu item ID
     */
    public static function handle_item_change($menu_id, $item_id) {
        self::$changed_items[] = (int) $item_id;
        self::mark_outdated();
    }

    /**
     * New rewrite rules were stored, so addresses may have changed.
     */
    public static function handle_new_rewrite_rules() {
        self::mark_outdated();
    }

    /**
     * Once per request and at its end: an import can save thousands of terms.
     */
    private static function mark_outdated() {
        if (!self::$is_outdated) {
            self::$is_outdated = true;
            add_action('shutdown', [__CLASS__, 'update_outdated'], 5, 0);
        }
    }

    /**
     * Bring the stored links up to date.
     */
    public static function update_outdated() {
        $links = self::get_links();
        $item_ids = array_unique(array_merge(array_keys($links), self::$changed_items));
        self::$is_outdated = false;
        self::$changed_items = [];
        if (!$item_ids || !get_option('shypdr_enabled', false)) {
            return;
        }
        if (shypdr_is_request_filtered()) {
            self::schedule_refresh();
            return;
        }

        $updated = [];
        foreach ($item_ids as $item_id) {
            $item = get_post($item_id);
            $plugin = $item && $item->post_status === 'publish' ? SHYPDR_Content_Analyzer::get_plugin_of_menu_target(
                (string) get_post_meta($item_id, '_menu_item_type', true),
                (string) get_post_meta($item_id, '_menu_item_object', true)
            ) : '';
            if ($plugin === '') {
                continue;
            }
            $link = self::resolve($item_id, $plugin);
            if ($link === null || count($updated) >= self::MAX_LINKS) {
                // The plugin has to load on every page instead
                self::schedule_refresh();
                continue;
            }
            $updated[$item_id] = $link;
        }
        if ($updated != $links) {
            self::save($updated);
        }
    }

    private static function schedule_refresh() {
        if (!wp_next_scheduled('shypdr_refresh_sitewide')) {
            wp_schedule_single_event(time() + 10, 'shypdr_refresh_sitewide');
        }
    }
}
