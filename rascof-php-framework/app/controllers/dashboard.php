<?php
function dashboard_index()
{
    view('dashboard', [
        'title' => 'Tableau de bord',
        'stats' => auth_is('admin') ? ['users' => db_count('users')] : [],
    ]);
}

function profile_edit()
{
    view('profile', ['title' => 'Mon profil', 'user' => auth_user()]);
}

function profile_update()
{
    $me = auth_user();
    $rules = [
        'name'  => 'required|max:100',
        'email' => 'required|email|max:190|unique:users,email,' . $me['id'],
    ];
    $changePassword = (string) input('password') !== '';
    if ($changePassword) {
        $rules['password'] = 'min:8|confirmed';
    }
    $data = validate($rules, ['name' => 'Nom', 'email' => 'E-mail', 'password' => 'Mot de passe']);

    $update = ['name' => $data['name'], 'email' => strtolower($data['email']), 'updated_at' => now()];
    if ($changePassword) {
        $update['password'] = auth_hash((string) input('password'));
    }
    db_update('users', $update, ['id' => $me['id']]);
    unset($GLOBALS['__auth_user']);
    if ($changePassword) {
        auth_stamp($update['password']);   // reste connecté ici, les autres sessions sont fermées
    }

    flash_success('Profil mis à jour.');
    redirect('/profile');
}
