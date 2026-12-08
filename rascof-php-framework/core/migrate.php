<?php
/**
 * Rascof — migrations de base de données.
 *
 * Fichiers : app/migrations/NNNN_description.php, qui retournent :
 *   return [
 *       'up'   => function () { schema_create('posts', [...]); },
 *       'down' => function () { schema_drop('posts'); },
 *   ];
 * Ils s'exécutent dans l'ordre alphabétique, une seule fois chacun.
 */

function migrate_ensure_table(): void
{
    if (!schema_has_table('migrations')) {
        schema_create('migrations', ['name' => 'string:190|unique', 'batch' => 'int']);
    }
}

function migrate_files(): array
{
    $files = glob(APP . '/migrations/*.php') ?: [];
    sort($files);
    $list = [];
    foreach ($files as $file) {
        $list[basename($file, '.php')] = $file;
    }
    return $list;
}

function migrate_load(string $file): array
{
    $m = require $file;
    if (!is_array($m) || !isset($m['up'], $m['down']) || !is_callable($m['up']) || !is_callable($m['down'])) {
        throw new RuntimeException('Migration invalide (attendu : return [\'up\' => fn, \'down\' => fn]) : ' . basename($file));
    }
    return $m;
}

function migrate_applied(): array
{
    migrate_ensure_table();
    return array_column(db_all('SELECT name, batch FROM migrations ORDER BY id'), 'batch', 'name');
}

/** Exécute les migrations en attente ; retourne la liste des noms exécutés. */
function migrate_run(): array
{
    $applied = migrate_applied();
    $batch = ($applied ? max($applied) : 0) + 1;
    $ran = [];

    foreach (migrate_files() as $name => $file) {
        if (isset($applied[$name])) {
            continue;
        }
        migrate_load($file)['up']();
        db_insert('migrations', ['name' => $name, 'batch' => $batch, 'created_at' => now()]);
        $ran[] = $name;
    }
    return $ran;
}

/** Annule le dernier lot de migrations ; retourne les noms annulés. */
function migrate_rollback(): array
{
    $applied = migrate_applied();
    if (!$applied) {
        return [];
    }
    $last = max($applied);
    $names = array_reverse(array_keys(array_filter($applied, fn($b) => $b === $last)));
    $files = migrate_files();
    $undone = [];

    foreach ($names as $name) {
        if (!isset($files[$name])) {
            throw new RuntimeException("Fichier de migration introuvable : $name");
        }
        migrate_load($files[$name])['down']();
        db_delete('migrations', ['name' => $name]);
        $undone[] = $name;
    }
    return $undone;
}

/** Retourne [nom => 'appliquée' | 'en attente']. */
function migrate_status(): array
{
    $applied = migrate_applied();
    $status = [];
    foreach (migrate_files() as $name => $file) {
        $status[$name] = isset($applied[$name]) ? 'appliquée (lot ' . $applied[$name] . ')' : 'en attente';
    }
    return $status;
}

/** Supprime TOUTES les tables (attention : efface les données). */
function migrate_drop_all(): void
{
    if (db_driver() === 'mysql') {
        db_exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach (db_all('SELECT table_name AS t FROM information_schema.tables WHERE table_schema = DATABASE()') as $row) {
            db_exec('DROP TABLE IF EXISTS ' . db_ident($row['t']));
        }
        db_exec('SET FOREIGN_KEY_CHECKS = 1');
        return;
    }
    db_exec('PRAGMA foreign_keys = OFF');
    foreach (db_all("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'") as $row) {
        db_exec('DROP TABLE IF EXISTS ' . db_ident($row['name']));
    }
    db_exec('PRAGMA foreign_keys = ON');
}

/** Exécute les fichiers de app/seeds/*.php (données de départ). */
function seed_run(): array
{
    $files = glob(APP . '/seeds/*.php') ?: [];
    sort($files);
    foreach ($files as $file) {
        require $file;
    }
    return array_map('basename', $files);
}
