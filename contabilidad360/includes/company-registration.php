<?php
/**
 * Internal company registration API. No HTTP endpoint.
 * Caller must enforce nonce checks when exposing a form.
 * Requires transactional InnoDB tables; fails closed otherwise.
 */
defined('ABSPATH') || exit;
require_once __DIR__ . '/company-validation.php';

function c360_register_company($name, $tax_id) {
    global $wpdb;
    $user_id = get_current_user_id();
    if (!$user_id || !current_user_can('manage_options')) {
        return new WP_Error('c360_forbidden', 'Acceso denegado.');
    }
    $fields = c360_validate_company_fields($name, $tax_id);
    if (is_wp_error($fields)) {
        return $fields;
    }
    $p = $wpdb->prefix . 'c360_';
    foreach (array('companies', 'memberships') as $suffix) {
        $engine = $wpdb->get_var($wpdb->prepare(
            'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s',
            $p . $suffix
        ));
        if (strtolower((string) $engine) !== 'innodb') {
            return new WP_Error('c360_storage', 'Se requieren tablas transaccionales.');
        }
    }
    $previous = $wpdb->suppress_errors(true);
    try {
        if ($wpdb->query('START TRANSACTION') === false) {
            return new WP_Error('c360_storage', 'No se pudo iniciar el registro.');
        }
        $inserted = $wpdb->insert($p . 'companies', $fields, array('%s', '%s'));
        if ($inserted !== 1) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('c360_company_insert', 'No se pudo registrar la empresa. Verifique que el RUC no esté duplicado.');
        }
        $id = (int) $wpdb->insert_id;
        if ($id <= 0 || $wpdb->insert($p . 'memberships', array(
            'company_id' => $id, 'user_id' => $user_id, 'role' => 'owner'
        ), array('%d', '%d', '%s')) !== 1) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('c360_membership_insert', 'No se pudo asignar el propietario.');
        }
        if ($wpdb->query('COMMIT') === false) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('c360_storage', 'No se pudo confirmar el registro.');
        }
        return $id;
    } catch (Throwable $e) {
        $wpdb->query('ROLLBACK');
        return new WP_Error('c360_storage', 'No se pudo completar el registro.');
    } finally {
        $wpdb->suppress_errors($previous);
    }
}
