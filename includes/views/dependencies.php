<?php
/**
 * Plugin Dependencies page. Included by SHYPDR_Main, which sets the variables.
 *
 * @var array $dependency_map
 * @var array $stats See SHYPDR_Dependency_Detector::get_stats()
 *
 * @package SamybaxyHyperdrive
 */

if (!defined('ABSPATH')) {
    exit;
}
?>
<div class="wrap shypdr-page">
    <h1><?php esc_html_e( 'Samybaxy\'s Hyperdrive - Plugin Dependencies', 'samybaxy-hyperdrive' ); ?></h1>

    <a href="<?php echo esc_url( admin_url( 'options-general.php?page=shypdr-settings' ) ); ?>" class="button button-secondary shypdr-back">
        <?php esc_html_e( '← Back to Settings', 'samybaxy-hyperdrive' ); ?>
    </a>

    <div class="notice notice-info">
        <p><strong><?php esc_html_e( 'About Plugin Dependencies', 'samybaxy-hyperdrive' ); ?></strong></p>
        <p><?php esc_html_e( 'This is found out from plugin headers, folder names and a list of known plugins. When a plugin loads, the plugins it depends on load too.', 'samybaxy-hyperdrive' ); ?></p>
    </div>

    <!-- Statistics -->
    <div class="shypdr-box">
        <h2><?php esc_html_e( 'Dependency Statistics', 'samybaxy-hyperdrive' ); ?></h2>
        <div class="shypdr-grid">
            <div class="shypdr-stat">
                <h3><?php esc_html_e( 'Total Plugins', 'samybaxy-hyperdrive' ); ?></h3>
                <div class="shypdr-number"><?php echo esc_html( $stats['total_plugins'] ); ?></div>
                <small><?php esc_html_e( 'In dependency map', 'samybaxy-hyperdrive' ); ?></small>
            </div>
            <div class="shypdr-stat is-yellow">
                <h3><?php esc_html_e( 'With Dependencies', 'samybaxy-hyperdrive' ); ?></h3>
                <div class="shypdr-number"><?php echo esc_html( $stats['plugins_with_dependencies'] ); ?></div>
                <small><?php esc_html_e( 'Plugins requiring others', 'samybaxy-hyperdrive' ); ?></small>
            </div>
            <div class="shypdr-stat is-green">
                <h3><?php esc_html_e( 'Relationships', 'samybaxy-hyperdrive' ); ?></h3>
                <div class="shypdr-number"><?php echo esc_html( $stats['total_dependency_relationships'] ); ?></div>
                <small><?php esc_html_e( 'Total dependencies', 'samybaxy-hyperdrive' ); ?></small>
            </div>
        </div>

        <form method="post" class="shypdr-buttons">
            <?php wp_nonce_field( 'shypdr_rebuild_dependencies', 'shypdr_rebuild_deps_nonce' ); ?>
            <button type="submit" name="shypdr_rebuild_dependencies" class="button button-primary" onclick="return confirm('<?php echo esc_js( __( 'Rebuild dependency map? This will scan all active plugins.', 'samybaxy-hyperdrive' ) ); ?>');">
                <?php esc_html_e( 'Rebuild Dependency Map', 'samybaxy-hyperdrive' ); ?>
            </button>
            <small class="shypdr-muted"><?php esc_html_e( 'Reads the main file of every active plugin.', 'samybaxy-hyperdrive' ); ?></small>
        </form>
    </div>

    <!-- Dependency List -->
    <h2><?php esc_html_e( 'Plugin Dependency Map', 'samybaxy-hyperdrive' ); ?></h2>

    <table class="shypdr-dep-table">
        <thead>
            <tr>
                <th style="width: 25%;"><?php esc_html_e( 'Plugin', 'samybaxy-hyperdrive' ); ?></th>
                <th style="width: 35%;"><?php esc_html_e( 'Depends On', 'samybaxy-hyperdrive' ); ?></th>
                <th style="width: 35%;"><?php esc_html_e( 'Required By', 'samybaxy-hyperdrive' ); ?></th>
            </tr>
        </thead>
        <tbody>
            <?php
            ksort( $dependency_map );
            foreach ( $dependency_map as $plugin_slug => $data ) :
                $depends_on = ! empty( $data['depends_on'] ) ? $data['depends_on'] : [];
                $required_by = ! empty( $data['plugins_depending'] ) ? $data['plugins_depending'] : [];
                ?>
                <tr>
                    <td>
                        <span class="shypdr-plugin-name"><?php echo esc_html( $plugin_slug ); ?></span>
                    </td>
                    <td>
                        <?php if ( ! empty( $depends_on ) ) : ?>
                            <?php foreach ( $depends_on as $dep ) : ?>
                                <span class="shypdr-dep-badge depends"><?php echo esc_html( $dep ); ?></span>
                            <?php endforeach; ?>
                        <?php else : ?>
                            <span class="shypdr-dep-badge none"><?php esc_html_e( 'None', 'samybaxy-hyperdrive' ); ?></span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ( ! empty( $required_by ) ) : ?>
                            <?php foreach ( $required_by as $req ) : ?>
                                <span class="shypdr-dep-badge required"><?php echo esc_html( $req ); ?></span>
                            <?php endforeach; ?>
                        <?php else : ?>
                            <span class="shypdr-dep-badge none"><?php esc_html_e( 'None', 'samybaxy-hyperdrive' ); ?></span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <div class="shypdr-note">
        <h3><?php esc_html_e( 'How Dependencies Are Detected', 'samybaxy-hyperdrive' ); ?></h3>
        <ul>
            <li><strong><?php esc_html_e( 'Plugin headers:', 'samybaxy-hyperdrive' ); ?></strong> <?php esc_html_e( 'The "Requires Plugins" header names the plugins a plugin needs', 'samybaxy-hyperdrive' ); ?></li>
            <li><strong><?php esc_html_e( 'Code:', 'samybaxy-hyperdrive' ); ?></strong> <?php esc_html_e( 'A plugin whose main file mentions another one loads together with it, but is never left out for that reason alone', 'samybaxy-hyperdrive' ); ?></li>
            <li><strong><?php esc_html_e( 'Folder names:', 'samybaxy-hyperdrive' ); ?></strong> <?php esc_html_e( '"jet-*" depends on "jet-engine", "woocommerce-*" depends on "woocommerce"', 'samybaxy-hyperdrive' ); ?></li>
            <li><strong><?php esc_html_e( 'Known plugins:', 'samybaxy-hyperdrive' ); ?></strong> <?php esc_html_e( 'A built-in list of add-ons of Elementor, WooCommerce, LearnPress and others', 'samybaxy-hyperdrive' ); ?></li>
        </ul>
        <p><strong><?php esc_html_e( 'Filter Hook:', 'samybaxy-hyperdrive' ); ?></strong> <?php
        printf(
            /* translators: %s: name of a filter hook */
            esc_html__( 'Developers can change dependencies with the %s filter.', 'samybaxy-hyperdrive' ),
            '<code>shypdr_dependency_map</code>'
        );
        ?></p>
    </div>
</div>
