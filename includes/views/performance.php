<?php
/**
 * Performance Insights page. Included by SHYPDR_Main, which sets the variables.
 *
 * @var bool $runtime_logging_on
 * @var array $overall, $patterns, $no_savings See SHYPDR_Runtime_Log::get_runtime_aggregates()
 *
 * @package SamybaxyHyperdrive
 */

if (!defined('ABSPATH')) {
    exit;
}
?>
<div class="wrap shypdr-page">
    <h1><?php esc_html_e( 'Samybaxy\'s Hyperdrive - Performance Insights', 'samybaxy-hyperdrive' ); ?></h1>

    <a href="<?php echo esc_url( admin_url( 'options-general.php?page=shypdr-settings' ) ); ?>" class="button button-secondary shypdr-back">
        <?php esc_html_e( '← Back to Settings', 'samybaxy-hyperdrive' ); ?>
    </a>

    <?php if ( ! $runtime_logging_on ) : ?>
        <div class="notice notice-warning">
            <p>
                <strong><?php esc_html_e( 'Runtime logging is OFF.', 'samybaxy-hyperdrive' ); ?></strong>
                <?php esc_html_e( 'No new requests are logged.', 'samybaxy-hyperdrive' ); ?>
                <?php
                printf(
                    ' <a href="%s">%s</a>',
                    esc_url( admin_url( 'options-general.php?page=shypdr-settings#shypdr_runtime_logging' ) ),
                    esc_html__( 'Enable it on the settings page.', 'samybaxy-hyperdrive' )
                );
                ?> <?php esc_html_e( 'It writes 10% of the filtered frontend requests to a log file, and turns itself off after 7 days.', 'samybaxy-hyperdrive' ); ?>
            </p>
        </div>
    <?php endif; ?>

    <?php if ( empty( $patterns ) ) : ?>
        <div class="shypdr-note">
            <p><em><?php esc_html_e( 'No log entries yet. Switch on Runtime Logging, save, and visit some pages on the frontend.', 'samybaxy-hyperdrive' ); ?></em></p>
        </div>
    <?php else : ?>

        <!-- Overall stats card -->
        <div class="shypdr-box">
            <h2><?php esc_html_e( 'Overall', 'samybaxy-hyperdrive' ); ?></h2>
            <div class="shypdr-grid has-four">
                <div class="shypdr-stat">
                    <h3><?php esc_html_e( 'Samples', 'samybaxy-hyperdrive' ); ?></h3>
                    <div class="shypdr-number"><?php echo esc_html( number_format_i18n( $overall['samples'] ) ); ?></div>
                    <small><?php esc_html_e( 'Requests in the log', 'samybaxy-hyperdrive' ); ?></small>
                </div>
                <div class="shypdr-stat is-green">
                    <h3><?php esc_html_e( 'Median Reduction', 'samybaxy-hyperdrive' ); ?></h3>
                    <div class="shypdr-number"><?php echo esc_html( number_format( (float) $overall['median_reduction'], 1 ) ); ?>%</div>
                    <small><?php esc_html_e( 'Plugins left out, of all active ones', 'samybaxy-hyperdrive' ); ?></small>
                </div>
                <div class="shypdr-stat is-yellow">
                    <h3><?php esc_html_e( 'Median PHP Time', 'samybaxy-hyperdrive' ); ?></h3>
                    <div class="shypdr-number">
                        <?php echo $overall['median_elapsed_ms'] !== null ? esc_html( sprintf( /* translators: %s: number of milliseconds */ __( '%s ms', 'samybaxy-hyperdrive' ), number_format_i18n( (int) $overall['median_elapsed_ms'] ) ) ) : '—'; ?>
                    </div>
                    <small><?php esc_html_e( 'From the start of the request until all plugins have loaded', 'samybaxy-hyperdrive' ); ?></small>
                </div>
                <div class="shypdr-stat is-red">
                    <h3><?php esc_html_e( 'Median Loaded', 'samybaxy-hyperdrive' ); ?></h3>
                    <div class="shypdr-number">
                        <?php echo esc_html( (int) $overall['median_loaded'] ); ?>
                        <span>/ <?php echo esc_html( (int) $overall['median_total'] ); ?></span>
                    </div>
                    <small><?php esc_html_e( 'Plugins loaded / all active ones', 'samybaxy-hyperdrive' ); ?></small>
                </div>
            </div>
        </div>

        <?php if ( ! empty( $no_savings ) ) : ?>
            <div class="shypdr-card is-single is-warning">
                <h2><?php esc_html_e( 'Patterns where nothing is left out', 'samybaxy-hyperdrive' ); ?></h2>
                <p><?php esc_html_e( 'At least 3 requests were logged for each of these, and usually every plugin was loaded. The Essential Plugins page shows which plugins can be left out at all.', 'samybaxy-hyperdrive' ); ?></p>
                <ul class="shypdr-list">
                    <?php foreach ( $no_savings as $row ) : ?>
                        <li>
                            <code><?php echo esc_html( $row['pattern'] ); ?></code>
                            <span class="shypdr-muted">— <?php
                            printf(
                                /* translators: 1: sample count, 2: median loaded plugins, 3: median total plugins */
                                esc_html__( '%1$d samples, %2$d/%3$d plugins loaded', 'samybaxy-hyperdrive' ),
                                (int) $row['samples'],
                                (int) $row['median_loaded'],
                                (int) $row['median_total']
                            );
                            ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <!-- Per-pattern breakdown -->
        <h2><?php esc_html_e( 'Per URL Pattern', 'samybaxy-hyperdrive' ); ?></h2>
        <p class="description">
            <?php esc_html_e( 'Patterns collapse the third path segment onward to "*", so /shop/product/abc and /shop/product/def roll up together.', 'samybaxy-hyperdrive' ); ?>
        </p>
        <table class="wp-list-table widefat fixed striped">
            <thead>
                <tr>
                    <th style="width: 28%;"><?php esc_html_e( 'Pattern', 'samybaxy-hyperdrive' ); ?></th>
                    <th style="width: 10%;"><?php esc_html_e( 'Samples', 'samybaxy-hyperdrive' ); ?></th>
                    <th style="width: 14%;"><?php esc_html_e( 'Median Reduction', 'samybaxy-hyperdrive' ); ?></th>
                    <th style="width: 14%;"><?php esc_html_e( 'Median PHP Time', 'samybaxy-hyperdrive' ); ?></th>
                    <th style="width: 14%;"><?php esc_html_e( 'Loaded / Total', 'samybaxy-hyperdrive' ); ?></th>
                    <th style="width: 20%;"><?php esc_html_e( 'Last Seen', 'samybaxy-hyperdrive' ); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ( $patterns as $row ) : ?>
                    <?php
                    $is_zero = $row['median_reduction'] <= 0;
                    $reduction_color = $is_zero ? '#dc3545' : ( $row['median_reduction'] >= 30 ? '#28a745' : '#856404' );
                    ?>
                    <tr>
                        <td>
                            <code><?php echo esc_html( $row['pattern'] ); ?></code>
                            <?php if ( ! empty( $row['sample_url'] ) && $row['sample_url'] !== $row['pattern'] ) : ?>
                                <br><small class="shypdr-muted"><?php echo esc_html( substr( $row['sample_url'], 0, 80 ) ); ?></small>
                            <?php endif; ?>
                        </td>
                        <td><?php echo esc_html( (int) $row['samples'] ); ?></td>
                        <td>
                            <strong style="color: <?php echo esc_attr( $reduction_color ); ?>;">
                                <?php echo esc_html( number_format( (float) $row['median_reduction'], 1 ) ); ?>%
                            </strong>
                        </td>
                        <td>
                            <?php echo $row['median_elapsed_ms'] !== null ? esc_html( sprintf( /* translators: %s: number of milliseconds */ __( '%s ms', 'samybaxy-hyperdrive' ), number_format_i18n( (int) $row['median_elapsed_ms'] ) ) ) : '—'; ?>
                        </td>
                        <td>
                            <?php echo esc_html( (int) $row['median_loaded'] ); ?>
                            <span class="shypdr-muted">/ <?php echo esc_html( (int) $row['median_total'] ); ?></span>
                        </td>
                        <td><?php echo esc_html( $row['last_seen'] ); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <div class="shypdr-note">
            <form method="post">
                <input type="hidden" name="shypdr_action" value="clear_logs" />
                <?php wp_nonce_field( 'shypdr_clear_logs_action', 'shypdr_clear_logs_nonce' ); ?>
                <button type="submit" class="button button-secondary" onclick="return confirm('<?php echo esc_js( __( 'Clear the runtime log file?', 'samybaxy-hyperdrive' ) ); ?>');">
                    <?php esc_html_e( 'Clear Runtime Log', 'samybaxy-hyperdrive' ); ?>
                </button>
            </form>
            <span class="shypdr-muted">
                <?php
                printf(
                    /* translators: %s: number of log entries */
                    esc_html__( 'Computed from %s logged samples. The log keeps the newest entries only: at most 2000 are read, from the current file and the one before it (about 100 KB each).', 'samybaxy-hyperdrive' ),
                    esc_html( number_format_i18n( $overall['samples'] ) )
                );
                ?>
            </span>
        </div>

    <?php endif; ?>
</div>
