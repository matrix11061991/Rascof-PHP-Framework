<?php
/**
 * Relations entre vos tables (chargées automatiquement). Exemples :
 *
 *   // Un article appartient à un auteur (articles.user_id → users.id) et un auteur a plusieurs articles
 *   relation('articles', 'auteur',   'belongs_to', 'users', 'user_id');
 *   relation('users',    'articles', 'has_many',   'articles', 'user_id');
 *
 *   // Plusieurs-à-plusieurs via une table pivot (créée par : php rascof make:pivot articles tags)
 *   relation('articles', 'tags', 'many_to_many', 'tags', ['pivot' => 'article_tag', 'foreign' => 'article_id', 'related' => 'tag_id']);
 *
 * Lecture : db_get('articles', ['with' => ['auteur', 'tags'], 'with_count' => ['commentaires']]);
 * Voir core/orm.php pour toutes les options.
 *
 * `php rascof make:crud` et `php rascof make:pivot` ajoutent leurs lignes ci-dessous.
 */
