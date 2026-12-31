<?php
// Not part of the suite. Prints the payload size and decode cost behind audit finding P-03: php tests/tools/payload-bench.php
$restrictable = ['woocommerce', 'jet-woo-builder', 'woocommerce-gateway-stripe', 'woocommerce-subscriptions', 'learnpress', 'fluentform'];
$sets = [['woocommerce', 'jet-woo-builder', 'elementor', 'jet-engine'], ['elementor', 'jet-engine', 'jet-elements'], ['elementor'], ['learnpress', 'elementor'], ['fluentform', 'elementor', 'jet-engine']];
$lookup = [];
for ($i = 1; $i <= 500; $i++) { $slug = 'sample-product-or-page-title-' . $i; $req = $sets[$i % 5]; $lookup[$slug] = $req; $lookup['id:' . (1000 + $i)] = $req; if ($i % 4 === 0) $lookup['path:services/' . $slug] = $req; }
$dep = []; for ($i = 1; $i <= 60; $i++) $dep["some-plugin-slug-$i"] = ['depends_on' => $i % 3 ? ['elementor'] : ['woocommerce', 'jet-engine'], 'plugins_depending' => ["child-of-$i-a", "child-of-$i-b"], 'source' => 'heuristic'];
$rules = ['woocommerce' => ['keywords' => ['shop', 'product', 'products', 'cart', 'checkout', 'my-account', 'order-received', 'order-pay'], 'post_types' => ['product', 'shop_order', 'shop_coupon', 'product_variation'], 'shortcodes' => ['woocommerce_cart', 'woocommerce_checkout', 'woocommerce_my_account', 'woocommerce_order_tracking', 'products', 'product', 'product_page', 'product_category', 'product_categories', 'add_to_cart', 'add_to_cart_url', 'shop_messages', 'recent_products', 'sale_products', 'best_selling_products', 'top_rated_products', 'featured_products', 'related_products'], 'logged_in_only' => false]];
$current = ['v' => 2, 'enabled' => true, 'restrictable' => $restrictable, 'rules' => $rules, 'lookup' => $lookup, 'dep_map' => $dep, 'sitewide' => ['woocommerce']];
// Slim: only restrictable slugs kept, empty entries dropped, id:/duplicate keys dropped, sets interned, only edges kept.
$rs = array_flip($restrictable); $setIndex = []; $setList = []; $slimLookup = [];
foreach ($lookup as $k => $req) { if (strpos($k, 'id:') === 0) continue; $req = array_values(array_filter($req, fn($s) => isset($rs[$s]))); if (!$req) continue; $key = implode(',', $req); if (!isset($setIndex[$key])) { $setIndex[$key] = count($setList); $setList[] = $req; } $slimLookup[$k] = $setIndex[$key]; }
$slimDep = []; foreach ($dep as $k => $d) { $e = array_values(array_filter($d['depends_on'], fn($s) => isset($rs[$s]))); if ($e) $slimDep[$k] = $e; }
$slim = ['v' => 3, 'enabled' => true, 'restrictable' => $restrictable, 'rules' => ['woocommerce' => ['keywords' => $rules['woocommerce']['keywords']]], 'sets' => $setList, 'lookup' => $slimLookup, 'dep' => $slimDep, 'sitewide' => ['woocommerce']];
foreach (['current shape' => $current, 'slimmed shape' => $slim] as $name => $p) {
    $s = serialize($p); $t = []; for ($i = 0; $i < 300; $i++) { $a = hrtime(true); unserialize($s); $t[] = hrtime(true) - $a; } sort($t);
    printf("%-14s %7.1f KB autoloaded, lookup keys %4d, unserialize median %.3f ms\n", $name, strlen($s) / 1024, count($p['lookup']), $t[150] / 1e6);
}
