# Rascof PHP Framework

**Rascof** est un framework PHP procédural conçu pour développer rapidement des applications et des sites web dynamiques, sans imposer l'apprentissage des classes ou d'une architecture orientée objet. Son API repose sur des fonctions simples et cohérentes : `route_get()`, `db_get()`, `view()`, `validate()`, etc.

Il fournit l'essentiel pour construire une application complète : routage, vues, accès aux données, migrations, relations entre tables, formulaires, authentification, gestion des rôles, réinitialisation sécurisée des mots de passe, envoi d'e-mails, téléversement de fichiers et génération de CRUD.

> **Philosophie :** rester simple, explicite et modifiable. Le code de l'application reste dans `app/` ; le cœur du framework se trouve dans `core/`.

## Sommaire

- [Points forts](#-points-forts)
- [Prérequis](#prérequis)
- [Installation rapide](#installation-rapide)
- [Structure du projet](#structure-du-projet)
- [Créer une page](#créer-une-page)
- [Vues](#vues)
- [Base de données](#base-de-données)
- [Relations entre tables](#relations-entre-tables--orm-sans-classes)
- [Formulaires et validation](#formulaires-et-validation)
- [Authentification et e-mails](#comptes-mot-de-passe-oublié-e-mails)
- [Génération de code](#générer-du-code)
- [Sécurité](#sécurité)
- [Diagnostics et tests](#diagnostics--doctor-et-selftest)
- [Limites connues](#limites-actuelles)

## ✨ Points forts

- **PHP procédural** : une API fondée sur des fonctions, sans classes métier à apprendre.
- **Routage intégré** : paramètres typés, groupes, middlewares et routes REST pour les ressources.
- **SQLite et MySQL/MariaDB** : SQLite permet de démarrer sans installer de serveur de base de données.
- **ORM léger** : relations `belongs_to`, `has_many`, `has_one` et `many_to_many`, chargement imbriqué et comptage des relations.
- **Migrations et seeds** : création et évolution du schéma depuis des fichiers PHP.
- **Formulaires pratiques** : protection CSRF, anciennes valeurs, erreurs et validation intégrées.
- **Authentification** : inscription, connexion, rôles, profil, administration des utilisateurs et mot de passe oublié.
- **E-mails** : pilotes `log`, `smtp` et `mail`.
- **Fichiers** : téléversement avec vérification du contenu et des extensions autorisées.
- **Générateur de CRUD** : génération des migrations, contrôleurs, vues et routes à partir de la console.
- **Outils de diagnostic** : commandes `doctor` et `selftest`.

## Prérequis

- PHP **8.0 ou supérieur** (le projet a été développé et testé sous PHP 8.3).
- Extension `PDO` avec `pdo_sqlite` ou `pdo_mysql`, selon le moteur choisi.
- Extensions `mbstring` et `fileinfo`.
- Extension `openssl` pour utiliser un SMTP chiffré.

Pour vérifier votre environnement après configuration, exécutez `php rascof doctor`.

## Installation rapide

### Avec le serveur intégré (le plus simple)

```bash
cp .env.example .env          # configuration locale
php rascof migrate            # crée les tables (SQLite : aucune installation)
php rascof db:seed            # crée le compte admin (le mot de passe s'affiche)
php rascof serve              # http://127.0.0.1:8000
```

### Avec XAMPP / WAMP

1. Copiez le dossier dans `htdocs/monsite`, puis copiez `.env.example` en `.env`.
2. Dans une console ouverte dans le dossier : `php rascof migrate` puis `php rascof db:seed`.
3. Allez sur `http://localhost/monsite/` (le `.htaccess` fourni redirige tout vers `public/`).

### Avec MySQL

Créez une base vide, puis dans `.env` : `DB_DRIVER=mysql`, `DB_NAME`, `DB_USER`, `DB_PASS`.
**Lancez ensuite `php rascof selftest`** : il exécute sur *votre* serveur toutes les fonctions de
base de données du framework (types, clés étrangères, relations, transactions…) avec des tables
temporaires, et affiche ✔/✘ pour chacune. Voir la section 11.

---

## Structure du projet

```
rascof-php-framework/
├── rascof               console (php rascof help)
├── .env                 configuration locale (jamais publiée)
├── core/                le framework — vous n'y touchez normalement pas
├── app/                 VOTRE site
│   ├── config.php       réglages
│   ├── routes.php       la liste des pages
│   ├── relations.php    relations entre vos tables
│   ├── helpers.php      vos propres fonctions
│   ├── controllers/     une fonction par action (articles_index, articles_store…)
│   ├── views/           les pages HTML (layouts/main.php = cadre commun, emails/ = e-mails)
│   ├── migrations/      évolution de la base de données
│   └── seeds/           données de départ
├── public/              seul dossier exposé : index.php, assets/, uploads/
└── storage/             base SQLite, logs, e-mails de développement
```

---

## Créer une page

`app/routes.php` :
```php
route_get('/contact', 'contact_show');
route_post('/contact', 'contact_send');
```
`app/controllers/contact.php` :
```php
<?php
function contact_show()
{
    view('contact', ['title' => 'Contact']);          // app/views/contact.php dans le layout
}

function contact_send()
{
    $data = validate([
        'email'   => 'required|email',
        'message' => 'required|min:10',
    ]);                                               // en cas d'erreur : retour au formulaire
    db_create('messages', $data);                     // created_at renseigné automatiquement
    flash_success('Message envoyé !');
    redirect('/');
}
```
Une page 100 % statique n'a pas besoin de contrôleur : `route_page('/about', 'pages/about');`

| Besoin | Code |
|---|---|
| Paramètre | `route_get('/articles/{id:int}', 'articles_show');` → `function articles_show(int $id)` |
| Types | `{id:int}` `{slug:slug}` `{nom}` (texte) `{chemin:any}` |
| Protéger | `route_get('/dashboard', 'dashboard_index', ['mw' => ['auth']]);` |
| Groupe | `route_group('/admin', ['role:admin'], function () { … });` |
| CRUD complet | `route_resource('articles', 'articles', ['mw' => ['auth']]);` |
| Réponse JSON | `return ['ok' => true];` dans un contrôleur, ou `json_response([...], 201)` |
| Toutes les routes | `php rascof route:list` |

Middlewares fournis : `auth`, `guest`, `role:admin` (ou `role:admin,editor`). Pour en créer un :
définissez `function mw_monnom()` puis utilisez `'monnom'`.

---

## Vues

```php
view('articles/index', ['articles' => $articles]);   // dans app/views/layouts/main.php
view('pdf', [], false);                              // sans layout
$html = render('emails/bienvenue', ['nom' => $n]);   // vue → texte (pour un e-mail…)
```
Dans une vue : toujours `<?= e($valeur) ?>` (protège du XSS). `<?= partial('partials/carte', [...]) ?>`
insère un morceau réutilisable. Pour du JS propre à une page :
`<?php section_start('scripts') ?><script>…</script><?php section_end() ?>`.

Bootstrap 5 vient d'un CDN. **Hors ligne** : déposez `bootstrap.min.css` et `bootstrap.bundle.min.js`
dans `public/assets/vendor/`, le layout les utilise automatiquement.

---

## Base de données

```php
$rows  = db_all('SELECT * FROM articles WHERE publie = ? ORDER BY id DESC', [1]);
$row   = db_one('SELECT * FROM articles WHERE id = ?', [$id]);       // ou null
$n     = db_value('SELECT COUNT(*) FROM articles');

$item  = db_find('articles', $id);
$list  = db_select('articles', ['publie' => 1, 'vues >' => 10], 'id DESC', 10);
$id    = db_create('articles', ['titre' => 'Salut']);                // + created_at automatique
db_modify('articles', $id, ['titre' => 'Nouveau']);                  // + updated_at automatique
db_delete('articles', ['id' => $id]);
db_transaction(function () { … });                                   // tout ou rien
$data  = only(input(), ['titre', 'texte']);                          // n'accepte que ces champs
```
**Conditions** (`db_select`, `db_count`, `db_update`, `db_delete`, `db_get`…) — opérateur dans la clé :
`'vues >' => 10` · `'titre LIKE' => '%php%'` · `'id IN' => [1, 2]` · `'id NOT IN' => [3]` ·
`'note BETWEEN' => [10, 20]` · `'statut !=' => 'brouillon'` · `'supprime' => null` (IS NULL).

Toutes les valeurs passent par des requêtes préparées : ne concaténez jamais une saisie dans le SQL,
utilisez les `?`.

### Migrations

`php rascof make:migration create_articles_table`, puis :
```php
return [
    'up' => function () {
        schema_create('articles', [
            'titre'   => 'string:200',
            'contenu' => 'text',
            'vues'    => 'int|default:0',
            'note'    => 'int|null',
            'user_id' => 'int|fk:users',          // clé étrangère (CASCADE ; SET NULL si |null)
            'slug'    => 'string:150|unique',
        ], ['unique' => [['user_id', 'titre']]]); // unicité sur plusieurs colonnes (facultatif)
    },
    'down' => function () { schema_drop('articles'); },
];
```
Types : `string[:longueur]` `text` `int` `bigint` `bool` `float` `decimal[:10,2]` `date` `datetime`.
Options : `null` `unique` `index` `default:valeur` `fk:table`. `id`, `created_at`, `updated_at` sont
ajoutés tout seuls. Même fichier pour SQLite et MySQL.
Ajouter une colonne à une table existante : `schema_add_column('articles', 'vues', 'int|default:0')`
(donnez toujours une valeur par défaut si la colonne est obligatoire).

`php rascof migrate` · `migrate:rollback` · `migrate:status` · `migrate:fresh --seed` (efface tout).

---

## Relations entre tables — ORM sans classes

Déclarez-les une fois dans `app/relations.php` :
```php
relation('articles', 'auteur',   'belongs_to',   'users',    'user_id');   // articles.user_id → users.id
relation('users',    'articles', 'has_many',     'articles', 'user_id');
relation('users',    'profil',   'has_one',      'profils',  'user_id');
relation('articles', 'tags',     'many_to_many', 'tags',
         ['pivot' => 'article_tag', 'foreign' => 'article_id', 'related' => 'tag_id', 'order' => 'label']);
```
Puis lisez **avec** les relations — une seule requête par relation, jamais de « N+1 » :
```php
$articles = db_get('articles', [
    'where'      => ['publie' => 1, 'vues >' => 10],
    'order'      => 'id DESC',
    'limit'      => 20,
    'with'       => ['auteur', 'tags', 'commentaires.auteur'],   // imbriqué avec un point
    'with_count' => ['commentaires'],                            // ajoute commentaires_count
]);
echo $articles[0]['auteur']['name'];
foreach ($articles[0]['tags'] as $tag) { echo $tag['label']; }

$article = db_first('articles', ['id' => 3], ['with' => ['auteur', 'tags']]);
$page    = db_page('articles', ['order' => 'id DESC', 'with' => ['auteur'], 'per_page' => 10]);  // + pagination_links($page)
$rows    = db_load('articles', $lignesDeNImporteQuelSql, ['auteur']);   // relations sur des lignes déjà lues
$liés    = db_related('users', 5, 'articles');
```
Plusieurs-à-plusieurs :
```php
db_attach('articles', $id, 'tags', [1, 2]);   // ajoute (sans doublon)
db_detach('articles', $id, 'tags', [2]);      // retire (tout si on omet la liste)
db_sync('articles', $id, 'tags', [1, 3]);     // ne garde que ceux-là → ['attached' => …, 'detached' => …]
```
Le nom d'une relation ne doit pas être celui d'une colonne de la table (une erreur claire le signale).
Pour la liste déroulante d'une clé étrangère : `db_pairs('categories', 'id', 'nom')`.

---

## Formulaires et validation

```php
<?= form_open('/articles', 'POST') ?>                 <!-- jeton CSRF inclus -->
  <?= form_field('titre', 'Titre', ['required' => true]) ?>
  <?= form_field('contenu', 'Texte', ['type' => 'textarea', 'rows' => 6]) ?>
  <?= form_field('categorie_id', 'Catégorie', ['type' => 'select', 'options' => db_pairs('categories', 'id', 'nom'), 'empty' => '— Choisir —']) ?>
  <?= form_field('publie', 'Publié', ['type' => 'checkbox']) ?>
  <button class="btn btn-primary">Enregistrer</button>
</form>
```
Types : `text email password number date datetime-local textarea select checkbox file`. Erreurs et anciennes
valeurs sont réaffichées automatiquement. `form_open('/articles/5', 'PUT')` / `'DELETE'` simulent ces méthodes.

Règles de `validate()` : `required nullable email url numeric int bool accepted date min:n max:n in:a,b
same:champ confirmed regex:/…/ unique:table,colonne[,idÀIgnorer] exists:table,colonne`.
(`unique` ignore la casse.) Pour une requête AJAX, les erreurs reviennent en JSON (code 422).

---

## Comptes, mot de passe oublié, e-mails

```php
auth_check();            // connecté ?
auth_user()['name'];     // l'utilisateur courant
auth_is('admin');        // rôle
```
Fournis : connexion, inscription (désactivable : `ALLOW_REGISTER=false`), profil, gestion des
utilisateurs par l'admin, **mot de passe oublié** (`/forgot-password`), création en console :
`php rascof user:create "Nom" email@exemple.fr admin`.
Nouveau rôle (`prof`, `eleve`…) : `route_group('/prof', ['role:prof'], …)` (et ajoutez-le à la liste de
`app/controllers/admin_users.php`).

### Mot de passe oublié

Lien envoyé par e-mail, valable **1 heure**, **à usage unique** ; le jeton n'est jamais stocké en clair
(empreinte SHA-256). La réponse est identique que l'adresse existe ou non (pas d'énumération des comptes),
limitée à 3 demandes/heure par adresse et 10 par IP. Un changement de mot de passe (réinitialisation ou
profil) **déconnecte toutes les autres sessions** du compte.

### E-mails

```php
mail_send('eleve@exemple.fr', 'Bienvenue', render('emails/bienvenue', ['nom' => 'Zoé']));   // true/false
```
`MAIL_DRIVER` dans `.env` :

| Pilote | Usage |
|---|---|
| `log` (défaut) | **développement** : rien n'est envoyé, chaque e-mail est écrit dans `storage/mail/` ; lisez le dernier avec `php rascof mail:last` |
| `smtp` | **production** : client SMTP intégré (SSL 465, STARTTLS 587, ou sans chiffrement ; `AUTH LOGIN`) |
| `mail` | fonction `mail()` de PHP (demande un serveur de mail local) |

Test de la configuration : `php rascof mail:test vous@exemple.fr` (affiche l'erreur exacte du serveur SMTP).

> ⚠ **`APP_URL` est obligatoire en production** (ex. `https://monlycee.fr`). Les liens des e-mails sont
> fabriqués à partir de cette valeur, jamais de l'en-tête `Host` de la requête (qu'un attaquant peut falsifier
> pour détourner un lien de réinitialisation). Sans `APP_URL`, hors mode debug, l'e-mail n'est pas envoyé et
> l'erreur est écrite dans `storage/logs/app.log`.

Une vraie variable d'environnement (hébergeur) l'emporte sur le fichier `.env`.

### Fichiers envoyés

```php
$r = upload_save('photo', ['exts' => ['jpg', 'png'], 'max' => 2 * 1024 * 1024]);
if (!$r['ok']) { flash_error($r['error']); back(); }
$chemin = $r['path'];     // à stocker en base ; <img src="<?= url($chemin) ?>">
```

---

## Générer du code

```bash
php rascof make:crud categories nom:string:80
php rascof make:crud articles titre:string:200 contenu:text publie:bool note:int? categorie_id:ref:categories.nom
php rascof make:pivot articles tags          # relation plusieurs-à-plusieurs
php rascof migrate
```
`make:crud` crée migration, contrôleur, vues (liste paginée, formulaire, détail) et la route (réservée aux
connectés). Un `?` à la fin rend le champ facultatif. **`nom_id:ref:table[.colonne]`** crée une clé étrangère :
liste déroulante dans le formulaire, libellé affiché dans la liste et le détail, validation `exists`, et les
deux relations déclarées dans `app/relations.php`. Créez d'abord la table référencée.
`make:pivot` crée la table de liaison (couple unique) et les relations dans les deux sens.
Relancer une commande n'écrase rien (ajoutez `--force` pour réécrire, sans créer de migration en double).
Tout est du code ordinaire, modifiable ensuite.

---

## Sécurité

* Jeton **CSRF** sur tous les POST/PUT/DELETE · requêtes **préparées** partout · sortie échappée avec `e()`
* Mots de passe `password_hash` · session régénérée à la connexion, liée au mot de passe · cookie `HttpOnly` + `SameSite`
* **Limitation des essais** de connexion (5 échecs / 15 min par e-mail et IP)
* Mot de passe oublié : jeton haché, usage unique, expiration, pas d'énumération, lien fondé sur `APP_URL`
* Uploads : contrôle du contenu réel, nom aléatoire, pas d'exécution de PHP dans `uploads/`
* En-têtes `X-Frame-Options`, `nosniff`, `Referrer-Policy`

### Avant la mise en ligne

1. `APP_DEBUG=false` · `APP_URL=https://…` · `MAIL_DRIVER=smtp` (+ `php rascof mail:test`)
2. Racine web = dossier `public/` (ou gardez le `.htaccess` fourni sous Apache)
3. Changez l'e-mail et le mot de passe du compte admin ; activez HTTPS
4. Ne publiez jamais `.env` ni `storage/`
5. **`php rascof doctor`** : vérifie tout cela et signale ce qui manque

---

## Diagnostics : `doctor` et `selftest`

* `php rascof doctor` — environnement : version de PHP, extensions, droits d'écriture, `.env`, base,
  migrations en attente, `APP_DEBUG`, `APP_URL`, e-mails.
* `php rascof selftest` — **base de données** : crée des tables temporaires (`rfst_…`, supprimées à la fin) et
  vérifie types et accents (emoji compris), valeurs par défaut, unicité, clés étrangères (`CASCADE` / `SET NULL`),
  transactions, opérateurs de conditions, pagination et toutes les relations. Sortie ✔/✘, code de retour non nul
  si un test échoue. À lancer **à chaque nouveau serveur MySQL** (XAMPP, hébergeur…).

---

## Limites actuelles

* **MySQL n'a pas été exécuté sur un vrai serveur lors du développement** (aucun serveur disponible dans
  l'environnement de construction). Le SQL généré a été relu et tout est testé sur SQLite (47 vérifications HTTP,
  24 tests de base, mutations de contrôle) ; `php rascof selftest` vous donne la réponse définitive en quelques
  secondes sur votre MySQL/MariaDB.
* Pas de vérification de l'adresse e-mail à l'inscription, ni d'authentification à deux facteurs.
* Bases prises en charge : SQLite et MySQL/MariaDB (pas PostgreSQL).
* Relations volontairement simples : pas de suppression « douce », pas d'événements sur les modèles.
  Pour une requête complexe, écrivez le SQL avec `db_all()` puis ajoutez les relations avec `db_load()`.
* Sous SQLite, `schema_add_column` exige une valeur par défaut pour une colonne obligatoire.
