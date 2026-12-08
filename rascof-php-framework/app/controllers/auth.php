<?php
// Connexion, inscription, déconnexion.

function login_show()
{
    view('auth/login', ['title' => 'Connexion']);
}

function login_store()
{
    $data = validate(['email' => 'required|email', 'password' => 'required'], ['email' => 'E-mail', 'password' => 'Mot de passe']);

    if (auth_locked($data['email'])) {
        flash_error('Trop de tentatives. Réessayez dans quelques minutes.');
        back('/login');
    }
    if (!auth_attempt($data['email'], (string) input('password'))) {
        $_SESSION['_old'] = ['email' => $data['email']];
        flash_error('E-mail ou mot de passe incorrect.');
        back('/login');
    }
    flash_success('Bienvenue, ' . auth_user()['name'] . ' !');
    redirect_intended('/dashboard');
}

function register_show()
{
    view('auth/register', ['title' => 'Créer un compte']);
}

function register_store()
{
    $data = validate([
        'name'     => 'required|max:100',
        'email'    => 'required|email|max:190|unique:users,email',
        'password' => 'required|min:8|confirmed',
    ], ['name' => 'Nom', 'email' => 'E-mail', 'password' => 'Mot de passe']);

    $id = auth_register($data);
    auth_login(['id' => $id]);
    flash_success('Votre compte a été créé.');
    redirect('/dashboard');
}

function logout_destroy()
{
    auth_logout();
    flash_info('Vous êtes déconnecté.');
    redirect('/');
}
