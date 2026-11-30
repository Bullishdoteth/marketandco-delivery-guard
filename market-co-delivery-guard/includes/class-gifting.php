<?php

if (!defined('ABSPATH')) {
    exit;
}

final class Marketco_DG_Gifting
{
    private Marketco_DG_Settings $settings;
    private Marketco_DG_Repository $repository;
    private Marketco_DG_State $state;

    public function __construct(Marketco_DG_Settings $settings, Marketco_DG_Repository $repository, Marketco_DG_State $state)
    {
        $this->settings = $settings;
        $this->repository = $repository;
        $this->state = $state;
    }

    public function ajax_set_gifting(): void
    {
        check_ajax_referer('marketco_frontend', 'nonce');

        if (!$this->settings->is_enabled('gifting_enabled')) {
            wp_send_json_error(array('message' => __('Gift orders are disabled.', 'market-co-delivery-guard')), 403);
        }

        $details = array(
            'recipient_name' => sanitize_text_field(wp_unslash($_POST['recipient_name'] ?? '')),
            'recipient_phone' => sanitize_text_field(wp_unslash($_POST['recipient_phone'] ?? '')),
            'recipient_address' => sanitize_textarea_field(wp_unslash($_POST['recipient_address'] ?? '')));
        $location_id = absint($_POST['recipient_location_id'] ?? 0);

        $result = $this->set_gift_data($details, $location_id);

        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()), 400);
        }

        wp_send_json_success($result);
    }

    public function set_gift_data(array $details, int $location_id)
    {
        if (!$this->settings->is_enabled('gifting_enabled')) {
            return new WP_Error('marketco_gifting_disabled', __('Gift orders are disabled.', 'market-co-delivery-guard'), array('status' => 403));
        }

        $details = array(
            'recipient_name' => sanitize_text_field($details['recipient_name'] ?? ''),
            'recipient_phone' => sanitize_text_field($details['recipient_phone'] ?? ''),
            'recipient_address' => sanitize_textarea_field($details['recipient_address'] ?? ''),
        );
        $location = $location_id ? $this->repository->get_location($location_id, true) : null;

        if ('' === $details['recipient_name'] || '' === $details['recipient_phone'] || '' === $details['recipient_address']) {
            return new WP_Error('marketco_gift_details', __('Please complete all recipient details.', 'market-co-delivery-guard'), array('status' => 400));
        }

        if (!$location || empty($location['axis_is_active'])) {
            return new WP_Error('marketco_gift_location', __('Please select a valid recipient delivery area.', 'market-co-delivery-guard'), array('status' => 400));
        }

        $state = $this->state->set_gift_details($details, $location);
        $state['fee_formatted'] = $this->settings->format_fee((float) $location['axis_fee']);

        return array(
            'state' => $state,
            'message' => sprintf(
                __('Gift delivery set to %1$s - %2$s', 'market-co-delivery-guard'),
                $location['name'],
                $state['fee_formatted']
            ),
        );
    }

    public function save_order_meta($order, $data = array()): void
    {
        if (!$order instanceof WC_Order) {
            return;
        }

        $state = $this->state->get_state();
        $delivery = $this->state->effective_delivery();
        $is_gift = !empty($state['gifting']) && 'gifting' === $delivery['reason'];

        $order->update_meta_data('_marketco_is_gift', $is_gift ? 'yes' : 'no');
        $order->update_meta_data('_marketco_delivery_mode', (string) $delivery['mode']);
        $order->update_meta_data('_marketco_delivery_fee', (string) number_format((float) $delivery['fee'], 2, '.', ''));
        $order->update_meta_data('_marketco_delivery_axis', (string) $delivery['axis_name']);
        $order->update_meta_data('_marketco_delivery_zone', (string) ($is_gift ? $state['recipient_location_name'] : $state['location_name']));

        if ($is_gift) {
            $order->update_meta_data('_marketco_recipient_name', (string) $state['recipient_name']);
            $order->update_meta_data('_marketco_recipient_phone', (string) $state['recipient_phone']);
            $order->update_meta_data('_marketco_recipient_address', (string) $state['recipient_address']);
        }
    }

    public function save_store_api_order_meta($order, $request): void
    {
        $this->save_order_meta($order, array());
    }

    public function add_admin_column(array $columns): array
    {
        $columns['marketco_gift'] = __('Delivery', 'market-co-delivery-guard');

        return $columns;
    }

    public function render_admin_column(string $column, $order_or_id = null, $fallback_order = null): void
    {
        if ('marketco_gift' !== $column) {
            return;
        }

        $order = null;

        if ($order_or_id instanceof WC_Order) {
            $order = $order_or_id;
        } elseif (is_numeric($order_or_id)) {
            $order = wc_get_order((int) $order_or_id);
        } elseif ($fallback_order instanceof WC_Order) {
            $order = $fallback_order;
        }

        if (!$order instanceof WC_Order) {
            return;
        }

        if ('yes' === $order->get_meta('_marketco_is_gift')) {
            echo '<span class="marketco-admin-badge">' . esc_html__('GIFT ORDER', 'market-co-delivery-guard') . '</span>';
        } else {
            echo '<span class="marketco-admin-badge marketco-admin-badge--muted">' . esc_html__('DELIVERY', 'market-co-delivery-guard') . '</span>';
        }
    }

    public function render_admin_order_details($order): void
    {
        if (!$order instanceof WC_Order) {
            return;
        }

        $is_gift = 'yes' === $order->get_meta('_marketco_is_gift');
        echo '<div class="marketco-admin-order-box">';

        if ($is_gift) {
            echo '<p><span class="marketco-admin-badge">' . esc_html__('GIFT ORDER', 'market-co-delivery-guard') . '</span></p>';
            echo '<p><strong>' . esc_html__('Recipient name:', 'market-co-delivery-guard') . '</strong> ' . esc_html((string) $order->get_meta('_marketco_recipient_name')) . '</p>';
            echo '<p><strong>' . esc_html__('Recipient phone:', 'market-co-delivery-guard') . '</strong> ' . esc_html((string) $order->get_meta('_marketco_recipient_phone')) . '</p>';
            echo '<p><strong>' . esc_html__('Recipient address:', 'market-co-delivery-guard') . '</strong> ' . esc_html((string) $order->get_meta('_marketco_recipient_address')) . '</p>';
        }

        echo '<p><strong>' . esc_html__('Delivery zone:', 'market-co-delivery-guard') . '</strong> ' . esc_html((string) $order->get_meta('_marketco_delivery_zone')) . '</p>';
        echo '<p><strong>' . esc_html__('Delivery axis:', 'market-co-delivery-guard') . '</strong> ' . esc_html((string) $order->get_meta('_marketco_delivery_axis')) . '</p>';
        echo '<p><strong>' . esc_html__('Delivery fee:', 'market-co-delivery-guard') . '</strong> ' . esc_html($this->settings->format_fee((float) $order->get_meta('_marketco_delivery_fee'))) . '</p>';
        echo '</div>';
    }
}
