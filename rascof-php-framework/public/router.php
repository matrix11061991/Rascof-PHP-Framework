<?php
/**
 * Routeur du serveur de développement (php rascof serve). Inutile avec Apache/Nginx.
 */
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$file = realpath(__DIR__ . rawurldecode((string) $path));

if ($file !== false && is_file($file)
    && str_starts_with($file, realpath(__DIR__) . DIRECTORY_SEPARATOR)
    && !in_array(basename($file), ['router.php', 'index.php'], true)
    && strtolower(pathinfo($file, PATHINFO_EXTENSION)) !== 'php') {
    return false; // fichier statique (CSS, JS, images…)
}
require __DIR__ . '/index.php';
