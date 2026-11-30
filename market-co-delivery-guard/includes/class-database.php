<?php

if (!defined('ABSPATH')) {
    exit;
}

final class Marketco_DG_Database
{
    public static function axis_table(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'marketco_delivery_axis';
    }

    public static function locations_table(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'marketco_delivery_locations';
    }

    public static function create_tables(): void
    {
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        $axis_table = self::axis_table();
        $locations_table = self::locations_table();

        $sql = "CREATE TABLE {$axis_table} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
name varchar(120) NOT NULL,
fee decimal(10,2) unsigned NOT NULL DEFAULT 0.00,
is_active tinyint(1) NOT NULL DEFAULT 1,
sort_order int(11) NOT NULL DEFAULT 0,
created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
PRIMARY KEY  (id),
KEY is_active (is_active)
) {$charset};";

        dbDelta($sql);

        $sql = "CREATE TABLE {$locations_table} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
axis_id bigint(20) unsigned NOT NULL,
name varchar(180) NOT NULL,
latitude decimal(10,7) NOT NULL DEFAULT 6.5000000,
longitude decimal(10,7) NOT NULL DEFAULT 3.3500000,
radius_km decimal(8,2) unsigned NOT NULL DEFAULT 2.50,
is_active tinyint(1) NOT NULL DEFAULT 1,
sort_order int(11) NOT NULL DEFAULT 0,
created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
PRIMARY KEY  (id),
KEY axis_id (axis_id),
KEY is_active (is_active),
KEY name (name)
) {$charset};";

        dbDelta($sql);
    }

    public static function seed(): void
    {
        global $wpdb;

        if (get_option('marketco_delivery_seeded', false)) {
            return;
        }

        $axes = array(
            array('name' => 'Axis 1', 'fee' => 1500),
            array('name' => 'Axis 2 2', 'fee' => 2500),
            array('name' => 'Axis 3', 'fee' => 2500),
            array('name' => 'Axis 4', 'fee' => 2500),
            array('name' => 'Axis 5', 'fee' => 3000),
            array('name' => 'Axis 6', 'fee' => 3500),
        );

        $axis_ids = array();

        foreach ($axes as $index => $axis) {
            $wpdb->insert(
                self::axis_table(),
                array(
                    'name' => $axis['name'],
                    'fee' => $axis['fee'],
                    'is_active' => 1,
                    'sort_order' => $index + 1,
                ),
                array('%s', '%f', '%d', '%d')
            );
            $axis_ids[$index + 1] = (int) $wpdb->insert_id;
        }

        $locations = array(
            1 => array(
                'Ojota' => array(6.5153, 3.3577),
                'Ogudu' => array(6.5240, 3.3650),
                'Maryland' => array(6.5283, 3.3750),
                'Ikeja GRA' => array(6.5760, 3.3390),
            ),
            2 => array(
                'Bariga' => array(6.5230, 3.3820),
                'Gbagada' => array(6.5330, 3.3750),
                'Oworonshoki' => array(6.5260, 3.3920),
                'Ebute-Metta' => array(6.4930, 3.3770),
            ),
            3 => array(
                'Agidingbi' => array(6.5730, 3.3460),
                'Ojodu Berger' => array(6.6030, 3.3420),
                'Berger' => array(6.6050, 3.3370),
                'Omole Phase 1 & 2' => array(6.5850, 3.3200),
                'Olowora' => array(6.6200, 3.3350),
                'Shangisha' => array(6.6150, 3.3300),
                'Ikosi Ketu' => array(6.6250, 3.3450),
                'Ketu' => array(6.6410, 3.3460),
                'Alapere' => array(6.6380, 3.3560),
                'Magodo Phase 1 & 2' => array(6.6200, 3.3650),
            ),
            4 => array(
                'Mile 12' => array(6.6170, 3.3980),
                'Irawo' => array(6.6180, 3.3900),
                'Owode' => array(6.6190, 3.3840),
                'Idiroko' => array(6.6210, 3.3740),
                'Anthony' => array(6.5860, 3.3660),
                'Obanikoro' => array(6.5690, 3.3700),
                'Palmgrove' => array(6.5500, 3.3680),
                'Shomolu' => array(6.5300, 3.3950),
                'Onipanu' => array(6.5200, 3.3900),
                'Fadeyi' => array(6.5050, 3.3700),
                'Yaba' => array(6.5090, 3.3650),
                'Akoka' => array(6.5100, 3.3760),
                'Sabo Yaba' => array(6.5100, 3.3600),
                'Jibowu' => array(6.4930, 3.3600),
                'Mushin' => array(6.5200, 3.3470),
                'Surulere' => array(6.5000, 3.3400),
                'Ojuelegba' => array(6.5050, 3.3450),
                'Costain' => array(6.4930, 3.3480),
            ),
            5 => array(
                'Ijaiye' => array(6.6500, 3.2900),
                'Ogba' => array(6.6250, 3.3050),
                'Iju Ishaga' => array(6.6500, 3.3100),
                'Fagba' => array(6.6550, 3.3250),
                'Dopemu' => array(6.6400, 3.3250),
                'Obawole' => array(6.6450, 3.3150),
                'College Road' => array(6.6000, 3.3200),
                'Ikeja' => array(6.5950, 3.3300),
                'Agege' => array(6.6200, 3.2750),
                'Cement' => array(6.6000, 3.2850),
                'Mangoro' => array(6.5900, 3.3000),
            ),
            6 => array(
                'Egbeda' => array(6.6500, 3.2450),
                'Akowonjo' => array(6.6600, 3.2600),
                'Shasha' => array(6.6550, 3.2450),
                'Ikotun' => array(6.6800, 3.2500),
                'Igando' => array(6.6700, 3.2250),
                'Ejigbo' => array(6.6900, 3.2400),
                'Gates' => array(6.6450, 3.2500),
                'Okota' => array(6.6000, 3.2600),
                'Ago Palace' => array(6.5700, 3.2500),
                'Festac' => array(6.4700, 3.2500),
                'Isolo' => array(6.5400, 3.2700),
            ),
        );

        $sort = 1;

        foreach ($locations as $axis_number => $items) {
            foreach ($items as $name => $coordinates) {
                $wpdb->insert(
                    self::locations_table(),
                    array(
                        'axis_id' => $axis_ids[$axis_number],
                        'name' => $name,
                        'latitude' => $coordinates[0],
                        'longitude' => $coordinates[1],
                        'radius_km' => 2.5,
                        'is_active' => 1,
                        'sort_order' => $sort,
                    ),
                    array('%d', '%s', '%f', '%f', '%f', '%d', '%d')
                );
                $sort++;
            }
        }

        update_option('marketco_delivery_seeded', 1, false);
    }
}
