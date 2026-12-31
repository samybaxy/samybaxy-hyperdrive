<?php
/**
 * What Hyperdrive cannot find out by itself, and what to do about it. Part of the
 * settings page and of the Essential Plugins page.
 *
 * @package SamybaxyHyperdrive
 */

if (!defined('ABSPATH')) {
    exit;
}
?>
<details class="shypdr-detection-limits" open>
    <summary><strong><?php esc_html_e( 'When you need "Never restrict"', 'samybaxy-hyperdrive' ); ?></strong></summary>
    <div>
        <p><?php esc_html_e( 'Hyperdrive cannot find everything that a site shows. In these cases, set the plugin that is needed to "Never restrict" on the Essential Plugins page:', 'samybaxy-hyperdrive' ); ?></p>
        <ul class="shypdr-list">
            <?php if ( SHYPDR_Jet_Queries::is_jetengine_active() ) : ?>
                <li>
                    <strong><?php esc_html_e( 'Custom code changes what a JetEngine query lists.', 'samybaxy-hyperdrive' ); ?></strong>
                    <?php esc_html_e( 'Hyperdrive reads the queries saved in the Query Builder, but not code that changes them. Set the plugin that the listed items belong to, for example WooCommerce for products.', 'samybaxy-hyperdrive' ); ?>
                </li>
            <?php endif; ?>
            <li>
                <strong><?php esc_html_e( 'Custom code in a theme, a plugin or a snippet shows something of another plugin.', 'samybaxy-hyperdrive' ); ?></strong>
                <?php esc_html_e( 'Theme files are only searched for shortcodes, Elementor templates and WooCommerce carts.', 'samybaxy-hyperdrive' ); ?>
            </li>
            <li>
                <strong><?php esc_html_e( 'Something is missing on a page.', 'samybaxy-hyperdrive' ); ?></strong>
                <?php esc_html_e( 'Switch on the debug widget and open the page: "Left out" names the plugins that were not loaded there.', 'samybaxy-hyperdrive' ); ?>
            </li>
        </ul>
        <?php if ( SHYPDR_Jet_Queries::is_jetengine_active() ) : ?>
            <p><?php esc_html_e( 'After you edit a JetEngine query, it can take a few minutes until the pages that use it load the right plugins. "Rebuild Now" starts this right away.', 'samybaxy-hyperdrive' ); ?></p>
        <?php endif; ?>
        <p><?php esc_html_e( 'If you cannot reach wp-admin, add this line to wp-config.php to load every plugin on every page:', 'samybaxy-hyperdrive' ); ?> <code>define( 'SHYPDR_DISABLE', true );</code></p>
    </div>
</details>
