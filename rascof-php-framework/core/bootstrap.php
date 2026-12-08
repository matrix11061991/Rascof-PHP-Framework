<?php
/**
 * Rascof — point d'entrée du noyau.
 * Chargé par public/index.php (web) et par le script `rascof` (console).
 */

define('RASCOF_VERSION', '1.0.0');
define('ROOT', dirname(__DIR__));
define('CORE', __DIR__);
define('APP', ROOT . '/app');
define('STORAGE', ROOT . '/storage');
define('PUBLIC_DIR', ROOT . '/public');

if (version_compare(PHP_VERSION, '8.0.0', '<')) {
    exit('Rascof nécessite PHP 8.0 ou plus récent.');
}

require CORE . '/helpers.php';
require CORE . '/db.php';
require CORE . '/schema.php';
require CORE . '/router.php';
require CORE . '/view.php';
require CORE . '/validate.php';
require CORE . '/form.php';
require CORE . '/auth.php';
require CORE . '/upload.php';
require CORE . '/mail.php';
require CORE . '/migrate.php';
require CORE . '/orm.php';

env_load(ROOT . '/.env');
date_default_timezone_set((string) config('timezone', 'UTC'));
ini_set('display_errors', config('debug') ? '1' : '0');
error_reporting(E_ALL);

set_exception_handler(function (Throwable $e) {
    log_write(get_class($e) . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine(), 'error');

    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, 'Erreur : ' . $e->getMessage() . "\n");
        if (config('debug')) {
            fwrite(STDERR, $e->getTraceAsString() . "\n");
        }
        exit(1);
    }

    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    if (!headers_sent()) {
        http_response_code(500);
    }

    if (config('debug')) {
        echo '<pre style="padding:1rem;font:14px/1.5 monospace;white-space:pre-wrap">';
        echo '<strong>' . e(get_class($e)) . '</strong>: ' . e($e->getMessage()) . "\n";
        echo e($e->getFile() . ':' . $e->getLine()) . "\n\n" . e($e->getTraceAsString());
        echo '</pre>';
        return;
    }

    try {
        abort(500);
    } catch (Throwable $e2) {
        echo 'Erreur serveur.';
    }
});

if (PHP_SAPI !== 'cli') {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');

    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';

    // Nom de session propre à chaque projet (évite les conflits sur localhost).
    session_name('rascof_' . substr(md5(ROOT), 0, 8));
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

if (is_file(APP . '/helpers.php')) {
    require APP . '/helpers.php';
}
if (is_file(APP . '/relations.php')) {
    require APP . '/relations.php';
}
foreach (glob(APP . '/controllers/*.php') ?: [] as $controllerFile) {
    require_once $controllerFile;
}
