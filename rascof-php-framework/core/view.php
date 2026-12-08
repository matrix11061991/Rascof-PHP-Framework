<?php
/**
 * Rascof — vues et layouts.
 *
 * view('posts/index', ['posts' => $posts]);          // vue + layout app/views/layouts/main.php
 * view('pages/print', [], false);                    // sans layout
 * view('home', [], 'layouts/admin');                 // autre layout
 * <?= partial('partials/card', ['post' => $p]) ?>    // morceau de vue réutilisable
 */

function view_file(string $name): string
{
    if (!preg_match('#^[A-Za-z0-9_/.-]+$#', $name) || str_contains($name, '..')) {
        throw new InvalidArgumentException("Nom de vue invalide : $name");
    }
    return APP . '/views/' . $name . '.php';
}

/** Rend une vue et retourne le HTML (sans l'afficher). */
function render(string $name, array $data = []): string
{
    $file = view_file($name);
    if (!is_file($file)) {
        throw new RuntimeException("Vue introuvable : app/views/$name.php");
    }
    return (function (string $__file, array $__data): string {
        extract($__data, EXTR_SKIP);
        ob_start();
        try {
            include $__file;
        } catch (Throwable $ex) {
            ob_end_clean();
            throw $ex;
        }
        return (string) ob_get_clean();
    })($file, $data);
}

/** Affiche une vue dans un layout. */
function view(string $name, array $data = [], $layout = 'layouts/main'): void
{
    $content = render($name, $data);
    if ($layout === false) {
        echo $content;
        return;
    }
    echo render($layout, $data + ['content' => $content]);
}

/** Retourne le HTML d'un partial (à afficher avec <?= ?>). */
function partial(string $name, array $data = []): string
{
    return render($name, $data);
}

/* ----- Sections : la vue peut injecter du contenu dans le layout ----- */

function section_start(string $name): void
{
    $GLOBALS['__section_stack'][] = $name;
    ob_start();
}

function section_end(): void
{
    $name = array_pop($GLOBALS['__section_stack']);
    $GLOBALS['__sections'][$name] = ($GLOBALS['__sections'][$name] ?? '') . ob_get_clean();
}

function section(string $name, string $default = ''): string
{
    return $GLOBALS['__sections'][$name] ?? $default;
}

/** Liens de pagination Bootstrap pour le résultat de db_paginate(). */
function pagination_links(array $p, string $param = 'page'): string
{
    if (($p['pages'] ?? 1) <= 1) {
        return '';
    }
    $link = function (int $page) use ($param): string {
        return e(url(request_path()) . '?' . http_build_query(array_merge($_GET, [$param => $page])));
    };

    $html = '<nav aria-label="Pagination"><ul class="pagination">';
    $html .= '<li class="page-item' . ($p['page'] <= 1 ? ' disabled' : '') . '"><a class="page-link" href="'
        . $link(max(1, $p['page'] - 1)) . '">&laquo;</a></li>';

    $from = max(1, $p['page'] - 2);
    $to = min($p['pages'], $p['page'] + 2);
    for ($i = $from; $i <= $to; $i++) {
        $html .= '<li class="page-item' . ($i === $p['page'] ? ' active' : '') . '"><a class="page-link" href="'
            . $link($i) . '">' . $i . '</a></li>';
    }

    $html .= '<li class="page-item' . ($p['page'] >= $p['pages'] ? ' disabled' : '') . '"><a class="page-link" href="'
        . $link(min($p['pages'], $p['page'] + 1)) . '">&raquo;</a></li>';
    return $html . '</ul></nav>';
}
