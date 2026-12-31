<?php
/**
 * Plugin Name: Cookie Banner
 * Description: GDPR cookie consent banner shown on every page.
 */
add_action('wp_footer', 'cb_render_banner');
// Optional: add a consent checkbox at checkout when a shop plugin is active.
if (function_exists('WC')) {
    add_action('woocommerce_review_order_before_submit', 'cb_checkout_checkbox');
}
