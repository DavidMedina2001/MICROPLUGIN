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

// Assign an existing site user as accountant or viewer.
// Deliberately does not replace memberships or grant ownership.
function c360_add_company_member($company_id, $user_id, $role) {
    global $wpdb;
    if (!c360_company_can($company_id, 'manage_members')) {
        return new WP_Error('c360_forbidden', 'Acceso denegado.');
    }
    if (!is_int($user_id) || $user_id <= 0 || !get_userdata($user_id)
        || !is_user_member_of_blog($user_id, get_current_blog_id())
        || !in_array($role, array('accountant', 'viewer'), true)) {
        return new WP_Error('c360_invalid_member', 'Usuario o rol inválido.');
    }
    $p = $wpdb->prefix . 'c360_';
    $previous = $wpdb->suppress_errors(true);
    try {
        // Recheck ownership in the mutation; the composite primary key rejects duplicates.
        $inserted = $wpdb->query($wpdb->prepare(
            "INSERT INTO {$p}memberships (company_id, user_id, role)
             SELECT c.id, %d, %s FROM {$p}companies c
             INNER JOIN {$p}memberships m ON m.company_id = c.id
             WHERE c.id = %d AND m.user_id = %d AND BINARY m.role = 'owner'",
            $user_id, $role, $company_id, get_current_user_id()
        ));
        if ($inserted !== 1) {
            return new WP_Error('c360_member_insert', 'No se pudo asignar el usuario. Verifique los permisos y la membresía existente.');
        }
        return true;
    } finally {
        $wpdb->suppress_errors($previous);
    }
}

// Owner-only member directory. Return IDs and roles, never a global user list.
// Recheck ownership in the read query to keep results company-scoped.
function c360_list_company_members($company_id) {
    global $wpdb;
    if (!c360_company_can($company_id, 'manage_members')) {
        return new WP_Error('c360_forbidden', 'Acceso denegado.');
    }
    $p = $wpdb->prefix . 'c360_';
    $members = $wpdb->get_results($wpdb->prepare(
        "SELECT m.user_id, m.role FROM {$p}memberships m
         INNER JOIN {$p}companies c ON c.id = m.company_id
         INNER JOIN {$p}memberships a ON a.company_id = c.id
         WHERE c.id = %d AND a.user_id = %d AND BINARY a.role = 'owner'
         AND BINARY m.role IN ('owner', 'accountant', 'viewer')
         ORDER BY m.user_id",
        $company_id, get_current_user_id()
    ), ARRAY_A);
    if ($wpdb->last_error || !is_array($members)) {
        return new WP_Error('c360_member_list', 'No se pudo consultar los miembros.');
    }
    if (!c360_company_can($company_id, 'manage_members')) {
        return new WP_Error('c360_forbidden', 'Acceso denegado.');
    }
    return $members;
}
