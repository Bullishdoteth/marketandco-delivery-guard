<?php

if (!defined('ABSPATH')) {
    exit;
}

final class Marketco_DG_Fees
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

    public function add_fee($cart): void
    {
        if (is_admin() && !wp_doing_ajax()) {
            return;
        }

        if (!$cart instanceof WC_Cart || $cart->is_empty()) {
            return;
        }

        $delivery = $this->state->effective_delivery();

        if (!$delivery['allowed'] || 'guard_disabled' === $delivery['reason']) {
            return;
        }

        $label = $this->label($delivery);
        $cart->add_fee($label, (float) $delivery['fee'], true);
    }

    public function label(array $delivery): string
    {
        $axis = '' !== $delivery['axis_name'] ? $delivery['axis_name'] : __('Pickup', 'market-co-delivery-guard');
        $location = '' !== $delivery['location_name'] ? $delivery['location_name'] : __('Store', 'market-co-delivery-guard');

        return sprintf(
            'Delivery - %s (%s) - %s',
            $axis,
            $location,
            $this->settings->format_fee((float) $delivery['fee'])
        );
    }
}
