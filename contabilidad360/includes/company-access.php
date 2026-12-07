<?php
/**
 * Company-scoped authorization. Internal API; no HTTP endpoints.
 * WordPress administrators do not implicitly receive company access.
 */
defined('ABSPATH') || exit;

function c360_company_can($company_id, $permission) {
    global $wpdb;
    $user_id = get_current_user_id();
    if (!$user_id || !is_int($company_id) || $company_id <= 0) {
        return false;
    }
    $permissions = array(
        'owner' => array('read', 'write', 'manage_members'),
        'accountant' => array('read', 'write'),
        'viewer' => array('read'),
    );
    $p = $wpdb->prefix . 'c360_';
    $role = $wpdb->get_var($wpdb->prepare(
        "SELECT m.role FROM {$p}memberships m INNER JOIN {$p}companies c ON c.id = m.company_id WHERE m.company_id = %d AND m.user_id = %d",
        $company_id,
        $user_id
    ));
    return is_string($role) && isset($permissions[$role])
        && in_array($permission, $permissions[$role], true);
}
