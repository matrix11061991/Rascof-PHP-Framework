<?php
/**
 * Rascof — relations entre tables (ORM procédural, sans classes).
 *
 * 1) Déclarer les relations une fois, dans app/relations.php :
 *
 *    relation('articles', 'auteur',  'belongs_to',   'users', 'user_id');   // articles.user_id → users.id
 *    relation('users',    'articles','has_many',     'articles', 'user_id'); // users.id ← articles.user_id
 *    relation('users',    'profil',  'has_one',      'profils', 'user_id');
 *    relation('articles', 'tags',    'many_to_many', 'tags', ['pivot' => 'article_tag', 'foreign' => 'article_id', 'related' => 'tag_id']);
 *
 *    Clés facultatives (valeurs par défaut déduites des noms de tables : users → user_id, etc.).
 *
 * 2) Lire avec les relations — une seule requête par relation (pas de « N+1 ») :
 *
 *    $articles = db_get('articles', [
 *        'where'      => ['publie' => 1, 'vues >' => 10],
 *        'order'      => 'id DESC',
 *        'limit'      => 20,
 *        'with'       => ['auteur', 'tags', 'commentaires.auteur'],   // imbriqué avec un point
 *        'with_count' => ['commentaires'],                           // ajoute commentaires_count
 *    ]);
 *    $articles[0]['auteur']['name'];  $articles[0]['tags'][0]['label'];
 *
 *    $article = db_first('articles', ['id' => 3], ['with' => ['auteur']]);
 *    $page    = db_page('articles', ['order' => 'id DESC', 'with' => ['auteur'], 'per_page' => 10]);
 *    $rows    = db_load('articles', $rowsFromAnySql, ['auteur']);    // relations sur des lignes déjà lues
 *
 * 3) Relations plusieurs-à-plusieurs :
 *
 *    db_attach('articles', $id, 'tags', [1, 2]);     // ajoute (sans doublon)
 *    db_detach('articles', $id, 'tags', [2]);        // retire (tout si on omet la liste)
 *    db_sync('articles', $id, 'tags', [1, 3]);       // ne garde que ceux-là
 */

/* ------------------------------------------------------------------ */
/*  Déclaration                                                        */
/* ------------------------------------------------------------------ */

function relation(string $table, string $name, string $type, string $related, $keys = []): void
{
    if (!in_array($type, ['belongs_to', 'has_one', 'has_many', 'many_to_many'], true)) {
        throw new InvalidArgumentException("Type de relation inconnu : $type (belongs_to, has_one, has_many, many_to_many)");
    }
    foreach ([$table, $name, $related] as $identifier) {
        db_ident($identifier);
    }
    $keys = is_string($keys) ? ['foreign' => $keys] : $keys;
    $def = ['type' => $type, 'related' => $related, 'order' => $keys['order'] ?? null];

    switch ($type) {
        case 'belongs_to':
            $def['foreign'] = $keys['foreign'] ?? str_singular($related) . '_id';   // colonne de CETTE table
            $def['owner'] = $keys['owner'] ?? 'id';                                // clé de la table liée
            break;
        case 'has_one':
        case 'has_many':
            $def['foreign'] = $keys['foreign'] ?? str_singular($table) . '_id';     // colonne de la table liée
            $def['local'] = $keys['local'] ?? 'id';
            break;
        case 'many_to_many':
            $names = [str_singular($table), str_singular($related)];
            sort($names);
            $def['pivot'] = $keys['pivot'] ?? implode('_', $names);
            $def['foreign'] = $keys['foreign'] ?? str_singular($table) . '_id';     // pivot → cette table
            $def['related_key'] = $keys['related'] ?? str_singular($related) . '_id'; // pivot → table liée
            $def['local'] = $keys['local'] ?? 'id';
            $def['owner'] = $keys['owner'] ?? 'id';
            break;
    }
    foreach (['foreign', 'owner', 'local', 'pivot', 'related_key'] as $k) {
        if (isset($def[$k])) {
            db_ident($def[$k]);
        }
    }
    $GLOBALS['__relations'][$table][$name] = $def;
}

function relation_get(string $table, string $name): array
{
    $def = $GLOBALS['__relations'][$table][$name] ?? null;
    if ($def === null) {
        $known = array_keys($GLOBALS['__relations'][$table] ?? []);
        throw new InvalidArgumentException(
            "Relation « $name » non déclarée pour la table $table"
            . ($known ? ' (déclarées : ' . implode(', ', $known) . ')' : ' (aucune relation déclarée)')
            . ' — voir app/relations.php'
        );
    }
    return $def;
}

/* ------------------------------------------------------------------ */
/*  Lecture                                                            */
/* ------------------------------------------------------------------ */

function db_get(string $table, array $opts = []): array
{
    [$sql, $params] = orm_select($table, $opts);
    if (isset($opts['limit'])) {
        $sql .= ' LIMIT ' . max(0, (int) $opts['limit']);
        if (isset($opts['offset'])) {
            $sql .= ' OFFSET ' . max(0, (int) $opts['offset']);
        }
    } elseif (isset($opts['offset'])) {
        throw new InvalidArgumentException("« offset » demande aussi « limit ».");
    }
    return db_load($table, db_all($sql, $params), $opts['with'] ?? [], $opts['with_count'] ?? []);
}

function db_first(string $table, array $where = [], array $opts = []): ?array
{
    $rows = db_get($table, ['where' => $where, 'limit' => 1] + $opts);
    return $rows[0] ?? null;
}

/** Comme db_paginate() pour une table, avec conditions, tri et relations. */
function db_page(string $table, array $opts = []): array
{
    [$sql, $params] = orm_select($table, $opts);
    $page = db_paginate($sql, $params, (int) ($opts['per_page'] ?? 10), $opts['page'] ?? null);
    $page['data'] = db_load($table, $page['data'], $opts['with'] ?? [], $opts['with_count'] ?? []);
    return $page;
}

/** Éléments liés à une ligne : db_related('users', 5, 'articles'). */
function db_related(string $table, $id, string $name)
{
    $row = db_find($table, $id);
    return $row === null ? null : db_load($table, [$row], [$name])[0][$name];
}

function orm_select(string $table, array $opts): array
{
    [$where, $params] = db_where($opts['where'] ?? []);
    $sql = 'SELECT * FROM ' . db_ident($table) . $where;
    if (!empty($opts['order'])) {
        $sql .= ' ORDER BY ' . db_order($opts['order']);
    }
    return [$sql, $params];
}

/** Ajoute les relations demandées à des lignes déjà lues ; retourne les lignes enrichies. */
function db_load(string $table, array $rows, array $with = [], array $withCount = []): array
{
    $rows = array_values($rows);
    if (!$rows) {
        return $rows;
    }
    if ($with) {
        $rows = orm_load($table, $rows, orm_parse_with($with));
    }
    if ($withCount) {
        $rows = orm_count($table, $rows, $withCount);
    }
    return $rows;
}

/** ['auteur', 'commentaires.auteur'] → ['auteur' => [], 'commentaires' => ['auteur' => []]] */
function orm_parse_with(array $with): array
{
    $tree = [];
    foreach ($with as $key => $value) {
        $node = &$tree;
        foreach (explode('.', is_int($key) ? (string) $value : (string) $key) as $segment) {
            if (!isset($node[$segment])) {
                $node[$segment] = [];
            }
            $node = &$node[$segment];
        }
        unset($node);
    }
    return $tree;
}

/** SELECT * FROM $table WHERE $column IN (…) (par paquets, pour rester sous la limite de paramètres). */
function orm_fetch_in(string $table, string $column, array $ids, ?string $order = null): array
{
    $ids = array_values(array_unique($ids));
    if (!$ids) {
        return [];
    }
    $rows = [];
    foreach (array_chunk($ids, 800) as $chunk) {
        $sql = 'SELECT * FROM ' . db_ident($table) . ' WHERE ' . db_ident($column)
            . ' IN (' . implode(', ', array_fill(0, count($chunk), '?')) . ')';
        $rows = array_merge($rows, db_all($sql, $chunk));
    }
    return orm_sort($rows, $order ?? 'id');
}

/** Tri PHP équivalent à ORDER BY « col [ASC|DESC], … » (nécessaire quand on fusionne plusieurs paquets). */
function orm_sort(array $rows, string $order): array
{
    $specs = [];
    foreach (explode(',', db_order($order)) as $part) {
        $bits = preg_split('/\s+/', trim($part));
        $specs[] = [$bits[0], strtoupper($bits[1] ?? 'ASC') === 'DESC' ? -1 : 1];
    }
    usort($rows, function ($a, $b) use ($specs) {
        foreach ($specs as [$col, $dir]) {
            $cmp = ($a[$col] ?? null) <=> ($b[$col] ?? null);
            if ($cmp !== 0) {
                return $cmp * $dir;
            }
        }
        return 0;
    });
    return $rows;
}

function orm_values(array $rows, string $column): array
{
    $values = [];
    foreach ($rows as $row) {
        if (isset($row[$column])) {
            $values[] = $row[$column];
        }
    }
    return array_values(array_unique($values));
}

function orm_load(string $table, array $rows, array $tree): array
{
    foreach ($tree as $name => $nested) {
        $rel = relation_get($table, $name);
        if (array_key_exists($name, $rows[0])) {
            throw new RuntimeException("La relation « $name » porte le même nom qu'une colonne de $table : renommez la relation.");
        }

        switch ($rel['type']) {
            case 'belongs_to':
                $related = orm_fetch_in($rel['related'], $rel['owner'], orm_values($rows, $rel['foreign']));
                $related = $nested ? orm_load($rel['related'], $related, $nested) : $related;
                $map = [];
                foreach ($related as $r) {
                    $map[$r[$rel['owner']]] = $r;
                }
                foreach ($rows as &$row) {
                    $row[$name] = isset($row[$rel['foreign']]) ? ($map[$row[$rel['foreign']]] ?? null) : null;
                }
                unset($row);
                break;

            case 'has_one':
            case 'has_many':
                $related = orm_fetch_in($rel['related'], $rel['foreign'], orm_values($rows, $rel['local']), $rel['order']);
                $related = $nested ? orm_load($rel['related'], $related, $nested) : $related;
                $groups = [];
                foreach ($related as $r) {
                    $groups[$r[$rel['foreign']]][] = $r;
                }
                foreach ($rows as &$row) {
                    $found = $groups[$row[$rel['local']]] ?? [];
                    $row[$name] = $rel['type'] === 'has_many' ? $found : ($found[0] ?? null);
                }
                unset($row);
                break;

            case 'many_to_many':
                $links = [];
                foreach (array_chunk(orm_values($rows, $rel['local']), 800) as $chunk) {
                    $sql = 'SELECT ' . db_ident($rel['foreign']) . ' AS a, ' . db_ident($rel['related_key']) . ' AS b FROM '
                        . db_ident($rel['pivot']) . ' WHERE ' . db_ident($rel['foreign'])
                        . ' IN (' . implode(', ', array_fill(0, count($chunk), '?')) . ')';
                    $links = array_merge($links, db_all($sql, $chunk));
                }
                $related = orm_fetch_in($rel['related'], $rel['owner'], array_column($links, 'b'), $rel['order']);
                $related = $nested ? orm_load($rel['related'], $related, $nested) : $related;
                $position = [];
                $map = [];
                foreach ($related as $i => $r) {
                    $map[$r[$rel['owner']]] = $r;
                    $position[$r[$rel['owner']]] = $i;
                }
                $byParent = [];
                foreach ($links as $l) {
                    if (isset($map[$l['b']])) {
                        $byParent[$l['a']][$l['b']] = $position[$l['b']];
                    }
                }
                foreach ($rows as &$row) {
                    $ids = $byParent[$row[$rel['local']]] ?? [];
                    asort($ids);
                    $row[$name] = array_map(fn($id) => $map[$id], array_keys($ids));
                }
                unset($row);
                break;
        }
    }
    return $rows;
}

/** with_count : ajoute « <relation>_count » (relations has_many et many_to_many). */
function orm_count(string $table, array $rows, array $names): array
{
    foreach ($names as $name) {
        $rel = relation_get($table, $name);
        if (!in_array($rel['type'], ['has_many', 'many_to_many'], true)) {
            throw new InvalidArgumentException("with_count : « $name » doit être une relation has_many ou many_to_many.");
        }
        if (array_key_exists($name . '_count', $rows[0])) {
            throw new RuntimeException("La colonne {$name}_count existe déjà dans $table.");
        }
        $countTable = $rel['type'] === 'has_many' ? $rel['related'] : $rel['pivot'];
        $countColumn = $rel['foreign'];
        $counts = [];
        foreach (array_chunk(orm_values($rows, $rel['local']), 800) as $chunk) {
            $sql = 'SELECT ' . db_ident($countColumn) . ' AS k, COUNT(*) AS n FROM ' . db_ident($countTable)
                . ' WHERE ' . db_ident($countColumn) . ' IN (' . implode(', ', array_fill(0, count($chunk), '?')) . ') GROUP BY '
                . db_ident($countColumn);
            foreach (db_all($sql, $chunk) as $r) {
                $counts[$r['k']] = (int) $r['n'];
            }
        }
        foreach ($rows as &$row) {
            $row[$name . '_count'] = $counts[$row[$rel['local']]] ?? 0;
        }
        unset($row);
    }
    return $rows;
}

/* ------------------------------------------------------------------ */
/*  Plusieurs-à-plusieurs : attacher / détacher / synchroniser         */
/* ------------------------------------------------------------------ */

function orm_pivot(string $table, string $name): array
{
    $rel = relation_get($table, $name);
    if ($rel['type'] !== 'many_to_many') {
        throw new InvalidArgumentException("« $name » n'est pas une relation many_to_many.");
    }
    return $rel;
}

/** Identifiants déjà liés (en texte, pour des comparaisons fiables). */
function orm_linked_ids(array $rel, $id): array
{
    $rows = db_all('SELECT ' . db_ident($rel['related_key']) . ' AS b FROM ' . db_ident($rel['pivot'])
        . ' WHERE ' . db_ident($rel['foreign']) . ' = ?', [$id]);
    return array_map('strval', array_column($rows, 'b'));
}

/** Lie $ids à la ligne $id ; retourne le nombre de liens créés (les doublons sont ignorés). */
function db_attach(string $table, $id, string $name, array $ids): int
{
    $rel = orm_pivot($table, $name);
    $existing = orm_linked_ids($rel, $id);
    $added = 0;
    foreach (array_unique(array_map('strval', $ids)) as $relatedId) {
        if (!in_array($relatedId, $existing, true)) {
            db_create($rel['pivot'], [$rel['foreign'] => $id, $rel['related_key'] => $relatedId]);
            $added++;
        }
    }
    return $added;
}

/** Retire des liens ; sans liste, retire tous les liens de la ligne. Retourne le nombre supprimé. */
function db_detach(string $table, $id, string $name, ?array $ids = null): int
{
    $rel = orm_pivot($table, $name);
    $where = [$rel['foreign'] => $id];
    if ($ids !== null) {
        if (!$ids) {
            return 0;
        }
        $where[$rel['related_key'] . ' IN'] = array_values($ids);
    }
    return db_delete($rel['pivot'], $where);
}

/** Ne garde que $ids liés à la ligne $id. Retourne ['attached' => [...], 'detached' => [...]]. */
function db_sync(string $table, $id, string $name, array $ids): array
{
    $rel = orm_pivot($table, $name);
    return db_transaction(function () use ($table, $id, $name, $ids, $rel) {
        $wanted = array_values(array_unique(array_map('strval', $ids)));
        $existing = orm_linked_ids($rel, $id);
        $toAttach = array_values(array_diff($wanted, $existing));
        $toDetach = array_values(array_diff($existing, $wanted));
        if ($toDetach) {
            db_detach($table, $id, $name, $toDetach);
        }
        if ($toAttach) {
            db_attach($table, $id, $name, $toAttach);
        }
        return ['attached' => $toAttach, 'detached' => $toDetach];
    });
}

/* ------------------------------------------------------------------ */
/*  Libellés (listes déroulantes, affichage d'une ligne liée)          */
/* ------------------------------------------------------------------ */

/** Colonne la plus parlante d'une table : name, nom, title, titre, label, libelle… sinon id. */
function db_label_column(string $table): string
{
    $columns = db_columns($table);
    foreach (['name', 'nom', 'title', 'titre', 'label', 'libelle', 'email'] as $candidate) {
        if (in_array($candidate, $columns, true)) {
            return $candidate;
        }
    }
    return 'id';
}

/** Texte à afficher pour une ligne liée (null → « — »). */
function orm_label(?array $row, ?string $column = null): string
{
    if ($row === null) {
        return '—';
    }
    foreach ($column ? [$column] : ['name', 'nom', 'title', 'titre', 'label', 'libelle', 'email', 'id'] as $candidate) {
        if (isset($row[$candidate])) {
            return (string) $row[$candidate];
        }
    }
    return '—';
}
