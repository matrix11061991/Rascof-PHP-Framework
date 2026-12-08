<?php
/**
 * Rascof — console (php rascof <commande>).
 */

/* ------------------------------------------------------------------ */
/*  Affichage                                                          */
/* ------------------------------------------------------------------ */

function cli_color(string $text, string $code): string
{
    $tty = function_exists('posix_isatty') && @posix_isatty(STDOUT);
    return $tty ? "\033[{$code}m{$text}\033[0m" : $text;
}

function cli_line(string $text = ''): void { echo $text . "\n"; }
function cli_ok(string $text): void        { echo cli_color('✔ ', '32') . $text . "\n"; }
function cli_warn(string $text): void      { echo cli_color('! ', '33') . $text . "\n"; }
function cli_err(string $text): void       { fwrite(STDERR, cli_color('✘ ', '31') . $text . "\n"); }

/** Sépare arguments et options (--force, --port=9000). */
function cli_parse(array $argv): array
{
    $args = [];
    $flags = [];
    foreach ($argv as $a) {
        if (str_starts_with($a, '--')) {
            [$k, $v] = array_pad(explode('=', substr($a, 2), 2), 2, true);
            $flags[$k] = $v;
        } else {
            $args[] = $a;
        }
    }
    return [$args, $flags];
}

function cli_prompt_secret(string $question): string
{
    echo $question;
    $posix = DIRECTORY_SEPARATOR === '/';
    if ($posix) {
        @shell_exec('stty -echo 2>/dev/null');
    }
    $line = trim((string) fgets(STDIN));
    if ($posix) {
        @shell_exec('stty echo 2>/dev/null');
    }
    echo "\n";
    return $line;
}

/**
 * Horodatage d'une nouvelle migration : toujours postérieur à la dernière existante, pour que
 * l'ordre d'exécution soit celui de la création (ex. categories avant articles, même dans la même seconde).
 */
function cli_migration_stamp(): string
{
    $time = time();
    foreach (glob(APP . '/migrations/*.php') ?: [] as $file) {
        if (preg_match('/^(\d{4}_\d{2}_\d{2}_\d{6})_/', basename($file), $m)) {
            $existing = DateTime::createFromFormat('Y_m_d_His', $m[1]);
            if ($existing && $existing->getTimestamp() >= $time) {
                $time = $existing->getTimestamp() + 1;
            }
        }
    }
    return date('Y_m_d_His', $time);
}

/**
 * Écrit une migration générée. Si une migration de même nom existe déjà (relance de la commande),
 * elle est ignorée, ou réécrite sur place avec --force : jamais de doublon qui recréerait la table.
 */
function cli_write_migration(string $name, string $content, array $flags): bool
{
    $existing = glob(APP . '/migrations/*_' . $name . '.php') ?: [];
    if ($existing) {
        $relative = 'app/migrations/' . basename($existing[0]);
        if (empty($flags['force'])) {
            cli_warn("Migration déjà présente (ignorée) : $relative  — ajoutez --force pour la réécrire");
            return false;
        }
        file_put_contents($existing[0], $content);
        cli_ok("Réécrit : $relative");
        return true;
    }
    return cli_write('app/migrations/' . cli_migration_stamp() . '_' . $name . '.php', $content, $flags);
}

/** Écrit un fichier généré (refuse d'écraser sans --force). */
function cli_write(string $relative, string $content, array $flags): bool
{
    $path = ROOT . '/' . $relative;
    if (is_file($path) && empty($flags['force'])) {
        cli_warn("Existe déjà (ignoré) : $relative  — ajoutez --force pour écraser");
        return false;
    }
    if (!is_dir(dirname($path))) {
        mkdir(dirname($path), 0775, true);
    }
    file_put_contents($path, $content);
    cli_ok("Créé : $relative");
    return true;
}

/* ------------------------------------------------------------------ */
/*  Dispatcher                                                         */
/* ------------------------------------------------------------------ */

function cli_main(array $argv): int
{
    array_shift($argv);
    $name = $argv ? array_shift($argv) : 'help';
    [$args, $flags] = cli_parse($argv);

    $commands = cli_commands();
    if (!isset($commands[$name])) {
        cli_err("Commande inconnue : $name");
        cli_help();
        return 1;
    }
    return (int) ($commands[$name]['run']($args, $flags) ?? 0);
}

function cli_commands(): array
{
    return [
        'help' => ['desc' => 'Affiche cette aide', 'usage' => 'help',
            'run' => function () { cli_help(); }],

        'serve' => ['desc' => 'Lance le serveur de développement (http://127.0.0.1:8000)', 'usage' => 'serve [port] [--host=127.0.0.1]',
            'run' => 'cmd_serve'],

        'migrate' => ['desc' => 'Exécute les migrations en attente', 'usage' => 'migrate',
            'run' => function () {
                $ran = migrate_run();
                $ran ? array_map(fn($n) => cli_ok("Migré : $n"), $ran) : cli_line('Rien à migrer.');
            }],

        'migrate:rollback' => ['desc' => 'Annule le dernier lot de migrations', 'usage' => 'migrate:rollback',
            'run' => function () {
                $undone = migrate_rollback();
                $undone ? array_map(fn($n) => cli_ok("Annulé : $n"), $undone) : cli_line('Rien à annuler.');
            }],

        'migrate:status' => ['desc' => 'Liste les migrations et leur état', 'usage' => 'migrate:status',
            'run' => function () {
                foreach (migrate_status() as $name => $state) {
                    cli_line(str_pad($name, 50) . $state);
                }
            }],

        'migrate:fresh' => ['desc' => 'Supprime toutes les tables puis relance les migrations', 'usage' => 'migrate:fresh [--seed] [--yes]',
            'run' => function ($args, $flags) {
                if (empty($flags['yes'])) {
                    echo 'Cela EFFACE toutes les données. Tapez "oui" pour continuer : ';
                    if (strtolower(trim((string) fgets(STDIN))) !== 'oui') {
                        cli_line('Annulé.');
                        return 1;
                    }
                }
                migrate_drop_all();
                foreach (migrate_run() as $n) {
                    cli_ok("Migré : $n");
                }
                if (!empty($flags['seed'])) {
                    foreach (seed_run() as $s) {
                        cli_ok("Seed : $s");
                    }
                }
            }],

        'db:seed' => ['desc' => 'Exécute les fichiers app/seeds/*.php', 'usage' => 'db:seed',
            'run' => function () {
                foreach (seed_run() as $s) {
                    cli_ok("Seed : $s");
                }
            }],

        'route:list' => ['desc' => 'Affiche toutes les routes', 'usage' => 'route:list',
            'run' => 'cmd_route_list'],

        'user:create' => ['desc' => 'Crée un compte (mot de passe demandé si omis)', 'usage' => 'user:create "Nom" email@exemple.fr [role=user]',
            'run' => 'cmd_user_create'],

        'mail:test' => ['desc' => "Envoie un e-mail de test avec la configuration .env", 'usage' => 'mail:test vous@exemple.fr',
            'run' => 'cmd_mail_test'],

        'mail:last' => ['desc' => "Affiche le dernier e-mail écrit par le pilote « log » (dev)", 'usage' => 'mail:last',
            'run' => 'cmd_mail_last'],

        'make:pivot' => ['desc' => 'Crée une relation plusieurs-à-plusieurs (table de liaison + relations)', 'usage' => 'make:pivot articles tags',
            'run' => 'cmd_make_pivot'],

        'doctor' => ['desc' => "Vérifie l'environnement (PHP, extensions, droits, .env, e-mails, sécurité)", 'usage' => 'doctor',
            'run' => 'cmd_doctor'],

        'selftest' => ['desc' => 'Teste toutes les fonctions base de données sur VOTRE base (SQLite/MySQL)', 'usage' => 'selftest',
            'run' => 'cmd_selftest'],

        'make:migration' => ['desc' => 'Crée un fichier de migration vide', 'usage' => 'make:migration create_articles_table',
            'run' => 'cmd_make_migration'],

        'make:controller' => ['desc' => 'Crée un contrôleur (fonctions) dans app/controllers', 'usage' => 'make:controller articles',
            'run' => 'cmd_make_controller'],

        'make:crud' => ['desc' => 'Génère migration + contrôleur + vues + routes pour une table',
            'usage' => 'make:crud articles titre:string:200 contenu:text publie:bool categorie_id:ref:categories.nom [--force]',
            'run' => 'cmd_make_crud'],
    ];
}

function cli_help(): void
{
    cli_line('Rascof ' . RASCOF_VERSION . ' — console');
    cli_line();
    cli_line('Usage : php rascof <commande> [arguments]');
    cli_line();
    foreach (cli_commands() as $name => $c) {
        cli_line('  ' . str_pad($name, 18) . $c['desc']);
        cli_line('  ' . str_repeat(' ', 18) . cli_color('php rascof ' . $c['usage'], '90'));
    }
    cli_line();
    cli_line('Champs de make:crud : nom:type[:option] — types : string[:longueur] text int bigint bool float decimal[:10,2] date datetime');
    cli_line('Clé étrangère : categorie_id:ref:categories[.colonne_affichée] (liste déroulante + relation automatique)');
    cli_line('Ajoutez ? à la fin pour un champ facultatif (ex. note:text?).');
}

/* ------------------------------------------------------------------ */
/*  Commandes simples                                                  */
/* ------------------------------------------------------------------ */

function cmd_serve(array $args, array $flags): int
{
    $host = is_string($flags['host'] ?? null) ? $flags['host'] : '127.0.0.1';
    $port = (int) ($flags['port'] ?? ($args[0] ?? 8000));
    cli_line("Rascof démarré sur http://$host:$port  (Ctrl+C pour arrêter)");
    passthru(sprintf(
        '%s -d opcache.enable=0 -S %s:%d -t %s %s',   // sans cache : vos modifications sont visibles tout de suite
        escapeshellarg(PHP_BINARY),
        escapeshellarg($host),
        $port,
        escapeshellarg(PUBLIC_DIR),
        escapeshellarg(PUBLIC_DIR . '/router.php')
    ), $code);
    return $code;
}

function cmd_route_list(): int
{
    require APP . '/routes.php';
    cli_line(str_pad('MÉTHODE', 9) . str_pad('CHEMIN', 34) . str_pad('FONCTION', 28) . 'MIDDLEWARE');
    foreach ($GLOBALS['__routes'] as $r) {
        $h = is_string($r['handler']) ? $r['handler'] . '()' : 'closure';
        cli_line(str_pad($r['method'], 9) . str_pad($r['path'], 34) . str_pad($h, 28) . implode(', ', array_filter($r['mw'], 'is_string')));
    }
    return 0;
}

function cmd_user_create(array $args): int
{
    if (count($args) < 2) {
        cli_err('Usage : php rascof user:create "Nom" email@exemple.fr [role]');
        return 1;
    }
    [$name, $email] = $args;
    $role = $args[2] ?? 'user';
    $password = $args[3] ?? cli_prompt_secret('Mot de passe (8 caractères minimum) : ');

    $errors = validate_errors(
        ['name' => $name, 'email' => $email, 'password' => $password],
        ['name' => 'required|max:100', 'email' => 'required|email|unique:users,email', 'password' => 'required|min:8']
    );
    if ($errors) {
        foreach ($errors as $e) {
            cli_err($e);
        }
        return 1;
    }
    auth_register(['name' => $name, 'email' => $email, 'password' => $password, 'role' => $role]);
    cli_ok("Compte créé : $email ($role)");
    return 0;
}

function cmd_mail_test(array $args): int
{
    $to = $args[0] ?? '';
    if ($to === '') {
        cli_err('Usage : php rascof mail:test vous@exemple.fr');
        return 1;
    }
    $driver = (string) config('mail.driver', 'log');
    cli_line("Pilote : $driver" . ($driver === 'smtp'
        ? ' — ' . config('mail.host') . ':' . config('mail.port') . ' (' . config('mail.encryption') . ')'
            . (config('mail.user') !== '' ? ', identifiant ' . config('mail.user') : ', sans authentification')
        : ''));
    try {
        mail_deliver($to, 'Test Rascof', '<p>Si vous lisez ceci, l\'envoi d\'e-mails fonctionne ✔</p>');
    } catch (Throwable $e) {
        cli_err($e->getMessage());
        return 1;
    }
    cli_ok($driver === 'log' ? 'E-mail écrit dans storage/mail/ (lisible avec : php rascof mail:last)' : "E-mail accepté par le serveur pour $to");
    return 0;
}

function cmd_mail_last(): int
{
    $files = glob(STORAGE . '/mail/*.eml') ?: [];
    if (!$files) {
        cli_line('Aucun e-mail dans storage/mail/.');
        return 0;
    }
    usort($files, fn($a, $b) => filemtime($b) <=> filemtime($a) ?: strcmp($b, $a));
    $raw = file_get_contents($files[0]);
    [$head, $body] = array_pad(explode("\r\n\r\n", $raw, 2), 2, '');
    $header = fn(string $name) => preg_match('/^' . $name . ': (.+?)(?=\r\n\S)/ms', $head . "\r\nX", $m)
        ? mb_decode_mimeheader(str_replace("\r\n ", '', $m[1])) : '';
    cli_line('Fichier : storage/mail/' . basename($files[0]));
    cli_line('À      : ' . $header('To'));
    cli_line('Sujet  : ' . $header('Subject'));
    cli_line();
    if (preg_match('/Content-Type: text\/plain[^\r\n]*\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n(.*?)\r\n--/s', $body, $m)) {
        cli_line(trim(quoted_printable_decode($m[1])));
    }
    return 0;
}

/* ------------------------------------------------------------------ */
/*  Générateurs                                                        */
/* ------------------------------------------------------------------ */

function cmd_make_migration(array $args, array $flags): int
{
    $name = $args[0] ?? '';
    if (!preg_match('/^[a-z][a-z0-9_]*$/', $name)) {
        cli_err('Nom attendu en minuscules/underscores, ex. : create_articles_table');
        return 1;
    }
    $stub = <<<'PHP'
<?php
return [
    'up' => function () {
        // Exemple :
        // schema_create('articles', [
        //     'title' => 'string:200',
        //     'body'  => 'text|null',
        // ]);
        //
        // Ajouter une colonne (donnez une valeur par défaut si elle est obligatoire) :
        // schema_add_column('articles', 'views', 'int|default:0');
    },
    'down' => function () {
        // schema_drop('articles');
    },
];

PHP;
    cli_write('app/migrations/' . cli_migration_stamp() . '_' . $name . '.php', $stub, $flags);
    return 0;
}

function cmd_make_controller(array $args, array $flags): int
{
    $name = $args[0] ?? '';
    if (!preg_match('/^[a-z][a-z0-9_]*$/', $name)) {
        cli_err('Nom attendu en minuscules/underscores, ex. : articles');
        return 1;
    }
    $stub = strtr(<<<'PHP'
<?php
// Contrôleur « {{name}} » : une fonction par action, préfixée par « {{name}}_ ».

function {{name}}_index()
{
    view('{{name}}/index', ['title' => '{{Title}}']);
}
PHP . "\n", ['{{name}}' => $name, '{{Title}}' => ucfirst(str_replace('_', ' ', $name))]);

    cli_write("app/controllers/$name.php", $stub, $flags);
    cli_line("Pensez à créer la vue app/views/$name/index.php et la route : route_get('/$name', '{$name}_index');");
    return 0;
}

/* ----- make:crud ----- */

function crud_parse_fields(array $specs): array
{
    $types = ['string', 'text', 'int', 'bigint', 'bool', 'float', 'decimal', 'date', 'datetime', 'ref'];
    $fields = [];
    foreach ($specs as $spec) {
        $nullable = str_ends_with($spec, '?');
        $parts = explode(':', rtrim($spec, '?'), 3);
        $name = $parts[0];
        $type = $parts[1] ?? 'string';
        $arg = $parts[2] ?? null;

        if (!preg_match('/^[a-z][a-z0-9_]*$/', $name) || in_array($name, ['id', 'created_at', 'updated_at'], true)) {
            throw new InvalidArgumentException("Nom de champ invalide : $name");
        }
        if (!in_array($type, $types, true)) {
            throw new InvalidArgumentException("Type inconnu « $type » pour le champ $name (types : " . implode(', ', $types) . ')');
        }
        $ref = null;
        if ($type === 'ref') {
            // categorie_id:ref:categories  ou  categorie_id:ref:categories.nom (colonne affichée)
            if (!str_ends_with($name, '_id') || $arg === null || !preg_match('/^([a-z][a-z0-9_]*)(?:\.([a-z][a-z0-9_]*))?$/', $arg, $m)) {
                throw new InvalidArgumentException("Champ $name : écrivez nom_id:ref:table (ou nom_id:ref:table.colonne), ex. categorie_id:ref:categories.nom");
            }
            $ref = ['table' => $m[1], 'label' => $m[2] ?? null, 'relation' => substr($name, 0, -3)];
        }
        $fields[] = ['name' => $name, 'type' => $type, 'arg' => $arg, 'null' => $nullable, 'ref' => $ref];
    }
    return $fields;
}

function crud_singular(string $plural): string
{
    return str_singular($plural);
}

function crud_label(string $name): string
{
    return ucfirst(str_replace('_', ' ', $name));
}

function crud_schema_spec(array $f): string
{
    if ($f['type'] === 'ref') {
        return 'int|fk:' . $f['ref']['table'] . '|index' . ($f['null'] ? '|null' : '');
    }
    $spec = $f['type'] . ($f['arg'] !== null ? ':' . $f['arg'] : '');
    if ($f['null']) {
        $spec .= '|null';
    }
    if ($f['type'] === 'bool') {
        $spec .= '|default:0';
    }
    return $spec;
}

function crud_rules(array $f): ?string
{
    if ($f['type'] === 'bool') {
        return null; // géré à part (case à cocher)
    }
    $rules = [$f['null'] ? 'nullable' : 'required'];
    if ($f['type'] === 'ref') {
        $rules[] = 'int';
        $rules[] = 'exists:' . $f['ref']['table'] . ',id';
    } elseif ($f['type'] === 'string') {
        if (str_contains($f['name'], 'email')) {
            $rules[] = 'email';
        }
        $rules[] = 'max:' . ($f['arg'] ?: 255);
    } elseif (in_array($f['type'], ['int', 'bigint'], true)) {
        $rules[] = 'int';
    } elseif (in_array($f['type'], ['float', 'decimal'], true)) {
        $rules[] = 'numeric';
    } elseif (in_array($f['type'], ['date', 'datetime'], true)) {
        $rules[] = 'date';
    }
    return implode('|', $rules);
}

function crud_input_type(array $f): string
{
    switch ($f['type']) {
        case 'text':     return 'textarea';
        case 'ref':      return 'select';
        case 'bool':     return 'checkbox';
        case 'int':
        case 'bigint':
        case 'float':
        case 'decimal':  return 'number';
        case 'date':     return 'date';
        case 'datetime': return 'datetime-local';
    }
    return str_contains($f['name'], 'email') ? 'email' : 'text';
}

function cmd_make_crud(array $args, array $flags): int
{
    $table = array_shift($args) ?? '';
    if (!preg_match('/^[a-z][a-z0-9_]*$/', $table)) {
        cli_err('Usage : php rascof make:crud articles titre:string:200 contenu:text publie:bool');
        return 1;
    }
    if (!$args) {
        cli_err('Indiquez au moins un champ, ex. : titre:string:200');
        return 1;
    }
    try {
        $fields = crud_parse_fields($args);
    } catch (InvalidArgumentException $e) {
        cli_err($e->getMessage());
        return 1;
    }

    $singular = crud_singular($table);
    $title = crud_label($table);

    // 1. Migration
    $cols = '';
    foreach ($fields as $f) {
        $cols .= "            '{$f['name']}' => '" . crud_schema_spec($f) . "',\n";
    }
    $migration = strtr(<<<'PHP'
<?php
return [
    'up' => function () {
        schema_create('{{table}}', [
{{cols}}        ]);
    },
    'down' => function () {
        schema_drop('{{table}}');
    },
];

PHP, ['{{table}}' => $table, '{{cols}}' => $cols]);
    cli_write_migration("create_{$table}_table", $migration, $flags);

    // 2. Contrôleur
    $rules = '';
    $nullables = [];
    $casts = '';
    foreach ($fields as $f) {
        $r = crud_rules($f);
        if ($r !== null) {
            $rules .= "        '{$f['name']}' => '$r',\n";
        }
        if ($f['type'] === 'bool') {
            $casts .= "    \$data['{$f['name']}'] = input('{$f['name']}') ? 1 : 0;\n";
        } elseif ($f['null']) {
            $nullables[] = "'{$f['name']}'";
        }
    }
    if ($nullables) {
        $casts .= '    foreach ([' . implode(', ', $nullables) . "] as \$field) {\n"
            . "        if (\$data[\$field] === '') {\n            \$data[\$field] = null;\n        }\n    }\n";
    }
    // Champs de type ref : listes déroulantes et relations
    $refs = array_values(array_filter($fields, fn($f) => $f['type'] === 'ref'));
    $withList = $refs ? '[' . implode(', ', array_map(fn($f) => "'" . $f['ref']['relation'] . "'", $refs)) . ']' : '[]';
    $refsFn = '';
    $refsArg = '';
    if ($refs) {
        $refsFn = "function {$table}_refs(): array\n{\n    return [\n";
        foreach ($refs as $f) {
            $label = $f['ref']['label'] ? "'" . $f['ref']['label'] . "'" : "db_label_column('" . $f['ref']['table'] . "')";
            $refsFn .= "        '{$f['name']}' => db_pairs('{$f['ref']['table']}', 'id', $label),\n";
        }
        $refsFn .= "    ];\n}\n\n";
        $refsArg = ", 'refs' => {$table}_refs()";
    }
    $labels = '';
    foreach ($fields as $f) {
        $labels .= "        '{$f['name']}' => '" . addslashes(crud_label($f['ref']['relation'] ?? $f['name'])) . "',\n";
    }

    $controller = strtr(<<<'PHP'
<?php
// CRUD « {{table}} » généré par `php rascof make:crud`. Modifiez librement.

function {{table}}_rules(): array
{
    return [
{{rules}}    ];
}

function {{table}}_labels(): array
{
    return [
{{labels}}    ];
}

{{refs_fn}}function {{table}}_index()
{
    $page = db_page('{{table}}', ['order' => 'id DESC', 'with' => {{with}}, 'per_page' => 10]);
    view('{{table}}/index', ['title' => '{{Title}}', 'page' => $page]);
}

function {{table}}_create()
{
    view('{{table}}/form', ['title' => 'Nouveau : {{singular}}', 'item' => null{{refs_arg}}]);
}

function {{table}}_store()
{
    $data = validate({{table}}_rules(), {{table}}_labels());
{{casts}}    db_create('{{table}}', $data);
    flash_success('Élément créé.');
    redirect('/{{table}}');
}

function {{table}}_show(int $id)
{
    $item = db_first('{{table}}', ['id' => $id], ['with' => {{with}}]) ?? abort(404);
    view('{{table}}/show', ['title' => '{{Singular}} n°' . $id, 'item' => $item]);
}

function {{table}}_edit(int $id)
{
    $item = db_find('{{table}}', $id) ?? abort(404);
    view('{{table}}/form', ['title' => 'Modifier : {{singular}}', 'item' => $item{{refs_arg}}]);
}

function {{table}}_update(int $id)
{
    db_find('{{table}}', $id) ?? abort(404);
    $data = validate({{table}}_rules(), {{table}}_labels());
{{casts}}    db_modify('{{table}}', $id, $data);
    flash_success('Élément modifié.');
    redirect('/{{table}}');
}

function {{table}}_delete(int $id)
{
    db_find('{{table}}', $id) ?? abort(404);
    db_delete('{{table}}', ['id' => $id]);
    flash_success('Élément supprimé.');
    redirect('/{{table}}');
}

PHP, [
        '{{table}}' => $table, '{{Title}}' => $title, '{{singular}}' => $singular,
        '{{Singular}}' => ucfirst($singular), '{{rules}}' => $rules, '{{labels}}' => $labels, '{{casts}}' => $casts,
        '{{refs_fn}}' => $refsFn, '{{refs_arg}}' => $refsArg, '{{with}}' => $withList,
    ]);
    cli_write("app/controllers/$table.php", $controller, $flags);

    // 3. Vues
    $ths = '';
    $tds = '';
    foreach (array_slice($fields, 0, 5) as $f) {
        $ths .= '<th>' . e(crud_label($f['ref']['relation'] ?? $f['name'])) . '</th>';
        if ($f['type'] === 'ref') {
            $lab = $f['ref']['label'] ? ", '" . $f['ref']['label'] . "'" : '';
            $tds .= "<td><?= e(orm_label(\$row['{$f['ref']['relation']}']$lab)) ?></td>\n      ";
        } elseif ($f['type'] === 'bool') {
            $tds .= "<td><?= \$row['{$f['name']}'] ? 'Oui' : 'Non' ?></td>\n      ";
        } elseif ($f['type'] === 'text') {
            $tds .= "<td><?= e(str_limit(\$row['{$f['name']}'], 60)) ?></td>\n      ";
        } else {
            $tds .= "<td><?= e(\$row['{$f['name']}']) ?></td>\n      ";
        }
    }

    $index = strtr(<<<'PHP'
<div class="d-flex justify-content-between align-items-center mb-3">
  <h1 class="h3 mb-0">{{Title}}</h1>
  <a href="<?= url('/{{table}}/create') ?>" class="btn btn-primary">Nouveau</a>
</div>

<?php if (!$page['data']): ?>
  <div class="alert alert-info">Aucun élément pour le moment.</div>
<?php else: ?>
  <div class="table-responsive">
    <table class="table table-hover align-middle">
      <thead><tr><th>#</th>{{ths}}<th></th></tr></thead>
      <tbody>
      <?php foreach ($page['data'] as $row): ?>
        <tr>
          <td><?= (int) $row['id'] ?></td>
          {{tds}}<td class="text-end text-nowrap">
            <a class="btn btn-sm btn-outline-secondary" href="<?= url('/{{table}}/' . $row['id']) ?>">Voir</a>
            <a class="btn btn-sm btn-outline-primary" href="<?= url('/{{table}}/' . $row['id'] . '/edit') ?>">Modifier</a>
            <?= form_open('/{{table}}/' . $row['id'], 'DELETE', ['class' => 'd-inline', 'confirm' => 'Supprimer cet élément ?']) ?>
              <button class="btn btn-sm btn-outline-danger">Supprimer</button>
            </form>
          </td>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table>
  </div>
  <?= pagination_links($page) ?>
<?php endif ?>

PHP, ['{{table}}' => $table, '{{Title}}' => $title, '{{ths}}' => $ths, '{{tds}}' => $tds]);
    cli_write("app/views/$table/index.php", $index, $flags);

    $formFields = '';
    foreach ($fields as $f) {
        $type = crud_input_type($f);
        $opts = "'type' => '$type', 'value' => \$item['{$f['name']}'] ?? ''";
        if ($f['type'] === 'ref') {
            $opts .= ", 'options' => \$refs['{$f['name']}'] ?? [], 'empty' => '— Choisir —'";
        }
        if (!$f['null'] && $f['type'] !== 'bool') {
            $opts .= ", 'required' => true";
        }
        if ($type === 'number' && in_array($f['type'], ['float', 'decimal'], true)) {
            $opts .= ", 'attrs' => ['step' => 'any']";
        }
        $formFields .= "  <?= form_field('{$f['name']}', '" . addslashes(crud_label($f['ref']['relation'] ?? $f['name'])) . "', [$opts]) ?>\n";
    }
    $form = strtr(<<<'PHP'
<h1 class="h3 mb-3"><?= e($title) ?></h1>

<?php $editing = $item !== null; ?>
<?= form_open($editing ? '/{{table}}/' . $item['id'] : '/{{table}}', $editing ? 'PUT' : 'POST') ?>
{{fields}}  <button class="btn btn-primary">Enregistrer</button>
  <a href="<?= url('/{{table}}') ?>" class="btn btn-link">Annuler</a>
</form>

PHP, ['{{table}}' => $table, '{{fields}}' => $formFields]);
    cli_write("app/views/$table/form.php", $form, $flags);

    $dl = '';
    foreach ($fields as $f) {
        $lab = ($f['ref']['label'] ?? null) ? ", '" . $f['ref']['label'] . "'" : '';
        $value = $f['type'] === 'ref'
            ? "<?= e(orm_label(\$item['{$f['ref']['relation']}']$lab)) ?>"
            : ($f['type'] === 'bool'
                ? "<?= \$item['{$f['name']}'] ? 'Oui' : 'Non' ?>"
                : "<?= nl2br(e(\$item['{$f['name']}'])) ?>");
        $dl .= '  <dt class="col-sm-3">' . e(crud_label($f['ref']['relation'] ?? $f['name'])) . "</dt><dd class=\"col-sm-9\">$value</dd>\n";
    }
    $show = strtr(<<<'PHP'
<div class="d-flex justify-content-between align-items-center mb-3">
  <h1 class="h3 mb-0"><?= e($title) ?></h1>
  <div>
    <a class="btn btn-outline-primary" href="<?= url('/{{table}}/' . $item['id'] . '/edit') ?>">Modifier</a>
    <a class="btn btn-outline-secondary" href="<?= url('/{{table}}') ?>">Retour</a>
  </div>
</div>

<dl class="row">
{{dl}}  <dt class="col-sm-3">Créé le</dt><dd class="col-sm-9"><?= e($item['created_at']) ?></dd>
</dl>

PHP, ['{{table}}' => $table, '{{dl}}' => $dl]);
    cli_write("app/views/$table/show.php", $show, $flags);

    // 4. Route
    $routesFile = APP . '/routes.php';
    $line = "route_resource('$table', '$table', ['mw' => ['auth']]);";
    $routes = is_file($routesFile) ? file_get_contents($routesFile) : "<?php\n";
    if (!str_contains($routes, $line)) {
        file_put_contents($routesFile, rtrim($routes) . "\n\n// CRUD $table (php rascof make:crud)\n$line\n");
        cli_ok("Route ajoutée dans app/routes.php (réservée aux utilisateurs connectés)");
    }

    // 5. Relations (champs ref)
    foreach ($refs as $f) {
        $r = $f['ref'];
        cli_add_relation("relation('$table', '{$r['relation']}', 'belongs_to', '{$r['table']}', '{$f['name']}');");
        cli_add_relation("relation('{$r['table']}', '$table', 'has_many', '$table', '{$f['name']}');");
        if ($r['table'] !== 'users' && !glob(APP . "/migrations/*create_{$r['table']}_table.php")) {
            cli_warn("La table « {$r['table']} » n'a pas de migration : créez-la d'abord (php rascof make:crud {$r['table']} …), sinon php rascof migrate échouera.");
        }
    }

    cli_line();
    cli_line('Étape suivante :  php rascof migrate   puis ouvrez /' . $table);
    return 0;
}

/** Ajoute une ligne « relation(...) » à app/relations.php si elle n'y est pas déjà (même table + même nom). */
function cli_add_relation(string $line): void
{
    $file = APP . '/relations.php';
    $content = is_file($file) ? file_get_contents($file) : "<?php\n";
    preg_match("/^(relation\('[a-z0-9_]+', '[a-z0-9_]+')/", $line, $m);
    // Doublon : on ne compare qu'aux vraies lignes de code (pas aux exemples en commentaire).
    preg_match_all("/^relation\\('[a-z0-9_]+', '[a-z0-9_]+'/m", $content, $existing);
    if (isset($m[1]) && in_array($m[1], $existing[0], true)) {
        return;
    }
    file_put_contents($file, rtrim($content) . "\n" . $line . "\n");
    cli_ok('Relation ajoutée dans app/relations.php : ' . ($m[1] ?? $line) . ' …)');
}

/* ----- make:pivot ----- */

function cmd_make_pivot(array $args, array $flags): int
{
    if (count($args) !== 2 || !preg_match('/^[a-z][a-z0-9_]*$/', $args[0]) || !preg_match('/^[a-z][a-z0-9_]*$/', $args[1])) {
        cli_err('Usage : php rascof make:pivot articles tags   (relation plusieurs-à-plusieurs)');
        return 1;
    }
    [$a, $b] = $args;
    $sa = str_singular($a);
    $sb = str_singular($b);
    $names = [$sa, $sb];
    sort($names);
    $pivot = implode('_', $names);

    $migration = strtr(<<<'PHP'
<?php
return [
    'up' => function () {
        // Table de liaison : une ligne par couple ({{a}}, {{b}}) ; le couple est unique.
        schema_create('{{pivot}}', [
            '{{sa}}_id' => 'int|fk:{{a}}|index',
            '{{sb}}_id' => 'int|fk:{{b}}|index',
        ], ['unique' => [['{{sa}}_id', '{{sb}}_id']]]);
    },
    'down' => function () {
        schema_drop('{{pivot}}');
    },
];

PHP, ['{{pivot}}' => $pivot, '{{a}}' => $a, '{{b}}' => $b, '{{sa}}' => $sa, '{{sb}}' => $sb]);
    cli_write_migration("create_{$pivot}_table", $migration, $flags);

    cli_add_relation("relation('$a', '$b', 'many_to_many', '$b', ['pivot' => '$pivot', 'foreign' => '{$sa}_id', 'related' => '{$sb}_id']);");
    cli_add_relation("relation('$b', '$a', 'many_to_many', '$a', ['pivot' => '$pivot', 'foreign' => '{$sb}_id', 'related' => '{$sa}_id']);");
    cli_line();
    cli_line("Utilisation :  db_sync('$a', \$id, '$b', [1, 3]);   db_get('$a', ['with' => ['$b']]);");
    return 0;
}

require __DIR__ . '/selftest.php';
