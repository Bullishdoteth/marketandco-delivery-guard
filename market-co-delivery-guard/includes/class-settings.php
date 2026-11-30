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
            'blocked_message' => "We don't deliver to your location yet. You can still order as a gift for someone in our delivery areas.",
            'gifting_explanation' => 'Shopping from outside our delivery areas? You can place a gift order for someone in one of our delivery locations.',
            'pickup_enabled' => 1,
            'pickup_address' => 'Market & Co Store, Lagos, Nigeria',
            'pickup_fee' => 0,
            'header_hook_enabled' => 1,
            'cleanup_on_uninstall' => 0,
            'cache_version' => 1,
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
        $this->settings = $this->sanitize(array_merge($this->settings, $raw));
        update_option(MARKETCO_DG_OPTION, $this->settings, false);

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
                    $settings[$key] = sanitize_textarea_field((string) $value);
                    break;

                case 'pickup_address':
                    $settings[$key] = sanitize_text_field((string) $value);
                    break;

                case 'pickup_fee':
                    $settings[$key] = max(0, (float) $value);
                    break;

                case 'cache_version':
                    $settings[$key] = max(1, absint($value));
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

    private function merge_defaults($stored): array
    {
        if (!is_array($stored)) {
            return $this->defaults();
        }

        return array_merge($this->defaults(), $stored);
    }
}
