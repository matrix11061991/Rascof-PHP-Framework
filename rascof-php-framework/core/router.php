<?php
/**
 * Rascof — routeur.
 *
 * route_get('/about', 'about_page');                       // fonction contrôleur
 * route_get('/posts/{id:int}', 'posts_show');              // paramètre typé (int, slug, any)
 * route_post('/contact', fn() => ..., ['mw' => ['auth']]); // closure + middleware
 * route_group('/admin', ['auth', 'role:admin'], function () { ... });
 * route_resource('posts', 'posts', ['mw' => ['auth']]);    // 7 routes CRUD
 * route_page('/about', 'about');                           // page statique
 */

$GLOBALS['__routes'] = [];
$GLOBALS['__route_names'] = [];
$GLOBALS['__route_group'] = ['prefix' => '', 'mw' => []];

function route_add(string $method, string $path, $handler, array $opts = []): void
{
    $group = $GLOBALS['__route_group'];
    $full = '/' . trim(rtrim($group['prefix'], '/') . '/' . ltrim($path, '/'), '/');

    $types = [];
    $regex = preg_replace_callback('/\{(\w+)(?::(\w+))?\}|([^{]+)/', function ($m) use (&$types) {
        if (($m[1] ?? '') !== '') {
            $type = ($m[2] ?? '') ?: 'str';
            $types[$m[1]] = $type;
            switch ($type) {
                case 'int':
                case 'num':
                    $pattern = '\d+';
                    break;
                case 'slug':
                    $pattern = '[a-z0-9]+(?:-[a-z0-9]+)*';
                    break;
                case 'any':
                    $pattern = '.+';
                    break;
                default:
                    $pattern = '[^/]+';
            }
            return '(?P<' . $m[1] . '>' . $pattern . ')';
        }
        return preg_quote($m[3] ?? '', '#');
    }, $full);

    $GLOBALS['__routes'][] = [
        'method'  => strtoupper($method),
        'path'    => $full,
        'regex'   => '#^' . $regex . '$#',
        'types'   => $types,
        'handler' => $handler,
        'mw'      => array_merge($group['mw'], $opts['mw'] ?? []),
        'csrf'    => $opts['csrf'] ?? true,
    ];

    if (!empty($opts['name'])) {
        $GLOBALS['__route_names'][$opts['name']] = $full;
    }
}

function route_get(string $path, $handler, array $opts = []): void    { route_add('GET', $path, $handler, $opts); }
function route_post(string $path, $handler, array $opts = []): void   { route_add('POST', $path, $handler, $opts); }
function route_put(string $path, $handler, array $opts = []): void    { route_add('PUT', $path, $handler, $opts); }
function route_delete(string $path, $handler, array $opts = []): void { route_add('DELETE', $path, $handler, $opts); }
function route_any(string $path, $handler, array $opts = []): void    { route_add('ANY', $path, $handler, $opts); }

/** Regroupe des routes sous un préfixe et des middlewares communs. */
function route_group(string $prefix, array $middleware, callable $callback): void
{
    $previous = $GLOBALS['__route_group'];
    $GLOBALS['__route_group'] = [
        'prefix' => rtrim($previous['prefix'], '/') . '/' . trim($prefix, '/'),
        'mw'     => array_merge($previous['mw'], $middleware),
    ];
    try {
        $callback();
    } finally {
        $GLOBALS['__route_group'] = $previous;
    }
}

/**
 * Routes CRUD : pour route_resource('posts') les fonctions attendues sont
 * posts_index, posts_create, posts_store, posts_show, posts_edit, posts_update, posts_delete.
 */
function route_resource(string $name, ?string $fn = null, array $opts = []): void
{
    $fn = $fn ?? str_replace('-', '_', $name);
    $actions = [
        'index'  => ['GET', ''],
        'create' => ['GET', '/create'],
        'store'  => ['POST', ''],
        'show'   => ['GET', '/{id:int}'],
        'edit'   => ['GET', '/{id:int}/edit'],
        'update' => ['PUT', '/{id:int}'],
        'delete' => ['DELETE', '/{id:int}'],
    ];
    $only = $opts['only'] ?? array_keys($actions);
    $except = $opts['except'] ?? [];

    foreach ($actions as $action => [$method, $suffix]) {
        if (!in_array($action, $only, true) || in_array($action, $except, true)) {
            continue;
        }
        route_add($method, '/' . trim($name, '/') . $suffix, $fn . '_' . $action, [
            'mw'   => $opts['mw'] ?? [],
            'name' => $fn . '.' . $action,
        ]);
    }
}

/** Page statique : affiche simplement une vue. */
function route_page(string $path, string $viewName, array $data = [], array $opts = []): void
{
    route_get($path, function () use ($viewName, $data) {
        view($viewName, $data);
    }, $opts);
}

/** URL d'une route nommée : route('posts.edit', ['id' => 3]). */
function route(string $name, array $params = []): string
{
    $pattern = $GLOBALS['__route_names'][$name] ?? null;
    if ($pattern === null) {
        throw new InvalidArgumentException("Route inconnue : $name");
    }
    $path = preg_replace_callback('/\{(\w+)(?::\w+)?\}/', function ($m) use (&$params) {
        $value = $params[$m[1]] ?? '';
        unset($params[$m[1]]);
        return rawurlencode((string) $value);
    }, $pattern);
    return url($path . ($params ? '?' . http_build_query($params) : ''));
}

function route_dispatch(): void
{
    $method = request_method();
    $lookup = $method === 'HEAD' ? 'GET' : $method;
    $path = request_path();
    $allowed = [];

    foreach ($GLOBALS['__routes'] as $route) {
        if (!preg_match($route['regex'], $path, $m)) {
            continue;
        }
        if ($route['method'] !== $lookup && $route['method'] !== 'ANY') {
            $allowed[] = $route['method'];
            continue;
        }
        $params = [];
        foreach ($route['types'] as $key => $type) {
            $params[$key] = in_array($type, ['int', 'num'], true) ? (int) $m[$key] : $m[$key];
        }
        route_run($route, $params);
        return;
    }

    if ($allowed) {
        header('Allow: ' . implode(', ', array_unique($allowed)));
        abort(405);
    }
    abort(404);
}

function route_run(array $route, array $params): void
{
    $method = request_method();
    if ($route['csrf'] && in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true) && !csrf_verify()) {
        abort(419);
    }

    foreach ($route['mw'] as $mw) {
        route_middleware($mw);
    }

    $handler = $route['handler'];
    if (is_string($handler) && !function_exists($handler)) {
        throw new RuntimeException("Contrôleur introuvable : la fonction {$handler}() n'existe pas.");
    }

    $result = call_user_func_array($handler, array_values($params));
    if (is_array($result)) {
        json_response($result);
    }
    if (is_string($result)) {
        echo $result;
    }
}

/** 'auth' → mw_auth() ; 'role:admin,editor' → mw_role('admin', 'editor'). */
function route_middleware($mw): void
{
    if (is_callable($mw)) {
        $mw();
        return;
    }
    [$name, $args] = array_pad(explode(':', (string) $mw, 2), 2, '');
    $fn = 'mw_' . $name;
    if (!function_exists($fn)) {
        throw new RuntimeException("Middleware inconnu : $name (fonction $fn() introuvable)");
    }
    $fn(...($args === '' ? [] : explode(',', $args)));
}

/* ----- Middlewares fournis ----- */

/** Réserve la route aux utilisateurs connectés. */
function mw_auth(): void
{
    if (!auth_check()) {
        if (wants_json()) {
            json_response(['error' => 'Non authentifié.'], 401);
        }
        if (request_method() === 'GET') {
            $_SESSION['_intended'] = request_path();
        }
        flash_error('Connectez-vous pour accéder à cette page.');
        redirect('/login');
    }
}

/** Réserve la route aux visiteurs non connectés (login, inscription). */
function mw_guest(): void
{
    if (auth_check()) {
        redirect('/dashboard');
    }
}

/** Réserve la route à certains rôles : 'role:admin' ou 'role:admin,editor'. */
function mw_role(string ...$roles): void
{
    mw_auth();
    if (!in_array(auth_user()['role'] ?? '', $roles, true)) {
        abort(403);
    }
}
