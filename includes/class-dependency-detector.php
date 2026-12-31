<?php
/**
 * Dependency Detector for Samybaxy's Hyperdrive
 *
 * Intelligently detects plugin dependencies using a multi-layered approach:
 *
 * Layer 1: WordPress 6.5+ native WP_Plugin_Dependencies (most authoritative)
 * Layer 2: "Requires Plugins" header parsing (for WP < 6.5 or fallback)
 * Layer 3: Code analysis for mentions of other plugins (kept apart, see below)
 * Layer 4: Known plugin ecosystem relationships (hardcoded fallback)
 * Layer 5: Heuristic-based implicit dependency detection (naming patterns)
 *
 * Layers 1, 2, 4 and 5 are real dependencies ('depends_on'). A plugin that only
 * mentions another one in its code ('mentions') is not an add-on of it: it never
 * becomes restrictable for that reason. The mention still counts when the plugin
 * is restrictable for another reason; it then loads along with what it mentions.
 *
 * Time Complexity:
 * - get_dependency_map(): O(1) amortized (cached in static + database)
 * - build_dependency_map(): O(n * m) where n = plugins, m = avg file size for analysis
 * - detect_circular_dependencies(): O(V + E) using DFS with coloring
 *
 * Space Complexity:
 * - Dependency map: O(n * d) where n = plugins, d = avg dependencies per plugin
 * - Circular detection: O(n) for visited/recursion stack sets
 *
 * @package SamybaxyHyperdrive
 * @since 6.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class SHYPDR_Dependency_Detector {

    /**
     * Plugins mentioned in each plugin's main file: path => [file state, slugs]
     */
    const MENTIONS_OPTION = 'shypdr_code_mentions';

    /**
     * Option name for storing dependency map
     */
    const DEPENDENCY_MAP_OPTION = 'shypdr_dependency_map';

    /**
     * Option name for storing circular dependencies
     */
    const CIRCULAR_DEPS_OPTION = 'shypdr_circular_dependencies';

    /**
     * WordPress.org slug validation regex (matches WP core)
     * Only lowercase alphanumeric and hyphens, no leading/trailing hyphens
     */
    const SLUG_REGEX = '/^[a-z0-9]+(-[a-z0-9]+)*$/';

    /**
     * Static cache for dependency map (request lifetime)
     *
     * @var array|null
     */
    private static $cached_map = null;

    /**
     * Track if WP_Plugin_Dependencies is available
     *
     * @var bool|null
     */
    private static $wp_deps_available = null;

    /**
     * Add the other folder name of every plugin in a list that has one. The MU-loader
     * has its own list ($slug_aliases).
     *
     * @param array $slugs Plugin slugs
     * @return array
     */
    public static function with_aliases( $slugs ) {
        foreach ( $slugs as $slug ) {
            $slugs = array_merge( $slugs, SHYPDR_Ecosystems::get( $slug, 'alias' ) );
        }
        return array_values( array_unique( $slugs ) );
    }

    /**
     * Check if WordPress 6.5+ WP_Plugin_Dependencies is available
     *
     * @return bool
     */
    public static function is_wp_plugin_dependencies_available() {
        if ( null !== self::$wp_deps_available ) {
            return self::$wp_deps_available;
        }

        self::$wp_deps_available = class_exists( 'WP_Plugin_Dependencies' );
        return self::$wp_deps_available;
    }

    /**
     * Get the complete dependency map (with caching)
     *
     * Time Complexity: O(1) amortized (static + database cache)
     * Space Complexity: O(n * d) where n = plugins, d = avg deps
     *
     * @return array Dependency map with structure:
     *               [
     *                   'plugin-slug' => [
     *                       'depends_on' => ['parent-1', 'parent-2'],
     *                       'mentions' => ['maybe-used-1'], // optional
     *                       'plugins_depending' => ['child-1', 'child-2'],
     *                       'source' => 'wp_core|header|code|pattern|ecosystem'
     *                   ]
     *               ]
     */
    public static function get_dependency_map() {
        // Level 1: Static cache (fastest)
        if ( null !== self::$cached_map ) {
            return self::$cached_map;
        }

        // Level 2: Database cache
        $map = get_option( self::DEPENDENCY_MAP_OPTION, false );

        // If not found or empty, build it
        if ( false === $map || empty( $map ) || ! is_array( $map ) ) {
            $map = self::build_dependency_map();
            update_option( self::DEPENDENCY_MAP_OPTION, $map, false );
        }

        // Allow filtering for custom dependencies
        $map = apply_filters( 'shypdr_dependency_map', $map );

        self::$cached_map = $map;
        return $map;
    }

    /**
     * Build dependency map by scanning all active plugins
     *
     * Uses a 5-layer detection strategy:
     * 1. WP_Plugin_Dependencies (WP 6.5+) - most authoritative
     * 2. "Requires Plugins" header parsing
     * 3. Code analysis (class_exists, defined, hooks)
     * 4. Pattern matching (naming conventions)
     * 5. Known ecosystem relationships
     *
     * Time Complexity: O(n * m) where n = plugins, m = avg file size
     * Space Complexity: O(n * d) for the map
     *
     * @return array Dependency map
     */
    public static function build_dependency_map() {
        $active_plugins = SHYPDR_Active_Plugins::get_paths();
        $dependency_map = [];

        // Layer 1: Try WordPress 6.5+ native dependency system first
        if ( self::is_wp_plugin_dependencies_available() ) {
            $dependency_map = self::get_dependencies_from_wp_core( $active_plugins );
        }

        // Layers 2-5: Scan each plugin for additional dependencies
        foreach ( $active_plugins as $plugin_path ) {
            $slug = SHYPDR_Active_Plugins::get_slug( $plugin_path );
            $dependencies = self::detect_plugin_dependencies( $plugin_path, $dependency_map );

            if ( ! empty( $dependencies ) ) {
                if ( ! isset( $dependency_map[ $slug ] ) ) {
                    $dependency_map[ $slug ] = [
                        'depends_on'        => [],
                        'plugins_depending' => [],
                        'source'            => 'heuristic',
                    ];
                }

                // Merge dependencies, avoiding duplicates
                $dependency_map[ $slug ]['depends_on'] = array_unique(
                    array_merge( $dependency_map[ $slug ]['depends_on'], $dependencies )
                );
            }
        }

        // Point dependencies at the folder name that is active on this site
        $active_slugs = array_map( [ 'SHYPDR_Active_Plugins', 'get_slug' ], $active_plugins );
        foreach ( $dependency_map as $slug => $data ) {
            foreach ( $data['depends_on'] as $i => $parent ) {
                $dependency_map[ $slug ]['depends_on'][ $i ] = SHYPDR_Active_Plugins::from_wporg_slug( $parent, $active_slugs );
                $alias = SHYPDR_Ecosystems::get( $parent, 'alias' )[0] ?? '';
                if ( '' !== $alias && $alias !== $slug && ! in_array( $parent, $active_slugs, true ) && in_array( $alias, $active_slugs, true ) ) {
                    $dependency_map[ $slug ]['depends_on'][ $i ] = $alias;
                }
            }
        }

        $mentions = self::find_mentions( $active_plugins );

        // Build reverse dependencies (who depends on this plugin)
        // Time: O(n * d) where d = avg dependencies per plugin
        foreach ( $dependency_map as $plugin => $data ) {
            foreach ( $data['depends_on'] as $required_plugin ) {
                if ( ! isset( $dependency_map[ $required_plugin ] ) ) {
                    $dependency_map[ $required_plugin ] = [
                        'depends_on'        => [],
                        'plugins_depending' => [],
                        'source'            => 'inferred',
                    ];
                }
                if ( ! in_array( $plugin, $dependency_map[ $required_plugin ]['plugins_depending'], true ) ) {
                    $dependency_map[ $required_plugin ]['plugins_depending'][] = $plugin;
                }
            }
        }

        // Layer 5: Merge with known ecosystems for validation
        $dependency_map = self::merge_known_ecosystems( $dependency_map, $active_plugins );

        foreach ( $mentions as $slug => $mentioned ) {
            $mentioned = array_values( array_diff( $mentioned, $dependency_map[ $slug ]['depends_on'] ?? [] ) );
            if ( empty( $mentioned ) ) {
                continue;
            }
            if ( ! isset( $dependency_map[ $slug ] ) ) {
                $dependency_map[ $slug ] = [
                    'depends_on'        => [],
                    'plugins_depending' => [],
                    'source'            => 'code',
                ];
            }
            $dependency_map[ $slug ]['mentions'] = $mentioned;
        }

        // Detect and flag circular dependencies
        $circular = self::detect_circular_dependencies( $dependency_map );
        if ( ! empty( $circular ) ) {
            update_option( self::CIRCULAR_DEPS_OPTION, $circular, false );
            // Mark circular dependencies in the map
            foreach ( $circular as $pair ) {
                if ( isset( $dependency_map[ $pair[0] ] ) ) {
                    $dependency_map[ $pair[0] ]['has_circular'] = true;
                    $dependency_map[ $pair[0] ]['circular_with'] = $pair[1];
                }
            }
        }

        return $dependency_map;
    }

    /**
     * Get dependencies from WordPress 6.5+ native WP_Plugin_Dependencies
     *
     * @param array $active_plugins List of active plugin paths
     * @return array Dependency map from WP core
     */
    private static function get_dependencies_from_wp_core( $active_plugins ) {
        $dependency_map = [];

        if ( ! class_exists( 'WP_Plugin_Dependencies' ) ) {
            return $dependency_map;
        }

        // Initialize WP_Plugin_Dependencies if not already done
        WP_Plugin_Dependencies::initialize();

        foreach ( $active_plugins as $plugin_path ) {
            $slug = SHYPDR_Active_Plugins::get_slug( $plugin_path );

            // Check if this plugin has dependencies via WP core
            if ( WP_Plugin_Dependencies::has_dependencies( $plugin_path ) ) {
                $deps = WP_Plugin_Dependencies::get_dependencies( $plugin_path );

                if ( ! empty( $deps ) ) {
                    $dependency_map[ $slug ] = [
                        'depends_on'        => $deps,
                        'plugins_depending' => [],
                        'source'            => 'wp_core',
                    ];
                }
            }

            // Check if this plugin has dependents via WP core
            if ( WP_Plugin_Dependencies::has_dependents( $plugin_path ) ) {
                if ( ! isset( $dependency_map[ $slug ] ) ) {
                    $dependency_map[ $slug ] = [
                        'depends_on'        => [],
                        'plugins_depending' => [],
                        'source'            => 'wp_core',
                    ];
                }
                // Dependents will be populated in the reverse pass
            }
        }

        return $dependency_map;
    }

    /**
     * Detect dependencies for a single plugin using multiple methods
     *
     * @param string $plugin_path Plugin file path
     * @param array  $existing_map Existing dependency map to avoid duplicate detection
     * @return array Array of required plugin slugs
     */
    private static function detect_plugin_dependencies( $plugin_path, $existing_map = [] ) {
        $plugin_file = WP_PLUGIN_DIR . '/' . $plugin_path;
        $slug = SHYPDR_Active_Plugins::get_slug( $plugin_path );
        $dependencies = [];

        if ( ! file_exists( $plugin_file ) ) {
            return $dependencies;
        }

        // Skip if already fully detected by WP core
        if ( isset( $existing_map[ $slug ] ) && 'wp_core' === $existing_map[ $slug ]['source'] ) {
            return []; // WP core already has authoritative data
        }

        // Method 1: Check "Requires Plugins" header (for WP < 6.5 or as fallback)
        $requires_plugins = self::get_requires_plugins_header( $plugin_file );
        if ( ! empty( $requires_plugins ) ) {
            $dependencies = array_merge( $dependencies, $requires_plugins );
        }

        // Method 2: Check plugin slug patterns (e.g., "jet-*" depends on "jet-engine")
        $pattern_dependencies = self::detect_pattern_dependencies( $plugin_path );
        if ( ! empty( $pattern_dependencies ) ) {
            $dependencies = array_merge( $dependencies, $pattern_dependencies );
        }

        // Remove duplicates and self-references
        $dependencies = array_unique( $dependencies );
        $dependencies = array_filter( $dependencies, function( $dep ) use ( $slug ) {
            return $dep !== $slug;
        });

        return array_values( $dependencies );
    }

    /**
     * Find the active plugins that each active plugin's main file mentions
     *
     * Reading and searching the files is the slowest part of a rebuild, so what was
     * found is kept until a file changes.
     *
     * @param array $active_plugins List of active plugin paths
     * @return array Plugin slug => mentioned slugs
     */
    private static function find_mentions( $active_plugins ) {
        $active_slugs = array_map( [ 'SHYPDR_Active_Plugins', 'get_slug' ], $active_plugins );
        $mentions = [];
        $known = get_option( self::MENTIONS_OPTION, [] );
        $known = is_array( $known ) ? $known : [];
        $current = [];

        foreach ( $active_plugins as $plugin_path ) {
            $plugin_file = WP_PLUGIN_DIR . '/' . $plugin_path;
            if ( ! file_exists( $plugin_file ) ) {
                continue;
            }
            // The plugin version stands for the class names and hooks in ecosystems.php
            $state = SHYPDR_VERSION . ':' . filemtime( $plugin_file ) . ':' . filesize( $plugin_file );
            if ( ( $known[ $plugin_path ][0] ?? '' ) !== $state || ! is_array( $known[ $plugin_path ][1] ?? null ) ) {
                $known[ $plugin_path ] = [ $state, array_values( self::analyze_code_dependencies( $plugin_file ) ) ];
            }
            $current[ $plugin_path ] = $known[ $plugin_path ];

            $slug = SHYPDR_Active_Plugins::get_slug( $plugin_path );
            $found = array_diff( array_intersect( self::with_aliases( $current[ $plugin_path ][1] ), $active_slugs ), [ $slug ] );
            if ( ! empty( $found ) ) {
                $mentions[ $slug ] = array_values( $found );
            }
        }

        update_option( self::MENTIONS_OPTION, $current, false );

        return $mentions;
    }

    /**
     * Get "Requires Plugins" header from plugin file
     *
     * Supports the WordPress 6.5+ header format and applies the
     * wp_plugin_dependencies_slug filter for premium/free plugin swapping.
     *
     * @param string $plugin_file Full path to plugin file
     * @return array Array of validated and sanitized plugin slugs
     */
    private static function get_requires_plugins_header( $plugin_file ) {
        // Use WordPress's get_plugin_data() which handles the header
        if ( ! function_exists( 'get_plugin_data' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $plugin_data = get_plugin_data( $plugin_file, false, false );

        // Check for "Requires Plugins" header
        if ( empty( $plugin_data['RequiresPlugins'] ) ) {
            return [];
        }

        // Parse and sanitize slugs (matching WP core's sanitize_dependency_slugs)
        return self::sanitize_dependency_slugs( $plugin_data['RequiresPlugins'] );
    }

    /**
     * Sanitize dependency slugs (matching WordPress core's implementation)
     *
     * @param string $slugs Comma-separated string of plugin slugs
     * @return array Array of validated, sanitized slugs
     */
    public static function sanitize_dependency_slugs( $slugs ) {
        $sanitized_slugs = [];
        $slug_array = explode( ',', $slugs );

        foreach ( $slug_array as $slug ) {
            $slug = trim( $slug );

            /**
             * Filter a plugin dependency's slug before validation.
             *
             * Can be used to switch between free and premium plugin slugs.
             * This matches the WordPress core filter for compatibility.
             *
             * @since 6.0.2
             *
             * @param string $slug The plugin slug.
             */
            $slug = apply_filters( 'wp_plugin_dependencies_slug', $slug );

            // Validate against WordPress.org slug format
            if ( self::is_valid_slug( $slug ) ) {
                $sanitized_slugs[] = $slug;
            }
        }

        $sanitized_slugs = array_unique( $sanitized_slugs );
        sort( $sanitized_slugs );

        return $sanitized_slugs;
    }

    /**
     * Validate a plugin slug against WordPress.org format
     *
     * @param string $slug The slug to validate
     * @return bool True if valid
     */
    public static function is_valid_slug( $slug ) {
        if ( empty( $slug ) || ! is_string( $slug ) ) {
            return false;
        }

        // Match WordPress.org slug format: lowercase alphanumeric and hyphens
        // No leading/trailing hyphens, no consecutive hyphens
        return (bool) preg_match( self::SLUG_REGEX, $slug );
    }

    /**
     * Analyze plugin code for dependency patterns
     *
     * Scans for:
     * - class_exists() / function_exists() checks
     * - defined() constant checks
     * - do_action / apply_filters hook patterns
     *
     * Time Complexity: O(m) where m = file size (limited to 50KB)
     *
     * @param string $plugin_file Full path to plugin file
     * @return array Array of detected plugin slugs
     */
    private static function analyze_code_dependencies( $plugin_file ) {
        $dependencies = [];

        // Read first 50KB of plugin file for analysis (performance limit)
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
        $content = file_get_contents( $plugin_file, false, null, 0, 50000 );

        if ( false === $content ) {
            return $dependencies;
        }

        // Pattern 1: Check for class_exists() or function_exists() checks
        foreach ( SHYPDR_Ecosystems::get_map( 'classes' ) as $class_name => $plugin_slug ) {
            // Escape backslashes for class names with namespaces
            $escaped_class = str_replace( '\\', '\\\\', $class_name );
            if ( false !== strpos( $content, $class_name ) ||
                 preg_match( '/class_exists\s*\(\s*[\'"]' . preg_quote( $escaped_class, '/' ) . '[\'"]\s*\)/i', $content ) ) {
                $dependencies[] = $plugin_slug;
            }
        }

        // Pattern 2: Check for defined constants
        foreach ( SHYPDR_Ecosystems::get_map( 'constants' ) as $constant => $plugin_slug ) {
            if ( false !== strpos( $content, $constant ) ) {
                $dependencies[] = $plugin_slug;
            }
        }

        // Pattern 3: Check for plugin-specific hooks
        foreach ( SHYPDR_Ecosystems::get_map( 'hooks' ) as $pattern => $plugin_slug ) {
            if ( false !== strpos( $content, $pattern ) ) {
                $dependencies[] = $plugin_slug;
            }
        }

        return array_unique( $dependencies );
    }

    /**
     * Detect dependencies based on plugin naming patterns
     *
     * @param string $plugin_path Plugin file path
     * @return array Array of detected plugin slugs
     */
    private static function detect_pattern_dependencies( $plugin_path ) {
        $slug = SHYPDR_Active_Plugins::get_slug( $plugin_path );
        $dependencies = [];

        foreach ( SHYPDR_Ecosystems::get_name_patterns() as $pattern => $parent_plugin ) {
            if ( preg_match( $pattern, $slug ) && $slug !== $parent_plugin ) {
                $dependencies[] = $parent_plugin;
            }
        }

        return array_unique( $dependencies );
    }

    /**
     * Merge detected dependencies with known ecosystem relationships
     *
     * This ensures we don't miss critical dependencies that may not be
     * declared in headers (especially for premium/non-WordPress.org plugins).
     *
     * @param array $detected_map Detected dependency map
     * @param array $active_plugins List of active plugin paths
     * @return array Merged dependency map
     */
    private static function merge_known_ecosystems( $detected_map, $active_plugins ) {
        // Build active slugs set for O(1) lookup
        $active_slugs = [];
        foreach ( $active_plugins as $plugin_path ) {
            $active_slugs[ SHYPDR_Active_Plugins::get_slug( $plugin_path ) ] = true;
        }

        foreach ( SHYPDR_Ecosystems::get_all( 'children' ) as $parent => $children ) {
            foreach ( $children as $child ) {
                // Only process if child plugin is actually active
                if ( ! isset( $active_slugs[ $child ] ) ) {
                    continue;
                }

                // Ensure child has dependency on parent
                if ( ! isset( $detected_map[ $child ] ) ) {
                    $detected_map[ $child ] = [
                        'depends_on'        => [],
                        'plugins_depending' => [],
                        'source'            => 'ecosystem',
                    ];
                }

                if ( ! in_array( $parent, $detected_map[ $child ]['depends_on'], true ) ) {
                    $detected_map[ $child ]['depends_on'][] = $parent;
                }

                // Ensure parent has reverse dependency
                if ( ! isset( $detected_map[ $parent ] ) ) {
                    $detected_map[ $parent ] = [
                        'depends_on'        => [],
                        'plugins_depending' => [],
                        'source'            => 'ecosystem',
                    ];
                }

                if ( ! in_array( $child, $detected_map[ $parent ]['plugins_depending'], true ) ) {
                    $detected_map[ $parent ]['plugins_depending'][] = $child;
                }
            }
        }

        return $detected_map;
    }

    /**
     * Detect circular dependencies using DFS with three-color marking
     *
     * Uses the standard graph algorithm for cycle detection:
     * - WHITE (0): Not visited
     * - GRAY (1): Currently in recursion stack
     * - BLACK (2): Fully processed
     *
     * Time Complexity: O(V + E) where V = plugins, E = dependency edges
     * Space Complexity: O(V) for color array and recursion stack
     *
     * @param array $dependency_map The dependency map to check
     * @return array Array of circular dependency pairs [['a', 'b'], ['c', 'd']]
     */
    public static function detect_circular_dependencies( $dependency_map ) {
        $circular_pairs = [];
        $color = []; // 0 = white, 1 = gray, 2 = black
        $parent = []; // Track parent for path reconstruction

        // Initialize all nodes as white
        foreach ( $dependency_map as $plugin => $data ) {
            $color[ $plugin ] = 0;
            // Also initialize nodes that are dependencies but may not be in map as keys
            foreach ( $data['depends_on'] as $dep ) {
                if ( ! isset( $color[ $dep ] ) ) {
                    $color[ $dep ] = 0;
                }
            }
        }

        // DFS from each unvisited node
        foreach ( array_keys( $color ) as $plugin ) {
            if ( 0 === $color[ $plugin ] ) {
                self::dfs_detect_cycle( $plugin, $dependency_map, $color, $parent, $circular_pairs );
            }
        }

        // Remove duplicate pairs (normalize order)
        $unique_pairs = [];
        foreach ( $circular_pairs as $pair ) {
            sort( $pair );
            $key = implode( '|', $pair );
            $unique_pairs[ $key ] = $pair;
        }

        return array_values( $unique_pairs );
    }

    /**
     * DFS helper for cycle detection
     *
     * @param string $node Current node
     * @param array  $dependency_map Dependency map
     * @param array  &$color Color array (modified)
     * @param array  &$parent Parent tracking array
     * @param array  &$circular_pairs Found circular pairs (modified)
     */
    private static function dfs_detect_cycle( $node, $dependency_map, &$color, &$parent, &$circular_pairs ) {
        // Mark as gray (in progress)
        $color[ $node ] = 1;

        // Get dependencies for this node
        $deps = isset( $dependency_map[ $node ]['depends_on'] )
            ? $dependency_map[ $node ]['depends_on']
            : [];

        foreach ( $deps as $dep ) {
            if ( ! isset( $color[ $dep ] ) ) {
                $color[ $dep ] = 0;
            }

            if ( 0 === $color[ $dep ] ) {
                // White: not visited, recurse
                $parent[ $dep ] = $node;
                self::dfs_detect_cycle( $dep, $dependency_map, $color, $parent, $circular_pairs );
            } elseif ( 1 === $color[ $dep ] ) {
                // Gray: found a back edge = cycle
                $circular_pairs[] = [ $node, $dep ];
            }
            // Black: already fully processed, no action needed
        }

        // Mark as black (fully processed)
        $color[ $node ] = 2;
    }

    /**
     * Forget what has been read in this request
     */
    public static function flush() {
        self::$cached_map = null;
    }

    /**
     * Rebuild dependency map and clear all caches
     *
     * @return int Number of plugins in the map
     */
    public static function rebuild_dependency_map() {
        // Clear all caches
        self::$cached_map = null;
        delete_option( self::DEPENDENCY_MAP_OPTION );
        delete_option( self::CIRCULAR_DEPS_OPTION );

        // Rebuild
        $map = self::build_dependency_map();
        update_option( self::DEPENDENCY_MAP_OPTION, $map, false );

        return count( $map );
    }

    /**
     * Get dependency statistics
     *
     * @return array Statistics about dependencies
     */
    public static function get_stats() {
        $map = self::get_dependency_map();
        $counts = array_filter( array_map( function( $data ) {
            return count( $data['depends_on'] ?? [] );
        }, $map ) );

        return [
            'total_plugins'                  => count( $map ),
            'plugins_with_dependencies'      => count( $counts ),
            'total_dependency_relationships' => array_sum( $counts ),
        ];
    }
}
