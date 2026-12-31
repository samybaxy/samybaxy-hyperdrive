<?php

/** The payload as the release before format 3 wrote it, from the same stored options. */
function shypdr_tests_payload_v2() {
    $opt = $GLOBALS['OPT'];
    $restrictable = array_values(array_intersect($opt['shypdr_restrictable_plugins'], $opt['shypdr_index_status']['slugs']));
    $set = array_flip($restrictable);
    $map = apply_filters('shypdr_dependency_map', $opt['shypdr_dependency_map']);
    foreach ($map as $slug => $data) {
        $requires = $data['depends_on'] ?? [];
        $loads_with = array_values(array_unique(array_merge($requires, $data['mentions'] ?? [])));
        if (isset($set[$slug]) && array_intersect($requires, $restrictable)) {
            $loads_with = array_values(array_intersect($loads_with, $restrictable));
        }
        $map[$slug] = ['requires' => $requires, 'depends_on' => $loads_with] + $data;
        unset($map[$slug]['mentions']);
    }
    return [
        'v'            => 2,
        'enabled'      => true,
        'plain'        => false,
        'restrictable' => $restrictable,
        'rules'        => $opt['shypdr_restriction_rules'],
        'lookup'       => $opt['shypdr_url_requirements'],
        'home'         => '',
        'dep_map'      => $map,
        'sitewide'     => $opt['shypdr_sitewide_plugins'],
    ];
}
