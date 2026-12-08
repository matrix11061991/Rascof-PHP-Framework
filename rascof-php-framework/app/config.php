<?php
/**
 * Configuration de l'application.
 * Les valeurs sensibles viennent du fichier .env (copiez .env.example en .env).
 * Lecture dans le code : config('db.driver'), config('name')…
 */
return [
    'name'     => env('APP_NAME', 'Rascof'),
    'debug'    => env('APP_DEBUG', false),      // true uniquement en développement
    'timezone' => env('APP_TIMEZONE', 'Europe/Paris'),
    'url'      => env('APP_URL', ''),           // OBLIGATOIRE en production (liens des e-mails)

    'db' => [
        'driver' => env('DB_DRIVER', 'sqlite'), // 'sqlite' (zéro installation) ou 'mysql'
        'file'   => env('DB_FILE', 'storage/database.sqlite'),
        'host'   => env('DB_HOST', '127.0.0.1'),
        'port'   => (int) env('DB_PORT', 3306),
        'name'   => env('DB_NAME', 'rascof'),
        'user'   => env('DB_USER', 'root'),
        'pass'   => env('DB_PASS', ''),
    ],

    'mail' => [
        'driver'       => env('MAIL_DRIVER', 'log'),   // log (dev) | mail | smtp
        'from_address' => env('MAIL_FROM', 'no-reply@localhost'),
        'from_name'    => env('MAIL_FROM_NAME', env('APP_NAME', 'Rascof')),
        'host'         => env('SMTP_HOST', 'localhost'),
        'port'         => (int) env('SMTP_PORT', 587),
        'encryption'   => env('SMTP_ENCRYPTION', 'tls'), // tls (STARTTLS, 587) | ssl (465) | none
        'user'         => env('SMTP_USER', ''),
        'pass'         => env('SMTP_PASS', ''),
        'verify_peer'  => env('SMTP_VERIFY_PEER', true),
        'timeout'      => 15,
    ],

    'auth' => [
        'table'          => 'users',
        'allow_register' => env('ALLOW_REGISTER', true), // false : seuls les admins créent des comptes
        'max_attempts'   => 5,                           // essais de connexion ratés autorisés…
        'lockout'        => 900,                         // …pendant ces secondes (15 min)
    ],
];
