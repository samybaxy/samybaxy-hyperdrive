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
function update_option($k, $v, $autoload = null) {
    if (!array_key_exists($k, $GLOBALS['OPT'])) {
        return add_option($k, $v, '', $autoload);
    }
    $old = $GLOBALS['OPT'][$k];
    if ($v === $old || serialize($v) === serialize($old)) {
        return false;
    }
    n("update_option:$k");
    $GLOBALS['OPT'][$k] = $v;
    if ($autoload !== null) {
        $GLOBALS['OPT_AUTOLOAD'][$k] = $autoload;
    }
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
    return (object) ['public' => !in_array($t, $GLOBALS['POST_TYPES_PRIVATE'], true)];
}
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
function wp_json_encode($v) { return json_encode($v); }
function current_time($t) { return $t === 'mysql' ? gmdate('Y-m-d H:i:s') : time(); }
function is_admin() { return $GLOBALS['IS_ADMIN']; }
function is_multisite() { return false; }
function wp_next_scheduled($h) { return isset($GLOBALS['CRON'][$h]) ? $GLOBALS['CRON'][$h] : false; }
function wp_schedule_single_event($t, $h) { $GLOBALS['CRON'][$h] = $t; return true; }
function wp_clear_scheduled_hook($h) { unset($GLOBALS['CRON'][$h]); return 1; }
function wp_using_ext_object_cache() { return false; }
function wp_raise_memory_limit($c = 'admin') { return false; }
function current_user_can($c) { return $GLOBALS['CAN']; }
function plugin_dir_path($f) { return rtrim(dirname($f), '/') . '/'; }
function plugin_dir_url($f) { return 'http://example.test/wp-content/plugins/' . basename(dirname($f)) . '/'; }
function plugin_basename($f) { return basename(dirname($f)) . '/' . basename($f); }
function register_activation_hook($f, $cb) {}
function register_deactivation_hook($f, $cb) {}
function register_uninstall_hook($f, $cb) {}
function trailingslashit($s) { return rtrim($s, '/\\') . '/'; }
function wp_mkdir_p($d) { return is_dir($d) || mkdir($d, 0777, true); }
function wp_is_writable($p) { return is_writable($p); }
function wp_delete_file($f) { return unlink($f); }
function wp_upload_dir() { return ['basedir' => SHYPDR_TESTS_TMP . '/uploads', 'error' => false]; }
function wp_generate_password($len = 12, $special = true) { return substr(bin2hex(random_bytes($len)), 0, $len); }
function wp_rand($min = 0, $max = 0) { return $GLOBALS['WP_RAND'] ?? $min; }
function wp_opcache_invalidate($f, $force = false) { n('opcache_invalidate'); return true; }
function wp_unslash($v) { return is_array($v) ? array_map('wp_unslash', $v) : stripslashes((string) $v); }
function sanitize_text_field($v) { return trim(strip_tags((string) $v)); }
function sanitize_key($v) { return is_scalar($v) ? preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $v)) : ''; }
function absint($v) { return abs((int) $v); }
function esc_url_raw($v) { return $v; }
function esc_html($v) { return htmlspecialchars((string) $v, ENT_QUOTES); }
function esc_attr($v) { return esc_html($v); }
function esc_url($v) { return esc_html($v); }
function esc_js($v) { return addslashes((string) $v); }
function __($v, $d = '') { return $v; }
function esc_html__($v, $d = '') { return esc_html($v); }
function esc_html_e($v, $d = '') { echo esc_html($v); }
function admin_url($p = '') { return 'http://example.test/wp-admin/' . $p; }
function wp_nonce_url($u, $a = '') { return $u . '&_wpnonce=nonce'; }
function wp_nonce_field($a = '', $n = '') { echo '<input type="hidden" name="' . $n . '" value="nonce">'; }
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
    private function published($types) {
        return array_filter($GLOBALS['POSTS'], static fn($p) => $p->post_status === 'publish' && $p->post_name !== '' && in_array($p->post_type, $types, true));
    }
    public function get_results($q, $o = null) {
        n('db_queries');
        if (preg_match('/post_type IN \(([^)]+)\)/', $q, $m)) {
            $rows = array_values($this->published(array_map(static fn($t) => trim($t, " '"), explode(',', $m[1]))));
            usort($rows, static fn($a, $b) => strcmp($b->post_modified_gmt, $a->post_modified_gmt));
            if (preg_match('/LIMIT (\d+)/', $q, $m)) {
                $rows = array_slice($rows, 0, (int) $m[1]);
            }
            return array_map(static fn($p) => ['ID' => $p->ID, 'post_name' => $p->post_name, 'post_type' => $p->post_type], $rows);
        }
        if (preg_match("/post_type = '([^']+)'/", $q, $m)) {
            return array_values(array_map(static fn($p) => ['ID' => $p->ID], $this->published([$m[1]])));
        }
        return [];
    }
    public function get_col($q) {
        n('db_queries');
        return preg_match("/post_type = '([^']+)'/", $q, $m) ? array_values(array_map(static fn($p) => $p->ID, $this->published([$m[1]]))) : [];
    }
    public function get_var($q) {
        n('db_queries');
        return 0;
    }
    public function query($q) {
        n('db_queries');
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
        'ID' => $id, 'post_type' => $type, 'post_name' => $name, 'post_content' => $content, 'post_status' => $status,
        'post_parent' => $parent, 'post_modified_gmt' => $modified, 'post_date' => $modified,
    ];
}
/** Elementor document JSON holding the given widgets. */
function el(array $types) {
    return json_encode(array_map(static fn($t) => ['elType' => 'widget', 'widgetType' => $t, 'elements' => []], $types));
}

require_once __DIR__ . '/loader/LoaderTestCase.php';
require_once __DIR__ . '/unit/UnitTestCase.php';
