<?php
/**
 * Internal validation for company registration.
 * RUC validation is structural only; it does not verify SRI registration.
 */
defined('ABSPATH') || exit;

function c360_validate_company_fields($name, $tax_id) {
    if (!is_string($name) || !is_string($tax_id)) {
        return new WP_Error('c360_invalid_fields', 'Los campos deben ser texto.');
    }
    $name = trim($name);
    $tax_id = trim($tax_id);
    if ($name === '' || sanitize_text_field($name) !== $name ||
        preg_match('//u', $name) !== 1 ||
        preg_match('/^.{1,190}$/usD', $name) !== 1) {
        return new WP_Error('c360_invalid_name', 'Nombre de empresa inválido.');
    }
    if (preg_match('/^[0-9]{13}$/D', $tax_id) !== 1 ||
        substr($tax_id, -3) === '000' ||
        $tax_id === str_repeat($tax_id[0], 13)) {
        return new WP_Error('c360_invalid_ruc', 'El RUC debe contener 13 dígitos y un establecimiento distinto de 000.');
    }
    return array('name' => $name, 'tax_id' => $tax_id);
}
