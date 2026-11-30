<?php

if (!defined('ABSPATH')) {
    exit;
}

final class Marketco_DG_Geolocation
{
    private Marketco_DG_Repository $repository;
    private Marketco_DG_State $state;
    private Marketco_DG_Settings $settings;

    public function __construct(Marketco_DG_Repository $repository, Marketco_DG_State $state, Marketco_DG_Settings $settings)
    {
        $this->repository = $repository;
        $this->state = $state;
        $this->settings = $settings;
    }

    public function ajax_check_location(): void
    {
        check_ajax_referer('marketco_frontend', 'nonce');

        $latitude = isset($_POST['lat']) ? (float) $_POST['lat'] : null;
        $longitude = isset($_POST['lng']) ? (float) $_POST['lng'] : null;

        if (!$this->valid_coordinates($latitude, $longitude)) {
            wp_send_json_error(array('message' => __('Invalid location coordinates.', 'market-co-delivery-guard')), 400);
        }

        wp_send_json_success($this->handle_location_check($latitude, $longitude));
    }

    public function handle_location_check(float $latitude, float $longitude): array
    {
        $result = $this->check_coordinates($latitude, $longitude);

        if ($result['in_zone']) {
            $state = $this->state->set_from_location($this->repository->get_location((int) $result['location']['id'], true));
            $result['state'] = $state;
            $result['message'] = sprintf(
                __('Great! We deliver to %1$s - %2$s', 'market-co-delivery-guard'),
                $result['location']['name'],
                $result['fee_formatted']
            );
        } else {
            $result['state'] = $this->state->set_outside();
            $result['message'] = $this->settings->get_setting('blocked_message');
        }

        return $result;
    }

    public function check_coordinates(float $latitude, float $longitude): array
    {
        if (!$this->valid_coordinates($latitude, $longitude)) {
            return $this->outside_result();
        }

        if (!$this->settings->is_enabled('geolocation_enabled')) {
            return $this->outside_result();
        }

        $best = null;
        $best_distance = PHP_FLOAT_MAX;

        foreach ($this->repository->get_locations(array('active' => 1)) as $location) {
            if (empty($location['axis_is_active'])) {
                continue;
            }

            $distance = $this->haversine($latitude, $longitude, $location['latitude'], $location['longitude']);

            if ($distance <= $location['radius_km'] && $distance < $best_distance) {
                $best = $location;
                $best_distance = $distance;
            }
        }

        if (!$best) {
            return $this->outside_result();
        }

        return array(
            'in_zone' => true,
            'location' => array(
                'id' => (int) $best['id'],
                'name' => (string) $best['name'],
                'latitude' => (float) $best['latitude'],
                'longitude' => (float) $best['longitude'],
                'radius_km' => (float) $best['radius_km'],
            ),
            'group' => (string) $best['axis_name'],
            'axis_id' => (int) $best['axis_id'],
            'fee' => (float) $best['axis_fee'],
            'fee_formatted' => $this->settings->format_fee((float) $best['axis_fee']),
            'distance_km' => round($best_distance, 2),
        );
    }

    public static function haversine(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earth_radius = 6371.0;
        $lat_delta = deg2rad($lat2 - $lat1);
        $lon_delta = deg2rad($lon2 - $lon1);
        $a = sin($lat_delta / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($lon_delta / 2) ** 2;
        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return $earth_radius * $c;
    }

    private function valid_coordinates(?float $latitude, ?float $longitude): bool
    {
        if (null === $latitude || null === $longitude) {
            return false;
        }

        return $latitude >= -90 && $latitude <= 90 && $longitude >= -180 && $longitude <= 180;
    }

    private function outside_result(): array
    {
        return array(
            'in_zone' => false,
            'location' => null,
            'group' => '',
            'axis_id' => 0,
            'fee' => 0,
            'fee_formatted' => '',
            'distance_km' => null,
        );
    }
}
