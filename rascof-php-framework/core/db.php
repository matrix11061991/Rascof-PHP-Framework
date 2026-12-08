<?php
/**
 * Rascof — accès base de données (PDO). Fonctionne avec MySQL et SQLite.
 * Toutes les valeurs passent par des requêtes préparées.
 */

function db_driver(): string
{
    return config('db.driver', 'sqlite') === 'mysql' ? 'mysql' : 'sqlite';
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $c = config('db');
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ];

    if (db_driver() === 'mysql') {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['host'], (int) $c['port'], $c['name']);
        $options[PDO::ATTR_EMULATE_PREPARES] = false;
        $pdo = new PDO($dsn, $c['user'], $c['pass'], $options);
    } else {
        $file = (string) $c['file'];
        if (!preg_match('#^([A-Za-z]:)?[/\\\\]#', $file)) {
            $file = ROOT . '/' . $file;
        }
        if (!is_dir(dirname($file))) {
            mkdir(dirname($file), 0775, true);
        }
        $pdo = new PDO('sqlite:' . $file, null, null, $options);
        $pdo->exec('PRAGMA foreign_keys = ON');
    }
    return $pdo;
}

/** Valide et protège un nom de table ou de colonne. */
function db_ident(string $name): string
{
    if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) {
        throw new InvalidArgumentException("Identifiant SQL invalide : $name");
    }
    return db_driver() === 'mysql' ? "`$name`" : "\"$name\"";
}

function db_query(string $sql, array $params = []): PDOStatement
{
    $params = array_map(fn($v) => is_bool($v) ? (int) $v : $v, array_values($params));
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

/** Retourne toutes les lignes. */
function db_all(string $sql, array $params = []): array
{
    return db_query($sql, $params)->fetchAll();
}

/** Retourne une ligne (tableau) ou null. */
function db_one(string $sql, array $params = []): ?array
{
    $row = db_query($sql, $params)->fetch();
    return $row === false ? null : $row;
}

/** Retourne la première colonne de la première ligne (COUNT, SUM…). */
function db_value(string $sql, array $params = [])
{
    $v = db_query($sql, $params)->fetchColumn();
    return $v === false ? null : $v;
}

/** Exécute INSERT/UPDATE/DELETE ou une instruction DDL ; retourne le nombre de lignes touchées. */
function db_exec(string $sql, array $params = []): int
{
    return db_query($sql, $params)->rowCount();
}

/**
 * Conditions : ['champ' => valeur] (égalité) avec opérateurs dans la clé :
 *   'vues >' => 10   'vues <=' => 5   'titre LIKE' => '%php%'   'id IN' => [1, 2]
 *   'id NOT IN' => [3]   'note BETWEEN' => [10, 20]   'supprime' => null (IS NULL)
 *   'statut !=' => 'brouillon'   'id' => [1, 2] (= IN)
 */
function db_where(array $where): array
{
    if (!$where) {
        return ['', []];
    }
    $parts = [];
    $params = [];
    foreach ($where as $key => $value) {
        if (!preg_match('/^([A-Za-z_][A-Za-z0-9_]*)(?:\s*(<=|>=|<>|!=|=|<|>)|\s+(NOT\s+LIKE|LIKE|NOT\s+IN|IN|BETWEEN))?$/i', trim((string) $key), $m)) {
            throw new InvalidArgumentException("Condition invalide : $key");
        }
        $col = db_ident($m[1]);
        $op = strtoupper(preg_replace('/\s+/', ' ', ($m[2] ?? '') !== '' ? $m[2] : ($m[3] ?? '=')));
        if ($op === '') {
            $op = '=';
        }

        if ($value === null) {
            if ($op === '=') {
                $parts[] = "$col IS NULL";
            } elseif ($op === '!=' || $op === '<>') {
                $parts[] = "$col IS NOT NULL";
            } else {
                throw new InvalidArgumentException("Condition « $key » : l'opérateur $op n'accepte pas null.");
            }
            continue;
        }
        if (is_array($value) && $op === '=') {
            $op = 'IN';
        }
        if ($op === 'IN' || $op === 'NOT IN') {
            if (!is_array($value)) {
                throw new InvalidArgumentException("Condition « $key » : un tableau est attendu.");
            }
            if (!$value) {
                $parts[] = $op === 'IN' ? '1 = 0' : '1 = 1';
                continue;
            }
            $parts[] = "$col $op (" . implode(', ', array_fill(0, count($value), '?')) . ')';
            array_push($params, ...array_values($value));
            continue;
        }
        if ($op === 'BETWEEN') {
            if (!is_array($value) || count($value) !== 2) {
                throw new InvalidArgumentException("Condition « $key » : deux valeurs [min, max] sont attendues.");
            }
            $parts[] = "$col BETWEEN ? AND ?";
            array_push($params, ...array_values($value));
            continue;
        }
        if (is_array($value)) {
            throw new InvalidArgumentException("Condition « $key » : valeur scalaire attendue.");
        }
        $parts[] = "$col $op ?";
        $params[] = $value;
    }
    return [' WHERE ' . implode(' AND ', $parts), $params];
}

/** Valide une clause ORDER BY (« id DESC, titre ») et la retourne. */
function db_order(string $order): string
{
    if (!preg_match('/^[A-Za-z0-9_., ]+$/', $order)) {
        throw new InvalidArgumentException('Clause ORDER BY invalide.');
    }
    return $order;
}

function db_find(string $table, $id, string $pk = 'id'): ?array
{
    return db_one('SELECT * FROM ' . db_ident($table) . ' WHERE ' . db_ident($pk) . ' = ? LIMIT 1', [$id]);
}

/** SELECT simple : db_select('posts', ['published' => 1], 'id DESC', 10). */
function db_select(string $table, array $where = [], ?string $order = null, ?int $limit = null): array
{
    [$sqlWhere, $params] = db_where($where);
    $sql = 'SELECT * FROM ' . db_ident($table) . $sqlWhere;
    if ($order !== null) {
        $sql .= ' ORDER BY ' . db_order($order);
    }
    if ($limit !== null) {
        $sql .= ' LIMIT ' . (int) $limit;
    }
    return db_all($sql, $params);
}

function db_count(string $table, array $where = []): int
{
    [$sqlWhere, $params] = db_where($where);
    return (int) db_value('SELECT COUNT(*) FROM ' . db_ident($table) . $sqlWhere, $params);
}

function db_insert(string $table, array $data): int
{
    if (!$data) {
        throw new InvalidArgumentException('db_insert : aucune donnée.');
    }
    $columns = implode(', ', array_map('db_ident', array_keys($data)));
    $marks = implode(', ', array_fill(0, count($data), '?'));
    db_query('INSERT INTO ' . db_ident($table) . " ($columns) VALUES ($marks)", array_values($data));
    return (int) db()->lastInsertId();
}

function db_update(string $table, array $data, array $where): int
{
    if (!$data) {
        return 0;
    }
    if (!$where) {
        throw new InvalidArgumentException('db_update : une condition est obligatoire.');
    }
    $sets = implode(', ', array_map(fn($c) => db_ident($c) . ' = ?', array_keys($data)));
    [$sqlWhere, $whereParams] = db_where($where);
    return db_exec('UPDATE ' . db_ident($table) . " SET $sets" . $sqlWhere, array_merge(array_values($data), $whereParams));
}

function db_delete(string $table, array $where): int
{
    if (!$where) {
        throw new InvalidArgumentException('db_delete : une condition est obligatoire.');
    }
    [$sqlWhere, $params] = db_where($where);
    return db_exec('DELETE FROM ' . db_ident($table) . $sqlWhere, $params);
}

/** Exécute $fn dans une transaction (annulée si une exception est levée). */
function db_transaction(callable $fn)
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $result = $fn();
        $pdo->commit();
        return $result;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * Pagination : retourne ['data', 'page', 'pages', 'total', 'per_page'].
 * Le paramètre d'URL ?page=N est lu automatiquement.
 */
function db_paginate(string $sql, array $params = [], int $perPage = 10, ?int $page = null): array
{
    $perPage = max(1, $perPage);
    $total = (int) db_value("SELECT COUNT(*) FROM ($sql) AS rascof_count", $params);
    $pages = max(1, (int) ceil($total / $perPage));
    $page = min($pages, max(1, $page ?? (int) input('page', 1)));
    $offset = ($page - 1) * $perPage;

    return [
        'data'     => db_all($sql . ' LIMIT ' . $perPage . ' OFFSET ' . $offset, $params),
        'page'     => $page,
        'pages'    => $pages,
        'total'    => $total,
        'per_page' => $perPage,
    ];
}

/* ------------------------------------------------------------------ */
/*  Colonnes, création/modification avec dates automatiques            */
/* ------------------------------------------------------------------ */

/** Noms des colonnes d'une table (mis en cache ; vidé par schema_create/schema_drop). */
function db_columns(string $table): array
{
    $key = db_driver() . ':' . $table;
    if (!empty($GLOBALS['__db_columns'][$key])) {
        return $GLOBALS['__db_columns'][$key];
    }
    if (db_driver() === 'mysql') {
        $names = array_column(db_all(
            'SELECT column_name AS c FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ?',
            [$table]
        ), 'c');
    } else {
        $names = array_column(db_all('PRAGMA table_info(' . db_ident($table) . ')'), 'name');
    }
    if ($names) {
        $GLOBALS['__db_columns'][$key] = $names;
    }
    return $names;
}

function db_columns_reset(): void
{
    $GLOBALS['__db_columns'] = [];
}

/** Insère une ligne en renseignant created_at (si la colonne existe). Retourne l'id. */
function db_create(string $table, array $data): int
{
    if (!array_key_exists('created_at', $data) && in_array('created_at', db_columns($table), true)) {
        $data['created_at'] = now();
    }
    return db_insert($table, $data);
}

/** Modifie la ligne d'identifiant $id en renseignant updated_at (si la colonne existe). */
function db_modify(string $table, $id, array $data): int
{
    if (!array_key_exists('updated_at', $data) && in_array('updated_at', db_columns($table), true)) {
        $data['updated_at'] = now();
    }
    return db_update($table, $data, ['id' => $id]);
}

/** [valeur => libellé] pour une liste déroulante : db_pairs('categories', 'id', 'nom'). */
function db_pairs(string $table, string $valueColumn, string $labelColumn, ?string $order = null): array
{
    $sql = 'SELECT ' . db_ident($valueColumn) . ' AS v, ' . db_ident($labelColumn) . ' AS l FROM ' . db_ident($table)
        . ' ORDER BY ' . db_order($order ?? $labelColumn);
    return array_column(db_all($sql), 'l', 'v');
}
