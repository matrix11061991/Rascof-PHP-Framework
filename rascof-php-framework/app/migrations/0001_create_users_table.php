<?php
return [
    'up' => function () {
        schema_create('users', [
            'name'     => 'string:100',
            'email'    => 'string:190|unique',
            'password' => 'string:255',
            'role'     => 'string:30|default:user|index',
            'active'   => 'bool|default:1',
        ]);

        // Journal des échecs de connexion (limitation des essais).
        schema_create('login_attempts', [
            'email' => 'string:190|index',
            'ip'    => 'string:45',
        ]);
    },
    'down' => function () {
        schema_drop('login_attempts');
        schema_drop('users');
    },
];
