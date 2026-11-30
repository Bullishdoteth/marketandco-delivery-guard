<?php

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('WP_Widget')) {
    require_once ABSPATH . 'wp-includes/widgets.php';
}

final class Marketco_DG_Widget extends WP_Widget
{
    public function __construct()
    {
        parent::__construct(
            'marketco_delivery_selector',
            __('Market & Co - Delivery Location', 'market-co-delivery-guard'),
            array('description' => __('Display the Market & Co delivery location selector.', 'market-co-delivery-guard'))
        );

        add_action('init', array($this, 'register_block'), 15);
        add_action('enqueue_block_editor_assets', array($this, 'enqueue_block_editor_assets'));
    }

    public function register(): void
    {
        register_widget($this);
    }

    public function register_block(): void
    {
        if (!function_exists('register_block_type')) {
            return;
        }

        register_block_type('marketco/delivery-selector', array(
            'editor_script' => 'marketco-block-editor',
            'render_callback' => array($this, 'render_block'),
        ));
    }

    public function enqueue_block_editor_assets(): void
    {
        wp_register_script(
            'marketco-block-editor',
            MARKETCO_DG_URL . 'assets/js/block.js',
            array('wp-blocks', 'wp-element', 'wp-server-side-render', 'wp-i18n'),
            MARKETCO_DG_VERSION,
            true
        );
    }

    public function widget($args, $instance): void
    {
        $title = apply_filters('widget_title', $instance['title'] ?? '', $instance, $args['widget_id'] ?? '');

        echo $args['before_widget'];
        if ($title) {
            echo $args['before_title'] . esc_html($title) . $args['after_title'];
        }
        echo $this->render();
        echo $args['after_widget'];
    }

    public function form($instance): void
    {
        $title = (string) ($instance['title'] ?? __('Delivery Location', 'market-co-delivery-guard'));
        echo '<p><label for="' . esc_attr($this->get_field_id('title')) . '">' . esc_html__('Title', 'market-co-delivery-guard') . '</label>';
        echo '<input class="widefat" id="' . esc_attr($this->get_field_id('title')) . '" name="' . esc_attr($this->get_field_name('title')) . '" type="text" value="' . esc_attr($title) . '" /></p>';
    }

    public function update($new_instance, $old_instance): array
    {
        return array('title' => sanitize_text_field($new_instance['title'] ?? ''));
    }

    public function render_block($attributes = array(), $content = ''): string
    {
        return $this->render();
    }

    private function render(): string
    {
        $frontend = Marketco_Delivery_Guard::instance()->frontend();

        return $frontend ? $frontend->render_selector() : '';
    }
}
