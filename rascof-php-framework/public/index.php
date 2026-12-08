<?php
/**
 * Point d'entrée unique : toutes les requêtes passent ici.
 */
require dirname(__DIR__) . '/core/bootstrap.php';
require APP . '/routes.php';

route_dispatch();
