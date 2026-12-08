<?php
/**
 * Routes de l'application.
 *
 *   route_get('/chemin', 'nom_de_fonction');             fonction définie dans app/controllers/
 *   route_get('/posts/{id:int}', 'posts_show');          paramètres : {id:int} {slug:slug} {x}
 *   route_post('/contact', 'contact_send');              POST (jeton CSRF vérifié automatiquement)
 *   route_group('/admin', ['role:admin'], function () { … });
 *   route_resource('posts', 'posts', ['mw' => ['auth']]); 7 routes CRUD d'un coup
 *   route_page('/about', 'pages/about');                 page statique (vue seule)
 *
 * Middlewares : 'auth' (connecté), 'guest' (non connecté), 'role:admin'.
 * La commande `php rascof route:list` affiche toutes les routes.
 */

route_get('/', 'home_index');
route_page('/about', 'pages/about', ['title' => 'À propos']);

// Visiteurs non connectés
route_group('/', ['guest'], function () {
    route_get('/login', 'login_show');
    route_post('/login', 'login_store');

    route_get('/forgot-password', 'password_forgot_show');
    route_post('/forgot-password', 'password_forgot_send');
    route_get('/reset-password/{token}', 'password_reset_show');
    route_post('/reset-password/{token}', 'password_reset_store');

    if (config('auth.allow_register')) {
        route_get('/register', 'register_show');
        route_post('/register', 'register_store');
    }
});

// Utilisateurs connectés
route_post('/logout', 'logout_destroy', ['mw' => ['auth']]);
route_get('/dashboard', 'dashboard_index', ['mw' => ['auth']]);
route_get('/profile', 'profile_edit', ['mw' => ['auth']]);
route_post('/profile', 'profile_update', ['mw' => ['auth']]);

// Administration
route_group('/admin', ['role:admin'], function () {
    route_get('/users', 'admin_users_index');
    route_post('/users/{id:int}', 'admin_users_update');
    route_post('/users/{id:int}/delete', 'admin_users_delete');
});
