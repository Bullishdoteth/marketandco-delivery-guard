<?php

if (!defined('ABSPATH')) {
    exit;
}

final class Marketco_DG_Frontend
{
    private Marketco_DG_Settings $settings;
    private Marketco_DG_Styles $styles;
    private Marketco_DG_Repository $repository;
    private Marketco_DG_State $state;
    private Marketco_DG_Gifting $gifting;
    private Marketco_DG_Fees $fees;
    private int $selector_index = 0;

    public function __construct(
        Marketco_DG_Settings $settings,
        Marketco_DG_Styles $styles,
        Marketco_DG_Repository $repository,
        Marketco_DG_State $state,
        Marketco_DG_Gifting $gifting,
        Marketco_DG_Fees $fees
    ) {
        $this->settings = $settings;
        $this->styles = $styles;
        $this->repository = $repository;
        $this->state = $state;
        $this->gifting = $gifting;
        $this->fees = $fees;

        add_action('wp_footer', array($this, 'render_footer_ui'), 20);
        add_filter('body_class', array($this, 'body_classes'));
        add_filter('woocommerce_product_add_to_cart_text', array($this, 'loop_button_text'), 10, 2);
        add_filter('woocommerce_product_single_add_to_cart_text', array($this, 'single_button_text'), 10, 2);
        add_filter('woocommerce_loop_add_to_cart_args', array($this, 'loop_add_to_cart_args'), 10, 2);
        add_action('init', array($this, 'maybe_hook_header_selector'), 30);
    }

    public function maybe_hook_header_selector(): void
    {
        if ($this->settings->is_enabled('header_hook_enabled') && current_theme_supports('marketco_header_location')) {
            add_action('marketco_header_location', array($this, 'echo_selector'), 20);
        }
    }

    public function register_shortcodes(): void
    {
        add_shortcode('marketco_delivery_selector', function ($atts): string {
            $args = (array) $atts;
            $args['compact'] = true;

            return $this->render_selector($args);
        });
    }

    public function echo_selector(): void
    {
        echo $this->render_selector();
    }

    public function enqueue_assets(): void
    {
        if (is_admin()) {
            return;
        }

        wp_enqueue_style('marketco-frontend', MARKETCO_DG_URL . 'assets/css/frontend.css', array(), MARKETCO_DG_VERSION);
        wp_enqueue_style('marketco-banners', $this->styles->url(), array('marketco-frontend'), $this->styles->version());
        wp_enqueue_script('marketco-frontend', MARKETCO_DG_URL . 'assets/js/frontend.js', array('jquery'), MARKETCO_DG_VERSION, true);

        $delivery = $this->state->effective_delivery();
        $state = $this->state->get_state_for_js();

        wp_localize_script('marketco-frontend', 'marketcoDG', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'restUrl' => esc_url_raw(rest_url('marketco/v1')),
            'nonce' => wp_create_nonce('wp_rest'),
            'ajaxNonce' => wp_create_nonce('marketco_frontend'),
            'state' => $state,
            'allowed' => $delivery['allowed'],
            'reason' => $delivery['reason'],
            'guardEnabled' => $this->settings->is_enabled('guard_enabled'),
            'geoEnabled' => $this->settings->is_enabled('geolocation_enabled'),
            'giftingEnabled' => $this->settings->is_enabled('gifting_enabled'),
            'noticeBannerEnabled' => $this->settings->is_enabled('notice_banner_enabled'),
            'pickupEnabled' => $this->settings->is_enabled('pickup_enabled'),
            'cacheVersion' => (int) $this->settings->get_setting('cache_version', 1),
            'blockedMessage' => (string) $this->settings->get_setting('blocked_message'),
            'giftingExplanation' => (string) $this->settings->get_setting('gifting_explanation'),
            'strings' => array(
                'enableLocation' => __('We need location permission to check delivery areas.', 'market-co-delivery-guard'),
                'checking' => __('Checking your location...', 'market-co-delivery-guard'),
                'selectPrompt' => (string) $this->settings->get_setting('prompt_message'),
                'allowLocation' => (string) $this->settings->get_setting('allow_button_text'),
                'chooseManually' => (string) $this->settings->get_setting('manual_button_text'),
                'selectLocation' => __('Select Delivery Location to Shop', 'market-co-delivery-guard'),
                'addToCart' => __('Add to cart', 'woocommerce'),
                'selectOptions' => __('Select options', 'woocommerce'),
                'denied' => __('Location permission was not granted. Please choose your area manually.', 'market-co-delivery-guard'),
                'locationUnavailable' => __('We could not detect your location. Please choose your area manually.', 'market-co-delivery-guard'),
                'insecureContext' => __('Location detection requires HTTPS. Please choose your area manually.', 'market-co-delivery-guard'),
                'selectArea' => __('Select Delivery Area', 'market-co-delivery-guard'),
                'giftSelected' => __('Gift recipient saved. You can continue shopping.', 'market-co-delivery-guard'),
                'pickupSelected' => __('Pickup selected. You can continue shopping.', 'market-co-delivery-guard'),
                'pickupCleared' => __('Pickup removed.', 'market-co-delivery-guard'),
            ),
        ));
    }

    public function prevent_page_cache(): void
    {
        if (is_cart() || is_checkout()) {
            if (!defined('DONOTCACHEPAGE')) {
                define('DONOTCACHEPAGE', true);
            }
            if (function_exists('wc_no_cache_headers')) {
                wc_no_cache_headers();
            }
        }
    }

    public function render_checkout_delivery_summary(): void
    {
        if (!$this->settings->is_enabled('guard_enabled')) {
            return;
        }

        $delivery = $this->state->effective_delivery();
        if (empty($delivery['allowed']) || 'guard_disabled' === $delivery['reason']) {
            return;
        }

        if ('pickup' === $delivery['mode']) {
            $title = __('Pickup', 'market-co-delivery-guard');
        } elseif ('gifting' === $delivery['mode']) {
            $title = __('Gift delivery to', 'market-co-delivery-guard');
        } else {
            $title = __('Deliver to', 'market-co-delivery-guard');
        }

        $location = '' !== $delivery['location_name'] ? $delivery['location_name'] : __('Store', 'market-co-delivery-guard');
        $axis = '' !== $delivery['axis_name'] ? $delivery['axis_name'] : '';

        echo '<div class="marketco-checkout-summary">';
        echo '<strong>' . esc_html($title) . ':</strong> ' . esc_html($location);
        if ('' !== $axis) {
            echo ' (' . esc_html($axis) . ')';
        }
        echo ' &mdash; ' . esc_html__('Delivery fee', 'market-co-delivery-guard') . ': ' . esc_html($this->settings->format_fee((float) $delivery['fee']));
        echo '</div>';
    }

    public function render_selector(array $args = array()): string
    {
        $this->selector_index++;
        $id = 'marketco-selector-' . $this->selector_index;
        $state = $this->state->get_state();
        $axes = $this->repository->get_active_axes();
        $locations = $this->repository->get_locations(array('active' => 1));
        $selected = (int) $state['location_id'];
        $compact = !empty($args['compact']);

        $html = '<div class="marketco-selector' . ($compact ? ' marketco-selector--compact' : '') . '" id="' . esc_attr($id) . '" data-marketco-selector>';

        if (!$compact) {
            $html .= '<span class="marketco-selector-pin" aria-hidden="true">📍</span>';
        }

        $html .= '<span class="marketco-selector-label">' . esc_html__('Deliver to:', 'market-co-delivery-guard') . '</span>';

        if (!$compact) {
            $html .= '<input type="search" class="marketco-location-search" aria-label="' . esc_attr__('Search delivery areas', 'market-co-delivery-guard') . '" placeholder="' . esc_attr__('Search area', 'market-co-delivery-guard') . '" />';
        }

        $html .= '<select class="marketco-location-select" name="marketco_location_id" aria-label="' . esc_attr__('Delivery location', 'market-co-delivery-guard') . '">';
        $html .= '<option value="0">' . esc_html__('Select Delivery Area', 'market-co-delivery-guard') . '</option>';

        foreach ($axes as $axis) {
            if (empty($axis['is_active'])) {
                continue;
            }
            $html .= '<optgroup label="' . esc_attr($axis['name'] . ' - ' . $this->settings->format_fee((float) $axis['fee'])) . '">';
            foreach ($locations as $location) {
                if ((int) $location['axis_id'] !== (int) $axis['id'] || empty($location['axis_is_active'])) {
                    continue;
                }
                $html .= '<option value="' . esc_attr((string) $location['id']) . '" ' . selected($selected, (int) $location['id'], false) . '>' . esc_html($location['name']) . '</option>';
            }
            $html .= '</optgroup>';
        }

        $html .= '</select>';

        if (!$compact) {
            if ($this->settings->is_enabled('geolocation_enabled')) {
                $html .= '<button type="button" class="marketco-use-location">' . esc_html__('Use My Location', 'market-co-delivery-guard') . '</button>';
            }

            if ($this->settings->is_enabled('gifting_enabled')) {
                $html .= '<button type="button" class="marketco-gifting-link" data-marketco-open-gifting>' . esc_html__('Gifting?', 'market-co-delivery-guard') . '</button>';
            }

            $html .= '<span class="marketco-selector-status" data-marketco-status>';
            if ($state['in_zone']) {
                $html .= esc_html($state['location_name'] . ' - ' . $this->settings->format_fee((float) $state['fee']));
            } elseif ($state['has_selection'] && false === $state['in_zone']) {
                $html .= esc_html__('Outside delivery areas', 'market-co-delivery-guard');
            } elseif ('gifting' === $this->state->effective_delivery()['reason']) {
                $html .= esc_html__('Gift delivery', 'market-co-delivery-guard');
            } else {
                $html .= esc_html__('No area selected', 'market-co-delivery-guard');
            }
            $html .= '</span>';
        }

        $html .= '</div>';

        return $html;
    }

    public function render_footer_ui(): void
    {
        if (is_admin()) {
            return;
        }

        $placement = (string) $this->settings->get_setting('banner_placement', 'bottom-right');
        $placement_class = 'marketco-placement-' . sanitize_html_class($placement);

        echo '<div class="marketco-toast" id="marketco-toast" role="status" aria-live="polite" hidden></div>';

        echo '<div class="marketco-manual-selector" id="marketco-manual-selector" hidden>';
        echo '<p>' . esc_html((string) $this->settings->get_setting('manual_selector_title')) . '</p>';
        echo $this->render_selector();
        echo '</div>';

        if ($this->settings->is_enabled('geolocation_enabled')) {
            echo '<div class="marketco-geo-prompt ' . esc_attr($placement_class) . '" id="marketco-geo-prompt" role="dialog" aria-modal="false" aria-labelledby="marketco-geo-title" hidden>';
            echo '<button type="button" class="marketco-banner-close" data-marketco-dismiss="geo-prompt" aria-label="' . esc_attr__('Dismiss', 'market-co-delivery-guard') . '">×</button>';
            echo '<h2 id="marketco-geo-title">' . esc_html((string) $this->settings->get_setting('prompt_title')) . '</h2>';
            echo '<p>' . esc_html((string) $this->settings->get_setting('prompt_message')) . '</p>';
            echo '<div class="marketco-prompt-actions">';
            echo '<button type="button" class="button button-primary marketco-prompt-allow">' . esc_html((string) $this->settings->get_setting('allow_button_text')) . '</button>';
            echo '<button type="button" class="button marketco-prompt-manual">' . esc_html((string) $this->settings->get_setting('manual_button_text')) . '</button>';
            if ($this->settings->is_enabled('gifting_enabled')) {
                echo '<button type="button" class="button marketco-gifting-link" data-marketco-open-gifting>' . esc_html((string) $this->settings->get_setting('gift_button_text')) . '</button>';
            }
            echo '</div></div>';
        }

        if ($this->settings->is_enabled('notice_banner_enabled')) {
            echo '<div class="marketco-blocked-notice ' . esc_attr($placement_class) . '" id="marketco-blocked-notice" role="status" hidden>';
            echo '<button type="button" class="marketco-banner-close" data-marketco-dismiss="blocked-notice" aria-label="' . esc_attr__('Dismiss', 'market-co-delivery-guard') . '">×</button>';
            echo '<p class="marketco-blocked-message">' . esc_html((string) $this->settings->get_setting('blocked_message')) . '</p>';

            if ($this->settings->is_enabled('gifting_enabled')) {
                echo '<p>' . esc_html((string) $this->settings->get_setting('gifting_explanation')) . '</p>';
                echo '<label class="marketco-gift-toggle"><input type="checkbox" class="marketco-gift-toggle-checkbox" value="1" /> ';
                echo esc_html((string) $this->settings->get_setting('gift_toggle_text')) . '</label>';
                $this->render_gift_form('marketco-panel-gift');
            }

            if ($this->settings->is_enabled('pickup_enabled')) {
                echo '<label class="marketco-pickup-toggle"><input type="checkbox" class="marketco-pickup-checkbox" value="1" /> ';
                echo esc_html(sprintf(__('Pick up instead at %s', 'market-co-delivery-guard'), (string) $this->settings->get_setting('pickup_address'))) . '</label>';
            }

            echo '</div>';
        }

        if ($this->settings->is_enabled('gifting_enabled')) {
            echo '<div class="marketco-modal" id="marketco-gift-modal" role="dialog" aria-modal="true" aria-labelledby="marketco-gift-modal-title" hidden>';
            echo '<div class="marketco-modal-card">';
            echo '<button type="button" class="marketco-modal-close" aria-label="' . esc_attr__('Close', 'market-co-delivery-guard') . '">×</button>';
            echo '<h2 id="marketco-gift-modal-title">' . esc_html((string) $this->settings->get_setting('gift_modal_title')) . '</h2>';
            echo '<p>' . esc_html((string) $this->settings->get_setting('gifting_explanation')) . '</p>';
            $this->render_gift_form('marketco-modal-gift');
            echo '</div></div>';
        }
    }

    public function body_classes(array $classes): array
    {
        if (is_admin()) {
            return $classes;
        }

        $delivery = $this->state->effective_delivery();
        $state = $this->state->get_state();

        if (!$delivery['allowed'] && $this->settings->is_enabled('guard_enabled')) {
            $classes[] = 'marketco-blocked';
        }

        if ($state['has_selection'] && false === $state['in_zone'] && !$state['gifting'] && empty($state['pickup'])) {
            $classes[] = 'marketco-outside';
        }

        if (!$state['has_selection'] && $this->settings->is_enabled('guard_enabled')) {
            $classes[] = 'marketco-no-location';
        }

        return $classes;
    }

    public function loop_button_text($text, $product = null)
    {
        return $text;
    }

    public function single_button_text($text, $product = null)
    {
        return $text;
    }

    public function loop_add_to_cart_args($args, $product = null)
    {
        if ($this->state->effective_delivery()['allowed']) {
            return $args;
        }

        $class = isset($args['class']) ? (string) $args['class'] : 'button';
        if (!str_contains($class, 'marketco-add-to-cart-disabled')) {
            $class .= ' marketco-add-to-cart-disabled';
        }
        $args['class'] = trim($class);
        $args['attributes'] = isset($args['attributes']) && is_array($args['attributes']) ? $args['attributes'] : array();
        $args['attributes']['aria-disabled'] = 'true';

        return $args;
    }

    public function validate_add_to_cart($passed, $product_id, $variation_id = 0)
    {
        if ($this->is_blocked()) {
            wc_add_notice($this->blocked_message(), 'error');
            return false;
        }

        return $passed;
    }

    public function validate_checkout(): void
    {
        if ($this->is_blocked()) {
            wc_add_notice($this->blocked_message(), 'error');
        }
    }

    public function validate_checkout_after($fields, $errors): void
    {
        if ($this->is_blocked() && is_object($errors) && method_exists($errors, 'add')) {
            $errors->add('marketco_delivery_guard', $this->blocked_message());
        }
    }

    public function ajax_set_pickup(): void
    {
        check_ajax_referer('marketco_frontend', 'nonce');

        if (!$this->settings->is_enabled('pickup_enabled')) {
            wp_send_json_error(array('message' => __('Pickup is disabled.', 'market-co-delivery-guard')), 403);
        }

        $state = $this->state->set_pickup(!empty($_POST['pickup']));
        $state['fee_formatted'] = $this->settings->format_fee((float) $this->settings->get_setting('pickup_fee', 0));

        wp_send_json_success(array(
            'state' => $state,
            'message' => !empty($_POST['pickup']) ? $this->strings('pickupSelected') : $this->strings('pickupCleared'),
        ));
    }

    private function is_blocked(): bool
    {
        if (!$this->settings->is_enabled('guard_enabled')) {
            return false;
        }

        return !$this->state->effective_delivery()['allowed'];
    }

    private function blocked_message(): string
    {
        $state = $this->state->get_state();

        if (!$state['has_selection']) {
            return __('Please select a delivery location before adding items to your cart.', 'market-co-delivery-guard');
        }

        return (string) $this->settings->get_setting('blocked_message');
    }

    private function strings(string $key): string
    {
        $strings = array(
            'selectPrompt' => 'Market & Co delivers to select Lagos areas. Allow location to check if we deliver to you?',
            'allowLocation' => 'Allow Location',
            'chooseManually' => 'Choose Manually',
            'pickupSelected' => 'Pickup selected. You can continue shopping.',
            'pickupCleared' => 'Pickup removed.',
        );

        return (string) ($strings[$key] ?? '');
    }

    private function render_gift_form(string $prefix): void
    {
        $axes = $this->repository->get_active_axes();
        $locations = $this->repository->get_locations(array('active' => 1));

        echo '<form class="marketco-gift-form" data-marketco-gift-form hidden>';
        echo '<p><label>' . esc_html__('Recipient name', 'market-co-delivery-guard') . '<br />';
        echo '<input type="text" name="recipient_name" id="' . esc_attr($prefix . '-name') . '" required /></label></p>';
        echo '<p><label>' . esc_html__('Recipient phone', 'market-co-delivery-guard') . '<br />';
        echo '<input type="tel" name="recipient_phone" id="' . esc_attr($prefix . '-phone') . '" required /></label></p>';
        echo '<p><label>' . esc_html__('Recipient full address', 'market-co-delivery-guard') . '<br />';
        echo '<textarea name="recipient_address" id="' . esc_attr($prefix . '-address') . '" rows="3" required></textarea></label></p>';
        echo '<p><label>' . esc_html__('Recipient delivery area', 'market-co-delivery-guard') . '<br />';
        echo '<select name="recipient_location_id" id="' . esc_attr($prefix . '-location') . '" class="marketco-recipient-select" required>';
        echo '<option value="0">' . esc_html__('Select Delivery Area', 'market-co-delivery-guard') . '</option>';

        foreach ($axes as $axis) {
            if (empty($axis['is_active'])) {
                continue;
            }
            echo '<optgroup label="' . esc_attr($axis['name'] . ' - ' . $this->settings->format_fee((float) $axis['fee'])) . '">';
            foreach ($locations as $location) {
                if ((int) $location['axis_id'] !== (int) $axis['id'] || empty($location['axis_is_active'])) {
                    continue;
                }
                echo '<option value="' . esc_attr((string) $location['id']) . '">' . esc_html($location['name']) . '</option>';
            }
            echo '</optgroup>';
        }

        echo '</select></label></p>';
        echo '<button type="submit" class="button button-primary">' . esc_html__('Save Gift Details', 'market-co-delivery-guard') . '</button>';
        echo '</form>';
    }
}
