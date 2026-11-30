<?php

if (!defined('ABSPATH')) {
    exit;
}

final class Marketco_DG_REST
{
    private Marketco_DG_Repository $repository;
    private Marketco_DG_Settings $settings;
    private Marketco_DG_State $state;
    private Marketco_DG_Geolocation $geolocation;
    private Marketco_DG_Gifting $gifting;

    public function __construct(
        Marketco_DG_Repository $repository,
        Marketco_DG_Settings $settings,
        Marketco_DG_State $state,
        Marketco_DG_Geolocation $geolocation,
        Marketco_DG_Gifting $gifting
    ) {
        $this->repository = $repository;
        $this->settings = $settings;
        $this->state = $state;
        $this->geolocation = $geolocation;
        $this->gifting = $gifting;
    }

    public function register_routes(): void
    {
        register_rest_route('marketco/v1', '/check-location', array(
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => array($this, 'check_location'),
            'permission_callback' => array($this, 'permission_check'),
            'args' => array(
                'lat' => array('required' => true, 'type' => 'number'),
                'lng' => array('required' => true, 'type' => 'number'),
            ),
        ));

        register_rest_route('marketco/v1', '/set-location', array(
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => array($this, 'set_location'),
            'permission_callback' => array($this, 'permission_check'),
            'args' => array('location_id' => array('required' => true, 'type' => 'integer')),
        ));

        register_rest_route('marketco/v1', '/set-gifting', array(
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => array($this, 'set_gifting'),
            'permission_callback' => array($this, 'permission_check'),
        ));

        register_rest_route('marketco/v1', '/set-pickup', array(
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => array($this, 'set_pickup'),
            'permission_callback' => array($this, 'permission_check'),
        ));

        register_rest_route('marketco/v1', '/state', array(
            'methods' => WP_REST_Server::READABLE,
            'callback' => array($this, 'get_state'),
            'permission_callback' => array($this, 'permission_check'),
        ));

        register_rest_route('marketco/v1', '/locations', array(
            'methods' => WP_REST_Server::READABLE,
            'callback' => array($this, 'get_locations'),
            'permission_callback' => array($this, 'permission_check'),
        ));

        register_rest_route('marketco/v1', '/clear-location', array(
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => array($this, 'clear_location'),
            'permission_callback' => array($this, 'permission_check'),
        ));

        register_rest_route('marketco/v1', '/clear-gift', array(
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => array($this, 'clear_gift'),
            'permission_callback' => array($this, 'permission_check'),
        ));
    }

    public function permission_check(WP_REST_Request $request)
    {
        $nonce = (string) ($request->get_header('X-WP-Nonce') ?: $request->get_param('nonce'));
        $nonce = sanitize_text_field($nonce);

        if ($nonce && wp_verify_nonce($nonce, 'wp_rest')) {
            return true;
        }

        return new WP_Error('marketco_rest_nonce', __('Invalid location request nonce.', 'market-co-delivery-guard'), array('status' => 403));
    }

    public function check_location(WP_REST_Request $request): WP_REST_Response
    {
        $latitude = (float) $request->get_param('lat');
        $longitude = (float) $request->get_param('lng');

        return rest_ensure_response(array(
            'success' => true,
            'data' => $this->geolocation->handle_location_check($latitude, $longitude),
        ));
    }

    public function set_location(WP_REST_Request $request): WP_REST_Response
    {
        $location_id = absint($request->get_param('location_id'));
        $location = $location_id ? $this->repository->get_location($location_id, true) : null;

        if (!$location || empty($location['axis_is_active'])) {
            return new WP_REST_Response(array(
                'success' => false,
                'data' => array('message' => __('That delivery location is no longer available.', 'market-co-delivery-guard')),
            ), 400);
        }

        $state = $this->state->set_from_location($location);
        $state['fee_formatted'] = $this->settings->format_fee((float) $state['fee']);

        return rest_ensure_response(array(
            'success' => true,
            'data' => array(
                'state' => $state,
                'message' => sprintf(
                    __('Great! We deliver to %1$s - %2$s', 'market-co-delivery-guard'),
                    $state['location_name'],
                    $state['fee_formatted']
                ),
            ),
        ));
    }

    public function set_gifting(WP_REST_Request $request)
    {
        $result = $this->gifting->set_gift_data(array(
            'recipient_name' => (string) $request->get_param('recipient_name'),
            'recipient_phone' => (string) $request->get_param('recipient_phone'),
            'recipient_address' => (string) $request->get_param('recipient_address'),
        ), absint($request->get_param('recipient_location_id')));

        if (is_wp_error($result)) {
            return $result;
        }

        return rest_ensure_response(array('success' => true, 'data' => $result));
    }

    public function set_pickup(WP_REST_Request $request): WP_REST_Response
    {
        if (!$this->settings->is_enabled('pickup_enabled')) {
            return new WP_REST_Response(array(
                'success' => false,
                'data' => array('message' => __('Pickup is disabled.', 'market-co-delivery-guard')),
            ), 403);
        }

        $state = $this->state->set_pickup((bool) $request->get_param('pickup'));

        return rest_ensure_response(array('success' => true, 'data' => array('state' => $state)));
    }

    public function get_state(WP_REST_Request $request): WP_REST_Response
    {
        return rest_ensure_response(array('success' => true, 'data' => $this->state->get_state_for_js()));
    }

    public function get_locations(WP_REST_Request $request): WP_REST_Response
    {
        $axes = $this->repository->get_active_axes();
        $locations = $this->repository->get_locations(array('active' => 1));
        $groups = array();

        foreach ($axes as $axis) {
            if (empty($axis['is_active'])) {
                continue;
            }

            $items = array();

            foreach ($locations as $location) {
                if ((int) $location['axis_id'] !== (int) $axis['id'] || empty($location['axis_is_active'])) {
                    continue;
                }

                $items[] = array(
                    'id' => (int) $location['id'],
                    'name' => (string) $location['name'],
                );
            }

            $groups[] = array(
                'id' => (int) $axis['id'],
                'name' => (string) $axis['name'],
                'label' => $axis['name'] . ' - ' . $this->settings->format_fee((float) $axis['fee']),
                'locations' => $items,
            );
        }

        return rest_ensure_response(array('success' => true, 'data' => array('groups' => $groups)));
    }

    public function clear_location(WP_REST_Request $request): WP_REST_Response
    {
        return rest_ensure_response(array('success' => true, 'data' => array('state' => $this->state->clear())));
    }

    public function clear_gift(WP_REST_Request $request): WP_REST_Response
    {
        return rest_ensure_response(array('success' => true, 'data' => array('state' => $this->state->clear_gift())));
    }
}
