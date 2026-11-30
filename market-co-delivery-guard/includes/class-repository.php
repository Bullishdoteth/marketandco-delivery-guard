<?php

if (!defined('ABSPATH')) {
    exit;
}

final class Marketco_DG_Repository
{
    public function get_axes(bool $include_inactive = true): array
    {
        global $wpdb;
        $where = $include_inactive ? '' : ' WHERE a.is_active = 1';
        $sql = "SELECT a.*, (SELECT COUNT(*) FROM {$wpdb->prefix}marketco_delivery_locations l WHERE l.axis_id = a.id) AS location_count
FROM {$wpdb->prefix}marketco_delivery_axis a{$where}
ORDER BY a.sort_order ASC, a.id ASC";

        return array_map(array($this, 'cast_axis'), $wpdb->get_results($sql, ARRAY_A));
    }

    public function get_active_axes(): array
    {
        return $this->get_axes(false);
    }

    public function get_axis(int $axis_id): ?array
    {
        global $wpdb;
        $sql = $wpdb->prepare(
            "SELECT a.*, (SELECT COUNT(*) FROM {$wpdb->prefix}marketco_delivery_locations l WHERE l.axis_id = a.id) AS location_count
FROM {$wpdb->prefix}marketco_delivery_axis a WHERE a.id = %d LIMIT 1",
            $axis_id
        );
        $row = $wpdb->get_row($sql, ARRAY_A);

        return $row ? $this->cast_axis($row) : null;
    }

    public function save_axis(array $data, int $axis_id = 0): int
    {
        global $wpdb;
        $payload = array(
            'name' => sanitize_text_field($data['name'] ?? ''),
            'fee' => max(0, (float) ($data['fee'] ?? 0)),
            'is_active' => !empty($data['is_active']) ? 1 : 0,
            'sort_order' => isset($data['sort_order']) ? (int) $data['sort_order'] : 0,
        );
        $format = array('%s', '%f', '%d', '%d');

        if ($axis_id > 0) {
            $wpdb->update(Marketco_DG_Database::axis_table(), $payload, array('id' => $axis_id), $format, array('%d'));
            return $axis_id;
        }

        $wpdb->insert(Marketco_DG_Database::axis_table(), $payload, $format);

        return (int) $wpdb->insert_id;
    }

    public function delete_axis(int $axis_id): bool
    {
        global $wpdb;

        return false !== $wpdb->delete(Marketco_DG_Database::axis_table(), array('id' => $axis_id), array('%d'));
    }

    public function get_locations(array $args = array()): array
    {
        global $wpdb;
        $where = array('1=1');
        $values = array();

        if (!empty($args['search'])) {
            $where[] = 'l.name LIKE %s';
            $values[] = '%' . $wpdb->esc_like(sanitize_text_field($args['search'])) . '%';
        }

        if (!empty($args['axis_id'])) {
            $where[] = 'l.axis_id = %d';
            $values[] = absint($args['axis_id']);
        }

        if (isset($args['active']) && '' !== $args['active']) {
            $where[] = 'l.is_active = %d';
            $values[] = absint($args['active']) ? 1 : 0;
        }

        if (!empty($args['ids']) && is_array($args['ids'])) {
            $ids = array_values(array_filter(array_map('absint', $args['ids'])));
            if ($ids) {
                $where[] = 'l.id IN (' . implode(',', array_fill(0, count($ids), '%d')) . ')';
                $values = array_merge($values, $ids);
            }
        }

        $sql = "SELECT l.*, a.name AS axis_name, a.fee AS axis_fee, a.is_active AS axis_is_active
FROM {$wpdb->prefix}marketco_delivery_locations l
INNER JOIN {$wpdb->prefix}marketco_delivery_axis a ON a.id = l.axis_id
WHERE " . implode(' AND ', $where) . "
ORDER BY a.sort_order ASC, l.sort_order ASC, l.name ASC";

        if ($values) {
            $sql = $wpdb->prepare($sql, $values);
        }

        return array_map(array($this, 'cast_location'), $wpdb->get_results($sql, ARRAY_A));
    }

    public function get_active_locations(): array
    {
        return $this->get_locations(array('active' => 1));
    }

    public function get_location(int $location_id, bool $active_only = false): ?array
    {
        $args = array('ids' => array($location_id));
        if ($active_only) {
            $args['active'] = 1;
        }
        $locations = $this->get_locations($args);

        return $locations[0] ?? null;
    }

    public function save_location(array $data, int $location_id = 0): int
    {
        global $wpdb;
        $payload = array(
            'axis_id' => absint($data['axis_id'] ?? 0),
            'name' => sanitize_text_field($data['name'] ?? ''),
            'latitude' => (float) ($data['latitude'] ?? 0),
            'longitude' => (float) ($data['longitude'] ?? 0),
            'radius_km' => max(0.1, (float) ($data['radius_km'] ?? 2.5)),
            'is_active' => !empty($data['is_active']) ? 1 : 0,
            'sort_order' => isset($data['sort_order']) ? (int) $data['sort_order'] : 0,
        );
        $format = array('%d', '%s', '%f', '%f', '%f', '%d', '%d');

        if ($location_id > 0) {
            $wpdb->update(Marketco_DG_Database::locations_table(), $payload, array('id' => $location_id), $format, array('%d'));
            return $location_id;
        }

        $wpdb->insert(Marketco_DG_Database::locations_table(), $payload, $format);

        return (int) $wpdb->insert_id;
    }

    public function delete_location(int $location_id): bool
    {
        global $wpdb;

        return false !== $wpdb->delete(Marketco_DG_Database::locations_table(), array('id' => $location_id), array('%d'));
    }

    public function bulk_set_location_active(array $ids, bool $active): int
    {
        global $wpdb;
        $ids = array_values(array_filter(array_map('absint', $ids)));
        if (!$ids) {
            return 0;
        }
        $placeholders = implode(',', array_fill(0, count($ids), '%d'));
        $sql = $wpdb->prepare(
            "UPDATE {$wpdb->prefix}marketco_delivery_locations SET is_active = %d WHERE id IN ({$placeholders})",
            array_merge(array($active ? 1 : 0), $ids)
        );

        return (int) $wpdb->query($sql);
    }

    public function bulk_move_locations(array $ids, int $axis_id): int
    {
        global $wpdb;
        $ids = array_values(array_filter(array_map('absint', $ids)));
        if (!$ids || !$this->get_axis($axis_id)) {
            return 0;
        }
        $placeholders = implode(',', array_fill(0, count($ids), '%d'));
        $sql = $wpdb->prepare(
            "UPDATE {$wpdb->prefix}marketco_delivery_locations SET axis_id = %d WHERE id IN ({$placeholders})",
            array_merge(array($axis_id), $ids)
        );

        return (int) $wpdb->query($sql);
    }

    public function count_active_locations(): int
    {
        global $wpdb;
        $sql = "SELECT COUNT(*) FROM {$wpdb->prefix}marketco_delivery_locations l
INNER JOIN {$wpdb->prefix}marketco_delivery_axis a ON a.id = l.axis_id
WHERE l.is_active = 1 AND a.is_active = 1";

        return (int) $wpdb->get_var($sql);
    }

    private function cast_axis(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['fee'] = (float) $row['fee'];
        $row['is_active'] = (bool) $row['is_active'];
        $row['sort_order'] = (int) $row['sort_order'];
        $row['location_count'] = (int) ($row['location_count'] ?? 0);

        return $row;
    }

    private function cast_location(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['axis_id'] = (int) $row['axis_id'];
        $row['latitude'] = (float) $row['latitude'];
        $row['longitude'] = (float) $row['longitude'];
        $row['radius_km'] = (float) $row['radius_km'];
        $row['is_active'] = (bool) $row['is_active'];
        $row['sort_order'] = (int) $row['sort_order'];
        $row['axis_fee'] = (float) ($row['axis_fee'] ?? 0);
        $row['axis_is_active'] = (bool) ($row['axis_is_active'] ?? false);

        return $row;
    }
}
