<?php
/**
 * Keeps a post that kills PHP from stopping the index for good
 *
 * A huge page builder document can exhaust PHP's memory. Nothing can catch that: the
 * process ends, and the next one would meet the same post again. So once a build has
 * ended that way, the next one notes down each post before reading it. A post that was
 * being read when PHP died twice is not read again until it changes. What it needs is
 * unknown then, so every plugin loads where it is shown.
 *
 * @package SamybaxyHyperdrive
 */

if (!defined('ABSPATH')) {
    exit;
}

class SHYPDR_Scan_Guard {

    /**
     * ['current' => ID of the post being read or 0, 'posts' => [post ID => [times PHP
     * died, state of the post]]]
     */
    const OPTION = 'shypdr_scan_failures';

    const MAX_FAILURES = 2;

    /**
     * Whether posts are noted down. Not by default: it costs a query for each.
     */
    private static $is_careful = false;

    private static $data = null;

    private static function load() {
        if (self::$data === null) {
            $data = get_option(self::OPTION, []);
            $data = is_array($data) ? $data : [];
            self::$data = [
                'current' => (int) ($data['current'] ?? 0),
                'posts'   => is_array($data['posts'] ?? null) ? $data['posts'] : [],
            ];
        }
    }

    private static function store() {
        update_option(self::OPTION, self::$data, false);
    }

    /**
     * Forget what is in memory, after another process or site may have changed it.
     */
    public static function flush() {
        self::$is_careful = false;
        self::$data = null;
    }

    /**
     * Start an index build.
     *
     * @param bool $has_died Whether the last build ended without saying so
     */
    public static function start($has_died) {
        self::flush();
        self::$is_careful = $has_died;
        if (!$has_died) {
            return;
        }

        self::load();
        $post_id = self::$data['current'];
        if ($post_id > 0) {
            $state = self::get_post_state($post_id);
            $known = self::$data['posts'][$post_id] ?? [0, $state];
            self::$data['posts'][$post_id] = [$known[1] === $state ? $known[0] + 1 : 1, $state];
            self::$data['current'] = 0;
            self::store();
        }
    }

    /**
     * Note that a post is about to be read.
     *
     * @param int $post_id Post ID
     * @return int The post that was being read already, for leave()
     */
    public static function enter($post_id) {
        if (!self::$is_careful) {
            return 0;
        }
        self::load();
        $previous = self::$data['current'];
        if ($previous !== $post_id) {
            self::$data['current'] = $post_id;
            self::store();
        }
        return $previous;
    }

    /**
     * Note that a post has been read.
     *
     * @param int $post_id  Post ID
     * @param int $previous Result of enter()
     */
    public static function leave($post_id, $previous) {
        if (!self::$is_careful || $previous === $post_id) {
            return;
        }
        self::$data['current'] = $previous;
        $was_known = isset(self::$data['posts'][$post_id]);
        unset(self::$data['posts'][$post_id]);
        // Otherwise the next post's note replaces this one
        if ($was_known || $previous > 0) {
            self::store();
        }
    }

    /**
     * End of a build that was not cut short.
     */
    public static function stop() {
        if (self::$is_careful) {
            self::load();
            self::$data['current'] = 0;
            self::store();
        }
        self::$is_careful = false;
    }

    public static function is_careful() {
        return self::$is_careful;
    }

    /**
     * @param int $post_id Post ID
     * @return bool Whether the post must not be read
     */
    public static function is_skipped($post_id) {
        self::load();
        $known = self::$data['posts'][$post_id] ?? null;
        return $known !== null && $known[0] >= self::MAX_FAILURES && $known[1] === self::get_post_state($post_id);
    }

    /**
     * What the plugins of a post that is not read have to be taken for: all of them.
     *
     * @return array Plugin slugs
     */
    public static function get_unknown_requirements() {
        return SHYPDR_Active_Plugins::get_slugs();
    }

    /**
     * @return array Post ID => title, of the posts that are not read
     */
    public static function get_skipped_posts() {
        global $wpdb;

        self::load();
        $result = [];
        foreach (array_keys(self::$data['posts']) as $post_id) {
            if (self::is_skipped($post_id)) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- get_post() would load the content
                $result[$post_id] = (string) $wpdb->get_var($wpdb->prepare("SELECT post_title FROM {$wpdb->posts} WHERE ID = %d", $post_id));
            }
        }
        return $result;
    }

    /**
     * Changes when the post is edited or another version of this plugin reads it.
     *
     * @param int $post_id Post ID
     * @return string
     */
    private static function get_post_state($post_id) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- get_post() would load the content
        return SHYPDR_VERSION . ':' . $wpdb->get_var($wpdb->prepare("SELECT post_modified_gmt FROM {$wpdb->posts} WHERE ID = %d", $post_id));
    }
}
