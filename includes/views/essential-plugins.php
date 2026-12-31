<?php
/**
 * Essential Plugins page. Included by SHYPDR_Main, which sets the variables.
 *
 * @var array $candidates See SHYPDR_Plugin_Scanner::get_restrictable_candidates()
 * @var array $names Plugin slug => name
 * @var array $essential, $restrictable, $unconfirmed Plugin slugs
 * @var array $always_loaded See SHYPDR_Plugin_Scanner::get_always_loaded()
 *
 * @package SamybaxyHyperdrive
 */

if (!defined('ABSPATH')) {
    exit;
}
?>
<div class="wrap shypdr-page">
    <h1><?php esc_html_e( 'Samybaxy\'s Hyperdrive - Essential Plugins', 'samybaxy-hyperdrive' ); ?></h1>

    <a href="<?php echo esc_url( admin_url( 'options-general.php?page=shypdr-settings' ) ); ?>" class="button button-secondary shypdr-back">
        <?php esc_html_e( '← Back to Settings', 'samybaxy-hyperdrive' ); ?>
    </a>

    <div class="notice notice-info">
        <p><strong><?php esc_html_e( 'Which plugins can be left out?', 'samybaxy-hyperdrive' ); ?></strong></p>
        <p><?php esc_html_e( 'Only the plugins listed here. They are left out of pages that do not need them. Every other plugin loads on every page. If something is missing on a page, switch its plugin to "Never restrict": it then loads everywhere, together with the plugins it requires.', 'samybaxy-hyperdrive' ); ?></p>
        <?php require __DIR__ . '/detection-limits.php'; ?>
    </div>

    <?php if ( ! empty( $unconfirmed ) ) : ?>
        <div class="notice notice-warning">
            <p>
                <?php
                printf(
                    /* translators: %s: comma-separated list of plugin names */
                    esc_html__( 'These plugins were ticked by an earlier automatic scan, or by you before that setting had any effect: %s. They are not treated as essential until you confirm it. Tick the ones that must load on every page, then save.', 'samybaxy-hyperdrive' ),
                    esc_html( implode( ', ', array_map( function ( $slug ) use ( $names ) {
                        return $names[ $slug ] ?? $slug;
                    }, $unconfirmed ) ) )
                );
                ?>
            </p>
        </div>
    <?php endif; ?>

    <form method="post" class="shypdr-buttons">
        <?php wp_nonce_field( 'shypdr_rescan_plugins', 'shypdr_rescan_nonce' ); ?>
        <button type="submit" name="shypdr_rescan" value="1" class="button button-secondary">
            <?php esc_html_e( 'Rescan All Plugins', 'samybaxy-hyperdrive' ); ?>
        </button>
        <small class="shypdr-muted"><?php esc_html_e( 'Finds restrictable plugins again. Does not change your choices.', 'samybaxy-hyperdrive' ); ?></small>
    </form>

    <?php if ( ! empty( $candidates ) ) : ?>
        <form method="post">
            <?php wp_nonce_field( 'shypdr_essential_plugins', 'shypdr_essential_nonce' ); ?>

            <p>
                <?php
                printf(
                    /* translators: 1: number of plugins that can be restricted, 2: number of active plugins */
                    esc_html__( '%1$d of %2$d active plugins can currently be restricted.', 'samybaxy-hyperdrive' ),
                    count( $restrictable ),
                    count( SHYPDR_Active_Plugins::get_paths() )
                );
                ?>
            </p>

            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th style="width: 15%;"><?php esc_html_e( 'Never restrict', 'samybaxy-hyperdrive' ); ?></th>
                        <th style="width: 30%;"><?php esc_html_e( 'Plugin', 'samybaxy-hyperdrive' ); ?></th>
                        <th style="width: 35%;"><?php esc_html_e( 'Why it can be restricted', 'samybaxy-hyperdrive' ); ?></th>
                        <th style="width: 20%;"><?php esc_html_e( 'Now', 'samybaxy-hyperdrive' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ( $candidates as $slug => $candidate ) : ?>
                        <?php
                        $slug = (string) $slug;
                        $needed_by = $always_loaded[ $slug ] ?? '';
                        ?>
                        <tr>
                            <td>
                                <input type="checkbox" id="shypdr-essential-<?php echo esc_attr( $slug ); ?>" name="shypdr_essential[]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( in_array( $slug, $essential, true ) ); ?>>
                            </td>
                            <td>
                                <label for="shypdr-essential-<?php echo esc_attr( $slug ); ?>">
                                    <strong><?php echo esc_html( $names[ $slug ] ?? $slug ); ?></strong><br>
                                    <code><?php echo esc_html( $slug ); ?></code>
                                </label>
                            </td>
                            <td><?php echo esc_html( $this->describe_restrictable_reason( $candidate, $names ) ); ?></td>
                            <td>
                                <?php
                                if ( '' !== $needed_by ) {
                                    printf(
                                        /* translators: %s: plugin name */
                                        esc_html__( 'Always loads: %s requires it', 'samybaxy-hyperdrive' ),
                                        esc_html( $names[ $needed_by ] ?? $needed_by )
                                    );
                                } elseif ( in_array( $slug, $restrictable, true ) ) {
                                    esc_html_e( 'Loads only where needed', 'samybaxy-hyperdrive' );
                                } else {
                                    esc_html_e( 'Always loads', 'samybaxy-hyperdrive' );
                                }
                                ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <p class="submit">
                <button type="submit" name="shypdr_save_essential" value="1" class="button button-primary button-hero">
                    <?php esc_html_e( 'Save Essential Plugins', 'samybaxy-hyperdrive' ); ?>
                </button>
            </p>
        </form>
    <?php endif; ?>
</div>
