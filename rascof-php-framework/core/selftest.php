<?php
/**
 * Rascof — diagnostics : `php rascof doctor` (environnement) et `php rascof selftest` (base de données).
 */

function cmd_doctor(): int
{
    $errors = 0;
    $ok = function (string $msg) { cli_ok($msg); };
    $warn = function (string $msg) { cli_warn($msg); };
    $bad = function (string $msg) use (&$errors) { $errors++; cli_err($msg); };

    version_compare(PHP_VERSION, '8.0.0', '>=') ? $ok('PHP ' . PHP_VERSION) : $bad('PHP 8.0 minimum requis (version actuelle : ' . PHP_VERSION . ')');

    $needed = ['pdo', 'mbstring', 'fileinfo', 'json', db_driver() === 'mysql' ? 'pdo_mysql' : 'pdo_sqlite'];
    foreach ($needed as $ext) {
        extension_loaded($ext) ? $ok("Extension $ext") : $bad("Extension PHP manquante : $ext");
    }
    extension_loaded('openssl') ? $ok('Extension openssl (SMTP chiffré)') : $warn('Extension openssl absente : SMTP en SSL/STARTTLS impossible');

    is_file(ROOT . '/.env') ? $ok('Fichier .env présent') : $warn('Pas de fichier .env (copiez .env.example en .env)');

    foreach (['storage', 'storage/logs', 'public/uploads'] as $dir) {
        $path = ROOT . '/' . $dir;
        is_dir($path) && is_writable($path) ? $ok("Dossier $dir accessible en écriture") : $bad("Dossier $dir inexistant ou non modifiable (droits d'écriture requis)");
    }

    try {
        db();
        $version = db_value(db_driver() === 'mysql' ? 'SELECT VERSION()' : 'SELECT sqlite_version()');
        $ok('Base ' . db_driver() . " connectée (version $version)");
        $pending = count(array_filter(migrate_status(), fn($s) => $s === 'en attente'));
        $pending ? $warn("$pending migration(s) en attente : php rascof migrate") : $ok('Migrations à jour');
    } catch (Throwable $e) {
        $bad('Connexion à la base impossible : ' . $e->getMessage());
    }

    config('debug')
        ? $warn('APP_DEBUG=true : acceptable en développement, À DÉSACTIVER en production (les erreurs détaillées seraient visibles)')
        : $ok('APP_DEBUG=false');

    $url = (string) env('APP_URL', '');
    if ($url !== '') {
        $ok("APP_URL = $url");
        if (!config('debug') && !str_starts_with($url, 'https://')) {
            $warn("APP_URL n'est pas en https:// : activez HTTPS en production");
        }
    } else {
        config('debug')
            ? $warn('APP_URL non défini (déduit de la requête en développement)')
            : $bad("APP_URL non défini : les e-mails « mot de passe oublié » ne seront PAS envoyés (liens non fiables sans cette valeur)");
    }

    $driver = config('mail.driver');
    if ($driver === 'log') {
        $warn('MAIL_DRIVER=log : les e-mails sont écrits dans storage/mail/ et non envoyés (normal en développement)');
    } elseif ($driver === 'smtp') {
        config('mail.host') === 'localhost' || config('mail.host') === ''
            ? $warn('SMTP_HOST vaut localhost : vérifiez la configuration (php rascof mail:test vous@exemple.fr)')
            : $ok('E-mails : SMTP ' . config('mail.host') . ':' . config('mail.port') . ' (testez : php rascof mail:test vous@exemple.fr)');
    } else {
        $ok("E-mails : pilote $driver (testez : php rascof mail:test vous@exemple.fr)");
    }

    try {
        if (schema_has_table('users') && db_count('users', ['email' => 'admin@example.com']) > 0 && !config('debug')) {
            $warn("Le compte par défaut admin@example.com existe : changez son e-mail et son mot de passe avant la mise en ligne");
        }
    } catch (Throwable $e) {
    }

    cli_line();
    cli_line($errors ? "$errors problème(s) bloquant(s) à corriger." : 'Aucun problème bloquant.');
    return $errors ? 1 : 0;
}

/**
 * Exécute les fonctions de base de données du framework sur la base configurée, avec des tables
 * temporaires (préfixe rfst_…) supprimées à la fin. À lancer sur MySQL pour valider votre serveur.
 */
function cmd_selftest(): int
{
    try {
        db();
    } catch (Throwable $e) {
        cli_err('Connexion à la base impossible : ' . $e->getMessage());
        return 1;
    }
    $driver = db_driver();
    $version = db_value($driver === 'mysql' ? 'SELECT VERSION()' : 'SELECT sqlite_version()');
    cli_line("Base testée : $driver $version" . ($driver === 'mysql'
        ? ' — ' . config('db.host') . '/' . config('db.name') . ' (sql_mode : ' . db_value('SELECT @@sql_mode') . ')'
        : ' — ' . config('db.file')));
    cli_line();

    $p = 'rfst_' . substr(md5(uniqid('', true)), 0, 6) . '_';
    $T = fn(string $n) => $p . $n;
    $tables = ['post_tag', 'profiles', 'notes', 'posts', 'tags', 'cats', 'types'];
    $drop = function () use ($T, $tables) {
        foreach ($tables as $t) {
            schema_drop($T($t));
        }
    };
    $pass = 0;
    $fail = 0;
    $check = function (string $label, callable $fn) use (&$pass, &$fail) {
        try {
            $r = $fn();
            if ($r === true) {
                $pass++;
                cli_ok($label);
            } else {
                $fail++;
                cli_err("$label — " . (is_string($r) ? $r : 'résultat inattendu'));
            }
        } catch (Throwable $e) {
            $fail++;
            cli_err("$label — " . get_class($e) . ' : ' . $e->getMessage());
        }
    };
    $throws = function (callable $fn): bool {
        try {
            $fn();
        } catch (Throwable $e) {
            return true;
        }
        return false;
    };
    $eq = fn($got, $want) => $got == $want ? true : 'obtenu ' . json_encode($got, JSON_UNESCAPED_UNICODE) . ', attendu ' . json_encode($want, JSON_UNESCAPED_UNICODE);

    $drop();
    try {
        // ---- Schéma ----
        $check('Création de tables (tous les types, unique, index, défauts)', function () use ($T) {
            schema_create($T('types'), [
                's'  => 'string:50', 't' => 'text|null', 'i' => 'int|default:7', 'b' => 'bigint|null', 'f' => 'float|null',
                'd'  => 'decimal:10,2|null', 'dt' => 'date|null', 'ts' => 'datetime|null', 'ok' => 'bool|default:1',
                'u'  => 'string:60|unique', 'ix' => 'string:40|index|null',
            ]);
            schema_create($T('cats'), ['name' => 'string:50|unique']);
            schema_create($T('posts'), ['title' => 'string:100', 'cat_id' => 'int|fk:' . $T('cats') . '|null', 'views' => 'int|default:0']);
            schema_create($T('notes'), ['body' => 'string:50', 'cat_id' => 'int|fk:' . $T('cats')]);
            schema_create($T('tags'), ['label' => 'string:30']);
            schema_create($T('post_tag'), ['post_id' => 'int|fk:' . $T('posts') . '|index', 'tag_id' => 'int|fk:' . $T('tags') . '|index'],
                ['unique' => [['post_id', 'tag_id']]]);
            schema_create($T('profiles'), ['post_id' => 'int|fk:' . $T('posts') . '|unique', 'bio' => 'text|null']);
            return schema_has_table($T('types')) && schema_has_table($T('post_tag'));
        });
        $check('Ajout de colonne avec valeur par défaut', function () use ($T) {
            schema_add_column($T('tags'), 'color', 'string:10|default:gris');
            $id = db_insert($T('tags'), ['label' => 'x']);
            return db_find($T('tags'), $id)['color'] === 'gris';
        });
        $check('Liste des colonnes (db_columns)', function () use ($T, $eq) {
            return $eq(array_values(array_intersect(['id', 's', 'created_at', 'updated_at'], db_columns($T('types')))), ['id', 's', 'created_at', 'updated_at']);
        });
        $check('Nom d\'index long (limite MySQL de 64 caractères)', function () {
            return strlen(schema_index_name(str_repeat('t', 40), [str_repeat('c', 40)])) <= 64;
        });

        // ---- Types et accents ----
        $check('Aller-retour des valeurs (accents, emoji, décimal, bool, dates)', function () use ($T) {
            $text = "Élève ñ 日本語 😀 — « test » \\ ' \"";
            $id = db_create($T('types'), [
                's' => 'Café', 't' => $text, 'b' => 9007199254740, 'f' => 1.5, 'd' => '12.34', 'dt' => '2026-12-01',
                'ts' => '2026-12-01 10:30:00', 'ok' => true, 'u' => 'type-1',
            ]);
            $r = db_find($T('types'), $id);
            $good = $r['t'] === $text && $r['s'] === 'Café' && (float) $r['d'] === 12.34 && (int) $r['ok'] === 1
                && (float) $r['f'] === 1.5 && (int) $r['i'] === 7 && substr($r['dt'], 0, 10) === '2026-12-01'
                && $r['ts'] === '2026-12-01 10:30:00' && (int) $r['b'] === 9007199254740;
            return $good ?: 'valeur modifiée : ' . json_encode($r, JSON_UNESCAPED_UNICODE);
        });
        $check('created_at / updated_at automatiques (db_create, db_modify)', function () use ($T) {
            $id = db_create($T('cats'), ['name' => 'ts-test']);
            $row = db_find($T('cats'), $id);
            if (empty($row['created_at']) || $row['updated_at'] !== null) {
                return 'created_at vide ou updated_at déjà rempli';
            }
            db_modify($T('cats'), $id, ['name' => 'ts-test2']);
            $row = db_find($T('cats'), $id);
            return !empty($row['updated_at']) && $row['name'] === 'ts-test2' ?: 'updated_at non renseigné';
        });
        $check('Colonne NULL puis valeur', function () use ($T) {
            $id = db_create($T('types'), ['s' => 'n', 'u' => 'type-null']);
            $r = db_find($T('types'), $id);
            db_update($T('types'), ['t' => 'rempli'], ['id' => $id]);
            return $r['t'] === null && db_find($T('types'), $id)['t'] === 'rempli';
        });

        // ---- Contraintes ----
        $check('Contrainte UNIQUE refuse un doublon', fn() => $throws(fn() => db_create($T('types'), ['s' => 'd', 'u' => 'type-1'])) ?: 'doublon accepté');
        $check('Règle de validation unique insensible à la casse', function () use ($T) {
            $e = validate_errors(['u' => 'TYPE-1'], ['u' => 'unique:' . $T('types') . ',u']);
            return isset($e['u']) ?: 'majuscules acceptées alors que type-1 existe';
        });
        $check('Clé étrangère refuse une ligne orpheline', fn() => $throws(fn() => db_create($T('notes'), ['body' => 'x', 'cat_id' => 999999])) ?: 'orphelin accepté');
        $check('Transaction annulée en cas d\'erreur', function () use ($T) {
            try {
                db_transaction(function () use ($T) {
                    db_create($T('cats'), ['name' => 'tx-annule']);
                    throw new RuntimeException('stop');
                });
            } catch (RuntimeException $e) {
            }
            return db_count($T('cats'), ['name' => 'tx-annule']) === 0 ?: 'ligne conservée après rollback';
        });

        // ---- Requêtes ----
        $check('Opérateurs where : > < IN NOT IN LIKE BETWEEN != NULL', function () use ($T, $eq) {
            foreach ([['a', 1, null], ['b', 5, null], ['c', 10, null], ['d', 20, null]] as [$title, $views]) {
                db_create($T('posts'), ['title' => "Opé $title", 'views' => $views]);
            }
            $n = fn(array $w) => db_count($T('posts'), $w + ['title LIKE' => 'Opé %']);
            $got = [$n(['views >' => 5]), $n(['views >=' => 5]), $n(['views <' => 10]), $n(['views IN' => [1, 5, 20, 99]]),
                $n(['views NOT IN' => [1]]), $n(['title LIKE' => '%b']), $n(['views BETWEEN' => [1, 10]]),
                $n(['views !=' => 10]), $n(['cat_id' => null]), $n(['views' => [1, 5]]), $n(['views IN' => []])];
            return $eq($got, [2, 3, 2, 3, 3, 1, 3, 3, 4, 2, 0]);
        });
        $check('db_select : tri et limite', function () use ($T, $eq) {
            $r = db_select($T('posts'), ['title LIKE' => 'Opé %'], 'views DESC', 2);
            return $eq(array_column($r, 'views'), [20, 10]);
        });
        $check('db_update / db_delete avec opérateurs', function () use ($T, $eq) {
            db_update($T('posts'), ['views' => 0], ['views >' => 15, 'title LIKE' => 'Opé %']);
            $deleted = db_delete($T('posts'), ['title LIKE' => 'Opé %', 'views' => 0]);
            return $eq($deleted, 1);
        });
        $check('Pagination (25 lignes, pages de 10)', function () use ($T, $eq) {
            for ($i = 1; $i <= 25; $i++) {
                db_create($T('tags'), ['label' => 'pg' . $i]);
            }
            $page = db_paginate('SELECT * FROM ' . db_ident($T('tags')) . " WHERE label LIKE 'pg%' ORDER BY id", [], 10, 3);
            return $eq([$page['total'], $page['pages'], count($page['data'])], [25, 3, 5]);
        });

        // ---- Relations ----
        $cats = $T('cats'); $posts = $T('posts'); $tags = $T('tags'); $pt = $T('post_tag'); $prof = $T('profiles'); $notes = $T('notes');
        relation($cats, 'posts', 'has_many', $posts, 'cat_id');
        relation($cats, 'notes', 'has_many', $notes, 'cat_id');
        relation($posts, 'cat', 'belongs_to', $cats, 'cat_id');
        relation($posts, 'profile', 'has_one', $prof, 'post_id');
        relation($posts, 'tags', 'many_to_many', $tags, ['pivot' => $pt, 'foreign' => 'post_id', 'related' => 'tag_id', 'order' => 'label']);
        relation($tags, 'posts', 'many_to_many', $posts, ['pivot' => $pt, 'foreign' => 'tag_id', 'related' => 'post_id']);

        $catA = db_create($cats, ['name' => 'Cat A']);
        $catB = db_create($cats, ['name' => 'Cat B']);
        $p1 = db_create($posts, ['title' => 'Rel 1', 'cat_id' => $catA]);
        $p2 = db_create($posts, ['title' => 'Rel 2', 'cat_id' => $catA]);
        $p3 = db_create($posts, ['title' => 'Rel 3']);
        $tA = db_create($tags, ['label' => 'aaa']); $tB = db_create($tags, ['label' => 'bbb']); $tC = db_create($tags, ['label' => 'ccc']);
        db_create($prof, ['post_id' => $p1, 'bio' => 'bio du 1']);

        $check('belongs_to (avec valeur nulle) et has_one', function () use ($posts, $eq, $p1, $p3) {
            $r = db_get($posts, ['where' => ['id IN' => [$p1, $p3]], 'order' => 'id', 'with' => ['cat', 'profile']]);
            return $eq([$r[0]['cat']['name'], $r[0]['profile']['bio'], $r[1]['cat'], $r[1]['profile']], ['Cat A', 'bio du 1', null, null]);
        });
        $check('has_many + with_count', function () use ($cats, $eq, $catA, $catB) {
            $r = db_get($cats, ['where' => ['id IN' => [$catA, $catB]], 'order' => 'id', 'with' => ['posts'], 'with_count' => ['posts']]);
            return $eq([count($r[0]['posts']), $r[0]['posts_count'], count($r[1]['posts']), $r[1]['posts_count']], [2, 2, 0, 0]);
        });
        $check('many_to_many : attach (sans doublon), detach, sync', function () use ($posts, $eq, $p1, $tA, $tB, $tC) {
            $a = db_attach($posts, $p1, 'tags', [$tA, $tB, $tA]);
            $b = db_attach($posts, $p1, 'tags', [$tB]);
            $d = db_detach($posts, $p1, 'tags', [$tA]);
            $s = db_sync($posts, $p1, 'tags', [$tB, $tC]);
            $labels = array_column(db_first($posts, ['id' => $p1], ['with' => ['tags']])['tags'], 'label');
            return $eq([$a, $b, $d, $s['attached'], $s['detached'], $labels], [2, 0, 1, [(string) $tC], [], ['bbb', 'ccc']]);
        });
        $check('many_to_many : sync retire ET ajoute', function () use ($posts, $tags, $pt, $eq, $p2) {
            $s1 = db_create($tags, ['label' => 's1']);
            $s2 = db_create($tags, ['label' => 's2']);
            $s3 = db_create($tags, ['label' => 's3']);
            db_attach($posts, $p2, 'tags', [$s1, $s2]);
            $r = db_sync($posts, $p2, 'tags', [$s2, $s3]);
            $labels = array_column(db_first($posts, ['id' => $p2], ['with' => ['tags']])['tags'], 'label');
            return $eq([$r['attached'], $r['detached'], $labels, db_count($pt, ['post_id' => $p2])], [[(string) $s3], [(string) $s1], ['s2', 's3'], 2]);
        });
        $check("many_to_many : ordre de la relation respecté (option « order »)", function () use ($posts, $tags, $eq, $p3) {
            // Liens créés dans l'ordre z, x, y : le résultat doit suivre « label » (x, y, z), pas l'ordre des liens.
            $z = db_create($tags, ['label' => 'z1']);
            $x = db_create($tags, ['label' => 'x1']);
            $y = db_create($tags, ['label' => 'y1']);
            db_attach($posts, $p3, 'tags', [$z, $x, $y]);
            return $eq(array_column(db_first($posts, ['id' => $p3], ['with' => ['tags']])['tags'], 'label'), ['x1', 'y1', 'z1']);
        });
        $check('many_to_many inverse + relation imbriquée + comptage', function () use ($tags, $eq, $tB, $p1) {
            $r = db_first($tags, ['id' => $tB], ['with' => ['posts.cat'], 'with_count' => ['posts']]);
            return $eq([$r['posts_count'], $r['posts'][0]['id'], $r['posts'][0]['cat']['name']], [1, $p1, 'Cat A']);
        });
        $check('db_page avec relations / db_related / db_load', function () use ($posts, $cats, $eq, $catA) {
            $page = db_page($posts, ['where' => ['title LIKE' => 'Rel %'], 'order' => 'id', 'with' => ['cat'], 'per_page' => 2, 'page' => 1]);
            $rel = db_related($cats, $catA, 'posts');
            $loaded = db_load($posts, db_all('SELECT * FROM ' . db_ident($posts) . " WHERE title = 'Rel 1'"), ['cat']);
            return $eq([$page['total'], count($page['data']), $page['data'][0]['cat']['name'], count($rel), $loaded[0]['cat']['name']], [3, 2, 'Cat A', 2, 'Cat A']);
        });
        $check('Chargement de plus de 800 liens (paquets IN)', function () use ($tags, $T, $eq) {
            $ids = [];
            for ($i = 0; $i < 1000; $i++) {
                $ids[] = db_insert($T('types'), ['s' => 'bulk', 'u' => "bulk-$i"]);
            }
            $rows = orm_fetch_in($T('types'), 'id', $ids);
            return $eq([count($rows), $rows[0]['id'] < $rows[999]['id']], [1000, true]);
        });

        // ---- Suppressions en cascade ----
        $check('ON DELETE CASCADE (clé obligatoire) et SET NULL (clé facultative)', function () use ($cats, $posts, $notes, $eq, $catA, $p1) {
            db_create($notes, ['body' => 'n', 'cat_id' => $catA]);
            db_delete($cats, ['id' => $catA]);
            return $eq([db_count($notes, ['cat_id' => $catA]), db_find($posts, $p1)['cat_id']], [0, null]);
        });
    } finally {
        $drop();
    }

    cli_line();
    cli_line("$pass test(s) réussi(s), $fail échec(s)." . ($fail ? '' : '  Votre base ' . $driver . ' est compatible avec Rascof.'));
    return $fail ? 1 : 0;
}
