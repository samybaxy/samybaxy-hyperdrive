<?php
/**
 * Settings page. Included by SHYPDR_Main, which sets the variables.
 *
 * @var int $enabled, $debug_enabled, $runtime_logging Options, 0 or 1
 * @var array $logs Newest log entries
 * @var bool $mu_loader_active
 * @var string $blocker See shypdr_get_filtering_blocker()
 * @var array $cache_stats See SHYPDR_Requirements_Cache::get_stats()
 * @var array $index_status See SHYPDR_Requirements_Cache::get_index_status()
 * @var array $skipped_posts Post ID => title
 * @var int $last_rebuild Time of the last full rebuild, or 0
 * @var array $sitewide Plugin slug => sources
 *
 * @package SamybaxyHyperdrive
 */

if (!defined('ABSPATH')) {
    exit;
}
?>
<div class="wrap shypdr-page">
    <h1><?php esc_html_e( 'Samybaxy\'s Hyperdrive Settings', 'samybaxy-hyperdrive' ); ?></h1>

    <?php
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only notice, no action taken
    if ( isset( $_GET['shypdr_logs_cleared'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['shypdr_logs_cleared'] ) ) ) : ?>
        <div class="notice notice-success is-dismissible">
            <p><strong><?php esc_html_e( 'Success!', 'samybaxy-hyperdrive' ); ?></strong> <?php esc_html_e( 'The runtime log has been cleared.', 'samybaxy-hyperdrive' ); ?></p>
        </div>
    <?php endif; ?>

    <?php
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only notice, no action taken
    if ( isset( $_GET['shypdr_caches_cleared'] ) ) : ?>
        <div class="notice notice-success is-dismissible">
            <p><strong><?php esc_html_e( 'Caches cleared.', 'samybaxy-hyperdrive' ); ?></strong>
            <?php esc_html_e( 'Every plugin loads on every page until the next rebuild. Click Rebuild Now to start it.', 'samybaxy-hyperdrive' ); ?></p>
        </div>
    <?php endif; ?>

    <!-- MU-Loader Status Banner -->
    <div class="shypdr-card is-single <?php echo $mu_loader_active && '' === $blocker ? 'is-good' : 'is-bad'; ?>">
        <h2>
            <?php if ( '' !== $blocker ) : ?>
                <?php esc_html_e( 'MU-Loader Installed - Filtering Is Off', 'samybaxy-hyperdrive' ); ?>
            <?php elseif ( $mu_loader_active ) : ?>
                <?php esc_html_e( 'MU-Loader Active', 'samybaxy-hyperdrive' ); ?>
            <?php else : ?>
                <?php esc_html_e( 'MU-Loader Not Installed - Filtering Won\'t Work', 'samybaxy-hyperdrive' ); ?>
            <?php endif; ?>
        </h2>
        <?php if ( 'constant' === $blocker ) : ?>
            <p>
                <?php esc_html_e( 'SHYPDR_DISABLE is set in wp-config.php, so every plugin loads on every page. Remove that line to filter again.', 'samybaxy-hyperdrive' ); ?>
            </p>
        <?php elseif ( 'multisite' === $blocker ) : ?>
            <p>
                <?php esc_html_e( 'This is a multisite network, so every plugin loads on every page. Filtering on networks is new and has to be switched on by adding define( \'SHYPDR_MULTISITE\', true ); to wp-config.php.', 'samybaxy-hyperdrive' ); ?>
            </p>
        <?php elseif ( 'outdated' === $blocker ) : ?>
            <p>
                <?php esc_html_e( 'The MU-loader in the mu-plugins folder is an older version that cannot read the data of this one, so every plugin loads on every page. It is replaced automatically if the folder is writable.', 'samybaxy-hyperdrive' ); ?>
            </p>
            <?php shypdr_render_install_button(); ?>
        <?php elseif ( $mu_loader_active ) : ?>
            <p>
                <?php
                if ( $enabled ) {
                    esc_html_e( 'It runs before the other plugins load and leaves out the ones that a page does not need.', 'samybaxy-hyperdrive' );
                } else {
                    esc_html_e( 'It loads every plugin on every page until you switch on "Enable Plugin Filtering" below.', 'samybaxy-hyperdrive' );
                }
                ?>
            </p>
        <?php else : ?>
            <p>
                <strong><?php esc_html_e( 'Without the MU-loader, plugin filtering cannot work.', 'samybaxy-hyperdrive' ); ?></strong>
                <?php esc_html_e( 'Regular plugins load too late to filter out other plugins.', 'samybaxy-hyperdrive' ); ?>
            </p>
            <?php shypdr_render_install_button(); ?>
        <?php endif; ?>
    </div>

    <!-- Scanner / Dependencies / Performance Section -->
    <div class="shypdr-grid">
        <div class="shypdr-card">
            <h2><?php esc_html_e( 'Essential Plugins', 'samybaxy-hyperdrive' ); ?></h2>
            <p><?php esc_html_e( 'See which plugins can be left out of pages that do not need them, and why. Switch any of them to "Never restrict" to load it on every page.', 'samybaxy-hyperdrive' ); ?></p>
            <a href="<?php echo esc_url( admin_url( 'options-general.php?page=shypdr-settings&tab=scanner' ) ); ?>" class="button button-primary button-large">
                <?php esc_html_e( 'Manage Essential Plugins', 'samybaxy-hyperdrive' ); ?>
            </a>
        </div>

        <div class="shypdr-card is-green">
            <h2><?php esc_html_e( 'Plugin Dependencies', 'samybaxy-hyperdrive' ); ?></h2>
            <p><?php esc_html_e( 'See which plugins load together. This is found out from plugin headers, folder names and a list of known plugins.', 'samybaxy-hyperdrive' ); ?></p>
            <a href="<?php echo esc_url( admin_url( 'options-general.php?page=shypdr-settings&tab=dependencies' ) ); ?>" class="button button-secondary button-large">
                <?php esc_html_e( 'View Dependency Map', 'samybaxy-hyperdrive' ); ?>
            </a>
        </div>

        <div class="shypdr-card is-red">
            <h2><?php esc_html_e( 'Performance Insights', 'samybaxy-hyperdrive' ); ?></h2>
            <p><?php esc_html_e( 'Summary of the runtime log: how many plugins were left out per URL pattern, how long PHP took, and where nothing was left out.', 'samybaxy-hyperdrive' ); ?></p>
            <a href="<?php echo esc_url( admin_url( 'options-general.php?page=shypdr-settings&tab=performance' ) ); ?>" class="button button-secondary button-large">
                <?php esc_html_e( 'View Performance Insights', 'samybaxy-hyperdrive' ); ?>
            </a>
        </div>
    </div>

    <!-- Content Detection -->
    <div class="shypdr-card is-single is-teal">
        <h2><?php esc_html_e( 'Content Detection', 'samybaxy-hyperdrive' ); ?></h2>
        <p><?php esc_html_e( 'Hyperdrive looks for shortcodes, blocks and Elementor widgets in pages, templates, widgets and menus, and keeps an index of the plugins that each page needs. Saving a page updates its entry.', 'samybaxy-hyperdrive' ); ?></p>
        <?php require __DIR__ . '/detection-limits.php'; ?>
        <div class="shypdr-buttons">
            <form method="post">
                <input type="hidden" name="shypdr_action" value="rebuild_all" />
                <?php wp_nonce_field( 'shypdr_rebuild_all_action', 'shypdr_rebuild_all_nonce' ); ?>
                <button type="submit" class="button button-primary" onclick="return confirm('<?php echo esc_js( __( 'Scan all plugins and pages again? On a large site this is finished in the background.', 'samybaxy-hyperdrive' ) ); ?>');">
                    <?php esc_html_e( 'Rebuild Now', 'samybaxy-hyperdrive' ); ?>
                </button>
            </form>
            <form method="post">
                <input type="hidden" name="shypdr_action" value="clear_caches" />
                <?php wp_nonce_field( 'shypdr_clear_caches_action', 'shypdr_clear_caches_nonce' ); ?>
                <button type="submit" class="button button-secondary" onclick="return confirm('<?php echo esc_js( __( 'Delete everything Hyperdrive has found out about your plugins and pages? Every plugin loads on every page until the next rebuild. Your settings are kept.', 'samybaxy-hyperdrive' ) ); ?>');">
                    <?php esc_html_e( 'Clear Caches', 'samybaxy-hyperdrive' ); ?>
                </button>
            </form>
            <span class="shypdr-muted">
                <?php
                printf(
                    /* translators: 1: number of pages in the index, 2: size of the index in KB */
                    esc_html__( '%1$s pages in the index (%2$s KB)', 'samybaxy-hyperdrive' ),
                    '<strong>' . esc_html( $cache_stats['pages'] ) . '</strong>',
                    esc_html( $cache_stats['size_kb'] )
                );
                ?>
                <?php
                if ( $last_rebuild ) {
                    echo ' &mdash; ';
                    printf(
                        /* translators: %s: human-readable time since last rebuild */
                        esc_html__( 'Last full rebuild: %s ago', 'samybaxy-hyperdrive' ),
                        esc_html( human_time_diff( $last_rebuild, time() ) )
                    );
                } else {
                    echo ' &mdash; <span class="shypdr-alert">' . esc_html__( 'Never rebuilt', 'samybaxy-hyperdrive' ) . '</span>';
                }
                ?>
            </span>
        </div>
        <?php require __DIR__ . '/sitewide-plugins.php'; ?>
        <?php if ( ! empty( $index_status['truncated'] ) ) : ?>
            <p class="shypdr-alert">
                <?php
                printf(
                    /* translators: 1: number of posts in the index, 2: number of posts that need a plugin */
                    esc_html__( 'Index truncated: %1$d of %2$d posts that need a plugin fit. Posts found by their address alone (products, courses) were left out first. If a page misses something, set its plugin to "Never restrict" on the Essential Plugins page.', 'samybaxy-hyperdrive' ),
                    absint( $index_status['stored'] ),
                    absint( $index_status['needing'] )
                );
                ?>
            </p>
        <?php endif; ?>
        <?php if ( $skipped_posts ) : ?>
            <div class="shypdr-skipped-posts shypdr-alert">
                <p><?php esc_html_e( 'PHP stopped each time these posts were scanned, most likely because they need more memory than the server allows. Every plugin loads where they are shown. They are scanned again when they are edited or after Clear Caches.', 'samybaxy-hyperdrive' ); ?></p>
                <ul class="shypdr-list">
                    <?php foreach ( $skipped_posts as $post_id => $title ) : ?>
                        <li><a href="<?php echo esc_url( admin_url( 'post.php?action=edit&post=' . absint( $post_id ) ) ); ?>"><?php echo esc_html( '' !== $title ? $title : '#' . $post_id ); ?></a></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
        <?php if ( false !== get_option( SHYPDR_Requirements_Cache::INDEX_BUILD_OPTION, false ) ) : ?>
            <p><?php esc_html_e( 'A rebuild is in progress in the background. The previous index stays in use until it is complete.', 'samybaxy-hyperdrive' ); ?></p>
        <?php endif; ?>
        <p class="description">
            <strong><?php esc_html_e( 'Rebuild Now', 'samybaxy-hyperdrive' ); ?></strong>
            <?php esc_html_e( '— scans all plugins and pages again. Hyperdrive does this by itself once a day and after plugins were switched on or off. Use it when something is missing on a page, or if WP-Cron does not run reliably on your host.', 'samybaxy-hyperdrive' ); ?>
            <br>
            <strong><?php esc_html_e( 'Clear Caches', 'samybaxy-hyperdrive' ); ?></strong>
            <?php esc_html_e( '— deletes the index and everything else a rebuild makes, so that the next one starts from nothing. Every plugin loads on every page until then.', 'samybaxy-hyperdrive' ); ?>
        </p>

        <?php
        $manual_results = get_transient('shypdr_last_manual_rebuild');
        if (!empty($_GET['shypdr_manual_rebuild']) && is_array($manual_results)) :
            delete_transient('shypdr_last_manual_rebuild');
        ?>
            <div class="notice notice-success" style="margin: 10px 0; padding: 10px;">
                <strong><?php esc_html_e( 'Result of the rebuild:', 'samybaxy-hyperdrive' ); ?></strong>
                <ul class="shypdr-list">
                    <?php foreach ($manual_results as $step => $value) : ?>
                        <li><code><?php echo esc_html($step); ?></code>: <?php echo esc_html(is_scalar($value) ? (string) $value : wp_json_encode($value)); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
    </div>

    <form method="post" action="options.php">
        <?php settings_fields( 'shypdr_settings' ); ?>
        <table class="form-table">
            <tr>
                <th scope="row">
                    <label for="shypdr_enabled"><?php esc_html_e( 'Enable Plugin Filtering', 'samybaxy-hyperdrive' ); ?></label>
                </th>
                <td>
                    <input type="hidden" name="shypdr_enabled" value="0" />
                    <input type="checkbox" id="shypdr_enabled" name="shypdr_enabled" value="1"
                        <?php checked( $enabled, 1 ); ?>
                        <?php echo ! $mu_loader_active ? 'style="opacity: 0.5;"' : ''; ?> />
                    <?php if ( ! $mu_loader_active ) : ?>
                        <span class="shypdr-alert"><?php esc_html_e( 'Install the MU-loader first!', 'samybaxy-hyperdrive' ); ?></span>
                    <?php endif; ?>
                    <p class="description">
                        <?php esc_html_e( 'When enabled, plugins on the Essential Plugins page are left out of pages that do not need them.', 'samybaxy-hyperdrive' ); ?>
                        <?php if ( ! $mu_loader_active ) : ?>
                            <br><strong class="shypdr-alert"><?php esc_html_e( 'Requires the MU-loader.', 'samybaxy-hyperdrive' ); ?></strong>
                        <?php endif; ?>
                    </p>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <label for="shypdr_debug_enabled"><?php esc_html_e( 'Enable Debug Widget', 'samybaxy-hyperdrive' ); ?></label>
                </th>
                <td>
                    <input type="hidden" name="shypdr_debug_enabled" value="0" />
                    <input type="checkbox" id="shypdr_debug_enabled" name="shypdr_debug_enabled" value="1"
                        <?php checked( $debug_enabled, 1 ); ?> />
                    <p class="description"><?php esc_html_e( 'Show administrators a widget on the frontend that lists the plugins loaded and left out.', 'samybaxy-hyperdrive' ); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <label for="shypdr_runtime_logging"><?php esc_html_e( 'Runtime Logging', 'samybaxy-hyperdrive' ); ?></label>
                </th>
                <td>
                    <input type="hidden" name="shypdr_runtime_logging" value="0" />
                    <input type="checkbox" id="shypdr_runtime_logging" name="shypdr_runtime_logging" value="1"
                        <?php checked( $runtime_logging, 1 ); ?> />
                    <p class="description"><?php esc_html_e( 'Write 10% of the filtered frontend requests to a log file in uploads/shypdr-logs/. Leave it off unless you are looking into something: writing takes time.', 'samybaxy-hyperdrive' ); ?>
                        <?php esc_html_e( 'Turns itself off after 7 days. Only the path of each URL is logged, never its query string.', 'samybaxy-hyperdrive' ); ?></p>
                </td>
            </tr>

        </table>
        <?php submit_button(); ?>
    </form>

    <?php if ( ! empty( $logs ) ) : ?>
        <hr>
        <h2><?php esc_html_e( 'Recent Log Entries', 'samybaxy-hyperdrive' ); ?></h2>
        <p class="description">
            <?php esc_html_e( 'A sample of the requests that plugins were left out of.', 'samybaxy-hyperdrive' ); ?>
            <?php if ( '' !== $blocker || ! $mu_loader_active ) : ?>
                <span class="shypdr-alert"><?php esc_html_e( 'Filtering is off now; these entries are from before.', 'samybaxy-hyperdrive' ); ?></span>
            <?php endif; ?>
        </p>
        <table class="wp-list-table widefat fixed striped">
            <thead>
                <tr>
                    <th style="width: 15%;"><?php esc_html_e( 'Time', 'samybaxy-hyperdrive' ); ?></th>
                    <th style="width: 25%;"><?php esc_html_e( 'URL', 'samybaxy-hyperdrive' ); ?></th>
                    <th style="width: 8%;"><?php esc_html_e( 'Loaded', 'samybaxy-hyperdrive' ); ?></th>
                    <th style="width: 8%;"><?php esc_html_e( 'Left out', 'samybaxy-hyperdrive' ); ?></th>
                    <th style="width: 10%;"><?php esc_html_e( 'Reduction', 'samybaxy-hyperdrive' ); ?></th>
                    <th style="width: 34%;"><?php esc_html_e( 'Details', 'samybaxy-hyperdrive' ); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($logs as $log): ?>
                    <tr>
                        <td><?php echo esc_html($log['timestamp'] ?? ''); ?></td>
                        <td>
                            <code>
                                <?php echo esc_html(substr($log['url'] ?? '', 0, 60)); ?>
                            </code>
                        </td>
                        <td><strong><?php echo esc_html($log['plugins_loaded'] ?? ''); ?></strong></td>
                        <td><?php echo esc_html($log['plugins_filtered'] ?? ''); ?></td>
                        <td>
                            <span class="shypdr-percent">
                                <?php echo esc_html($log['reduction_percent'] ?? ''); ?>
                            </span>
                        </td>
                        <td>
                            <details>
                                <summary>
                                    <?php
                                    $restricted_sample = array_slice($log['restricted_plugins'] ?? [], 0, 3);
                                    echo esc_html($restricted_sample ? '-' . implode(', -', $restricted_sample) : '—');
                                    ?>
                                </summary>
                                <div>
                                    <?php if (!empty($log['needed_plugins'])): ?>
                                        <strong><?php esc_html_e('Needed:', 'samybaxy-hyperdrive'); ?></strong>
                                        <ul>
                                            <?php foreach ($log['needed_plugins'] as $plugin): ?>
                                                <li><?php echo esc_html($plugin); ?></li>
                                            <?php endforeach; ?>
                                        </ul>
                                    <?php endif; ?>
                                    <?php if (!empty($log['restricted_plugins'])): ?>
                                        <strong><?php esc_html_e('Left out:', 'samybaxy-hyperdrive'); ?></strong>
                                        <ul>
                                            <?php foreach ($log['restricted_plugins'] as $plugin): ?>
                                                <li><?php echo esc_html($plugin); ?></li>
                                            <?php endforeach; ?>
                                        </ul>
                                    <?php endif; ?>
                                </div>
                            </details>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <div class="shypdr-note">
            <form method="post">
                <input type="hidden" name="shypdr_action" value="clear_logs" />
                <?php wp_nonce_field('shypdr_clear_logs_action', 'shypdr_clear_logs_nonce'); ?>
                <button type="submit" class="button button-secondary" onclick="return confirm('<?php echo esc_js( __( 'Clear the runtime log file?', 'samybaxy-hyperdrive' ) ); ?>');">
                    <?php esc_html_e( 'Clear Runtime Log', 'samybaxy-hyperdrive' ); ?>
                </button>
            </form>
        </div>
    <?php else: ?>
        <div class="shypdr-note">
            <p><em><?php esc_html_e( 'No log entries yet. Switch on Runtime Logging, save, and visit some pages on the frontend.', 'samybaxy-hyperdrive' ); ?></em></p>
        </div>
    <?php endif; ?>

    <!-- Technical Info -->
    <div class="shypdr-note">
        <h3><?php esc_html_e( 'Technical Information', 'samybaxy-hyperdrive' ); ?></h3>
        <ul>
            <li><strong><?php esc_html_e( 'Plugin version:', 'samybaxy-hyperdrive' ); ?></strong> <?php echo esc_html(SHYPDR_VERSION); ?></li>
            <li><strong><?php esc_html_e( 'MU-loader:', 'samybaxy-hyperdrive' ); ?></strong> <?php
            if (shypdr_is_mu_loader_running()) {
                /* translators: %s: version number */
                echo '✅ ' . esc_html( sprintf( __( 'Active (v%s)', 'samybaxy-hyperdrive' ), SHYPDR_MU_LOADER_VERSION ) );
            } elseif ($mu_loader_active) {
                echo '✅ ' . esc_html__( 'Installed, active from the next request', 'samybaxy-hyperdrive' );
            } else {
                echo '❌ ' . esc_html__( 'Not installed', 'samybaxy-hyperdrive' );
            }
            ?></li>
            <li><strong><?php esc_html_e( 'Active plugins:', 'samybaxy-hyperdrive' ); ?></strong> <?php echo count(SHYPDR_Active_Plugins::get_paths()); ?></li>
            <li><strong><?php esc_html_e( 'Plugins set to "Never restrict":', 'samybaxy-hyperdrive' ); ?></strong> <?php echo count(SHYPDR_Plugin_Scanner::get_essential_plugins()); ?></li>
            <li><strong><?php esc_html_e( 'Persistent object cache:', 'samybaxy-hyperdrive' ); ?></strong> <?php echo wp_using_ext_object_cache() ? esc_html__( 'Yes', 'samybaxy-hyperdrive' ) : esc_html__( 'No', 'samybaxy-hyperdrive' ); ?></li>
        </ul>
    </div>
</div>
