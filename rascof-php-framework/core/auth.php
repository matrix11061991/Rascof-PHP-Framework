<?php
/**
 * Rascof — authentification et rôles.
 *
 * auth_check()            connecté ?
 * auth_user()             tableau de l'utilisateur connecté (ou null)
 * auth_is('admin')        a-t-il ce rôle (ou l'un de ces rôles) ?
 * auth_attempt($e, $p)    connexion par e-mail + mot de passe (limite les essais)
 * auth_register([...])    crée un compte (mot de passe haché automatiquement)
 * auth_logout()           déconnexion
 *
 * Les routes se protègent avec les middlewares 'auth', 'guest' et 'role:admin'.
 */

function auth_table(): string
{
    return (string) config('auth.table', 'users');
}

function auth_id(): ?int
{
    return isset($_SESSION['_uid']) ? (int) $_SESSION['_uid'] : null;
}

function auth_user(): ?array
{
    $id = auth_id();
    if ($id === null) {
        return null;
    }
    if (!isset($GLOBALS['__auth_user']) || (int) $GLOBALS['__auth_user']['id'] !== $id) {
        $user = db_find(auth_table(), $id);
        $stamp = hash('sha256', (string) ($user['password'] ?? ''));
        if (!$user || (array_key_exists('active', $user) && !$user['active'])
            || !hash_equals((string) ($_SESSION['_pwh'] ?? ''), $stamp)) {
            // Compte supprimé/désactivé, ou mot de passe changé depuis ailleurs : on déconnecte.
            $_SESSION = [];
            unset($GLOBALS['__auth_user']);
            return null;
        }
        unset($user['password']);
        $GLOBALS['__auth_user'] = $user;
    }
    return $GLOBALS['__auth_user'];
}

function auth_check(): bool
{
    return auth_user() !== null;
}

function auth_is(string ...$roles): bool
{
    $user = auth_user();
    return $user !== null && in_array($user['role'] ?? '', $roles, true);
}

function auth_hash(string $password): string
{
    return password_hash($password, PASSWORD_DEFAULT);
}

/** Ouvre la session de l'utilisateur (nouvel identifiant de session contre la fixation). */
function auth_login(array $user): void
{
    $full = isset($user['password']) ? $user : (db_find(auth_table(), (int) $user['id']) ?? []);
    session_regenerate_id(true);
    unset($_SESSION['_csrf'], $GLOBALS['__auth_user']);
    $_SESSION['_uid'] = (int) $user['id'];
    auth_stamp((string) ($full['password'] ?? ''));
}

/**
 * Lie la session au mot de passe courant : si le mot de passe change (réinitialisation,
 * profil), toutes les AUTRES sessions de ce compte sont déconnectées.
 * À rappeler avec le nouveau hash quand l'utilisateur change son propre mot de passe.
 */
function auth_stamp(string $passwordHash): void
{
    $_SESSION['_pwh'] = hash('sha256', $passwordHash);
    unset($GLOBALS['__auth_user']);
}

function auth_logout(): void
{
    $_SESSION = [];
    unset($GLOBALS['__auth_user']);
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
}

/* ----- Limitation des tentatives (table login_attempts) ----- */

function auth_client_ip(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? 'cli'), 0, 45);
}

/** Vrai si trop d'essais ratés récents pour cet e-mail depuis cette adresse. */
function auth_locked(string $email): bool
{
    if (!schema_has_table('login_attempts')) {
        return false;
    }
    $since = date('Y-m-d H:i:s', time() - (int) config('auth.lockout', 900));
    $count = (int) db_value(
        'SELECT COUNT(*) FROM login_attempts WHERE email = ? AND ip = ? AND created_at > ?',
        [strtolower($email), auth_client_ip(), $since]
    );
    return $count >= (int) config('auth.max_attempts', 5);
}

function auth_record_failure(string $email): void
{
    if (!schema_has_table('login_attempts')) {
        return;
    }
    db_insert('login_attempts', ['email' => strtolower($email), 'ip' => auth_client_ip(), 'created_at' => now()]);
    db_exec('DELETE FROM login_attempts WHERE created_at < ?', [date('Y-m-d H:i:s', time() - 86400)]);
}

/** Tente la connexion ; retourne true et ouvre la session en cas de succès. */
function auth_attempt(string $email, string $password): bool
{
    $email = strtolower(trim($email));
    if ($email === '' || $password === '' || auth_locked($email)) {
        return false;
    }

    $user = db_one('SELECT * FROM ' . db_ident(auth_table()) . ' WHERE email = ? LIMIT 1', [$email]);

    // Vérification factice si le compte n'existe pas : même temps de réponse.
    static $dummy = null;
    $dummy = $dummy ?? password_hash('rascof-dummy', PASSWORD_DEFAULT);
    $ok = password_verify($password, $user['password'] ?? $dummy) && $user !== null;

    if (!$ok || (array_key_exists('active', $user) && !$user['active'])) {
        auth_record_failure($email);
        return false;
    }

    if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
        $user['password'] = auth_hash($password);
        db_update(auth_table(), ['password' => $user['password']], ['id' => $user['id']]);
    }
    if (schema_has_table('login_attempts')) {
        db_delete('login_attempts', ['email' => $email]);
    }
    auth_login($user);
    return true;
}

/** Crée un utilisateur ; retourne son id. Rôle par défaut : 'user'. */
function auth_register(array $data): int
{
    return db_insert(auth_table(), [
        'name'       => $data['name'],
        'email'      => strtolower(trim($data['email'])),
        'password'   => auth_hash($data['password']),
        'role'       => $data['role'] ?? 'user',
        'active'     => 1,
        'created_at' => now(),
    ]);
}

/** Après connexion : retourne à la page demandée initialement, sinon $default. */
function redirect_intended(string $default = '/dashboard')
{
    $to = $_SESSION['_intended'] ?? $default;
    unset($_SESSION['_intended']);
    redirect($to);
}
