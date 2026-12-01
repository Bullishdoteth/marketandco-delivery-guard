<?php

if (!defined('ABSPATH')) {
    exit;
}

final class Marketco_DG_Settings
{
    private array $settings;

    public function __construct()
    {
        $this->settings = $this->merge_defaults(get_option(MARKETCO_DG_OPTION, array()));
    }

    public function defaults(): array
    {
        return array(
            'guard_enabled' => 1,
            'geolocation_enabled' => 1,
            'gifting_enabled' => 1,
            'notice_banner_enabled' => 1,
            'blocked_message' => "We don't deliver to your location yet. You can still order as a gift for someone in our delivery areas.",
            'gifting_explanation' => 'Shopping from outside our delivery areas? You can place a gift order for someone in one of our delivery locations.',
            'pickup_enabled' => 1,
            'pickup_address' => 'Market & Co Store, Lagos, Nigeria',
            'pickup_fee' => 0,
            'header_hook_enabled' => 1,
            'cleanup_on_uninstall' => 0,
            'cache_version' => 1,
            'prompt_title' => 'Check delivery area',
            'prompt_message' => 'Market & Co delivers to select Lagos areas. Allow location to check if we deliver to you?',
            'allow_button_text' => 'Allow Location',
            'manual_button_text' => 'Choose Manually',
            'gift_button_text' => 'Gifting?',
            'gift_toggle_text' => 'This order is a gift for someone in your delivery area',
            'manual_selector_title' => 'Choose your delivery area:',
            'gift_modal_title' => 'Send a gift',
            'banner_bg_color' => '#FFFFFF',
            'banner_text_color' => '#003A25',
            'banner_border_color' => '#D9E4DC',
            'banner_accent_color' => '#003A25',
            'banner_button_bg_color' => '#003A25',
            'banner_button_text_color' => '#FFFFFF',
            'banner_secondary_button_bg_color' => '#FFFFFF',
            'banner_secondary_button_text_color' => '#003A25',
            'banner_toast_bg_color' => '#003A25',
            'banner_toast_text_color' => '#FFFFFF',
            'banner_error_color' => '#A4262C',
            'banner_font_family' => 'system',
            'banner_font_size' => 15,
            'banner_heading_font_size' => 20,
            'banner_font_weight' => 600,
            'banner_line_height' => 1.5,
            'banner_border_radius' => 12,
            'banner_padding' => 20,
            'banner_width' => 420,
            'banner_alignment' => 'left',
            'banner_placement' => 'bottom-right',
            'banner_shadow' => 1,
            'style_version' => 1,
        );
    }

    public function maybe_migrate(): void
    {
        $stored = get_option(MARKETCO_DG_OPTION, array());
        $merged = $this->merge_defaults($stored);
        $this->settings = $merged;

        if (!is_array($stored) || $stored !== $merged) {
            update_option(MARKETCO_DG_OPTION, $merged, false);
        }
    }

    public function get(): array
    {
        return $this->settings;
    }

    public function get_setting(string $key, $default = null)
    {
        return $this->settings[$key] ?? $default;
    }

    public function is_enabled(string $key): bool
    {
        return !empty($this->settings[$key]);
    }

    public function update(array $raw): array
    {
        $previous = $this->settings;
        $this->settings = $this->sanitize(array_merge($this->settings, $raw));

        if ($this->style_signature($previous) !== $this->style_signature($this->settings)) {
            $this->settings['style_version'] = ((int) ($previous['style_version'] ?? 1)) + 1;
        }

        update_option(MARKETCO_DG_OPTION, $this->settings, false);
        do_action('marketco_delivery_settings_updated', $this->settings, $previous);

        return $this->settings;
    }

    public function sanitize(array $raw): array
    {
        $defaults = $this->defaults();
        $settings = array();

        foreach ($defaults as $key => $default) {
            if (!array_key_exists($key, $raw)) {
                $settings[$key] = $default;
                continue;
            }

            $value = $raw[$key];

            switch ($key) {
                case 'blocked_message':
                case 'gifting_explanation':
                case 'prompt_message':
                case 'gift_toggle_text':
                    $settings[$key] = sanitize_textarea_field((string) $value);
                    break;

                case 'pickup_address':
                case 'prompt_title':
                case 'allow_button_text':
                case 'manual_button_text':
                case 'gift_button_text':
                case 'manual_selector_title':
                case 'gift_modal_title':
                    $settings[$key] = sanitize_text_field((string) $value);
                    if ('' === $settings[$key]) {
                        $settings[$key] = $default;
                    }
                    break;

                case 'pickup_fee':
                    $settings[$key] = max(0, (float) $value);
                    break;

                case 'cache_version':
                case 'style_version':
                    $settings[$key] = max(1, absint($value));
                    break;

                case 'banner_bg_color':
                case 'banner_text_color':
                case 'banner_border_color':
                case 'banner_accent_color':
                case 'banner_button_bg_color':
                case 'banner_button_text_color':
                case 'banner_secondary_button_bg_color':
                case 'banner_secondary_button_text_color':
                case 'banner_toast_bg_color':
                case 'banner_toast_text_color':
                case 'banner_error_color':
                    $settings[$key] = sanitize_hex_color((string) $value) ?: $default;
                    break;

                case 'banner_font_family':
                    $settings[$key] = $this->one_of(array('system', 'georgia', 'arial', 'verdana', 'trebuchet', 'mono'), (string) $value, $default);
                    break;

                case 'banner_font_weight':
                    $settings[$key] = in_array(absint($value), array(400, 500, 600, 700), true) ? absint($value) : $default;
                    break;

                case 'banner_alignment':
                    $settings[$key] = $this->one_of(array('left', 'center', 'right'), (string) $value, $default);
                    break;

                case 'banner_placement':
                    $settings[$key] = $this->one_of(array('bottom-left', 'bottom-right', 'center'), (string) $value, $default);
                    break;

                case 'banner_font_size':
                    $settings[$key] = $this->bounded_number($value, 10, 32, $default);
                    break;

                case 'banner_heading_font_size':
                    $settings[$key] = $this->bounded_number($value, 14, 40, $default);
                    break;

                case 'banner_border_radius':
                    $settings[$key] = $this->bounded_number($value, 0, 40, $default);
                    break;

                case 'banner_padding':
                    $settings[$key] = $this->bounded_number($value, 8, 48, $default);
                    break;

                case 'banner_width':
                    $settings[$key] = $this->bounded_number($value, 280, 720, $default);
                    break;

                case 'banner_line_height':
                    $settings[$key] = min(2.2, max(1, (float) $value));
                    if ($settings[$key] <= 0) {
                        $settings[$key] = $default;
                    }
                    break;

                default:
                    $settings[$key] = !empty($value) ? 1 : 0;
                    break;
            }
        }

        if ('' === trim((string) $settings['blocked_message'])) {
            $settings['blocked_message'] = $defaults['blocked_message'];
        }

        if ('' === trim((string) $settings['gifting_explanation'])) {
            $settings['gifting_explanation'] = $defaults['gifting_explanation'];
        }

        foreach (array('prompt_message', 'gift_toggle_text') as $key) {
            if ('' === trim((string) $settings[$key])) {
                $settings[$key] = $defaults[$key];
            }
        }

        return $settings;
    }

    public function clear_visitor_cache(): void
    {
        $this->settings['cache_version'] = ((int) ($this->settings['cache_version'] ?? 1)) + 1;
        update_option(MARKETCO_DG_OPTION, $this->settings, false);
    }

    public function format_fee(float $fee): string
    {
        return '₦' . number_format($fee, 0);
    }

    private function style_signature(array $settings): string
    {
        $keys = array(
            'banner_bg_color', 'banner_text_color', 'banner_border_color', 'banner_accent_color',
            'banner_button_bg_color', 'banner_button_text_color', 'banner_secondary_button_bg_color',
            'banner_secondary_button_text_color', 'banner_toast_bg_color', 'banner_toast_text_color',
            'banner_error_color', 'banner_font_family', 'banner_font_size', 'banner_heading_font_size',
            'banner_font_weight', 'banner_line_height', 'banner_border_radius', 'banner_padding',
            'banner_width', 'banner_alignment', 'banner_placement', 'banner_shadow',
        );
        $values = array();

        foreach ($keys as $key) {
            $values[$key] = $settings[$key] ?? null;
        }

        return wp_json_encode($values);
    }

    private function one_of(array $allowed, string $value, $default)
    {
        return in_array($value, $allowed, true) ? $value : $default;
    }

    private function bounded_number($value, float $min, float $max, $default): float
    {
        $number = (float) $value;
        if ($number <= 0) {
            return (float) $default;
        }

        return min($max, max($min, $number));
    }

    private function merge_defaults($stored): array
    {
        if (!is_array($stored)) {
            return $this->defaults();
        }

        return array_merge($this->defaults(), $stored);
    }
}
