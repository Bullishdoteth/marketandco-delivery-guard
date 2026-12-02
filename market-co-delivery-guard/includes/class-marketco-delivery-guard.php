<?php

if (!defined('ABSPATH')) {
    exit;
}

final class Marketco_Delivery_Guard
{
    private static ?Marketco_Delivery_Guard $instance = null;

    public Marketco_DG_Database $database;
    public Marketco_DG_Repository $repository;
    public Marketco_DG_Settings $settings;
    public Marketco_DG_Styles $styles;
    public Marketco_DG_State $state;
    public Marketco_DG_Fees $fees;
    public Marketco_DG_Geolocation $geolocation;
    public Marketco_DG_Gifting $gifting;
    public Marketco_DG_Frontend $frontend;
    public Marketco_DG_Admin $admin;
    public Marketco_DG_Widget $widget;
    public Marketco_DG_REST $rest;

    public static function instance(): Marketco_Delivery_Guard
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    private function __construct()
    {
        $this->load_dependencies();
        $this->instantiate();
        $this->hooks();
    }

    public static function activate(): void
    {
        require_once MARKETCO_DG_DIR . 'includes/class-database.php';
        require_once MARKETCO_DG_DIR . 'includes/class-settings.php';
        require_once MARKETCO_DG_DIR . 'includes/class-styles.php';
        Marketco_DG_Database::create_tables();
        Marketco_DG_Database::seed();
        $settings = new Marketco_DG_Settings();
        $settings->maybe_migrate();
        $styles = new Marketco_DG_Styles($settings);
        $styles->maybe_write();
        update_option('marketco_delivery_db_version', MARKETCO_DG_VERSION, false);
        flush_rewrite_rules();
    }

    public static function deactivate(): void
    {
        flush_rewrite_rules();
    }

    private function load_dependencies(): void
    {
        $files = array(
            'includes/class-database.php',
            'includes/class-repository.php',
            'includes/class-settings.php',
            'includes/class-styles.php',
            'includes/class-state.php',
            'includes/class-fees.php',
            'includes/class-geolocation.php',
            'includes/class-gifting.php',
            'includes/class-frontend.php',
            'includes/class-admin.php',
            'includes/class-widget.php',
            'includes/class-rest.php',
        );

        foreach ($files as $file) {
            require_once MARKETCO_DG_DIR . $file;
        }
    }

    private function instantiate(): void
    {
        $this->database = new Marketco_DG_Database();
        $this->repository = new Marketco_DG_Repository();
        $this->settings = new Marketco_DG_Settings();
        $this->styles = new Marketco_DG_Styles($this->settings);
        $this->state = new Marketco_DG_State($this->settings, $this->repository);
        $this->fees = new Marketco_DG_Fees($this->settings, $this->repository, $this->state);
        $this->geolocation = new Marketco_DG_Geolocation($this->repository, $this->state, $this->settings);
        $this->gifting = new Marketco_DG_Gifting($this->settings, $this->repository, $this->state);
        $this->frontend = new Marketco_DG_Frontend($this->settings, $this->styles, $this->repository, $this->state, $this->gifting, $this->fees);
        $this->admin = new Marketco_DG_Admin($this->repository, $this->settings);
        $this->widget = new Marketco_DG_Widget();
        $this->rest = new Marketco_DG_REST($this->repository, $this->settings, $this->state, $this->geolocation, $this->gifting);
    }

    private function hooks(): void
    {
        add_action('init', array($this->settings, 'maybe_migrate'), 5);
        add_action('init', array($this->styles, 'maybe_write'), 6);
        add_action('marketco_delivery_settings_updated', array($this->styles, 'write'), 10, 2);
        add_action('init', array($this->frontend, 'register_shortcodes'));
        add_action('init', array($this->rest, 'register_routes'));
        add_action('widgets_init', array($this->widget, 'register'));
        add_action('wp_enqueue_scripts', array($this->frontend, 'enqueue_assets'));
        add_action('admin_enqueue_scripts', array($this->admin, 'enqueue_assets'));
        add_action('template_redirect', array($this->frontend, 'prevent_page_cache'));
        add_action('admin_notices', array($this->admin, 'https_notice'));
        add_action('wp_ajax_marketco_admin_action', array($this->admin, 'ajax_process_actions'));
        add_action('woocommerce_init', array($this->state, 'maybe_restore_session'), 5);
        add_action('wp_ajax_marketco_check_location', array($this->geolocation, 'ajax_check_location'));
        add_action('wp_ajax_nopriv_marketco_check_location', array($this->geolocation, 'ajax_check_location'));
        add_action('wp_ajax_marketco_set_location', array($this->state, 'ajax_set_location'));
        add_action('wp_ajax_nopriv_marketco_set_location', array($this->state, 'ajax_set_location'));
        add_action('wp_ajax_marketco_set_gifting', array($this->gifting, 'ajax_set_gifting'));
        add_action('wp_ajax_nopriv_marketco_set_gifting', array($this->gifting, 'ajax_set_gifting'));
        add_action('wp_ajax_marketco_set_pickup', array($this->frontend, 'ajax_set_pickup'));
        add_action('wp_ajax_nopriv_marketco_set_pickup', array($this->frontend, 'ajax_set_pickup'));
        add_action('wp_ajax_marketco_clear_location', array($this->state, 'ajax_clear_location'));
        add_action('wp_ajax_nopriv_marketco_clear_location', array($this->state, 'ajax_clear_location'));
        add_action('wp_ajax_marketco_clear_gift', array($this->state, 'ajax_clear_gift'));
        add_action('wp_ajax_nopriv_marketco_clear_gift', array($this->state, 'ajax_clear_gift'));

        add_filter('woocommerce_add_to_cart_validation', array($this->frontend, 'validate_add_to_cart'), 10, 3);
        add_action('woocommerce_checkout_process', array($this->frontend, 'validate_checkout'), 10);
        add_action('woocommerce_after_checkout_validation', array($this->frontend, 'validate_checkout_after'), 10, 2);
        add_action('woocommerce_cart_calculate_fees', array($this->fees, 'add_fee'), 20, 1);
        add_action('woocommerce_review_order_before_payment', array($this->frontend, 'render_checkout_delivery_summary'));
        add_action('woocommerce_checkout_create_order', array($this->gifting, 'save_order_meta'), 10, 2);
        add_action('woocommerce_store_api_checkout_update_order_from_request', array($this->gifting, 'save_store_api_order_meta'), 10, 2);
        add_action('woocommerce_admin_order_data_after_billing_address', array($this->gifting, 'render_admin_order_details'), 10, 1);
        add_filter('manage_shop_order_posts_columns', array($this->gifting, 'add_admin_column'));
        add_action('manage_shop_order_posts_custom_column', array($this->gifting, 'render_admin_column'), 10, 2);
        add_filter('woocommerce_shop_order_list_table_columns', array($this->gifting, 'add_admin_column'));
        add_action('woocommerce_shop_order_list_table_custom_column', array($this->gifting, 'render_admin_column'), 10, 2);
    }
}
