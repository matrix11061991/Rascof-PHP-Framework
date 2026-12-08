<?php
return [
    'up' => function () {
        // Le jeton envoyé par e-mail n'est jamais stocké : seulement son empreinte SHA-256.
        schema_create('password_resets', [
            'email'      => 'string:190|index',
            'token'      => 'string:64|unique',
            'ip'         => 'string:45|index',
            'expires_at' => 'datetime',
        ]);
    },
    'down' => function () {
        schema_drop('password_resets');
    },
];
