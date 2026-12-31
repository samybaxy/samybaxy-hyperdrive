<?php
/**
 * Test bootstrap: a small in-memory stand-in for the WordPress functions the plugin calls.
 *
 * No WordPress install and no database. UnitTestCase resets this state before each test; tests that
 * define a constant run in a separate process.
 */

error_reporting(E_ALL);
ini_set('display_errors', 'stderr');

define('ABSPATH', '/');
define('DAY_IN_SECONDS', 86400);
define('WEEK_IN_SECONDS', 604800);
define('ARRAY_A', 'ARRAY_A');
define('OBJECT', 'OBJECT');
define('SHYPDR_TESTS_PLUGIN_ROOT', dirname(__DIR__));
define('SHYPDR_TESTS_TMP', sys_get_temp_dir() . '/shypdr-tests-' . getmypid() . '-' . bin2hex(random_bytes(4)));
define('WP_PLUGIN_DIR', __DIR__ . '/fixtures/plugins');
define('WPMU_PLUGIN_DIR', SHYPDR_TESTS_TMP . '/mu-plugins');

register_shutdown_function(static function () {
    shypdr_tests_rmdir(SHYPDR_TESTS_TMP);
});

function shypdr_tests_rmdir($dir) {
    if (!is_dir($dir)) {
        return;
    }
    foreach (array_diff(scandir($dir), ['.', '..']) as $name) {
        is_dir("$dir/$name") ? shypdr_tests_rmdir("$dir/$name") : unlink("$dir/$name");
    }
    rmdir($dir);
}

/* State ------------------------------------------------------------------ */

function shypdr_tests_reset() {
    $GLOBALS['wp_filter'] = [];
    $GLOBALS['OPT']       = ['permalink_structure' => '/%postname%/', 'show_on_front' => 'posts', 'page_on_front' => 0, 'posts_per_page' => 10];
    $GLOBALS['OPT_AUTOLOAD'] = [];
    $GLOBALS['META']      = [];
    $GLOBALS['POSTS']     = [];
    $GLOBALS['POST_TYPES_PRIVATE'] = [];
    $GLOBALS['POST_TYPE_ARGS'] = [];
    $GLOBALS['UNREGISTERED'] = []; // post types a filtered request does not know
    $GLOBALS['TERMS']     = []; // ID => [taxonomy, name, slug]
    $GLOBALS['TAXONOMIES'] = ['category' => [['post'], 'category'], 'post_tag' => [['post'], 'tag']];
    $GLOBALS['HOME']      = 'http://example.test';
    $GLOBALS['MULTISITE'] = false;
    $GLOBALS['INIT']      = 'done';
    $GLOBALS['AJAX']      = false;
    $GLOBALS['SITE']      = 1;
    $GLOBALS['SITE_STACK'] = [];
    $GLOBALS['SITES']     = [1 => null]; // ID => state of the sites that are not current
    $GLOBALS['NETWORK_OPT'] = [];
    $GLOBALS['OTHER_NETWORKS'] = []; // ID => options
    $GLOBALS['BLOCK_THEME'] = false;
    $GLOBALS['THEME_DIRS'] = []; // folder of the theme, and of its parent
    $GLOBALS['ON_META_READ'] = null; // called with a post ID and a key
    $GLOBALS['BLOCK_FILES'] = ['wp_template' => [], 'wp_template_part' => []]; // [type][slug] = content or [member => value]
    $GLOBALS['PATTERNS']  = []; // slug => content
    $GLOBALS['wp_registered_widgets'] = [];
    $GLOBALS['N']         = []; // call counters
    $GLOBALS['IS_ADMIN']  = true;
    $GLOBALS['TRANSIENT'] = [];
    $GLOBALS['CRON']      = [];
    $GLOBALS['CAN']       = true;
    unset($GLOBALS['WP_RAND'], $GLOBALS['shypdr_mu_filter_data']);
    $_GET = $_POST = $_COOKIE = [];
    shypdr_tests_rmdir(SHYPDR_TESTS_TMP);
}
shypdr_tests_reset();

function n($k) {
    $GLOBALS['N'][$k] = ($GLOBALS['N'][$k] ?? 0) + 1;
}
function calls($k) {
    return $GLOBALS['N'][$k] ?? 0;
}

/* Hooks ------------------------------------------------------------------ */

function add_filter($h, $cb, $p = 10, $a = 1) {
    $GLOBALS['wp_filter'][$h][$p][] = [$cb, $a];
    return true;
}
function add_action($h, $cb, $p = 10, $a = 1) {
    return add_filter($h, $cb, $p, $a);
}
function shypdr_tests_callbacks($h) {
    if (empty($GLOBALS['wp_filter'][$h])) {
        return [];
    }
    ksort($GLOBALS['wp_filter'][$h]);
    return array_merge(...array_values($GLOBALS['wp_filter'][$h]));
}
function has_filter($h) {
    return !empty($GLOBALS['wp_filter'][$h]);
}
function apply_filters($h, $v = null, ...$args) {
    foreach (shypdr_tests_callbacks($h) as [$cb, $n]) {
        $v = call_user_func_array($cb, array_slice(array_merge([$v], $args), 0, $n));
    }
    return $v;
}
function do_action($h, ...$args) {
    foreach (shypdr_tests_callbacks($h) as [$cb, $n]) {
        call_user_func_array($cb, array_slice($args, 0, $n));
    }
}
/** Names of the methods/functions hooked on $h. */
function hooked($h) {
    return array_map(static fn($c) => is_array($c[0]) ? $c[0][1] : (is_string($c[0]) ? $c[0] : 'closure'), shypdr_tests_callbacks($h));
}

/* Options and transients: same add/update hook behaviour as core ---------- */

function get_option($k, $d = false) {
    return array_key_exists($k, $GLOBALS['OPT']) ? apply_filters("option_$k", $GLOBALS['OPT'][$k], $k) : $d;
}
function wp_set_option_autoload($k, $autoload) {
    if (!array_key_exists($k, $GLOBALS['OPT'])) {
        return false;
    }
    $GLOBALS['OPT_AUTOLOAD'][$k] = $autoload;
    return true;
}
function update_option($k, $v, $autoload = null) {
    if (!array_key_exists($k, $GLOBALS['OPT'])) {
        return add_option($k, $v, '', $autoload);
    }
    $old = $GLOBALS['OPT'][$k];
    $v = apply_filters("pre_update_option_$k", $v, $old, $k);
    if ($v === $old || serialize($v) === serialize($old)) {
        return false;
    }
    n("update_option:$k");
    $GLOBALS['OPT'][$k] = $v;
    if ($autoload !== null) {
        $GLOBALS['OPT_AUTOLOAD'][$k] = $autoload;
    }
    do_action("update_option_$k", $old, $v, $k);
    do_action('updated_option', $k, $old, $v);
    return true;
}
function add_option($k, $v = '', $dep = '', $autoload = null) {
    if (array_key_exists($k, $GLOBALS['OPT'])) {
        return false;
    }
    n("update_option:$k");
    $GLOBALS['OPT'][$k] = $v;
    $GLOBALS['OPT_AUTOLOAD'][$k] = $autoload;
    do_action("add_option_$k", $k, $v);
    do_action('added_option', $k, $v);
    return true;
}
function delete_option($k) {
    if (!array_key_exists($k, $GLOBALS['OPT'])) {
        return false;
    }
    unset($GLOBALS['OPT'][$k]);
    do_action('deleted_option', $k);
    return true;
}
function get_transient($k) {
    return $GLOBALS['TRANSIENT'][$k] ?? false;
}
function set_transient($k, $v, $e = 0) {
    $GLOBALS['TRANSIENT'][$k] = $v;
    return true;
}
function delete_transient($k) {
    unset($GLOBALS['TRANSIENT'][$k]);
    return true;
}

/* Multisite: options, posts, meta, transients and cron belong to one site each ---- */

const SHYPDR_TESTS_SITE_STATE = ['OPT', 'OPT_AUTOLOAD', 'POSTS', 'META', 'TRANSIENT', 'CRON'];

function get_current_blog_id() { return $GLOBALS['SITE']; }
function get_current_network_id() { return 1; }
function ms_is_switched() { return $GLOBALS['SITE_STACK'] !== []; }
function shypdr_tests_go_to($id) {
    $GLOBALS['SITES'][$GLOBALS['SITE']] = array_map(static fn($k) => $GLOBALS[$k], array_combine(SHYPDR_TESTS_SITE_STATE, SHYPDR_TESTS_SITE_STATE));
    $new = $GLOBALS['SITES'][$id] ?? [];
    foreach (SHYPDR_TESTS_SITE_STATE as $k) {
        $GLOBALS[$k] = $new[$k] ?? [];
    }
    $prev = $GLOBALS['SITE'];
    $GLOBALS['SITE'] = $id;
    do_action('switch_blog', $id, $prev, 'switch');
}
function switch_to_blog($id) {
    n('switch_to_blog');
    $GLOBALS['SITE_STACK'][] = $GLOBALS['SITE'];
    shypdr_tests_go_to($id);
    return true;
}
function restore_current_blog() {
    shypdr_tests_go_to(array_pop($GLOBALS['SITE_STACK']));
    return true;
}
function get_sites($args = []) {
    n('get_sites');
    return array_slice(array_keys($GLOBALS['SITES']), $args['offset'] ?? 0, $args['number'] ?? 100);
}
function get_networks($args = []) { return array_merge([1], array_keys($GLOBALS['OTHER_NETWORKS'])); }
function get_network_option($id, $k, $d = false) { return ((int) $id === 1 ? $GLOBALS['NETWORK_OPT'] : $GLOBALS['OTHER_NETWORKS'][$id])[$k] ?? $d; }
function get_site_option($k, $d = false) { return get_network_option(1, $k, $d); }

/* Posts ------------------------------------------------------------------ */

function get_post($p = null) {
    return is_object($p) ? $p : ($GLOBALS['POSTS'][(int) $p] ?? null);
}
function get_posts($args = []) {
    n('get_posts');
    $rows = array_filter($GLOBALS['POSTS'], static fn($p) => $p->post_status === ($args['post_status'] ?? 'publish') && $p->post_type === ($args['post_type'] ?? 'post'));
    usort($rows, static fn($a, $b) => strcmp($b->post_date, $a->post_date) ?: $b->ID <=> $a->ID);
    $rows = array_slice($rows, 0, (int) ($args['numberposts'] ?? 5));
    return ($args['fields'] ?? '') === 'ids' ? array_map(static fn($p) => $p->ID, $rows) : $rows;
}
function get_post_meta($id, $key = '', $single = false) {
    if ($key === '_elementor_data') {
        n('elementor_data_reads');
    }
    if ($GLOBALS['ON_META_READ']) {
        $GLOBALS['ON_META_READ']((int) $id, $key);
    }
    return $GLOBALS['META'][(int) $id][$key] ?? '';
}
function update_post_meta($id, $key, $v) {
    n('update_post_meta');
    $GLOBALS['META'][(int) $id][$key] = $v;
    return true;
}
function delete_post_meta($id, $key) {
    n('delete_post_meta');
    unset($GLOBALS['META'][(int) $id][$key]);
    return true;
}
function delete_post_meta_by_key($key) {
    foreach ($GLOBALS['META'] as &$meta) {
        unset($meta[$key]);
    }
    return true;
}
function wp_is_post_revision($id) {
    $post = get_post($id);
    return $post && $post->post_type === 'revision' ? (int) $post->post_parent : false;
}
function wp_is_post_autosave($id) {
    return false;
}
function get_page_uri($post) {
    $post = get_post($post);
    $uri  = $post->post_name;
    while (!empty($post->post_parent) && ($post = get_post($post->post_parent))) {
        $uri = $post->post_name . '/' . $uri;
    }
    return $uri;
}
function get_page_template_slug($id) {
    return $GLOBALS['META'][(int) $id]['_wp_page_template'] ?? '';
}
function get_post_type_object($t) {
    if (in_array($t, $GLOBALS['UNREGISTERED'], true)) {
        return null;
    }
    return (object) (['public' => !in_array($t, $GLOBALS['POST_TYPES_PRIVATE'], true)] + ($GLOBALS['POST_TYPE_ARGS'][$t] ?? ['rewrite' => false, 'has_archive' => false]) + ['labels' => (object) ['archives' => "All $t"]]);
}
function post_type_exists($t) {
    return in_array($t, get_post_types(), true);
}
/** Core's types plus every type a fixture uses. */
function get_post_types($args = []) {
    $types = array_merge(['post', 'page', 'attachment', 'revision', 'nav_menu_item', 'product', 'lp_course'], array_column($GLOBALS['POSTS'], 'post_type'));
    $hidden = array_merge(['revision', 'nav_menu_item'], $GLOBALS['POST_TYPES_PRIVATE']);
    $types = array_diff($types, $GLOBALS['UNREGISTERED']);
    $types = array_unique(empty($args['public']) ? $types : array_diff($types, $hidden));
    return array_combine($types, $types);
}
/** Taxonomies: $GLOBALS['TAXONOMIES'][name] = [post types, rewrite slug]. */
function taxonomy_exists($t) {
    return isset($GLOBALS['TAXONOMIES'][$t]);
}
function get_object_taxonomies($type, $output = 'names') {
    $found = array_filter($GLOBALS['TAXONOMIES'], static fn($t) => in_array($type, $t[0], true));
    return $output === 'names' ? array_keys($found) : array_map(static fn($t) => (object) ['rewrite' => $t[1] === '' ? false : ['slug' => $t[1]]], $found);
}
function get_taxonomy($t) {
    return isset($GLOBALS['TAXONOMIES'][$t]) ? (object) ['rewrite' => $GLOBALS['TAXONOMIES'][$t][1] === '' ? false : ['slug' => $GLOBALS['TAXONOMIES'][$t][1]]] : false;
}
function is_post_type_hierarchical($t) { return $t === 'page'; }
function _prime_post_caches($ids, $terms = true, $meta = true) { n('primed'); }
function maybe_unserialize($v) { return is_string($v) && preg_match('/^[aOs]:\d+:/', $v) ? unserialize($v) : $v; }
function get_post_status($p) { return get_post($p)->post_status ?? false; }
function get_permalink($p) {
    $post = get_post($p);
    $base = ['post' => '', 'page' => ''][$post->post_type] ?? $post->post_type . '/';
    return home_url("/$base$post->post_name/");
}
function get_post_type_archive_link($t) { return post_type_exists($t) ? home_url("/$t-archive/") : false; }
function get_term($id, $taxonomy = '') {
    if (!taxonomy_exists($taxonomy)) {
        return new WP_Error('invalid_taxonomy');
    }
    $term = $GLOBALS['TERMS'][$id] ?? null;
    return $term && $term[0] === $taxonomy ? (object) ['term_id' => $id, 'taxonomy' => $term[0], 'name' => $term[1], 'slug' => $term[2]] : null;
}
function get_term_link($id, $taxonomy = '') {
    $term = get_term($id, $taxonomy);
    return is_wp_error($term) || !$term ? new WP_Error('invalid_term') : home_url('/' . get_taxonomy($taxonomy)->rewrite['slug'] . "/$term->slug/");
}
/** Core's function for menu items, shortened. */
function wp_setup_nav_menu_item($item) {
    foreach (['type', 'object', 'object_id'] as $k) {
        $item->$k = $item->$k ?? get_post_meta($item->ID, "_menu_item_$k", true);
    }
    if ($item->type === 'post_type') {
        $object = get_post_type_object($item->object);
        $item->type_label = $object ? "One $item->object" : $item->object;
        $target = get_post($item->object_id);
        if (!$object || !$target || $target->post_status === 'trash') {
            $item->_invalid = true;
        }
        $item->url = $target ? get_permalink($target) : '';
        $item->title = $item->post_title === '' ? ($target->post_title ?? '#') : $item->post_title;
    } elseif ($item->type === 'post_type_archive') {
        if ($object = get_post_type_object($item->object)) {
            $item->title = $item->post_title === '' ? $object->labels->archives : $item->post_title;
        } else {
            $item->_invalid = true;
        }
        $item->type_label = 'Post Type Archive';
        $item->url = get_post_type_archive_link($item->object);
    } elseif ($item->type === 'taxonomy') {
        $term = get_term((int) $item->object_id, $item->object);
        $found = $term && !is_wp_error($term);
        if (!$found) {
            $item->_invalid = true;
        }
        $item->type_label = taxonomy_exists($item->object) ? "One $item->object" : $item->object;
        $item->url = $found ? get_term_link((int) $item->object_id, $item->object) : '';
        $item->title = $item->post_title === '' ? ($found ? $term->name : "#$item->object_id (no title)") : $item->post_title;
    } else {
        $item->title = $item->post_title;
        $item->url = get_post_meta($item->ID, '_menu_item_url', true);
    }
    return apply_filters('wp_setup_nav_menu_item', $item);
}
function flush_rewrite_rules($hard = true) { n('flush_rewrite_rules'); }
function url_to_postid($u) {
    n('url_to_postid');
    return 0;
}

/* Everything else --------------------------------------------------------- */

class WP_Error {
    public $code;
    public $message;
    public function __construct($code = '', $message = '') {
        $this->code = $code;
        $this->message = $message;
    }
    public function get_error_code() {
        return $this->code;
    }
    public function get_error_message() {
        return $this->message;
    }
}
/** Thrown where WordPress would redirect (the plugin calls exit right after) or die. */
class ShypdrTestRedirect extends Exception {}
class ShypdrTestDie extends Exception {}

function is_wp_error($v) { return $v instanceof WP_Error; }
function wp_json_encode($v, $flags = 0) { return json_encode($v, $flags); }
/** 'done', 'doing' or 'before' */
function did_action($h) { return $h === 'init' && $GLOBALS['INIT'] !== 'before' ? 1 : 0; }
function doing_action($h = null) { return $h === 'init' && $GLOBALS['INIT'] === 'doing'; }
function wp_doing_ajax() { return $GLOBALS['AJAX']; }
function current_time($t) { return $t === 'mysql' ? gmdate('Y-m-d H:i:s') : time(); }
function is_admin() { return $GLOBALS['IS_ADMIN']; }
function is_multisite() { return $GLOBALS['MULTISITE']; }
function home_url($p = '') { return apply_filters('home_url', $GLOBALS['HOME'] . $p, $p); }
function get_stylesheet() { return 'test-theme'; }
function get_stylesheet_directory() { return $GLOBALS['THEME_DIRS'][0] ?? '/no-such-theme'; }
function get_template_directory() { return end($GLOBALS['THEME_DIRS']) ?: '/no-such-theme'; }
function wp_is_block_theme() { return $GLOBALS['BLOCK_THEME']; }
function current_theme_supports($f) { return $GLOBALS['BLOCK_THEME'] && $f === 'block-templates'; }
/** Customised templates (posts) win over the theme's and plugins' own, as in core. */
function get_block_templates($query = [], $type = 'wp_template') {
    n('get_block_templates');
    $found = [];
    foreach ($GLOBALS['POSTS'] as $p) {
        if ($p->post_type === $type && $p->post_status === 'publish') {
            $found[$p->post_name] = ['content' => $p->post_content, 'source' => 'custom'];
        }
    }
    $found += $GLOBALS['BLOCK_FILES'][$type];
    return array_values(array_map(static fn($t, $slug) => (object) ((is_array($t) ? $t : ['content' => $t]) + ['slug' => (string) $slug, 'title' => (string) $slug, 'source' => 'theme', 'area' => 'uncategorized', 'type' => $type]), $found, array_keys($found)));
}
class WP_Block_Patterns_Registry {
    public static function get_instance() { return new self(); }
    public function get_registered($slug) { return isset($GLOBALS['PATTERNS'][$slug]) ? ['content' => $GLOBALS['PATTERNS'][$slug]] : null; }
}
function wp_next_scheduled($h) { return isset($GLOBALS['CRON'][$h]) ? $GLOBALS['CRON'][$h] : false; }
function wp_schedule_event($t, $r, $h) { $GLOBALS['CRON'][$h] = $t; return true; }
function wp_schedule_single_event($t, $h) { $GLOBALS['CRON'][$h] = $t; return true; }
function wp_clear_scheduled_hook($h) { unset($GLOBALS['CRON'][$h]); return 1; }
function wp_using_ext_object_cache() { return false; }
function wp_raise_memory_limit($c = 'admin') { return false; }
/** $GLOBALS['CAN'] is true, false or a list of what the user cannot do. */
function current_user_can($c) { return is_array($GLOBALS['CAN']) ? !in_array($c, $GLOBALS['CAN'], true) : $GLOBALS['CAN']; }
function plugin_dir_path($f) { return rtrim(dirname($f), '/') . '/'; }
function plugin_dir_url($f) { return 'http://example.test/wp-content/plugins/' . basename(dirname($f)) . '/'; }
function plugin_basename($f) { return basename(dirname($f)) . '/' . basename($f); }
function register_activation_hook($f, $cb) {}
function register_deactivation_hook($f, $cb) {}
function trailingslashit($s) { return rtrim($s, '/\\') . '/'; }
function wp_mkdir_p($d) { return is_dir($d) || mkdir($d, 0777, true); }
function wp_is_writable($p) { return is_writable($p); }
function wp_delete_file($f) { return unlink($f); }
function wp_upload_dir($time = null, $create = true) { return ['basedir' => SHYPDR_TESTS_TMP . '/uploads', 'error' => false]; }
function wp_generate_password($len = 12, $special = true) { return substr(bin2hex(random_bytes($len)), 0, $len); }
function wp_rand($min = 0, $max = 0) { return $GLOBALS['WP_RAND'] ?? $min; }
function wp_opcache_invalidate($f, $force = false) { n('opcache_invalidate'); return true; }
function wp_unslash($v) { return is_array($v) ? array_map('wp_unslash', $v) : stripslashes((string) $v); }
function sanitize_text_field($v) { return trim(strip_tags((string) $v)); }
function sanitize_key($v) { return is_scalar($v) ? preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $v)) : ''; }
function absint($v) { return abs((int) $v); }
function wp_parse_url($u, $c = -1) { return parse_url($u, $c); }
function esc_sql($v) { return addslashes($v); }
function wp_cache_delete($k, $g = '') { return true; }
function esc_url_raw($v) { return $v; }
function esc_html($v) { return htmlspecialchars((string) $v, ENT_QUOTES); }
function esc_attr($v) { return esc_html($v); }
function esc_url($v) { return esc_html($v); }
function _n($one, $many, $n, $d = '') { return $n === 1 ? $one : $many; }
function esc_js($v) { return addslashes((string) $v); }
function __($v, $d = '') { return $v; }
function esc_html__($v, $d = '') { return esc_html($v); }
function esc_html_e($v, $d = '') { echo esc_html($v); }
function admin_url($p = '') { return 'http://example.test/wp-admin/' . $p; }
function wp_nonce_url($u, $a = '') { return $u . '&_wpnonce=nonce'; }
function wp_nonce_field($a = '', $n = '') { echo '<input type="hidden" name="' . $n . '" value="nonce">'; }
function check_admin_referer($a = '', $n = '_wpnonce') { if (($_POST[$n] ?? '') !== 'nonce') { wp_die('expired'); } return 1; }
function wp_verify_nonce($n, $a = '') { return $n === 'nonce'; }
function settings_fields($g) {}
function submit_button() { echo '<button>Save</button>'; }
function checked($a, $b = true) { echo $a == $b ? 'checked' : ''; }
function human_time_diff($a, $b = 0) { return '1 minute'; }
function number_format_i18n($n) { return number_format($n); }
function get_current_screen() { return (object) ['id' => 'settings_page_shypdr-settings']; }
function add_query_arg($a, $b, $c = null) {
    [$args, $url] = is_array($a) ? [$a, $b] : [[$a => $b], $c];
    foreach ($args as $k => $v) {
        $url .= (strpos($url, '?') === false ? '?' : '&') . $k . '=' . $v;
    }
    return $url;
}
function wp_safe_redirect($u) { throw new ShypdrTestRedirect($u); }
function wp_die($m = '') { throw new ShypdrTestDie($m); }
function get_plugin_data($file, $markup = true, $translate = true) {
    $head = (string) file_get_contents($file, false, null, 0, 8192);
    $out  = ['Name' => '', 'Description' => '', 'Version' => '', 'Author' => '', 'RequiresPlugins' => ''];
    foreach (['Name' => 'Plugin Name', 'Description' => 'Description', 'RequiresPlugins' => 'Requires Plugins'] as $k => $label) {
        if (preg_match('/^[ \t\/*#@]*' . preg_quote($label, '/') . ':(.*)$/mi', $head, $m)) {
            $out[$k] = trim($m[1]);
        }
    }
    return $out;
}

/** Answers only the handful of queries the plugin sends. */
class ShypdrFakeWpdb {
    public $prefix = 'wp_';
    public $posts = 'wp_posts';
    public $postmeta = 'wp_postmeta';
    public $options = 'wp_options';

    public function prepare($q, ...$a) {
        $i = 0;
        return preg_replace_callback('/%[ds]/', static function ($m) use (&$i, $a) {
            $v = $a[$i++];
            return $m[0] === '%d' ? (int) $v : "'" . $v . "'";
        }, $q);
    }
    /** Published posts matching the WHERE clauses the plugin uses. */
    private function select($q) {
        $rows = array_filter($GLOBALS['POSTS'], static fn($p) => $p->post_name !== '');
        if (strpos($q, "post_status = 'publish'") !== false) {
            $rows = array_filter($rows, static fn($p) => $p->post_status === 'publish');
        }
        if (preg_match('/post_type IN \(([^)]+)\)/', $q, $m)) {
            $types = array_map(static fn($t) => trim($t, " '"), explode(',', $m[1]));
            $rows = array_filter($rows, static fn($p) => in_array($p->post_type, $types, true));
        }
        if (preg_match("/post_type = '([^']+)'/", $q, $m)) {
            $rows = array_filter($rows, static fn($p) => $p->post_type === $m[1]);
        }
        if (preg_match("/post_name = '([^']*)'/", $q, $m)) {
            $rows = array_filter($rows, static fn($p) => $p->post_name === $m[1]);
        }
        if (preg_match('/ID > (\d+)/', $q, $m)) {
            $rows = array_filter($rows, static fn($p) => $p->ID > (int) $m[1]);
        }
        if (preg_match('/WHERE ID = (\d+)/', $q, $m)) {
            $rows = array_filter($rows, static fn($p) => $p->ID === (int) $m[1]);
        }
        if (preg_match('/ID != (\d+)/', $q, $m)) {
            $rows = array_filter($rows, static fn($p) => $p->ID !== (int) $m[1]);
        }
        if (preg_match("/post_modified_gmt >= '([^']+)'/", $q, $m)) {
            $rows = array_filter($rows, static fn($p) => $p->post_modified_gmt >= $m[1]);
        }
        usort($rows, static fn($a, $b) => $a->ID <=> $b->ID);
        return preg_match('/LIMIT (\d+)/', $q, $m) ? array_slice($rows, 0, (int) $m[1]) : $rows;
    }
    public function get_results($q, $o = null) {
        n('db_queries');
        if (strpos($q, 'FROM wp_postmeta') !== false) {
            preg_match('/meta_key IN \(([^)]+)\)/', $q, $m);
            $keys = $m ? array_map(static fn($t) => trim($t, " '"), explode(',', $m[1])) : null;
            preg_match('/post_id IN \(([^)]+)\)/', $q, $m);
            $rows = [];
            foreach (array_map('intval', explode(',', $m[1] ?? '')) as $id) {
                foreach ($keys ?? array_keys($GLOBALS['META'][$id] ?? []) as $key) {
                    if (isset($GLOBALS['META'][$id][$key])) {
                        $v = $GLOBALS['META'][$id][$key];
                        $rows[] = ['post_id' => (string) $id, 'meta_key' => $key, 'meta_value' => is_array($v) ? serialize($v) : (string) $v];
                    }
                }
            }
            return $rows;
        }
        return array_map(static fn($p) => ['ID' => (string) $p->ID] + (array) $p, $this->select($q));
    }
    public function get_col($q) {
        n('db_queries');
        if (strpos($q, 'SELECT option_name') !== false) {
            return array_values(array_filter(array_keys($GLOBALS['OPT']), static fn($k) => strpos($k, 'shypdr_') === 0));
        }
        if (strpos($q, 'SELECT post_content') !== false) {
            return array_map(static fn($p) => $p->post_content, $this->select($q));
        }
        return array_map(static fn($p) => (string) $p->ID, $this->select($q));
    }
    public function get_var($q) {
        n('db_queries');
        if (preg_match("/SELECT option_value FROM wp_options WHERE option_name = '([^']+)'/", $q, $m)) {
            return $GLOBALS['OPT'][$m[1]] ?? null;
        }
        if (preg_match('/^SELECT (post_\w+) FROM wp_posts/', $q, $m)) {
            $rows = $this->select($q);
            return $rows ? reset($rows)->{$m[1]} : null;
        }
        return strpos($q, 'COUNT(*)') !== false ? (string) count($this->select($q)) : 0;
    }
    public function query($q) {
        n('db_queries');
        // The rebuild lock: statements that succeed for one of several parallel requests only.
        if (preg_match("/^\s*INSERT IGNORE INTO wp_options .*VALUES \('([^']+)', '([^']+)'/s", $q, $m)) {
            if (isset($GLOBALS['OPT'][$m[1]])) {
                return 0;
            }
            $GLOBALS['OPT'][$m[1]] = $m[2];
            return 1;
        }
        if (preg_match("/^\s*UPDATE wp_options SET option_value = '([^']+)' WHERE option_name = '([^']+)' AND option_value = '([^']+)'/s", $q, $m)) {
            if (($GLOBALS['OPT'][$m[2]] ?? null) !== $m[3]) {
                return 0;
            }
            $GLOBALS['OPT'][$m[2]] = $m[1];
            return 1;
        }
        if (preg_match("/^\s*DELETE FROM wp_options WHERE option_name = '([^']+)' AND option_value = '([^']+)'/s", $q, $m)) {
            if (($GLOBALS['OPT'][$m[1]] ?? null) === $m[2]) {
                unset($GLOBALS['OPT'][$m[1]]);
            }
            return 1;
        }
        if (strpos($q, 'DELETE FROM wp_postmeta') !== false && preg_match_all("/'(_shypdr_\w+)'/", $q, $m)) {
            foreach ($m[1] as $key) {
                delete_post_meta_by_key($key);
            }
        }
        return 0;
    }
}
$GLOBALS['wpdb'] = new ShypdrFakeWpdb();

/* Fixture helpers --------------------------------------------------------- */

function mkpost($id, $type, $name, $content = '', $modified = '2026-01-01 00:00:00', $parent = 0, $status = 'publish') {
    return $GLOBALS['POSTS'][$id] = (object) [
        'ID' => $id, 'post_type' => $type, 'post_name' => $name, 'post_title' => $name, 'post_content' => $content, 'post_status' => $status,
        'post_parent' => $parent, 'post_modified_gmt' => $modified, 'post_date' => $modified,
    ];
}
/** Elementor document JSON holding the given widgets. */
function el(array $types) {
    return json_encode(array_map(static fn($t) => ['elType' => 'widget', 'widgetType' => $t, 'elements' => []], $types));
}

require_once __DIR__ . '/loader/LoaderTestCase.php';
require_once __DIR__ . '/unit/UnitTestCase.php';
