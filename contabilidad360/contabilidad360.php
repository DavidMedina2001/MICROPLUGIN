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
        echo '<div class="wrap"><h1>Contabilidad360</h1><p>Versión 0.1.0 — Base multiempresa. Los módulos operativos están pendientes.</p></div>';
    }, 'dashicons-chart-area');
});
