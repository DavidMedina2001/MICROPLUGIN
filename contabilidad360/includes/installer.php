<?php
defined('ABSPATH') || exit;
function c360_install() {
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $p = $wpdb->prefix . 'c360_';
    $collate = $wpdb->get_charset_collate();
    dbDelta("CREATE TABLE {$p}companies (
        id bigint unsigned NOT NULL AUTO_INCREMENT,
        name varchar(190) NOT NULL,
        tax_id varchar(20) NOT NULL,
        created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        UNIQUE KEY tax_id (tax_id)
    ) $collate;");
    dbDelta("CREATE TABLE {$p}memberships (
        company_id bigint unsigned NOT NULL,
        user_id bigint unsigned NOT NULL,
        role varchar(30) NOT NULL,
        PRIMARY KEY  (company_id,user_id),
        KEY user_id (user_id)
    ) $collate;");
    foreach (array('companies', 'memberships') as $suffix) {
        $table = $p . $suffix;
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) !== $table) {
            wp_die('Contabilidad360: no se pudo crear el esquema inicial.');
        }
    }
    update_option('c360_schema_version', '0.1.0');
}
