<?php
/**
 * Crée le premier compte administrateur (une seule fois).
 * E-mail et mot de passe peuvent être fixés dans .env (ADMIN_EMAIL, ADMIN_PASSWORD) ;
 * sinon un mot de passe aléatoire est généré et affiché ici, une seule fois.
 */
$email = strtolower((string) env('ADMIN_EMAIL', 'admin@example.com'));

if (db_count('users', ['email' => $email]) === 0) {
    $password = (string) (env('ADMIN_PASSWORD') ?: bin2hex(random_bytes(6)));
    auth_register(['name' => 'Administrateur', 'email' => $email, 'password' => $password, 'role' => 'admin']);
    echo "  Compte admin créé : $email\n  Mot de passe      : $password\n  (changez-le après la première connexion)\n";
} else {
    echo "  Compte admin déjà présent ($email).\n";
}
