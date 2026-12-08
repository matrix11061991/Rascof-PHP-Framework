<?php
// « Mot de passe oublié » : demande par e-mail, puis lien à usage unique valable 1 heure.

const PASSWORD_RESET_TTL = 3600;       // durée de validité du lien (secondes)
const PASSWORD_RESET_PER_EMAIL = 3;    // demandes max. par heure et par adresse
const PASSWORD_RESET_PER_IP = 10;      // demandes max. par heure et par adresse IP

function password_forgot_show()
{
    view('auth/forgot', ['title' => 'Mot de passe oublié']);
}

function password_forgot_send()
{
    $data = validate(['email' => 'required|email'], ['email' => 'E-mail']);
    $email = strtolower($data['email']);

    db_exec('DELETE FROM password_resets WHERE expires_at < ?', [now()]);
    $since = date('Y-m-d H:i:s', time() - PASSWORD_RESET_TTL);
    $byEmail = (int) db_value('SELECT COUNT(*) FROM password_resets WHERE email = ? AND created_at > ?', [$email, $since]);
    $byIp = (int) db_value('SELECT COUNT(*) FROM password_resets WHERE ip = ? AND created_at > ?', [auth_client_ip(), $since]);

    $mail = null;
    $user = db_one('SELECT name, email, active FROM users WHERE email = ? LIMIT 1', [$email]);

    if ($user && $user['active'] && $byEmail < PASSWORD_RESET_PER_EMAIL && $byIp < PASSWORD_RESET_PER_IP) {
        $base = absolute_url('/reset-password/');
        if ($base === null) {
            log_write("Réinitialisation de mot de passe impossible : définissez APP_URL dans .env.", 'error');
        } else {
            $token = bin2hex(random_bytes(32));
            db_insert('password_resets', [
                'email'      => $email,
                'token'      => hash('sha256', $token),
                'ip'         => auth_client_ip(),
                'expires_at' => date('Y-m-d H:i:s', time() + PASSWORD_RESET_TTL),
                'created_at' => now(),
            ]);
            $mail = ['to' => $user['email'], 'name' => $user['name'], 'link' => $base . $token];
        }
    }

    // Même réponse dans tous les cas : on ne révèle pas si l'adresse a un compte.
    flash_success("Si un compte correspond à cette adresse, un e-mail contenant un lien de réinitialisation vient d'être envoyé (valable 1 heure).");

    redirect_then('/login', function () use ($mail) {
        if ($mail) {
            mail_send(
                $mail['to'],
                'Réinitialisation de votre mot de passe',
                render('emails/password_reset', ['name' => $mail['name'], 'link' => $mail['link']])
            );
        }
    });
}

/** Retourne la demande valide (non expirée) correspondant au jeton du lien, ou null. */
function password_reset_find(string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        return null;
    }
    return db_one('SELECT * FROM password_resets WHERE token = ? AND expires_at > ? LIMIT 1', [hash('sha256', $token), now()]);
}

function password_reset_show(string $token)
{
    if (!password_reset_find($token)) {
        flash_error('Ce lien est invalide ou a expiré. Faites une nouvelle demande.');
        redirect('/forgot-password');
    }
    view('auth/reset', ['title' => 'Nouveau mot de passe', 'token' => $token]);
}

function password_reset_store(string $token)
{
    $reset = password_reset_find($token);
    if (!$reset) {
        flash_error('Ce lien est invalide ou a expiré. Faites une nouvelle demande.');
        redirect('/forgot-password');
    }
    $data = validate(['password' => 'required|min:8|confirmed'], ['password' => 'Mot de passe']);

    $changed = db_update('users', ['password' => auth_hash($data['password']), 'updated_at' => now()], ['email' => $reset['email']]);
    db_delete('password_resets', ['email' => $reset['email']]);   // le lien (et les autres) ne servent qu'une fois
    db_delete('login_attempts', ['email' => $reset['email']]);

    if (!$changed) {
        flash_error('Ce compte est introuvable.');
        redirect('/forgot-password');
    }
    flash_success('Mot de passe modifié. Vous pouvez vous connecter.');
    redirect('/login');
}
