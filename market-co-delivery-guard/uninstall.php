<?php

if (!defined('WP_UNINSTALL_PLUGIN') || !defined('ABSPATH')) {
    exit;
}

$marketco_settings = get_option('marketco_delivery_settings', array());

if (empty($marketco_settings['cleanup_on_uninstall'])) {
    return;
}

global $wpdb;

$wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $wpdb->prefix . 'marketco_delivery_locations'));
$wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $wpdb->prefix . 'marketco_delivery_axis'));

delete_option('marketco_delivery_settings');
delete_option('marketco_delivery_seeded');
delete_option('marketco_delivery_db_version');
