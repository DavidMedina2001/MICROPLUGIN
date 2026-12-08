<?php
/**
 * Plugin Name: Contabilidad360
 * Description: Base contable multiempresa para WordPress.
 * Version: 0.1.0
 * Author: MICROSOFTWARE
 * Requires PHP: 7.4
 */
defined('ABSPATH') || exit;
require_once __DIR__ . '/includes/installer.php';
require_once __DIR__ . '/includes/company-access.php';
require_once __DIR__ . '/includes/company-validation.php';
require_once __DIR__ . '/includes/company-registration.php';
// Active company is a per-user, per-site preference, never an authorization grant.
function c360_active_company_id() {
    $id = (int) get_user_option('c360_active_company', get_current_user_id());
    return c360_company_can($id, 'read') ? $id : 0;
}
function c360_set_active_company($id) {
    if (!c360_company_can($id, 'read')) { return false; }
    if (c360_active_company_id() === $id) { return true; }
    return (bool) update_user_option(get_current_user_id(), 'c360_active_company', $id, false);
}
// Internal edit API: only the owner may change company identity fields.
// The membership join enforces authorization again at the point of mutation.
function c360_update_company($id, $name, $tax_id) {
    global $wpdb;
    if (!c360_company_can($id, 'manage_members')) {
        return new WP_Error('c360_forbidden', 'Acceso denegado.');
    }
    $fields = c360_validate_company_fields($name, $tax_id);
    if (is_wp_error($fields)) { return $fields; }
    $p = $wpdb->prefix . 'c360_';
    $previous = $wpdb->suppress_errors(true);
    try {
        $updated = $wpdb->query($wpdb->prepare(
            "UPDATE {$p}companies c INNER JOIN {$p}memberships m ON m.company_id = c.id SET c.name = %s, c.tax_id = %s WHERE c.id = %d AND m.user_id = %d AND BINARY m.role = 'owner'",
            $fields['name'], $fields['tax_id'], $id, get_current_user_id()
        ));
        if ($updated === false) {
            return new WP_Error('c360_company_update', 'No se pudo actualizar la empresa. Verifique el RUC.');
        }
        if ($updated === 0 && !c360_company_can($id, 'manage_members')) {
            return new WP_Error('c360_forbidden', 'Acceso denegado.');
        }
        return true;
    } finally {
        $wpdb->suppress_errors($previous);
    }
}
register_activation_hook(__FILE__, 'c360_install');
add_action('admin_menu', function () {
    add_menu_page('Contabilidad360', 'Contabilidad360', 'manage_options', 'contabilidad360', function () {
        if (!current_user_can('manage_options')) { wp_die('Acceso denegado'); }
        // Only POST requests with a valid nonce may create companies.
        echo '<div class="wrap"><h1>Contabilidad360</h1>';
        if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST') {
            // Member assignment uses a company-specific nonce and the owner-only API.
            if (isset($_POST['c360_add_member'])) {
                $raw = $_POST['c360_add_member'];
                $id = is_string($raw) ? filter_var(wp_unslash($raw), FILTER_VALIDATE_INT, array('options' => array('min_range' => 1))) : false;
                if ($id === false) { wp_die('Identificador inválido.'); }
                check_admin_referer('c360_add_member_' . $id, 'c360_member_nonce');
                $raw_user = isset($_POST['c360_member_user']) ? $_POST['c360_member_user'] : null;
                $user_id = is_string($raw_user) ? filter_var(wp_unslash($raw_user), FILTER_VALIDATE_INT, array('options' => array('min_range' => 1))) : false;
                $role = isset($_POST['c360_member_role']) && is_string($_POST['c360_member_role']) ? wp_unslash($_POST['c360_member_role']) : null;
                $result = c360_add_company_member($id, $user_id, $role);
                if (is_wp_error($result)) {
                    echo '<div class="notice notice-error"><p>' . esc_html($result->get_error_message()) . '</p></div>';
                } else {
                    echo '<div class="notice notice-success"><p>Usuario asignado correctamente.</p></div>';
                }
            } elseif (isset($_POST['c360_edit_company'])) {
                $raw = $_POST['c360_edit_company'];
                $id = is_string($raw) ? filter_var(wp_unslash($raw), FILTER_VALIDATE_INT, array('options' => array('min_range' => 1))) : false;
                if ($id === false) { wp_die('Identificador inválido.'); }
                check_admin_referer('c360_edit_company_' . $id, 'c360_edit_nonce');
                $name = isset($_POST['c360_edit_name']) && is_string($_POST['c360_edit_name']) ? wp_unslash($_POST['c360_edit_name']) : null;
                $tax_id = isset($_POST['c360_edit_tax_id']) && is_string($_POST['c360_edit_tax_id']) ? wp_unslash($_POST['c360_edit_tax_id']) : null;
                $result = c360_update_company($id, $name, $tax_id);
                if (is_wp_error($result)) {
                    echo '<div class="notice notice-error"><p>' . esc_html($result->get_error_message()) . '</p></div>';
                } else {
                    echo '<div class="notice notice-success"><p>Empresa actualizada correctamente.</p></div>';
                }
            } elseif (isset($_POST['c360_select_company'])) {
                check_admin_referer('c360_select_company', 'c360_select_nonce');
                $raw = $_POST['c360_select_company'];
                $id = is_string($raw) ? filter_var(wp_unslash($raw), FILTER_VALIDATE_INT, array('options' => array('min_range' => 1))) : false;
                if ($id !== false && c360_set_active_company($id)) {
                    echo '<div class="notice notice-success"><p>Empresa activa actualizada.</p></div>';
                } else {
                    echo '<div class="notice notice-error"><p>No se pudo seleccionar la empresa.</p></div>';
                }
            } else {
            check_admin_referer('c360_register_company', 'c360_nonce');
            $name = isset($_POST['c360_name']) && is_string($_POST['c360_name']) ? wp_unslash($_POST['c360_name']) : null;
            $tax_id = isset($_POST['c360_tax_id']) && is_string($_POST['c360_tax_id']) ? wp_unslash($_POST['c360_tax_id']) : null;
            $result = c360_register_company($name, $tax_id);
            if (is_wp_error($result)) {
                echo '<div class="notice notice-error"><p>' . esc_html($result->get_error_message()) . '</p></div>';
            } else {
                echo '<div class="notice notice-success"><p>Empresa registrada correctamente.</p></div>';
            }
        }
        }
        echo '<h2>Nueva empresa</h2><form method="post" action="' . esc_url(admin_url('admin.php?page=contabilidad360')) . '">';
        wp_nonce_field('c360_register_company', 'c360_nonce');
        echo '<p><label for="c360_name">Nombre empresarial</label><br><input class="regular-text" id="c360_name" name="c360_name" type="text" maxlength="190" required></p>';
        echo '<p><label for="c360_tax_id">RUC</label><br><input id="c360_tax_id" name="c360_tax_id" type="text" inputmode="numeric" pattern="[0-9]{13}" maxlength="13" required></p>';
        submit_button('Registrar empresa');
        echo '</form>';
        // List only memberships of the authenticated user, with recognized roles.
        global $wpdb;
        $p = $wpdb->prefix . 'c360_';
        $companies = $wpdb->get_results($wpdb->prepare(
            "SELECT c.id, c.name, c.tax_id, m.role FROM {$p}companies c INNER JOIN {$p}memberships m ON c.id = m.company_id WHERE m.user_id = %d AND m.role IN ('owner','accountant','viewer') ORDER BY c.name, c.id",
            get_current_user_id()
        ));
        echo '<h2>Mis empresas</h2>';
        if ($wpdb->last_error) {
            echo '<p>No se pudo consultar el listado.</p>';
        } elseif (!$companies) {
            echo '<p>No tienes empresas asignadas.</p>';
        } else {
            echo '<table class="widefat striped"><thead><tr><th>Empresa</th><th>RUC</th><th>Rol</th><th>Empresa activa</th><th>Edición</th><th>Miembros</th></tr></thead><tbody>';
            $roles = array('owner' => 'Propietario', 'accountant' => 'Contador', 'viewer' => 'Consultor');
            foreach ($companies as $company) {
                if (!c360_company_can((int) $company->id, 'read')) { continue; }
                echo '<tr><td>' . esc_html($company->name) . '</td><td>' . esc_html($company->tax_id) . '</td><td>' . esc_html($roles[$company->role]) . '</td><td>';
                if (c360_active_company_id() === (int) $company->id) {
                    echo 'Activa';
                } else {
                    echo '<form method="post" action="' . esc_url(admin_url('admin.php?page=contabilidad360')) . '">';
                    wp_nonce_field('c360_select_company', 'c360_select_nonce');
                    echo '<button class="button" name="c360_select_company" value="' . esc_attr($company->id) . '">Seleccionar</button></form>';
                }
                echo '</td><td>';
                // Only owners see an edit form; the update API independently enforces ownership.
                if (c360_company_can((int) $company->id, 'manage_members')) {
                    echo '<details><summary>Editar</summary><form method="post" action="' . esc_url(admin_url('admin.php?page=contabilidad360')) . '">';
                    echo '<input type="hidden" name="c360_edit_nonce" value="' . esc_attr(wp_create_nonce('c360_edit_company_' . (int) $company->id)) . '">';
                    echo '<label>Nombre <input type="text" name="c360_edit_name" maxlength="190" required value="' . esc_attr($company->name) . '"></label><br>';
                    echo '<label>RUC <input type="text" name="c360_edit_tax_id" inputmode="numeric" pattern="[0-9]{13}" maxlength="13" required value="' . esc_attr($company->tax_id) . '"></label><br>';
                    echo '<button class="button" name="c360_edit_company" value="' . esc_attr($company->id) . '">Guardar cambios</button></form></details>';
                }
                echo '</td><td>';
                if (c360_company_can((int) $company->id, 'manage_members')) {
                    // Read-only directory: the API independently rechecks ownership and company scope.
                    $members = c360_list_company_members((int) $company->id);
                    if (is_wp_error($members)) {
                        echo '<p>No se pudo consultar los miembros.</p>';
                    } else {
                        echo '<details><summary>Ver miembros</summary>';
                        if (!$members) {
                            echo '<p>No hay miembros disponibles.</p>';
                        } else {
                            echo '<ul class="c360-member-directory" data-company-id="' . esc_attr($company->id) . '">';
                            foreach ($members as $member) {
                                echo '<li>ID ' . esc_html((string) $member['user_id']) . ' — ' . esc_html($roles[$member['role']] ?? 'Rol desconocido') . '</li>';
                            }
                            echo '</ul>';
                        }
                        echo '</details>';
                    }
                    echo '<details><summary>Asignar usuario</summary><form method="post" action="' . esc_url(admin_url('admin.php?page=contabilidad360')) . '">';
                    echo '<input type="hidden" name="c360_member_nonce" value="' . esc_attr(wp_create_nonce('c360_add_member_' . (int) $company->id)) . '">';
                    echo '<label>ID de usuario WordPress <input type="number" min="1" step="1" name="c360_member_user" required></label><br>';
                    echo '<label>Rol <select name="c360_member_role"><option value="accountant">Contador</option><option value="viewer">Consultor</option></select></label><br>';
                    echo '<button class="button" name="c360_add_member" value="' . esc_attr($company->id) . '">Asignar</button></form></details>';
                }
                echo '</td></tr>';
            }
            echo '</tbody></table>';
        }
        echo '</div>';
    }, 'dashicons-chart-area');
});
