<?php
/**
 * List of the restrictable plugins that load on every page, and why. Included by SHYPDR_Main, which sets the variables.
 *
 * @var array $sitewide Plugin slug => sources
 *
 * @package SamybaxyHyperdrive
 */

if (!defined('ABSPATH')) {
    exit;
}
?>
<h3><?php esc_html_e( 'Loaded on every page', 'samybaxy-hyperdrive' ); ?></h3>
<?php
if ( empty( $sitewide ) ) {
    echo '<p>' . esc_html__( 'No plugin has to load on every page because of a header, footer, widget or menu.', 'samybaxy-hyperdrive' ) . '</p>';
    return;
}
?>
<p><?php esc_html_e( 'These plugins could be left out of pages that do not need them, but something that can appear on any page uses them:', 'samybaxy-hyperdrive' ); ?></p>
<table class="widefat striped shypdr-sitewide">
    <thead>
        <tr>
            <th><?php esc_html_e( 'Plugin', 'samybaxy-hyperdrive' ); ?></th>
            <th><?php esc_html_e( 'Used by', 'samybaxy-hyperdrive' ); ?></th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ( $sitewide as $slug => $sources ) : ?>
            <tr>
                <td><code><?php echo esc_html( $slug ); ?></code></td>
                <td>
                    <?php
                    if ( empty( $sources ) ) {
                        esc_html_e( 'Added by code (shypdr_sitewide_plugins filter)', 'samybaxy-hyperdrive' );
                    }
                    foreach ( $sources as $source ) {
                        $text = $this->describe_sitewide_source( $source );
                        if ( ! empty( $source['in'] ) ) {
                            /* translators: 1: where a plugin is used, for example "Reusable block: Promo", 2: what contains it, for example "Widget: block-2" */
                            $text = sprintf( __( '%1$s (in %2$s)', 'samybaxy-hyperdrive' ), $text, $this->describe_sitewide_source( $source['in'] ) );
                        }
                        echo '<div>' . esc_html( $text ) . '</div>';
                    }
                    ?>
                </td>
            </tr>
        <?php endforeach; ?>
    </tbody>
</table>
