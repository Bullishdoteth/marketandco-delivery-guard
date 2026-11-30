<?php

if (!defined('ABSPATH')) {
    exit;
}

final class Marketco_DG_State
{
    private Marketco_DG_Settings $settings;
    private Marketco_DG_Repository $repository;
    private ?array $cached_state = null;

    public function __construct(Marketco_DG_Settings $settings, Marketco_DG_Repository $repository)
    {
        $this->settings = $settings;
        $this->repository = $repository;
    }

    public function maybe_restore_session(): void
    {
        if (!function_exists('WC') || !WC()->session) {
            return;
        }

        $stored = WC()->session->get(MARKETCO_DG_SESSION_KEY);
        if ($this->is_meaningful_state($stored)) {
            return;
        }

        $cookie_state = $this->read_cookie();
        if (!$this->is_meaningful_state($cookie_state)) {
            return;
        }

        WC()->session->set_customer_session_cookie(true);
        WC()->session->set(MARKETCO_DG_SESSION_KEY, $cookie_state);
        $this->cached_state = null;
    }

    public function get_state(): array
    {
        if (null !== $this->cached_state) {
            return $this->cached_state;
        }

        $raw = null;

        if (function_exists('WC') && WC()->session) {
            $raw = WC()->session->get(MARKETCO_DG_SESSION_KEY);
        }

        if (!$this->is_meaningful_state($raw)) {
            $raw = $this->read_php_session();
        }

        if (!$this->is_meaningful_state($raw)) {
            $raw = $this->read_cookie();
        }

        $this->cached_state = $this->normalize(is_array($raw) ? $raw : array());

        return $this->cached_state;
    }

    public function get_state_for_js(): array
    {
        $state = $this->get_state();
        $state['fee_formatted'] = $state['fee'] > 0 ? $this->settings->format_fee((float) $state['fee']) : '';

        return $state;
    }

    public function set_from_location(array $location, bool $as_recipient = false): array
    {
        $state = $this->get_state();

        if ($as_recipient) {
            $state['gifting'] = true;
            $state['recipient_location_id'] = (int) $location['id'];
            $state['recipient_location_name'] = (string) $location['name'];
            $state['recipient_axis_id'] = (int) $location['axis_id'];
            $state['recipient_axis_name'] = (string) $location['axis_name'];
        } else {
            $state['has_selection'] = true;
            $state['in_zone'] = true;
            $state['location_id'] = (int) $location['id'];
            $state['location_name'] = (string) $location['name'];
            $state['axis_id'] = (int) $location['axis_id'];
            $state['axis_name'] = (string) $location['axis_name'];
            $state['fee'] = (float) ($location['axis_fee'] ?? 0);
            $state['gifting'] = false;
            $state['recipient_location_id'] = 0;
            $state['pickup'] = false;
        }

        $state['checked_at'] = time();

        return $this->set_state($state);
    }

    public function set_outside(): array
    {
        $state = $this->get_state();
        $state['has_selection'] = true;
        $state['in_zone'] = false;
        $state['location_id'] = 0;
        $state['location_name'] = '';
        $state['axis_id'] = 0;
        $state['axis_name'] = '';
        $state['fee'] = 0;
        $state['pickup'] = false;
        $state['checked_at'] = time();

        return $this->set_state($state);
    }

    public function set_pickup(bool $enabled): array
    {
        $state = $this->get_state();
        $state['pickup'] = $enabled;
        $state['checked_at'] = time();

        return $this->set_state($state);
    }

    public function set_gift_details(array $details, array $location): array
    {
        $state = $this->get_state();
        $state['gifting'] = true;
        $state['recipient_location_id'] = (int) $location['id'];
        $state['recipient_location_name'] = (string) $location['name'];
        $state['recipient_axis_id'] = (int) $location['axis_id'];
        $state['recipient_axis_name'] = (string) $location['axis_name'];
        $state['recipient_name'] = sanitize_text_field($details['recipient_name'] ?? '');
        $state['recipient_phone'] = sanitize_text_field($details['recipient_phone'] ?? '');
        $state['recipient_address'] = sanitize_textarea_field($details['recipient_address'] ?? '');
        $state['checked_at'] = time();

        return $this->set_state($state);
    }

    public function clear(): array
    {
        $this->cached_state = $this->normalize(array());

        if (function_exists('WC') && WC()->session) {
            WC()->session->set(MARKETCO_DG_SESSION_KEY, $this->cached_state);
        }

        $this->write_php_session($this->cached_state);
        $this->write_cookie($this->cached_state);

        return $this->cached_state;
    }

    public function set_state(array $state): array
    {
        $state = $this->normalize($state);
        $this->cached_state = $state;

        if (function_exists('WC') && WC()->session) {
            WC()->session->set_customer_session_cookie(true);
            WC()->session->set(MARKETCO_DG_SESSION_KEY, $state);
        }

        $this->write_php_session($state);
        $this->write_cookie($state);

        return $state;
    }

    public function ajax_set_location(): void
    {
        check_ajax_referer('marketco_frontend', 'nonce');

        $location_id = absint($_POST['location_id'] ?? 0);
        $location = $location_id ? $this->repository->get_location($location_id, true) : null;

        if (!$location || empty($location['axis_is_active'])) {
            wp_send_json_error(array('message' => __('That delivery location is no longer available.', 'market-co-delivery-guard')), 400);
        }

        $state = $this->set_from_location($location);
        $state['fee_formatted'] = $this->settings->format_fee((float) $state['fee']);

        wp_send_json_success(array(
            'state' => $state,
            'message' => sprintf(
                __('Great! We deliver to %1$s - %2$s', 'market-co-delivery-guard'),
                $state['location_name'],
                $state['fee_formatted']
            ),
        ));
    }

    public function ajax_clear_location(): void
    {
        check_ajax_referer('marketco_frontend', 'nonce');
        wp_send_json_success(array('state' => $this->clear()));
    }

    public function clear_gift(): array
    {
        $state = $this->get_state();
        $state['gifting'] = false;
        $state['recipient_location_id'] = 0;
        $state['recipient_location_name'] = '';
        $state['recipient_axis_id'] = 0;
        $state['recipient_axis_name'] = '';
        $state['recipient_name'] = '';
        $state['recipient_phone'] = '';
        $state['recipient_address'] = '';

        return $this->set_state($state);
    }

    public function ajax_clear_gift(): void
    {
        check_ajax_referer('marketco_frontend', 'nonce');
        wp_send_json_success(array('state' => $this->clear_gift()));
    }

    public function normalize(array $raw): array
    {
        $state = array(
            'has_selection' => !empty($raw['has_selection']),
            'in_zone' => isset($raw['in_zone']) ? (bool) $raw['in_zone'] : null,
            'location_id' => absint($raw['location_id'] ?? 0),
            'location_name' => sanitize_text_field($raw['location_name'] ?? ''),
            'axis_id' => absint($raw['axis_id'] ?? 0),
            'axis_name' => sanitize_text_field($raw['axis_name'] ?? ''),
            'fee' => max(0, (float) ($raw['fee'] ?? 0)),
            'gifting' => !empty($raw['gifting']),
            'recipient_location_id' => absint($raw['recipient_location_id'] ?? 0),
            'recipient_location_name' => sanitize_text_field($raw['recipient_location_name'] ?? ''),
            'recipient_axis_id' => absint($raw['recipient_axis_id'] ?? 0),
            'recipient_axis_name' => sanitize_text_field($raw['recipient_axis_name'] ?? ''),
            'recipient_name' => sanitize_text_field($raw['recipient_name'] ?? ''),
            'recipient_phone' => sanitize_text_field($raw['recipient_phone'] ?? ''),
            'recipient_address' => sanitize_textarea_field($raw['recipient_address'] ?? ''),
            'pickup' => !empty($raw['pickup']),
            'checked_at' => absint($raw['checked_at'] ?? 0),
        );

        if ($state['location_id']) {
            $location = $this->repository->get_location($state['location_id'], true);
            if (!$location || empty($location['axis_is_active'])) {
                $state['has_selection'] = true;
                $state['in_zone'] = false;
                $state['location_id'] = 0;
                $state['location_name'] = '';
                $state['axis_id'] = 0;
                $state['axis_name'] = '';
                $state['fee'] = 0;
            } else {
                $state['in_zone'] = true;
                $state['location_name'] = $location['name'];
                $state['axis_id'] = (int) $location['axis_id'];
                $state['axis_name'] = (string) $location['axis_name'];
                $state['fee'] = (float) $location['axis_fee'];
            }
        }

        if ($state['recipient_location_id']) {
            $recipient = $this->repository->get_location($state['recipient_location_id'], true);
            if (!$recipient || empty($recipient['axis_is_active'])) {
                $state['gifting'] = false;
                $state['recipient_location_id'] = 0;
                $state['recipient_location_name'] = '';
                $state['recipient_axis_id'] = 0;
                $state['recipient_axis_name'] = '';
            } else {
                $state['recipient_location_name'] = $recipient['name'];
                $state['recipient_axis_id'] = (int) $recipient['axis_id'];
                $state['recipient_axis_name'] = (string) $recipient['axis_name'];
            }
        }

        if ($state['gifting'] && !$state['recipient_location_id']) {
            $state['gifting'] = false;
        }

        return $state;
    }

    public function effective_delivery(): array
    {
        $state = $this->get_state();
        $guard_disabled = !$this->settings->is_enabled('guard_enabled');
        $result = array(
            'allowed' => $guard_disabled,
            'reason' => $guard_disabled ? 'guard_disabled' : 'no_selection',
            'fee' => 0.0,
            'axis_id' => 0,
            'axis_name' => '',
            'location_name' => '',
            'mode' => 'none',
        );

        if ($this->settings->is_enabled('pickup_enabled') && $state['pickup']) {
            $result['allowed'] = true;
            $result['reason'] = 'pickup';
            $result['fee'] = (float) $this->settings->get_setting('pickup_fee', 0);
            $result['mode'] = 'pickup';
            $result['location_name'] = (string) $this->settings->get_setting('pickup_address', '');
            return $result;
        }

        if ($state['gifting'] && $state['recipient_location_id']) {
            $recipient = $this->repository->get_location($state['recipient_location_id'], true);
            if ($recipient && !empty($recipient['axis_is_active'])) {
                $result['allowed'] = true;
                $result['reason'] = 'gifting';
                $result['fee'] = (float) $recipient['axis_fee'];
                $result['axis_id'] = (int) $recipient['axis_id'];
                $result['axis_name'] = (string) $recipient['axis_name'];
                $result['location_name'] = (string) $recipient['name'];
                $result['mode'] = 'gifting';
                return $result;
            }
        }

        if (!empty($state['in_zone']) && $state['location_id']) {
            $location = $this->repository->get_location($state['location_id'], true);
            if ($location && !empty($location['axis_is_active'])) {
                $result['allowed'] = true;
                $result['reason'] = 'delivery';
                $result['fee'] = (float) $location['axis_fee'];
                $result['axis_id'] = (int) $location['axis_id'];
                $result['axis_name'] = (string) $location['axis_name'];
                $result['location_name'] = (string) $location['name'];
                $result['mode'] = 'delivery';
            }
            return $result;
        }

        if ($state['has_selection'] && false === $state['in_zone']) {
            $result['reason'] = 'outside';
        }

        return $result;
    }

    private function is_meaningful_state($state): bool
    {
        if (!is_array($state)) {
            return false;
        }

        return !empty($state['has_selection'])
            || !empty($state['location_id'])
            || !empty($state['gifting'])
            || !empty($state['recipient_location_id'])
            || !empty($state['pickup']);
    }

    private function read_cookie(): ?array
    {
        $value = isset($_COOKIE[MARKETCO_DG_COOKIE]) ? (string) $_COOKIE[MARKETCO_DG_COOKIE] : '';
        if ('' === $value || !str_contains($value, '.')) {
            return null;
        }

        [$payload, $signature] = explode('.', $value, 2);
        $expected = hash_hmac('sha256', $payload, wp_hash('marketco-delivery-guard-cookie'));

        if (!hash_equals($expected, $signature)) {
            return null;
        }

        $json = base64_decode(strtr($payload, '-_', '+/'));
        if (false === $json) {
            return null;
        }

        $data = json_decode($json, true);

        return is_array($data) ? $data : null;
    }

    private function write_cookie(array $state): void
    {
        if (headers_sent()) {
            return;
        }

        $payload = rtrim(strtr(base64_encode(wp_json_encode($state)), '+/', '-_'), '=');
        $signature = hash_hmac('sha256', $payload, wp_hash('marketco-delivery-guard-cookie'));
        $expiry = time() + ((!$state['in_zone'] && empty($state['gifting']) && empty($state['pickup'])) ? DAY_IN_SECONDS : 30 * DAY_IN_SECONDS);

        setcookie(MARKETCO_DG_COOKIE, $payload . '.' . $signature, array(
            'expires' => $expiry,
            'path' => '/',
            'secure' => is_ssl(),
            'httponly' => true,
            'samesite' => 'Lax',
        ));
    }

    private function read_php_session(): ?array
    {
        $this->ensure_php_session();
        $value = $_SESSION[MARKETCO_DG_SESSION_KEY] ?? null;

        return is_array($value) ? $value : null;
    }

    private function write_php_session(array $state): void
    {
        $this->ensure_php_session();
        $_SESSION[MARKETCO_DG_SESSION_KEY] = $state;
    }

    private function ensure_php_session(): void
    {
        if (PHP_SESSION_ACTIVE === session_status() || headers_sent()) {
            return;
        }

        session_start(array(
            'cookie_secure' => is_ssl(),
            'cookie_httponly' => true,
            'cookie_samesite' => 'Lax',
        ));
    }
}
