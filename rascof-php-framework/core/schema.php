<?php
/**
 * Rascof — constructeur de schéma portable (MySQL + SQLite).
 *
 * schema_create('posts', [
 *     'title'     => 'string:200',
 *     'body'      => 'text',
 *     'views'     => 'int|default:0',
 *     'user_id'   => 'int|fk:users',
 *     'slug'      => 'string:120|unique',
 *     'note'      => 'text|null',
 * ]);
 *
 * Types : string[:longueur] text int bigint bool float decimal[:10,2] date datetime
 * Options : null  unique  index  default:valeur  fk:table[.colonne]
 * Les colonnes id, created_at et updated_at sont ajoutées automatiquement.
 */

function schema_type_sql(string $type, ?string $arg): string
{
    $mysql = db_driver() === 'mysql';
    switch ($type) {
        case 'string':
            return 'VARCHAR(' . max(1, (int) ($arg ?: 255)) . ')';
        case 'text':
        case 'json':
            return 'TEXT';
        case 'int':
        case 'integer':
            return 'INT';
        case 'bigint':
            return 'BIGINT';
        case 'bool':
        case 'boolean':
            return $mysql ? 'TINYINT(1)' : 'INTEGER';
        case 'float':
            return $mysql ? 'DOUBLE' : 'REAL';
        case 'decimal':
            return 'DECIMAL(' . preg_replace('/[^0-9,]/', '', $arg ?: '10,2') . ')';
        case 'date':
            return 'DATE';
        case 'datetime':
            return 'DATETIME';
    }
    throw new InvalidArgumentException("Type de colonne inconnu : $type");
}

function schema_default($value): string
{
    $lower = strtolower((string) $value);
    if ($lower === 'true')  return '1';
    if ($lower === 'false') return '0';
    if ($lower === 'now')   return 'CURRENT_TIMESTAMP';
    if (is_numeric($value)) return (string) $value;
    return "'" . str_replace("'", "''", (string) $value) . "'";
}

/** Retourne [définition SQL, indexer ?, clé étrangère ?]. */
function schema_column_sql(string $name, string $spec): array
{
    $parts = explode('|', $spec);
    [$type, $arg] = array_pad(explode(':', array_shift($parts), 2), 2, null);
    $sql = db_ident($name) . ' ' . schema_type_sql(strtolower($type), $arg);

    $nullable = $unique = $index = false;
    $default = $fk = null;
    foreach ($parts as $part) {
        [$option, $value] = array_pad(explode(':', $part, 2), 2, null);
        switch ($option) {
            case 'null':    $nullable = true; break;
            case 'unique':  $unique = true; break;
            case 'index':   $index = true; break;
            case 'default': $default = $value; break;
            case 'fk':      $fk = $value; break;
            default: throw new InvalidArgumentException("Option de colonne inconnue : $option");
        }
    }

    $sql .= $nullable ? ' NULL' : ' NOT NULL';
    if ($default !== null && db_driver() === 'mysql' && in_array(strtolower($type), ['text', 'json'], true)) {
        throw new InvalidArgumentException("Colonne « $name » : MySQL n'accepte pas de valeur par défaut sur un champ text (utilisez string ou renseignez la valeur dans le code).");
    }
    if ($default !== null) {
        $sql .= ' DEFAULT ' . schema_default($default);
    }
    if ($unique) {
        $sql .= ' UNIQUE';
    }
    return [$sql, $index, $fk, $nullable];
}

function schema_create(string $table, array $columns, array $options = []): void
{
    $mysql = db_driver() === 'mysql';
    $defs = [db_ident('id') . ' ' . ($mysql ? 'INT NOT NULL AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT')];
    $indexes = [];
    $foreign = [];

    foreach ($columns as $name => $spec) {
        [$sql, $index, $fk, $nullable] = schema_column_sql($name, $spec);
        $defs[] = $sql;
        if ($index) {
            $indexes[] = $name;
        }
        if ($fk) {
            [$refTable, $refColumn] = array_pad(explode('.', $fk, 2), 2, 'id');
            $foreign[] = 'FOREIGN KEY (' . db_ident($name) . ') REFERENCES ' . db_ident($refTable)
                . ' (' . db_ident($refColumn) . ') ON DELETE ' . ($nullable ? 'SET NULL' : 'CASCADE');
        }
    }

    if ($options['timestamps'] ?? true) {
        $defs[] = db_ident('created_at') . ' DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP';
        $defs[] = db_ident('updated_at') . ' DATETIME NULL';
    }

    $sql = 'CREATE TABLE ' . db_ident($table) . ' (' . implode(', ', array_merge($defs, $foreign)) . ')';
    if ($mysql) {
        $sql .= ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';
    }
    db_exec($sql);

    foreach ($indexes as $column) {
        db_exec('CREATE INDEX ' . db_ident(schema_index_name($table, [$column])) . ' ON ' . db_ident($table) . ' (' . db_ident($column) . ')');
    }
    // Unicité sur plusieurs colonnes : ['unique' => [['post_id', 'tag_id']]]
    foreach (($options['unique'] ?? []) as $group) {
        db_exec('CREATE UNIQUE INDEX ' . db_ident(schema_index_name($table, $group, 'uniq')) . ' ON ' . db_ident($table)
            . ' (' . implode(', ', array_map('db_ident', $group)) . ')');
    }
    db_columns_reset();
}

/** Nom d'index (limité à 64 caractères, maximum de MySQL). */
function schema_index_name(string $table, array $columns, string $prefix = 'idx'): string
{
    $name = $prefix . '_' . $table . '_' . implode('_', $columns);
    return strlen($name) <= 60 ? $name : $prefix . '_' . substr(md5($name), 0, 24);
}

function schema_add_column(string $table, string $name, string $spec): void
{
    [$sql] = schema_column_sql($name, $spec);
    db_exec('ALTER TABLE ' . db_ident($table) . ' ADD COLUMN ' . $sql);
    db_columns_reset();
}

function schema_drop(string $table): void
{
    db_exec('DROP TABLE IF EXISTS ' . db_ident($table));
    db_columns_reset();
}

function schema_has_table(string $table): bool
{
    if (db_driver() === 'mysql') {
        return (bool) db_value('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?', [$table]);
    }
    return (bool) db_value("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = ?", [$table]);
}
