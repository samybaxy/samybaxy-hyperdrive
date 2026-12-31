<?php
/**
 * The runtime log: a sample of the filtered requests, kept only while it is switched on
 *
 * @package SamybaxyHyperdrive
 */

if (!defined('ABSPATH')) {
    exit;
}

class SHYPDR_Runtime_Log {

    /**
     * Log MU-loader filter results to a rotated file.
     *
     * Opt-in only (shypdr_runtime_logging option). Writes are appended to
     * a JSON-lines file under wp-content/uploads/shypdr-logs/. This avoids
     * the DB write that the previous transient-based log incurred on ~10%
     * of frontend requests.
     */
    public static function log_mu_filter_results() {
        $data = shypdr_get_mu_filter_data();
        if (!$data || !$data['filtered']) {
            return;
        }

        if (shypdr_maybe_expire_runtime_logging()) {
            return;
        }

        // Sample only 10% of requests
        if (wp_rand(1, 10) !== 1) {
            return;
        }

        $log_file = self::ensure_runtime_log_file();
        if (!$log_file) {
            return;
        }

        // Directional TTFB proxy — PHP wall time from request start to
        // wp_loaded. Not full TTFB (that includes bytes-out), but enough
        // to see whether filtering is helping or hurting in aggregate.
        $elapsed_ms = null;
        if (isset($_SERVER['REQUEST_TIME_FLOAT'])) {
            $elapsed_ms = (int) round((microtime(true) - (float) $_SERVER['REQUEST_TIME_FLOAT']) * 1000);
        }

        $log = [
            'timestamp' => current_time('mysql'),
            // Path only. Query strings carry order keys, email addresses and tokens.
            'url' => isset($_SERVER['REQUEST_URI']) ? explode('?', esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])), 2)[0] : 'unknown',
            'needed_plugins' => array_slice($data['needed_plugins'] ?? [], 0, 10),
            'restricted_plugins' => array_slice($data['restricted_plugins'] ?? [], 0, 10),
            'plugins_loaded' => count($data['loaded_plugins']),
            'plugins_filtered' => $data['filtered_count'],
            'total_plugins' => $data['original_count'],
            'reduction_percent' => $data['reduction_percent'] . '%',
            'elapsed_ms' => $elapsed_ms,
            'mu_loader' => true,
        ];

        // Naive size-based rotation. error_log type 3 is a fast append; no
        // lock, no DB round-trip.
        if (file_exists($log_file) && filesize($log_file) > 100 * 1024) {
            @rename($log_file, $log_file . '.1');
        }

        @error_log(wp_json_encode($log) . "\n", 3, $log_file);
    }

    /**
     * Create the log directory on demand and lock it down for Apache and IIS.
     * nginx reads neither file, so what protects the log there is its random
     * name. Returns the absolute log file path, or '' if the directory can't
     * be created.
     */
    public static function ensure_runtime_log_file() {
        $log_dir = shypdr_get_runtime_log_dir();
        if ($log_dir === '' || (!is_dir($log_dir) && !wp_mkdir_p($log_dir))) {
            return '';
        }

        $guards = [
            '.htaccess'  => "Require all denied\n",
            'index.html' => '',
            'index.php'  => "<?php\n// Silence is golden.\n",
            'web.config' => '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
                . '<configuration><system.webServer><security><requestFiltering><fileExtensions allowUnlisted="false" />'
                . "</requestFiltering></security></system.webServer></configuration>\n",
        ];
        foreach ($guards as $name => $content) {
            if (!file_exists($log_dir . '/' . $name)) {
                @file_put_contents($log_dir . '/' . $name, $content);
            }
        }

        // Versions up to 6.1.10 wrote full URLs to a file with a fixed name.
        shypdr_delete_runtime_logs(true);

        $suffix = get_option('shypdr_runtime_log_suffix', '');
        if (!is_string($suffix) || $suffix === '') {
            $suffix = wp_generate_password(20, false);
            // add_option() loses to a parallel request that got here first.
            if (!add_option('shypdr_runtime_log_suffix', $suffix, '', false)) {
                $suffix = (string) get_option('shypdr_runtime_log_suffix', $suffix);
            }
        }

        return $log_dir . '/runtime-' . $suffix . '.log';
    }

    /**
     * Read the most recent log entries from the runtime log file.
     *
     * @param int $limit Maximum entries to return.
     * @return array Decoded log entries, newest first.
     */
    public static function get_runtime_logs($limit = 20) {
        $log_file = self::ensure_runtime_log_file();
        if (!$log_file) {
            return [];
        }

        // The file is moved to .log.1 when it is full; the entries before that are there
        $lines = [];
        foreach ([$log_file, $log_file . '.1'] as $file) {
            if (count($lines) < $limit && file_exists($file)) {
                $lines = array_merge(@file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [], $lines);
            }
        }

        $lines = array_slice($lines, -$limit);
        $entries = [];
        foreach (array_reverse($lines) as $line) {
            $decoded = json_decode($line, true);
            if (is_array($decoded)) {
                $entries[] = $decoded;
            }
        }
        return $entries;
    }

    /**
     * Read up to $limit log entries and aggregate them by URL pattern.
     *
     * Patterns collapse the third path segment onward to '*' so that
     * /shop/product/abc, /shop/product/def, etc. roll up to
     * /shop/product/* in the report.
     *
     * @param int $limit Maximum log entries to scan.
     * @return array {
     *     overall:  ['samples', 'median_reduction', 'median_elapsed_ms',
     *                'median_loaded', 'median_total'],
     *     patterns: list of ['pattern', 'samples', 'median_reduction',
     *                'median_elapsed_ms', 'median_loaded', 'median_total',
     *                'sample_url', 'last_seen'],
     *     no_savings: list of patterns whose median_reduction is 0%
     * }
     */
    public static function get_runtime_aggregates($limit = 2000) {
        $entries = self::get_runtime_logs($limit);
        if (empty($entries)) {
            return [
                'overall'    => [],
                'patterns'   => [],
                'no_savings' => [],
            ];
        }

        $all_reduction = [];
        $all_elapsed = [];
        $all_loaded = [];
        $all_total = [];
        $by_pattern = [];

        foreach ($entries as $entry) {
            $reduction = isset($entry['reduction_percent'])
                ? (float) rtrim($entry['reduction_percent'], '%')
                : 0.0;
            $elapsed = isset($entry['elapsed_ms']) ? (int) $entry['elapsed_ms'] : null;
            $loaded = isset($entry['plugins_loaded']) ? (int) $entry['plugins_loaded'] : 0;
            $total = isset($entry['total_plugins']) ? (int) $entry['total_plugins'] : 0;
            $url = $entry['url'] ?? '';
            $pattern = self::url_to_pattern($url);

            $all_reduction[] = $reduction;
            if ($elapsed !== null) {
                $all_elapsed[] = $elapsed;
            }
            $all_loaded[] = $loaded;
            $all_total[] = $total;

            if (!isset($by_pattern[$pattern])) {
                $by_pattern[$pattern] = [
                    'pattern'    => $pattern,
                    'reduction'  => [],
                    'elapsed'    => [],
                    'loaded'     => [],
                    'total'      => [],
                    'sample_url' => $url,
                    'last_seen'  => $entry['timestamp'] ?? '',
                ];
            }
            $by_pattern[$pattern]['reduction'][] = $reduction;
            if ($elapsed !== null) {
                $by_pattern[$pattern]['elapsed'][] = $elapsed;
            }
            $by_pattern[$pattern]['loaded'][] = $loaded;
            $by_pattern[$pattern]['total'][] = $total;

            // Keep the most-recent timestamp (entries are newest-first).
            if (empty($by_pattern[$pattern]['last_seen']) && !empty($entry['timestamp'])) {
                $by_pattern[$pattern]['last_seen'] = $entry['timestamp'];
            }
        }

        $patterns = [];
        foreach ($by_pattern as $row) {
            $patterns[] = [
                'pattern'           => $row['pattern'],
                'samples'           => count($row['reduction']),
                'median_reduction'  => self::median($row['reduction']),
                'median_elapsed_ms' => empty($row['elapsed']) ? null : self::median($row['elapsed']),
                'median_loaded'     => self::median($row['loaded']),
                'median_total'      => self::median($row['total']),
                'sample_url'        => $row['sample_url'],
                'last_seen'         => $row['last_seen'],
            ];
        }

        usort($patterns, function ($a, $b) {
            return $b['samples'] <=> $a['samples'];
        });

        $no_savings = array_values(array_filter($patterns, function ($p) {
            return $p['median_reduction'] <= 0 && $p['samples'] >= 3;
        }));

        return [
            'overall' => [
                'samples'           => count($entries),
                'median_reduction'  => self::median($all_reduction),
                'median_elapsed_ms' => empty($all_elapsed) ? null : self::median($all_elapsed),
                'median_loaded'     => self::median($all_loaded),
                'median_total'      => self::median($all_total),
            ],
            'patterns'   => $patterns,
            'no_savings' => $no_savings,
        ];
    }

    /**
     * Collapse a request URI into a roll-up pattern. Drops the query
     * string and replaces the third path segment onward with '*'.
     */
    private static function url_to_pattern($url) {
        if (empty($url) || !is_string($url)) {
            return '/';
        }

        $path = parse_url($url, PHP_URL_PATH);
        if (!$path) {
            return '/';
        }

        $segments = array_values(array_filter(explode('/', $path), 'strlen'));
        if (count($segments) === 0) {
            return '/';
        }
        if (count($segments) <= 2) {
            return '/' . implode('/', $segments);
        }
        return '/' . $segments[0] . '/' . $segments[1] . '/*';
    }

    /**
     * Median of a numeric array. Returns 0 for empty input.
     */
    private static function median(array $values) {
        $values = array_values(array_filter($values, function ($v) {
            return $v !== null;
        }));
        $count = count($values);
        if ($count === 0) {
            return 0;
        }
        sort($values);
        $mid = (int) floor($count / 2);
        if ($count % 2) {
            return $values[$mid];
        }
        return ($values[$mid - 1] + $values[$mid]) / 2;
    }
}
