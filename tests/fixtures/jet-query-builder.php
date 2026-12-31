<?php
/**
 * Stand-in for JetEngine's Query Builder: the two functions its public documentation names.
 *
 * NOT JetEngine's code, which is not free. The type names and the names of the settings
 * in the tests are assumptions until they were compared with the real plugin.
 */
namespace Jet_Engine\Query_Builder;

class Manager {
    /** ID => [type, settings] or an object */
    public static $queries = [];
    public static $hidden = [];
    public static $fails = false;

    public static function instance() {
        return new self();
    }
    public function get_queries_for_options() {
        if (self::$fails) {
            throw new \Error('changed in a newer version');
        }
        return array_map(static fn($id) => "Query $id", array_combine(array_keys(self::$queries), array_keys(self::$queries)));
    }
    public function get_query_by_id($id) {
        $query = self::$queries[$id] ?? false;
        if (in_array($id, self::$hidden, true)) {
            return false;
        }
        return is_array($query) ? (object) ['id' => $id, 'query_type' => $query[0], 'query' => $query[1], 'dynamic_query' => $query[2] ?? [], 'final_query' => null] : $query;
    }
}
