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
register_activation_hook(__FILE__, 'c360_install');
add_action('admin_menu', function () {
    add_menu_page('Contabilidad360', 'Contabilidad360', 'manage_options', 'contabilidad360', function () {
        if (!current_user_can('manage_options')) { wp_die('Acceso denegado'); }
        // Only POST requests with a valid nonce may create companies.
        echo '<div class="wrap"><h1>Contabilidad360</h1>';
        if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST') {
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
        echo '<h2>Nueva empresa</h2><form method="post" action="' . esc_url(admin_url('admin.php?page=contabilidad360')) . '">';
        wp_nonce_field('c360_register_company', 'c360_nonce');
        echo '<p><label for="c360_name">Nombre empresarial</label><br><input class="regular-text" id="c360_name" name="c360_name" type="text" maxlength="190" required></p>';
        echo '<p><label for="c360_tax_id">RUC</label><br><input id="c360_tax_id" name="c360_tax_id" type="text" inputmode="numeric" pattern="[0-9]{13}" maxlength="13" required></p>';
        submit_button('Registrar empresa');
        echo '</form></div>';
    }, 'dashicons-chart-area');
});
