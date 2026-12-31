<?php
/**
 * Debug widget. Included by SHYPDR_Runtime, which sets the variables.
 *
 * @var array|null $mu_data What the MU-loader did
 * @var bool $mu_loader_active
 *
 * @package SamybaxyHyperdrive
 */

if (!defined('ABSPATH')) {
    exit;
}
?>
<div id="shypdr-debug-widget" class="shypdr-debug-widget">
    <div class="shypdr-debug-toggle">
        <span class="shypdr-debug-title">⚡ Hyperdrive</span>
    </div>
    <div class="shypdr-debug-content">
        <?php if ($mu_loader_active && $mu_data): ?>
            <div class="shypdr-debug-stat" style="background: #d4edda; padding: 5px; border-radius: 3px; margin-bottom: 10px;">
                <strong>✅ <?php esc_html_e( 'MU-loader active', 'samybaxy-hyperdrive' ); ?></strong>
            </div>
            <div class="shypdr-debug-stat">
                <strong><?php esc_html_e( 'Active plugins:', 'samybaxy-hyperdrive' ); ?></strong> <?php echo esc_html($mu_data['original_count']); ?>
            </div>
            <div class="shypdr-debug-stat">
                <strong><?php esc_html_e( 'Loaded:', 'samybaxy-hyperdrive' ); ?></strong> <?php echo esc_html(count($mu_data['loaded_plugins'])); ?>
            </div>
            <div class="shypdr-debug-stat">
                <strong><?php esc_html_e( 'Left out:', 'samybaxy-hyperdrive' ); ?></strong> <?php echo esc_html($mu_data['filtered_count']); ?>
            </div>
            <div class="shypdr-debug-stat highlight">
                <strong><?php esc_html_e( 'Reduction:', 'samybaxy-hyperdrive' ); ?></strong> <?php echo esc_html($mu_data['reduction_percent']); ?>%
            </div>
            <hr>
            <div class="shypdr-debug-section">
                <strong class="shypdr-section-title">
                    ✓ <?php esc_html_e( 'Loaded plugins', 'samybaxy-hyperdrive' ); ?> (<?php echo esc_html(count($mu_data['loaded_plugins'])); ?>)
                </strong>
                <div class="shypdr-plugin-list-scrollable">
                    <ul>
                        <?php foreach ($mu_data['loaded_plugins'] as $plugin): ?>
                            <li><span class="shypdr-plugin-bullet">•</span> <?php echo esc_html($plugin); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
            <hr>
            <div class="shypdr-debug-section">
                <strong class="shypdr-section-title shypdr-collapsible" onclick="this.parentElement.classList.toggle('expanded')">
                    ⊖ <?php esc_html_e( 'Left out', 'samybaxy-hyperdrive' ); ?> (<?php echo esc_html($mu_data['filtered_count']); ?>)
                </strong>
                <div class="shypdr-plugin-list-scrollable shypdr-collapsible-content">
                    <ul>
                        <?php
                        $all_plugins = !empty($mu_data['original_plugins']) ? $mu_data['original_plugins'] : [];
                        $loaded_plugins = $mu_data['loaded_plugins'];

                        foreach ($all_plugins as $plugin_path):
                            if (!in_array($plugin_path, $loaded_plugins, true)):
                        ?>
                            <li><span class="shypdr-plugin-bullet">•</span> <?php echo esc_html($plugin_path); ?></li>
                        <?php
                            endif;
                        endforeach;
                        ?>
                    </ul>
                </div>
            </div>
        <?php elseif ($mu_loader_active): ?>
            <p><?php esc_html_e( 'Every plugin was loaded for this request. Either filtering is off, or this kind of page is never filtered.', 'samybaxy-hyperdrive' ); ?></p>
    <?php else: ?>
            <div class="shypdr-debug-stat" style="background: #f8d7da; padding: 5px; border-radius: 3px; margin-bottom: 10px;">
                <strong>⚠️ <?php esc_html_e( 'MU-loader not installed', 'samybaxy-hyperdrive' ); ?></strong>
            </div>
            <p style="color: #721c24; font-size: 12px;">
                <?php esc_html_e( 'Every plugin loads on every page. Install the MU-loader under Settings → Samybaxy\'s Hyperdrive.', 'samybaxy-hyperdrive' ); ?>
            </p>
        <?php endif; ?>
    </div>
</div>
