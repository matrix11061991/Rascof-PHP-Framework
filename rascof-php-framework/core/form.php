<?php
/**
 * Rascof — aides pour écrire des formulaires Bootstrap en une ligne.
 *
 * <?= form_open('/posts', 'POST', ['files' => true]) ?>
 *   <?= form_field('title', 'Titre', ['value' => $item['title'] ?? '', 'required' => true]) ?>
 *   <?= form_field('body', 'Texte', ['type' => 'textarea', 'rows' => 6]) ?>
 *   <?= form_field('role', 'Rôle', ['type' => 'select', 'options' => ['user' => 'Élève', 'admin' => 'Admin']]) ?>
 *   <?= form_field('published', 'Publié', ['type' => 'checkbox', 'value' => $item['published'] ?? 0]) ?>
 *   <button class="btn btn-primary">Enregistrer</button>
 * </form>
 */

/** Ouvre un <form> avec jeton CSRF et méthode simulée (PUT, DELETE…). */
function form_open(string $action, string $method = 'POST', array $opts = []): string
{
    $method = strtoupper($method);
    $real = in_array($method, ['GET', 'POST'], true) ? $method : 'POST';

    $attrs = ' method="' . strtolower($real) . '" action="' . e(url($action)) . '"';
    if (!empty($opts['files'])) {
        $attrs .= ' enctype="multipart/form-data"';
    }
    if (!empty($opts['class'])) {
        $attrs .= ' class="' . e($opts['class']) . '"';
    }
    if (!empty($opts['confirm'])) {
        $attrs .= ' data-confirm="' . e($opts['confirm']) . '"';
    }

    $html = '<form' . $attrs . ' novalidate>';
    if ($real === 'POST') {
        $html .= csrf_field();
        if ($method !== 'POST') {
            $html .= method_field($method);
        }
    }
    return $html;
}

/**
 * Champ complet (libellé + contrôle + message d'erreur).
 * Options : type, value, options (select), required, help, rows, placeholder, attrs (tableau)
 */
function form_field(string $name, string $label, array $o = []): string
{
    $type = $o['type'] ?? 'text';
    $id = 'f_' . $name;
    $error = field_error($name);
    $isPassword = $type === 'password';

    $value = $o['value'] ?? '';
    if (!$isPassword && $type !== 'file') {
        $value = old($name, $value);
    }
    if ($type === 'datetime-local' && is_string($value) && $value !== '') {
        $value = str_replace(' ', 'T', substr($value, 0, 16));
    }

    $extra = '';
    foreach (($o['attrs'] ?? []) as $k => $v) {
        $extra .= ' ' . e($k) . '="' . e($v) . '"';
    }
    if (!empty($o['required'])) {
        $extra .= ' required';
    }
    if (!empty($o['placeholder'])) {
        $extra .= ' placeholder="' . e($o['placeholder']) . '"';
    }
    $invalid = $error ? ' is-invalid' : '';

    $feedback = $error ? '<div class="invalid-feedback d-block">' . e($error) . '</div>' : '';
    $help = !empty($o['help']) ? '<div class="form-text">' . e($o['help']) . '</div>' : '';
    $star = !empty($o['required']) ? ' <span class="text-danger" aria-hidden="true">*</span>' : '';

    if ($type === 'checkbox') {
        $checked = old_input_present() ? !empty($value) : !empty($o['value']);
        return '<div class="mb-3"><div class="form-check">'
            . '<input type="hidden" name="' . e($name) . '" value="0">'
            . '<input class="form-check-input' . $invalid . '" type="checkbox" id="' . e($id) . '" name="' . e($name) . '" value="1"'
            . ($checked ? ' checked' : '') . $extra . '>'
            . '<label class="form-check-label" for="' . e($id) . '">' . e($label) . '</label></div>'
            . $feedback . $help . '</div>';
    }

    $html = '<div class="mb-3"><label class="form-label" for="' . e($id) . '">' . e($label) . $star . '</label>';

    if ($type === 'textarea') {
        $html .= '<textarea class="form-control' . $invalid . '" id="' . e($id) . '" name="' . e($name) . '" rows="'
            . (int) ($o['rows'] ?? 4) . '"' . $extra . '>' . e($value) . '</textarea>';
    } elseif ($type === 'select') {
        $html .= '<select class="form-select' . $invalid . '" id="' . e($id) . '" name="' . e($name) . '"' . $extra . '>';
        if (!empty($o['empty'])) {
            $html .= '<option value="">' . e($o['empty']) . '</option>';
        }
        foreach (($o['options'] ?? []) as $optValue => $optLabel) {
            $html .= '<option value="' . e($optValue) . '"' . ((string) $optValue === (string) $value ? ' selected' : '')
                . '>' . e($optLabel) . '</option>';
        }
        $html .= '</select>';
    } elseif ($type === 'file') {
        $html .= '<input class="form-control' . $invalid . '" type="file" id="' . e($id) . '" name="' . e($name) . '"' . $extra . '>';
    } else {
        $html .= '<input class="form-control' . $invalid . '" type="' . e($type) . '" id="' . e($id) . '" name="' . e($name)
            . '" value="' . e($isPassword ? '' : $value) . '"' . $extra . '>';
    }

    return $html . $feedback . $help . '</div>';
}
