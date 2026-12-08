<?php
// Gestion des comptes (réservée aux administrateurs : voir app/routes.php).

function admin_users_index()
{
    $q = trim((string) input('q', ''));
    $sql = 'SELECT id, name, email, role, active, created_at FROM users';
    $params = [];
    if ($q !== '') {
        $sql .= ' WHERE name LIKE ? OR email LIKE ?';
        $params = ['%' . $q . '%', '%' . $q . '%'];
    }
    $page = db_paginate($sql . ' ORDER BY id DESC', $params, 15);
    view('admin/users', ['title' => 'Utilisateurs', 'page' => $page, 'q' => $q]);
}

function admin_users_update(int $id)
{
    $user = db_find('users', $id) ?? abort(404);
    if ($id === auth_id()) {
        flash_error('Vous ne pouvez pas modifier votre propre rôle ici (utilisez « Mon profil »).');
        back('/admin/users');
    }
    $role = (string) input('role');
    if (!in_array($role, ['user', 'admin'], true)) {
        abort(422, 'Rôle invalide.');
    }
    db_update('users', [
        'role'       => $role,
        'active'     => input('active') ? 1 : 0,
        'updated_at' => now(),
    ], ['id' => $user['id']]);

    flash_success('Compte mis à jour.');
    back('/admin/users');
}

function admin_users_delete(int $id)
{
    db_find('users', $id) ?? abort(404);
    if ($id === auth_id()) {
        flash_error('Vous ne pouvez pas supprimer votre propre compte.');
        back('/admin/users');
    }
    db_delete('users', ['id' => $id]);
    flash_success('Compte supprimé.');
    back('/admin/users');
}
