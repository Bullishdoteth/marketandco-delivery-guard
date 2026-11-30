<?php
/**
 * Plugin Name: Market & Co - Delivery Guard
 * Plugin URI: https://marketandco.example
 * Description: Location-based delivery guard, gifting workflow, and delivery fees for Market & Co on WooCommerce.
 * Version: 1.0.0
 * Author: Market & Co
 * Text Domain: market-co-delivery-guard
 * Domain Path: /languages
 * Requires at least: 6.5
 * Requires PHP: 8.1
 * WC requires at least: 8.0
 */

if (!defined('ABSPATH')) {
    exit;
}

define('MARKETCO_DG_VERSION', '1.0.0');
define('MARKETCO_DG_FILE', __FILE__);
define('MARKETCO_DG_DIR', plugin_dir_path(__FILE__));
define('MARKETCO_DG_URL', plugin_dir_url(__FILE__));
define('MARKETCO_DG_TEXT_DOMAIN', 'market-co-delivery-guard');
define('MARKETCO_DG_OPTION', 'marketco_delivery_settings');
define('MARKETCO_DG_SESSION_KEY', 'marketco_zone');
define('MARKETCO_DG_COOKIE', 'marketco_location');

require_once MARKETCO_DG_DIR . 'includes/class-marketco-delivery-guard.php';

register_activation_hook(__FILE__, array('Marketco_Delivery_Guard', 'activate'));
register_deactivation_hook(__FILE__, array('Marketco_Delivery_Guard', 'deactivate'));

add_action('plugins_loaded', function () {
    load_plugin_textdomain(MARKETCO_DG_TEXT_DOMAIN, false, dirname(plugin_basename(MARKETCO_DG_FILE)) . '/languages');

    if (!class_exists('WooCommerce')) {
        add_action('admin_notices', function () {
            echo '<div class="notice notice-error"><p>' . esc_html__('Market & Co - Delivery Guard requires WooCommerce to be active.', 'market-co-delivery-guard') . '</p></div>';
        });
        return;
    }

    Marketco_Delivery_Guard::instance();
}, 20);

function marketco_render_delivery_selector(array $args = array()): string
{
    if (!class_exists('Marketco_Delivery_Guard') || !Marketco_Delivery_Guard::instance()->frontend()) {
        return '';
    }

    return Marketco_Delivery_Guard::instance()->frontend()->render_selector($args);
}
