<?php
/**
 * Runs the real MU-loader for ONE request in a fresh process and prints the outcome as JSON.
 *
 * usage: php probe.php <loader.php> '<scenario json>'
 *
 * Scenario: uri, options, and optionally post, cookies, user_agent, constants, multisite,
 * site_options, is_admin, deactivate (plugin paths), activate (plugin paths), call_twice; on multisite also
 * network_deactivate, network_activate and other_site (the active_plugins of a second site, read after switching to it).
 * Only the functions defined here are available to the loader at this point of the boot.
 */
error_reporting(E_ALL);
ini_set('display_errors', 'stderr');

$sc = json_decode($argv[2], true);
if (!is_array($sc)) {
    fwrite(STDERR, "bad scenario json\n");
    exit(2);
}
$GLOBALS['sc'] = $sc;
$GLOBALS['wp_filter'] = [];
define('ABSPATH', '/');
foreach ($sc['constants'] ?? [] as $name => $value) {
    define($name, $value);
}

function add_filter($h, $cb, $p = 10, $a = 1) {
    $GLOBALS['wp_filter'][$h][$p][] = [$cb, $a];
    return true;
}
function add_action($h, $cb, $p = 10, $a = 1) {
    return add_filter($h, $cb, $p, $a);
}
function apply_filters($h, ...$args) {
    $hooks = $GLOBALS['wp_filter'][$h] ?? [];
    ksort($hooks);
    foreach ($hooks as $cbs) {
        foreach ($cbs as [$cb, $n]) {
            $args[0] = call_user_func_array($cb, array_slice($args, 0, $n));
        }
    }
    return $args[0];
}
function do_action($h, ...$args) {
    $hooks = $GLOBALS['wp_filter'][$h] ?? [];
    ksort($hooks);
    foreach ($hooks as $cbs) {
        foreach ($cbs as [$cb, $n]) {
            call_user_func_array($cb, array_slice($args, 0, $n));
        }
    }
}
function is_admin() { return !empty($GLOBALS['sc']['is_admin']); }
function is_multisite() { return !empty($GLOBALS['sc']['multisite']); }
function wp_unslash($v) { return $v; }
function esc_url_raw($v) { return $v; } // The real one keeps path, query and %XX case as they are.
function sanitize_key($v) { return preg_replace('/[^a-z0-9_\-]/', '', strtolower($v)); }
$GLOBALS['site'] = 1;
function get_current_blog_id() { return $GLOBALS['site']; }
function get_current_network_id() { return 1; }
// The second site's options are kept apart, as switch_to_blog() does.
function &site_storage() {
    if ($GLOBALS['site'] === 1) {
        return $GLOBALS['sc']['options'];
    }
    $GLOBALS['sc']['other_options'] ??= ['active_plugins' => $GLOBALS['sc']['other_site']];
    return $GLOBALS['sc']['other_options'];
}
function get_option($k, $d = false) {
    $options = &site_storage();
    return array_key_exists($k, $options) ? apply_filters("option_$k", $options[$k], $k) : $d;
}
function get_site_option($k, $d = false) {
    return get_network_option(null, $k, $d);
}
function get_network_option($id, $k, $d = false) {
    $id = $id ?: 1;
    $value = $id === 1 ? $GLOBALS['sc']['site_options'][$k] ?? $d : ['other-network/x.php' => 5, 'woocommerce/woocommerce.php' => 6];
    return apply_filters("site_option_$k", $value, $k, $id);
}
// Same order of operations as core's update_option() and update_network_option().
function update_option($k, $v) {
    $options = &site_storage();
    $old = get_option($k);
    $v = apply_filters("pre_update_option_$k", $v, $old, $k);
    if ($v === $old) {
        return false;
    }
    $options[$k] = $v;
    do_action("update_option_$k", $old, $v, $k);
    return true;
}
function update_site_option($k, $v) {
    $old = get_site_option($k);
    $v = apply_filters("pre_update_site_option_$k", $v, $old, $k, 1);
    if ($v === $old) {
        return false;
    }
    $GLOBALS['sc']['site_options'][$k] = $v;
    do_action("update_site_option_$k", $k, $v, $old, 1);
    return true;
}

$_SERVER['REQUEST_URI'] = $sc['uri'];
$_SERVER['REQUEST_METHOD'] = empty($sc['post']) ? 'GET' : 'POST';
if (isset($sc['user_agent'])) {
    $_SERVER['HTTP_USER_AGENT'] = $sc['user_agent'];
}
parse_str(explode('?', $sc['uri'], 2)[1] ?? '', $_GET);
$_POST = $sc['post'] ?? [];
$_COOKIE = $sc['cookies'] ?? [];

(static function ($f) { require $f; })($argv[1]);

$slugs = static fn($list) => array_values(array_map(static fn($p) => explode('/', $p)[0], $list));
$out = ['constants_defined' => defined('SHYPDR_MU_LOADER_ACTIVE') && defined('SHYPDR_MU_LOADER_VERSION')];
$out['bypassed'] = !class_exists('SHYPDR_Early_Filter', false) || empty($GLOBALS['wp_filter']['option_active_plugins']);

if (!empty($sc['multisite'])) {
    $out['network'] = $slugs(array_keys(get_site_option('active_sitewide_plugins', [])));
}
$out['loaded'] = $slugs(get_option('active_plugins', []));
if (!empty($sc['other_site'])) {
    $GLOBALS['site'] = 2;
    $out['other_loaded'] = $slugs(get_option('active_plugins', []));
    update_option('active_plugins', array_slice(get_option('active_plugins', []), 1));
    $out['other_stored'] = $slugs($GLOBALS['sc']['other_options']['active_plugins']);
    $GLOBALS['site'] = 1;
    $out['other_network'] = $slugs(array_keys(get_network_option(2, 'active_sitewide_plugins')));
}
if (!empty($sc['call_twice'])) {
    $out['loaded_again'] = $slugs(get_option('active_plugins', []));
}
// Each entry is one deactivate_plugins()/activate_plugin() call: read the list, change it, write it back.
foreach ($sc['deactivate'] ?? [] as $plugin) {
    $current = get_option('active_plugins', []);
    unset($current[array_search($plugin, $current, true)]);
    update_option('active_plugins', $current);
}
foreach ($sc['activate'] ?? [] as $plugin) {
    $current = get_option('active_plugins', []);
    $current[] = $plugin;
    sort($current);
    update_option('active_plugins', $current);
}
foreach (['network_deactivate', 'network_activate'] as $change) {
    foreach ($sc[$change] ?? [] as $plugin) {
        $current = get_site_option('active_sitewide_plugins', []);
        unset($current[$plugin]);
        update_site_option('active_sitewide_plugins', $current + ($change === 'network_activate' ? [$plugin => 99] : []));
    }
}
if (!empty($sc['multisite'])) {
    $out['network_stored'] = $GLOBALS['sc']['site_options']['active_sitewide_plugins'] ?? [];
    $out['network_after_write'] = $slugs(array_keys(get_site_option('active_sitewide_plugins', [])));
}
do_action('plugins_loaded');
$out['data'] = $GLOBALS['shypdr_mu_filter_data'] ?? null;
$out['stored'] = $slugs($GLOBALS['sc']['options']['active_plugins']);
$out['loaded_after_write'] = $slugs(get_option('active_plugins', []));

echo json_encode($out);
