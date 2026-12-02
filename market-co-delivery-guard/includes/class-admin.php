<?php

if (!defined('ABSPATH')) {
    exit;
}

final class Marketco_DG_Admin
{
    private Marketco_DG_Repository $repository;
    private Marketco_DG_Settings $settings;
    private string $page_slug = 'marketco-delivery-locations';

    public function __construct(Marketco_DG_Repository $repository, Marketco_DG_Settings $settings)
    {
        $this->repository = $repository;
        $this->settings = $settings;

        add_action('admin_menu', array($this, 'add_menu'));
        add_action('admin_init', array($this, 'process_actions'));
    }

    public function add_menu(): void
    {
        add_submenu_page(
            'woocommerce',
            __('Delivery Locations', 'market-co-delivery-guard'),
            __('Delivery Locations', 'market-co-delivery-guard'),
            'manage_woocommerce',
            $this->page_slug,
            array($this, 'render_page')
        );
    }

    public function enqueue_assets(string $hook): void
    {
        if (!str_contains($hook, $this->page_slug)) {
            return;
        }

        wp_enqueue_style('wp-color-picker');
        wp_enqueue_style('marketco-admin', MARKETCO_DG_URL . 'assets/css/admin.css', array('wp-color-picker'), MARKETCO_DG_VERSION);
        wp_enqueue_script('marketco-admin', MARKETCO_DG_URL . 'assets/js/admin.js', array('jquery', 'wp-color-picker'), MARKETCO_DG_VERSION, true);
        wp_localize_script('marketco-admin', 'marketcoAdmin', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('marketco_admin_ajax'),
            'genericError' => __('Something went wrong. Please try again.', 'market-co-delivery-guard'),
        ));
    }

    public function https_notice(): void
    {
        if (!is_ssl() && function_exists('wc_get_screen_ids')) {
            echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__('Market & Co - Delivery Guard: geolocation requires HTTPS. Enable SSL before testing location detection.', 'market-co-delivery-guard') . '</p></div>';
        }

        if (0 === (int) $this->repository->count_active_locations()) {
            echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__('Market & Co - Delivery Guard: no active delivery locations were found. Add or activate locations under WooCommerce > Delivery Locations > Locations.', 'market-co-delivery-guard') . '</p></div>';
        }
    }

    public function process_actions(): void
    {
        if (!current_user_can('manage_woocommerce')) {
            return;
        }

        $action = sanitize_text_field(wp_unslash($_POST['marketco_action'] ?? ''));

        if ('' === $action) {
            return;
        }

        switch ($action) {
            case 'save_axis':
                $this->process_save_axis();
                break;
            case 'delete_axis':
                $this->process_delete_axis();
                break;
            case 'toggle_axis':
                $this->process_toggle_axis();
                break;
            case 'save_location':
                $this->process_save_location();
                break;
            case 'delete_location':
                $this->process_delete_location();
                break;
            case 'bulk_locations':
                $this->process_bulk_locations();
                break;
            case 'save_settings':
                $this->process_save_settings();
                break;
            case 'clear_cache':
                $this->process_clear_cache();
                break;
        }
    }

    public function render_page(): void
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('You are not allowed to manage delivery locations.', 'market-co-delivery-guard'));
        }

        echo '<div class="wrap marketco-admin">';
        echo '<h1>' . esc_html__('Market & Co - Delivery Locations', 'market-co-delivery-guard') . '</h1>';
        echo '<div id="marketco-admin-content">';
        $this->render_admin_content();
        echo '</div>';
        echo '</div>';
    }

    private function render_admin_content(): void
    {
        $tab = sanitize_text_field(wp_unslash($_GET['tab'] ?? 'axis'));
        if (!in_array($tab, array('axis', 'locations', 'settings', 'banner'), true)) {
            $tab = 'axis';
        }

        settings_errors('marketco');
        $this->render_tabs($tab);

        if ('axis' === $tab) {
            $this->render_axis_tab();
        } elseif ('locations' === $tab) {
            $this->render_locations_tab();
        } elseif ('banner' === $tab) {
            $this->render_banner_tab();
        } else {
            $this->render_settings_tab();
        }
    }

    public function ajax_process_actions(): void
    {
        check_ajax_referer('marketco_admin_ajax', 'marketco_ajax_nonce');

        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(array('message' => __('You are not allowed to manage delivery locations.', 'market-co-delivery-guard')), 403);
        }

        $context = array();
        if (isset($_POST['context']) && is_array($_POST['context'])) {
            foreach (wp_unslash($_POST['context']) as $context_key => $context_value) {
                if (is_scalar($context_value)) {
                    $context[sanitize_key($context_key)] = sanitize_text_field((string) $context_value);
                }
            }
        }

        if (isset($_POST['form']) && is_string($_POST['form'])) {
            $form_data = array();
            parse_str(wp_unslash($_POST['form']), $form_data);
            if (is_array($form_data)) {
                $_POST = array_merge($_POST, $form_data);
            }
        }

        $this->process_actions();

        $_GET = array();
        foreach (array('tab', 's', 'axis_id') as $key) {
            if (isset($context[$key]) && '' !== $context[$key]) {
                $_GET[$key] = $context[$key];
            }
        }

        ob_start();
        $this->render_admin_content();
        $html = (string) ob_get_clean();

        wp_send_json_success(array('html' => $html));
    }

    private function render_tabs(string $current): void
    {
        $tabs = array(
            'axis' => __('Axis', 'market-co-delivery-guard'),
            'locations' => __('Locations', 'market-co-delivery-guard'),
            'settings' => __('Settings', 'market-co-delivery-guard'),
            'banner' => __('Banner Styles', 'market-co-delivery-guard'),
        );

        echo '<h2 class="nav-tab-wrapper">';
        foreach ($tabs as $key => $label) {
            $url = add_query_arg(array('page' => $this->page_slug, 'tab' => $key), admin_url('admin.php'));
            $class = 'nav-tab' . ($current === $key ? ' nav-tab-active' : '');
            echo '<a class="' . esc_attr($class) . '" href="' . esc_url($url) . '">' . esc_html($label) . '</a>';
        }
        echo '</h2>';
    }

    private function render_axis_tab(): void
    {
        $editing_id = absint($_GET['edit_axis'] ?? 0);
        $editing = $editing_id ? $this->repository->get_axis($editing_id) : null;
        $axes = $this->repository->get_axes();

        echo '<div class="marketco-admin-grid">';
        echo '<div class="marketco-admin-card">';
        echo '<h2>' . esc_html($editing ? __('Edit Axis', 'market-co-delivery-guard') : __('Add New Axis', 'market-co-delivery-guard')) . '</h2>';
        $this->render_axis_form($editing);
        echo '</div>';

        echo '<div class="marketco-admin-card marketco-admin-card--wide">';
        echo '<h2>' . esc_html__('Delivery Axis', 'market-co-delivery-guard') . '</h2>';
        echo '<table class="widefat striped marketco-table"><thead><tr>';
        echo '<th>' . esc_html__('Axis Name', 'market-co-delivery-guard') . '</th>';
        echo '<th>' . esc_html__('Fee (₦)', 'market-co-delivery-guard') . '</th>';
        echo '<th>' . esc_html__('# Locations', 'market-co-delivery-guard') . '</th>';
        echo '<th>' . esc_html__('Active', 'market-co-delivery-guard') . '</th>';
        echo '<th>' . esc_html__('Actions', 'market-co-delivery-guard') . '</th>';
        echo '</tr></thead><tbody>';

        if (!$axes) {
            echo '<tr><td colspan="5">' . esc_html__('No axis has been added yet.', 'market-co-delivery-guard') . '</td></tr>';
        }

        foreach ($axes as $axis) {
            echo '<tr>';
            echo '<td><strong>' . esc_html($axis['name']) . '</strong></td>';
            echo '<td>' . esc_html($this->settings->format_fee((float) $axis['fee'])) . '</td>';
            echo '<td>' . esc_html((string) $axis['location_count']) . '</td>';
            echo '<td>';
            $this->render_toggle_form('toggle_axis', 'marketco_axis_action', $axis['id'], (bool) $axis['is_active'], __('Active', 'market-co-delivery-guard'), __('Inactive', 'market-co-delivery-guard'));
            echo '</td>';
            echo '<td class="marketco-actions">';
            $edit_url = add_query_arg(array('page' => $this->page_slug, 'tab' => 'axis', 'edit_axis' => $axis['id']), admin_url('admin.php'));
            echo '<a href="' . esc_url($edit_url) . '">' . esc_html__('Edit', 'market-co-delivery-guard') . '</a>';
            echo $axis['location_count'] > 0 ? '<span class="marketco-action-disabled">' . esc_html__('Delete', 'market-co-delivery-guard') . '</span>' : $this->render_delete_form('delete_axis', 'marketco_axis_action', $axis['id'], __('Delete', 'market-co-delivery-guard'));
            echo '</td>';
            echo '</tr>';
        }

        echo '</tbody></table>';
        echo '</div></div>';
    }

    private function render_axis_form(?array $axis): void
    {
        echo '<form method="post" class="marketco-form">';
        wp_nonce_field('marketco_axis_action', 'marketco_nonce');
        echo '<input type="hidden" name="marketco_action" value="save_axis" />';
        echo '<input type="hidden" name="axis_id" value="' . esc_attr((string) ($axis['id'] ?? 0)) . '" />';
        echo '<p><label>' . esc_html__('Axis Name', 'market-co-delivery-guard') . '<br />';
        echo '<input type="text" name="name" required value="' . esc_attr((string) ($axis['name'] ?? '')) . '" /></label></p>';
        echo '<p><label>' . esc_html__('Fee (₦)', 'market-co-delivery-guard') . '<br />';
        echo '<input type="number" name="fee" min="0" step="1" required value="' . esc_attr((string) ($axis['fee'] ?? '')) . '" /></label></p>';
        echo '<p><label><input type="checkbox" name="is_active" value="1" ' . checked(!$axis || !empty($axis['is_active']), true, false) . ' /> ' . esc_html__('Active', 'market-co-delivery-guard') . '</label></p>';
        submit_button($axis ? __('Update Axis', 'market-co-delivery-guard') : __('Add Axis', 'market-co-delivery-guard'));
        echo '</form>';
    }

    private function render_locations_tab(): void
    {
        $search = sanitize_text_field(wp_unslash($_GET['s'] ?? ''));
        $axis_filter = absint($_GET['axis_id'] ?? 0);
        $editing_id = absint($_GET['edit_location'] ?? 0);
        $locations = $this->repository->get_locations(array('search' => $search, 'axis_id' => $axis_filter));
        $axes = $this->repository->get_axes();

        echo '<div class="marketco-admin-grid">';
        echo '<div class="marketco-admin-card">';
        echo '<h2>' . esc_html($editing_id ? __('Edit Location', 'market-co-delivery-guard') : __('Add Location', 'market-co-delivery-guard')) . '</h2>';
        $editing = $editing_id ? $this->repository->get_location($editing_id) : null;
        $this->render_location_form($axes, $editing);
        echo '</div>';

        echo '<div class="marketco-admin-card marketco-admin-card--wide">';
        echo '<h2>' . esc_html__('Delivery Locations', 'market-co-delivery-guard') . '</h2>';
        echo '<form method="get" class="marketco-filters">';
        echo '<input type="hidden" name="page" value="' . esc_attr($this->page_slug) . '" />';
        echo '<input type="hidden" name="tab" value="locations" />';
        echo '<input type="search" name="s" placeholder="' . esc_attr__('Search locations', 'market-co-delivery-guard') . '" value="' . esc_attr($search) . '" />';
        echo '<select name="axis_id"><option value="0">' . esc_html__('All Axis', 'market-co-delivery-guard') . '</option>';
        foreach ($axes as $axis) {
            echo '<option value="' . esc_attr((string) $axis['id']) . '" ' . selected($axis_filter, (int) $axis['id'], false) . '>' . esc_html($axis['name']) . '</option>';
        }
        echo '</select>';
        submit_button(__('Filter', 'market-co-delivery-guard'), 'secondary', '', false);
        echo '</form>';

        echo '<form method="post" class="marketco-bulk-form">';
        wp_nonce_field('marketco_bulk_action', 'marketco_nonce');
        echo '<input type="hidden" name="marketco_action" value="bulk_locations" />';
        echo '<div class="marketco-bulk-bar">';
        echo '<select name="bulk_action"><option value="">' . esc_html__('Bulk actions', 'market-co-delivery-guard') . '</option>';
        echo '<option value="activate">' . esc_html__('Activate', 'market-co-delivery-guard') . '</option>';
        echo '<option value="deactivate">' . esc_html__('Deactivate', 'market-co-delivery-guard') . '</option>';
        echo '<option value="move">' . esc_html__('Move to Axis', 'market-co-delivery-guard') . '</option>';
        echo '</select>';
        echo '<select name="target_axis_id"><option value="0">' . esc_html__('Choose axis', 'market-co-delivery-guard') . '</option>';
        foreach ($axes as $axis) {
            echo '<option value="' . esc_attr((string) $axis['id']) . '">' . esc_html($axis['name']) . '</option>';
        }
        echo '</select>';
        submit_button(__('Apply', 'market-co-delivery-guard'), 'secondary', '', false);
        echo '</div>';

        echo '<table class="widefat striped marketco-table"><thead><tr>';
        echo '<th class="check-column"><input type="checkbox" class="marketco-select-all" /></th>';
        echo '<th>' . esc_html__('Location', 'market-co-delivery-guard') . '</th>';
        echo '<th>' . esc_html__('Axis', 'market-co-delivery-guard') . '</th>';
        echo '<th>' . esc_html__('Fee', 'market-co-delivery-guard') . '</th>';
        echo '<th>' . esc_html__('Lat', 'market-co-delivery-guard') . '</th>';
        echo '<th>' . esc_html__('Lng', 'market-co-delivery-guard') . '</th>';
        echo '<th>' . esc_html__('Radius (km)', 'market-co-delivery-guard') . '</th>';
        echo '<th>' . esc_html__('Active', 'market-co-delivery-guard') . '</th>';
        echo '<th>' . esc_html__('Actions', 'market-co-delivery-guard') . '</th>';
        echo '</tr></thead><tbody>';

        if (!$locations) {
            echo '<tr><td colspan="9">' . esc_html__('No locations found.', 'market-co-delivery-guard') . '</td></tr>';
        }

        foreach ($locations as $location) {
            if ($editing_id === (int) $location['id']) {
                $this->render_location_inline_edit($location, $axes);
                continue;
            }

            echo '<tr>';
            echo '<th class="check-column"><input type="checkbox" name="location_ids[]" value="' . esc_attr((string) $location['id']) . '" /></th>';
            echo '<td><strong>' . esc_html($location['name']) . '</strong></td>';
            echo '<td>' . esc_html($location['axis_name']) . '</td>';
            echo '<td>' . esc_html($this->settings->format_fee((float) $location['axis_fee'])) . '</td>';
            echo '<td>' . esc_html((string) $location['latitude']) . '</td>';
            echo '<td>' . esc_html((string) $location['longitude']) . '</td>';
            echo '<td>' . esc_html((string) $location['radius_km']) . '</td>';
            echo '<td>' . ('1' === (string) (int) $location['is_active'] ? esc_html__('Yes', 'market-co-delivery-guard') : esc_html__('No', 'market-co-delivery-guard')) . '</td>';
            echo '<td class="marketco-actions">';
            $edit_url = add_query_arg(array('page' => $this->page_slug, 'tab' => 'locations', 'edit_location' => $location['id']), admin_url('admin.php'));
            echo '<a href="' . esc_url($edit_url) . '">' . esc_html__('Edit', 'market-co-delivery-guard') . '</a>';
            echo $this->render_delete_form('delete_location', 'marketco_location_action', (int) $location['id'], __('Delete', 'market-co-delivery-guard'));
            echo '</td>';
            echo '</tr>';
        }

        echo '</tbody></table></form></div></div>';
    }

    private function render_location_form(array $axes, ?array $location): void
    {
        echo '<form method="post" class="marketco-form">';
        wp_nonce_field('marketco_location_action', 'marketco_nonce');
        echo '<input type="hidden" name="marketco_action" value="save_location" />';
        echo '<input type="hidden" name="location_id" value="' . esc_attr((string) ($location['id'] ?? 0)) . '" />';
        echo '<p><label>' . esc_html__('Name', 'market-co-delivery-guard') . '<br />';
        echo '<input type="text" name="name" required value="' . esc_attr((string) ($location['name'] ?? '')) . '" /></label></p>';
        echo '<p><label>' . esc_html__('Axis', 'market-co-delivery-guard') . '<br />';
        echo '<select name="axis_id" required>';
        foreach ($axes as $axis) {
            echo '<option value="' . esc_attr((string) $axis['id']) . '" ' . selected((int) ($location['axis_id'] ?? 0), (int) $axis['id'], false) . '>' . esc_html($axis['name']) . '</option>';
        }
        echo '</select></label></p>';
        echo '<p><label>' . esc_html__('Latitude', 'market-co-delivery-guard') . '<br />';
        echo '<input type="number" name="latitude" step="0.0000001" required value="' . esc_attr((string) ($location['latitude'] ?? '6.5000000')) . '" /></label></p>';
        echo '<p><label>' . esc_html__('Longitude', 'market-co-delivery-guard') . '<br />';
        echo '<input type="number" name="longitude" step="0.0000001" required value="' . esc_attr((string) ($location['longitude'] ?? '3.3500000')) . '" /></label></p>';
        echo '<p><label>' . esc_html__('Radius (km)', 'market-co-delivery-guard') . '<br />';
        echo '<input type="number" name="radius_km" min="0.1" step="0.1" required value="' . esc_attr((string) ($location['radius_km'] ?? '2.5')) . '" /></label></p>';
        echo '<p><label><input type="checkbox" name="is_active" value="1" ' . checked(!$location || !empty($location['is_active']), true, false) . ' /> ' . esc_html__('Active', 'market-co-delivery-guard') . '</label></p>';
        submit_button($location ? __('Update Location', 'market-co-delivery-guard') : __('Add Location', 'market-co-delivery-guard'));
        echo '</form>';
    }

    private function render_location_inline_edit(array $location, array $axes): void
    {
        echo '<tr class="marketco-inline-edit"><td></td><td colspan="8">';
        echo '<form method="post" class="marketco-inline-form">';
        wp_nonce_field('marketco_location_action', 'marketco_nonce');
        echo '<input type="hidden" name="marketco_action" value="save_location" />';
        echo '<input type="hidden" name="location_id" value="' . esc_attr((string) $location['id']) . '" />';
        echo '<label>' . esc_html__('Name', 'market-co-delivery-guard') . ' <input type="text" name="name" required value="' . esc_attr($location['name']) . '" /></label>';
        echo '<label>' . esc_html__('Axis', 'market-co-delivery-guard') . ' <select name="axis_id">';
        foreach ($axes as $axis) {
            echo '<option value="' . esc_attr((string) $axis['id']) . '" ' . selected((int) $location['axis_id'], (int) $axis['id'], false) . '>' . esc_html($axis['name']) . '</option>';
        }
        echo '</select></label>';
        echo '<label>' . esc_html__('Lat', 'market-co-delivery-guard') . ' <input type="number" step="0.0000001" name="latitude" value="' . esc_attr((string) $location['latitude']) . '" /></label>';
        echo '<label>' . esc_html__('Lng', 'market-co-delivery-guard') . ' <input type="number" step="0.0000001" name="longitude" value="' . esc_attr((string) $location['longitude']) . '" /></label>';
        echo '<label>' . esc_html__('Radius', 'market-co-delivery-guard') . ' <input type="number" step="0.1" min="0.1" name="radius_km" value="' . esc_attr((string) $location['radius_km']) . '" /></label>';
        echo '<label><input type="checkbox" name="is_active" value="1" ' . checked(!empty($location['is_active']), true, false) . ' /> ' . esc_html__('Active', 'market-co-delivery-guard') . '</label>';
        submit_button(__('Save', 'market-co-delivery-guard'), 'primary', '', false);
        echo '<a class="button" href="' . esc_url(add_query_arg(array('page' => $this->page_slug, 'tab' => 'locations'), admin_url('admin.php'))) . '">' . esc_html__('Cancel', 'market-co-delivery-guard') . '</a>';
        echo '</form></td></tr>';
    }

    private function render_banner_tab(): void
    {
        $s = $this->settings->get();

        echo '<div class="marketco-banner-layout">';
        echo '<div class="marketco-admin-card marketco-admin-card--wide">';
        echo '<h2>' . esc_html__('Banner Styles', 'market-co-delivery-guard') . '</h2>';
        echo '<p>' . esc_html__('Customize the location prompt, blocked notice, gift modal, and toast. Changes save as a generated stylesheet.', 'market-co-delivery-guard') . '</p>';
        echo '<form method="post" class="marketco-form marketco-banner-form">';
        wp_nonce_field('marketco_settings_action', 'marketco_nonce');
        echo '<input type="hidden" name="marketco_action" value="save_settings" />';
        echo '<input type="hidden" name="settings_section" value="banner" />';

        echo '<h3>' . esc_html__('Banner text', 'market-co-delivery-guard') . '</h3>';
        $this->render_text_control(__('Prompt title', 'market-co-delivery-guard'), 'prompt_title', $s['prompt_title']);
        $this->render_textarea_control(__('Prompt message', 'market-co-delivery-guard'), 'prompt_message', $s['prompt_message']);
        $this->render_text_control(__('Allow button text', 'market-co-delivery-guard'), 'allow_button_text', $s['allow_button_text']);
        $this->render_text_control(__('Manual button text', 'market-co-delivery-guard'), 'manual_button_text', $s['manual_button_text']);
        $this->render_text_control(__('Gifting button text', 'market-co-delivery-guard'), 'gift_button_text', $s['gift_button_text']);
        $this->render_textarea_control(__('Gifting checkbox text', 'market-co-delivery-guard'), 'gift_toggle_text', $s['gift_toggle_text']);
        $this->render_text_control(__('Manual selector title', 'market-co-delivery-guard'), 'manual_selector_title', $s['manual_selector_title']);
        $this->render_text_control(__('Gift modal title', 'market-co-delivery-guard'), 'gift_modal_title', $s['gift_modal_title']);
        $this->render_textarea_control(__('Blocked message', 'market-co-delivery-guard'), 'blocked_message', $s['blocked_message'], false);
        $this->render_textarea_control(__('Gifting explanation', 'market-co-delivery-guard'), 'gifting_explanation', $s['gifting_explanation'], false);

        echo '<h3>' . esc_html__('Colors', 'market-co-delivery-guard') . '</h3>';
        echo '<div class="marketco-style-grid">';
        $this->render_color_control(__('Banner background', 'market-co-delivery-guard'), 'banner_bg_color', $s['banner_bg_color']);
        $this->render_color_control(__('Banner text', 'market-co-delivery-guard'), 'banner_text_color', $s['banner_text_color']);
        $this->render_color_control(__('Banner border', 'market-co-delivery-guard'), 'banner_border_color', $s['banner_border_color']);
        $this->render_color_control(__('Accent', 'market-co-delivery-guard'), 'banner_accent_color', $s['banner_accent_color']);
        $this->render_color_control(__('Primary button background', 'market-co-delivery-guard'), 'banner_button_bg_color', $s['banner_button_bg_color']);
        $this->render_color_control(__('Primary button text', 'market-co-delivery-guard'), 'banner_button_text_color', $s['banner_button_text_color']);
        $this->render_color_control(__('Secondary button background', 'market-co-delivery-guard'), 'banner_secondary_button_bg_color', $s['banner_secondary_button_bg_color']);
        $this->render_color_control(__('Secondary button text', 'market-co-delivery-guard'), 'banner_secondary_button_text_color', $s['banner_secondary_button_text_color']);
        $this->render_color_control(__('Toast background', 'market-co-delivery-guard'), 'banner_toast_bg_color', $s['banner_toast_bg_color']);
        $this->render_color_control(__('Toast text', 'market-co-delivery-guard'), 'banner_toast_text_color', $s['banner_toast_text_color']);
        $this->render_color_control(__('Blocked message text', 'market-co-delivery-guard'), 'banner_error_color', $s['banner_error_color']);
        echo '</div>';

        echo '<h3>' . esc_html__('Typography and layout', 'market-co-delivery-guard') . '</h3>';
        echo '<div class="marketco-style-grid">';
        $this->render_select_control(__('Font family', 'market-co-delivery-guard'), 'banner_font_family', $s['banner_font_family'], array(
            'system' => __('System UI', 'market-co-delivery-guard'),
            'georgia' => 'Georgia',
            'arial' => 'Arial',
            'verdana' => 'Verdana',
            'trebuchet' => 'Trebuchet MS',
            'mono' => 'Courier New',
        ));
        $this->render_number_control(__('Font size', 'market-co-delivery-guard'), 'banner_font_size', $s['banner_font_size'], 10, 32, 'px');
        $this->render_number_control(__('Heading size', 'market-co-delivery-guard'), 'banner_heading_font_size', $s['banner_heading_font_size'], 14, 40, 'px');
        $this->render_select_control(__('Font weight', 'market-co-delivery-guard'), 'banner_font_weight', $s['banner_font_weight'], array(
            400 => __('Regular', 'market-co-delivery-guard'),
            500 => __('Medium', 'market-co-delivery-guard'),
            600 => __('Semi bold', 'market-co-delivery-guard'),
            700 => __('Bold', 'market-co-delivery-guard'),
        ));
        $this->render_number_control(__('Line height', 'market-co-delivery-guard'), 'banner_line_height', $s['banner_line_height'], 1, 2.2, '', 0.1);
        $this->render_number_control(__('Border radius', 'market-co-delivery-guard'), 'banner_border_radius', $s['banner_border_radius'], 0, 40, 'px');
        $this->render_number_control(__('Padding', 'market-co-delivery-guard'), 'banner_padding', $s['banner_padding'], 8, 48, 'px');
        $this->render_number_control(__('Banner width', 'market-co-delivery-guard'), 'banner_width', $s['banner_width'], 280, 720, 'px');
        $this->render_select_control(__('Text alignment', 'market-co-delivery-guard'), 'banner_alignment', $s['banner_alignment'], array(
            'left' => __('Left', 'market-co-delivery-guard'),
            'center' => __('Center', 'market-co-delivery-guard'),
            'right' => __('Right', 'market-co-delivery-guard'),
        ));
        $this->render_select_control(__('Banner position', 'market-co-delivery-guard'), 'banner_placement', $s['banner_placement'], array(
            'bottom-left' => __('Bottom left', 'market-co-delivery-guard'),
            'bottom-right' => __('Bottom right', 'market-co-delivery-guard'),
            'center' => __('Center', 'market-co-delivery-guard'),
        ));
        $this->render_checkbox_control(__('Drop shadow', 'market-co-delivery-guard'), 'banner_shadow', $s['banner_shadow']);
        echo '</div>';

        submit_button(__('Save Banner Styles', 'market-co-delivery-guard'));
        echo '</form>';
        echo '</div>';

        echo '<div class="marketco-admin-card marketco-preview-card">';
        echo '<h2>' . esc_html__('Live preview', 'market-co-delivery-guard') . '</h2>';
        echo '<div class="marketco-banner-preview" data-marketco-banner-preview>';
        echo '<div class="marketco-preview-banner">';
        echo '<h2 data-marketco-preview="prompt_title">' . esc_html($s['prompt_title']) . '</h2>';
        echo '<p class="marketco-preview-message" data-marketco-preview="prompt_message">' . esc_html($s['prompt_message']) . '</p>';
        echo '<p class="marketco-preview-blocked" data-marketco-preview="blocked_message">' . esc_html($s['blocked_message']) . '</p>';
        echo '<div class="marketco-preview-actions">';
        echo '<button type="button" class="button button-primary" data-marketco-preview="allow_button_text">' . esc_html($s['allow_button_text']) . '</button>';
        echo '<button type="button" class="button" data-marketco-preview="manual_button_text">' . esc_html($s['manual_button_text']) . '</button>';
        echo '<button type="button" class="button marketco-gifting-link" data-marketco-preview="gift_button_text">' . esc_html($s['gift_button_text']) . '</button>';
        echo '</div></div>';
        echo '<div class="marketco-preview-toast">' . esc_html__('Great! We deliver to Yaba - ₦2,500', 'market-co-delivery-guard') . '</div>';
        echo '</div>';
        echo '</div></div>';
    }

    private function render_text_control(string $label, string $key, $value, bool $live = true): void
    {
        echo '<p><label>' . esc_html($label) . '<br />';
        echo '<input type="text" name="' . esc_attr($key) . '" value="' . esc_attr((string) $value) . '"' . ($live ? ' data-style-key="' . esc_attr($key) . '"' : '') . ' /></label></p>';
    }

    private function render_textarea_control(string $label, string $key, $value, bool $live = true): void
    {
        echo '<p><label>' . esc_html($label) . '<br />';
        echo '<textarea name="' . esc_attr($key) . '" rows="3"' . ($live ? ' data-style-key="' . esc_attr($key) . '"' : '') . '>' . esc_textarea((string) $value) . '</textarea></label></p>';
    }

    private function render_color_control(string $label, string $key, $value): void
    {
        echo '<p><label>' . esc_html($label) . '<br />';
        echo '<input type="text" class="marketco-color-picker" name="' . esc_attr($key) . '" value="' . esc_attr((string) $value) . '" data-style-key="' . esc_attr($key) . '" /></label></p>';
    }

    private function render_number_control(string $label, string $key, $value, float $min, float $max, string $suffix = '', float $step = 1): void
    {
        echo '<p><label>' . esc_html($label) . ($suffix ? ' (' . esc_html($suffix) . ')' : '') . '<br />';
        echo '<input type="number" name="' . esc_attr($key) . '" value="' . esc_attr((string) $value) . '" min="' . esc_attr((string) $min) . '" max="' . esc_attr((string) $max) . '" step="' . esc_attr((string) $step) . '" data-style-key="' . esc_attr($key) . '" /></label></p>';
    }

    private function render_select_control(string $label, string $key, $value, array $options): void
    {
        echo '<p><label>' . esc_html($label) . '<br />';
        echo '<select name="' . esc_attr($key) . '" data-style-key="' . esc_attr($key) . '">';
        foreach ($options as $option_value => $option_label) {
            echo '<option value="' . esc_attr((string) $option_value) . '" ' . selected((string) $value, (string) $option_value, false) . '>' . esc_html($option_label) . '</option>';
        }
        echo '</select></label></p>';
    }

    private function render_checkbox_control(string $label, string $key, $value): void
    {
        echo '<p><label><input type="checkbox" name="' . esc_attr($key) . '" value="1" ' . checked(!empty($value), true, false) . ' data-style-key="' . esc_attr($key) . '" /> ' . esc_html($label) . '</label></p>';
    }

    private function render_settings_tab(): void
    {
        $settings = $this->settings->get();
        echo '<div class="marketco-admin-card marketco-admin-card--wide">';
        echo '<form method="post" class="marketco-form">';
        wp_nonce_field('marketco_settings_action', 'marketco_nonce');
        echo '<input type="hidden" name="marketco_action" value="save_settings" />';
        echo '<input type="hidden" name="settings_section" value="general" />';

        $toggles = array(
            'guard_enabled' => __('Enable Delivery Guard', 'market-co-delivery-guard'),
            'geolocation_enabled' => __('Enable Geolocation Prompt', 'market-co-delivery-guard'),
            'gifting_enabled' => __('Enable Gifting Mode', 'market-co-delivery-guard'),
            'notice_banner_enabled' => __('Show delivery location notice banner (add-to-cart stays blocked)', 'market-co-delivery-guard'),
            'pickup_enabled' => __('Enable Pickup Option', 'market-co-delivery-guard'),
            'header_hook_enabled' => __('Auto-render selector in supported theme header', 'market-co-delivery-guard'),
        );

        foreach ($toggles as $key => $label) {
            echo '<p><label><input type="checkbox" name="' . esc_attr($key) . '" value="1" ' . checked(!empty($settings[$key]), true, false) . ' /> ' . esc_html($label) . '</label></p>';
        }

        echo '<p><label>' . esc_html__('Pickup address', 'market-co-delivery-guard') . '<br />';
        echo '<input type="text" name="pickup_address" value="' . esc_attr((string) $settings['pickup_address']) . '" /></label></p>';
        echo '<p><label>' . esc_html__('Pickup fee (₦)', 'market-co-delivery-guard') . '<br />';
        echo '<input type="number" name="pickup_fee" min="0" step="1" value="' . esc_attr((string) $settings['pickup_fee']) . '" /></label></p>';
        echo '<p><label>' . esc_html__('Blocked message', 'market-co-delivery-guard') . '<br />';
        echo '<textarea name="blocked_message" rows="4">' . esc_textarea((string) $settings['blocked_message']) . '</textarea></label></p>';
        echo '<p><label>' . esc_html__('Gifting explanation', 'market-co-delivery-guard') . '<br />';
        echo '<textarea name="gifting_explanation" rows="4">' . esc_textarea((string) $settings['gifting_explanation']) . '</textarea></label></p>';
        submit_button(__('Save Settings', 'market-co-delivery-guard'));
        echo '</form>';

        echo '<hr />';
        echo '<form method="post" class="marketco-form">';
        wp_nonce_field('marketco_clear_cache_action', 'marketco_nonce');
        echo '<input type="hidden" name="marketco_action" value="clear_cache" />';
        submit_button(__('Clear All Visitor Location Cache', 'market-co-delivery-guard'), 'secondary');
        echo '</form>';

        echo '<hr />';
        echo '<form method="post" class="marketco-form">';
        wp_nonce_field('marketco_settings_action', 'marketco_nonce');
        echo '<input type="hidden" name="marketco_action" value="save_settings" />';
        echo '<input type="hidden" name="settings_section" value="uninstall" />';
        echo '<p><label><input type="checkbox" name="cleanup_on_uninstall" value="1" ' . checked(!empty($settings['cleanup_on_uninstall']), true, false) . ' /> ' . esc_html__('Confirm data cleanup when this plugin is uninstalled', 'market-co-delivery-guard') . '</label></p>';
        submit_button(__('Save Uninstall Confirmation', 'market-co-delivery-guard'), 'secondary');
        echo '</form>';
        echo '</div>';
    }

    private function render_toggle_form(string $action, string $nonce_action, int $id, bool $active, string $active_label, string $inactive_label): void
    {
        echo '<form method="post" class="marketco-toggle-form">';
        wp_nonce_field($nonce_action, 'marketco_nonce');
        echo '<input type="hidden" name="marketco_action" value="' . esc_attr($action) . '" />';
        echo '<input type="hidden" name="item_id" value="' . esc_attr((string) $id) . '" />';
        echo '<input type="hidden" name="new_status" value="' . esc_attr($active ? '0' : '1') . '" />';
        submit_button($active ? $active_label : $inactive_label, $active ? 'marketco-toggle-active' : 'marketco-toggle-inactive', '', false);
        echo '</form>';
    }

    private function render_delete_form(string $action, string $nonce_action, int $id, string $label): string
    {
        ob_start();
        echo '<form method="post" class="marketco-delete-form">';
        wp_nonce_field($nonce_action, 'marketco_nonce');
        echo '<input type="hidden" name="marketco_action" value="' . esc_attr($action) . '" />';
        echo '<input type="hidden" name="item_id" value="' . esc_attr((string) $id) . '" />';
        submit_button($label, 'link marketco-delete-link', '', false);
        echo '</form>';

        return (string) ob_get_clean();
    }

    private function process_save_axis(): void
    {
        check_admin_referer('marketco_axis_action', 'marketco_nonce');

        $name = sanitize_text_field(wp_unslash($_POST['name'] ?? ''));
        if ('' === $name) {
            add_settings_error('marketco', 'marketco_axis_empty', __('Axis name is required.', 'market-co-delivery-guard'), 'error');
            return;
        }

        $id = absint($_POST['axis_id'] ?? 0);
        $this->repository->save_axis(array(
            'name' => $name,
            'fee' => (float) ($_POST['fee'] ?? 0),
            'is_active' => !empty($_POST['is_active']),
        ), $id);

        add_settings_error('marketco', 'marketco_axis_saved', __('Axis saved. Checkout fees now use the updated value.', 'market-co-delivery-guard'), 'success');
    }

    private function process_delete_axis(): void
    {
        check_admin_referer('marketco_axis_action', 'marketco_nonce');
        $id = absint($_POST['item_id'] ?? 0);
        $axis = $id ? $this->repository->get_axis($id) : null;

        if (!$axis) {
            add_settings_error('marketco', 'marketco_axis_missing', __('Axis not found.', 'market-co-delivery-guard'), 'error');
            return;
        }

        if ($axis['location_count'] > 0) {
            add_settings_error('marketco', 'marketco_axis_has_locations', __('Move or delete the locations in this axis before deleting it.', 'market-co-delivery-guard'), 'error');
            return;
        }

        $this->repository->delete_axis($id);
        add_settings_error('marketco', 'marketco_axis_deleted', __('Axis deleted.', 'market-co-delivery-guard'), 'success');
    }

    private function process_toggle_axis(): void
    {
        check_admin_referer('marketco_axis_action', 'marketco_nonce');
        $id = absint($_POST['item_id'] ?? 0);
        if ($id && $this->repository->get_axis($id)) {
            $this->repository->save_axis(array('is_active' => !empty($_POST['new_status'])), $id);
            add_settings_error('marketco', 'marketco_axis_toggled', __('Axis status updated.', 'market-co-delivery-guard'), 'success');
        }
    }

    private function process_save_location(): void
    {
        check_admin_referer('marketco_location_action', 'marketco_nonce');

        $id = absint($_POST['location_id'] ?? 0);
        $name = sanitize_text_field(wp_unslash($_POST['name'] ?? ''));
        $axis_id = absint($_POST['axis_id'] ?? 0);

        if ('' === $name || !$axis_id) {
            add_settings_error('marketco', 'marketco_location_invalid', __('Name and axis are required.', 'market-co-delivery-guard'), 'error');
            return;
        }

        $this->repository->save_location(array(
            'axis_id' => $axis_id,
            'name' => $name,
            'latitude' => (float) ($_POST['latitude'] ?? 0),
            'longitude' => (float) ($_POST['longitude'] ?? 0),
            'radius_km' => (float) ($_POST['radius_km'] ?? 2.5),
            'is_active' => !empty($_POST['is_active']),
        ), $id);

        add_settings_error('marketco', 'marketco_location_saved', __('Location saved. It is available in the selector immediately.', 'market-co-delivery-guard'), 'success');
    }

    private function process_delete_location(): void
    {
        check_admin_referer('marketco_location_action', 'marketco_nonce');
        $id = absint($_POST['item_id'] ?? 0);
        if ($id) {
            $this->repository->delete_location($id);
            add_settings_error('marketco', 'marketco_location_deleted', __('Location deleted.', 'market-co-delivery-guard'), 'success');
        }
    }

    private function process_bulk_locations(): void
    {
        check_admin_referer('marketco_bulk_action', 'marketco_nonce');

        $ids = array_map('absint', (array) ($_POST['location_ids'] ?? array()));
        $action = sanitize_text_field(wp_unslash($_POST['bulk_action'] ?? ''));

        if (!$ids || '' === $action) {
            add_settings_error('marketco', 'marketco_bulk_empty', __('Select locations and a bulk action.', 'market-co-delivery-guard'), 'error');
            return;
        }

        if ('activate' === $action || 'deactivate' === $action) {
            $this->repository->bulk_set_location_active($ids, 'activate' === $action);
        } elseif ('move' === $action) {
            $target = absint($_POST['target_axis_id'] ?? 0);
            if (!$this->repository->bulk_move_locations($ids, $target)) {
                add_settings_error('marketco', 'marketco_bulk_axis', __('Choose a valid target axis.', 'market-co-delivery-guard'), 'error');
                return;
            }
        }

        add_settings_error('marketco', 'marketco_bulk_done', __('Bulk action applied.', 'market-co-delivery-guard'), 'success');
    }

    private function process_save_settings(): void
    {
        check_admin_referer('marketco_settings_action', 'marketco_nonce');

        $raw = wp_unslash($_POST);
        $section = sanitize_text_field($raw['settings_section'] ?? 'general');
        $sections = array(
            'general' => array('guard_enabled', 'geolocation_enabled', 'gifting_enabled', 'notice_banner_enabled', 'pickup_enabled', 'header_hook_enabled'),
            'banner' => array('banner_shadow'),
            'uninstall' => array('cleanup_on_uninstall'),
        );
        $boolean_keys = $sections[$section] ?? $sections['general'];

        foreach ($boolean_keys as $key) {
            if (!array_key_exists($key, $raw)) {
                $raw[$key] = 0;
            }
        }

        $this->settings->update($raw);
        add_settings_error('marketco', 'marketco_settings_saved', __('Settings saved. Banner styles are now live.', 'market-co-delivery-guard'), 'success');
    }

    private function process_clear_cache(): void
    {
        check_admin_referer('marketco_clear_cache_action', 'marketco_nonce');
        $this->settings->clear_visitor_cache();
        add_settings_error('marketco', 'marketco_cache_cleared', __('Visitor location cache will be cleared on the next page load.', 'market-co-delivery-guard'), 'success');
    }
}
