<?php
/**
 * Rascof — fonctions utilitaires (environnement, configuration, requête, session, réponses).
 */

/* ------------------------------------------------------------------ */
/*  Environnement et configuration                                     */
/* ------------------------------------------------------------------ */

function env_load(string $file): void
{
    if (!is_file($file)) {
        return;
    }
    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
            continue;
        }
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);
        if (strlen($value) >= 2 && ($value[0] === '"' || $value[0] === "'") && substr($value, -1) === $value[0]) {
            $value = substr($value, 1, -1);
        }
        $GLOBALS['__env'][$key] = $value;
    }
}

function env(string $key, $default = null)
{
    // Une vraie variable d'environnement (hébergeur, serveur, CI) l'emporte sur le fichier .env.
    $real = getenv($key);
    $value = $real !== false ? $real : ($GLOBALS['__env'][$key] ?? null);
    if ($value === false || $value === null) {
        return $default;
    }
    switch (strtolower((string) $value)) {
        case 'true':
            return true;
        case 'false':
            return false;
        case 'null':
            return null;
    }
    return $value;
}

/** Lit app/config.php avec une notation à points : config('db.driver'). */
function config(string $key, $default = null)
{
    static $cfg = null;
    if ($cfg === null) {
        $file = APP . '/config.php';
        $cfg = is_file($file) ? require $file : [];
    }
    $value = $cfg;
    foreach (explode('.', $key) as $segment) {
        if (is_array($value) && array_key_exists($segment, $value)) {
            $value = $value[$segment];
        } else {
            return $default;
        }
    }
    return $value;
}

/* ------------------------------------------------------------------ */
/*  URLs                                                               */
/* ------------------------------------------------------------------ */

/** Dossier de base de l'application (vide si le site est à la racine du domaine). */
function base_path(): string
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }

    $forced = env('BASE_PATH');
    if (is_string($forced) && $forced !== '') {
        return $base = '/' . trim($forced, '/');
    }

    $script = $_SERVER['SCRIPT_NAME'] ?? '';
    if (PHP_SAPI === 'cli' || basename($script) !== 'index.php') {
        return $base = '';
    }

    $dir = rtrim(str_replace('\\', '/', dirname($script)), '/');
    $uriPath = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));

    if ($dir !== '') {
        if ($uriPath === $dir || str_starts_with($uriPath, $dir . '/')) {
            return $base = $dir;
        }
        // Cas XAMPP : /monsite/ réécrit en interne vers /monsite/public/
        $parent = rtrim(str_replace('\\', '/', dirname($dir)), '/');
        if ($parent !== '' && ($uriPath === $parent || str_starts_with($uriPath, $parent . '/'))) {
            return $base = $parent;
        }
    }
    return $base = '';
}

function url(string $path = ''): string
{
    if (preg_match('#^(https?:)?//#', $path)) {
        return $path;
    }
    return base_path() . '/' . ltrim($path, '/');
}

/**
 * URL publique du site (sans « / » final), ou null si elle ne peut pas être déterminée sûrement.
 * En production, définissez APP_URL dans .env : un en-tête Host falsifié ne doit jamais
 * servir à fabriquer les liens envoyés par e-mail (réinitialisation de mot de passe…).
 */
function app_url(): ?string
{
    $configured = env('APP_URL');
    if (is_string($configured) && $configured !== '') {
        return rtrim($configured, '/');
    }
    $host = $_SERVER['HTTP_HOST'] ?? '';
    if (config('debug') && $host !== '' && preg_match('/^[A-Za-z0-9.-]+(:\d+)?$/', $host)) {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
        return ($https ? 'https' : 'http') . '://' . $host . base_path();
    }
    return null;
}

/** URL complète d'une page (pour les e-mails) ; null si APP_URL manque en production. */
function absolute_url(string $path = ''): ?string
{
    $base = app_url();
    return $base === null ? null : $base . '/' . ltrim($path, '/');
}

function asset(string $path): string
{
    $path = ltrim($path, '/');
    $file = PUBLIC_DIR . '/assets/' . $path;
    $version = is_file($file) ? '?v=' . filemtime($file) : '';
    return url('assets/' . $path) . $version;
}

/* ------------------------------------------------------------------ */
/*  Requête                                                            */
/* ------------------------------------------------------------------ */

function request_path(): string
{
    $path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
    $base = base_path();
    if ($base !== '' && ($path === $base || str_starts_with($path, $base . '/'))) {
        $path = substr($path, strlen($base));
    }
    return '/' . trim($path, '/');
}

function request_method(): string
{
    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    if ($method === 'POST') {
        $override = strtoupper((string) ($_POST['_method'] ?? ''));
        if (in_array($override, ['PUT', 'PATCH', 'DELETE'], true)) {
            return $override;
        }
    }
    return $method;
}

function is_post(): bool
{
    return request_method() === 'POST';
}

function is_ajax(): bool
{
    return strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';
}

function wants_json(): bool
{
    return is_ajax()
        || str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')
        || str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json');
}

/** Données envoyées (POST prioritaire sur GET, corps JSON géré). */
function input(?string $key = null, $default = null)
{
    static $data = null;
    if ($data === null) {
        $data = $_POST + $_GET;
        if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false) {
            $json = json_decode((string) file_get_contents('php://input'), true);
            if (is_array($json)) {
                $data = $json + $data;
            }
        }
    }
    return $key === null ? $data : ($data[$key] ?? $default);
}

/* ------------------------------------------------------------------ */
/*  Réponses                                                           */
/* ------------------------------------------------------------------ */

function redirect(string $to, int $status = 302)
{
    header('Location: ' . url($to), true, $status);
    exit;
}

/**
 * Redirige tout de suite, puis exécute $work après avoir terminé la réponse
 * (ex. envoi d'e-mail lent) : le visiteur n'attend pas, et le temps de réponse ne
 * révèle pas si le travail a eu lieu. Si le serveur ne permet pas de fermer la
 * connexion avant la fin, le travail s'exécute simplement avant la réponse.
 */
function redirect_then(string $to, callable $work)
{
    ignore_user_abort(true);
    header('Location: ' . url($to), true, 302);
    header('Connection: close');
    header('Content-Length: 0');
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    } else {
        while (ob_get_level() > 0) {
            ob_end_flush();
        }
        flush();
    }
    try {
        $work();
    } catch (Throwable $e) {
        log_write('Tâche différée : ' . $e->getMessage(), 'error');
    }
    exit;
}

/** Retour à la page précédente (uniquement si elle est sur le même site). */
function back(string $fallback = '/')
{
    $ref = $_SERVER['HTTP_REFERER'] ?? '';
    $refHost = parse_url($ref, PHP_URL_HOST);
    $myHost = parse_url('//' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST);
    redirect($ref !== '' && $refHost === $myHost ? $ref : $fallback);
}

function json_response($data, int $status = 200)
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** Arrête la requête avec une page d'erreur (404, 403, 419, 500…). */
function abort(int $code, string $message = '')
{
    $messages = [
        403 => 'Accès interdit.',
        404 => 'Page introuvable.',
        405 => 'Méthode non autorisée.',
        419 => 'Session expirée. Rechargez la page et réessayez.',
        500 => 'Une erreur est survenue sur le serveur.',
    ];
    $message = $message !== '' ? $message : ($messages[$code] ?? 'Erreur.');

    if (!headers_sent()) {
        http_response_code($code);
    }
    if (wants_json()) {
        json_response(['error' => $message], $code);
    }

    $name = is_file(APP . "/views/errors/$code.php") ? "errors/$code" : 'errors/error';
    view($name, ['title' => "Erreur $code", 'code' => $code, 'message' => $message]);
    exit;
}

/* ------------------------------------------------------------------ */
/*  Messages flash et CSRF                                             */
/* ------------------------------------------------------------------ */

function flash_set(string $type, string $message): void
{
    $_SESSION['_flash'][$type][] = $message;
}

function flash_success(string $message): void { flash_set('success', $message); }
function flash_error(string $message): void   { flash_set('danger', $message); }
function flash_info(string $message): void    { flash_set('info', $message); }

/** Retourne et efface les messages flash : ['success' => [...], 'danger' => [...]]. */
function flash_messages(): array
{
    $messages = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return $messages;
}

function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . e(csrf_token()) . '">';
}

function method_field(string $method): string
{
    return '<input type="hidden" name="_method" value="' . e(strtoupper($method)) . '">';
}

function csrf_verify(): bool
{
    $sent = (string) (input('_token') ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    return $sent !== '' && hash_equals(csrf_token(), $sent);
}

/* ------------------------------------------------------------------ */
/*  Divers                                                             */
/* ------------------------------------------------------------------ */

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Ne garde que les clés autorisées (protège contre l'injection de champs : only(input(), ['titre', 'texte'])). */
function only(array $data, array $keys): array
{
    return array_intersect_key($data, array_flip($keys));
}

/** « articles » → « article », « categories » → « category » (règles simples, français/anglais). */
function str_singular(string $word): string
{
    if (str_ends_with($word, 'ies')) {
        return substr($word, 0, -3) . 'y';
    }
    if (preg_match('/(ss|us|is)$/', $word)) {
        return $word;
    }
    if (str_ends_with($word, 'ses') || str_ends_with($word, 'xes') || str_ends_with($word, 'ches') || str_ends_with($word, 'shes')) {
        return substr($word, 0, -2);
    }
    if (str_ends_with($word, 's')) {
        return substr($word, 0, -1);
    }
    return $word;
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

function slugify(string $text): string
{
    $text = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text) ?: $text;
    $text = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-', $text), '-'));
    return $text !== '' ? $text : 'n-a';
}

function str_limit(?string $text, int $length = 80, string $end = '…'): string
{
    $text = (string) $text;
    return mb_strlen($text) > $length ? mb_substr($text, 0, $length) . $end : $text;
}

/** Retourne ' active' si le lien correspond à la page courante (menus). */
function is_active(string $path): string
{
    $current = request_path();
    $path = '/' . trim($path, '/');
    if ($path === '/') {
        return $current === '/' ? ' active' : '';
    }
    return ($current === $path || str_starts_with($current, $path . '/')) ? ' active' : '';
}

function log_write(string $message, string $level = 'info'): void
{
    $dir = STORAGE . '/logs';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    @file_put_contents($dir . '/app.log', '[' . date('Y-m-d H:i:s') . "] $level: $message\n", FILE_APPEND | LOCK_EX);
}

/** Affiche une variable et arrête le script (débogage). */
function dd(...$vars)
{
    echo '<pre>';
    foreach ($vars as $v) {
        var_dump($v);
    }
    echo '</pre>';
    exit;
}
