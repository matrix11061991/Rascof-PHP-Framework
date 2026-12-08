<?php
/**
 * Rascof — envoi d'e-mails, sans bibliothèque externe.
 *
 * mail_send('eleve@exemple.fr', 'Sujet', '<p>Bonjour</p>');          // true / false (erreur journalisée)
 * mail_send($to, $sujet, render('emails/bienvenue', ['nom' => $n]));  // corps HTML depuis une vue
 *
 * Pilotes (MAIL_DRIVER dans .env) :
 *   log   écrit chaque e-mail dans storage/mail/*.eml  (développement : rien n'est envoyé)
 *   mail  fonction mail() de PHP (nécessite un serveur de mail local)
 *   smtp  client SMTP intégré : SSL (port 465), STARTTLS (587) ou sans chiffrement, AUTH LOGIN
 *
 * Test de la configuration :  php rascof mail:test vous@exemple.fr
 */

/* ------------------------------------------------------------------ */
/*  Construction du message                                            */
/* ------------------------------------------------------------------ */

function mail_clean_address(string $email): string
{
    $email = trim($email);
    if (preg_match('/[\r\n<>,;"]/', $email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('Adresse e-mail invalide.');
    }
    return $email;
}

function mail_format_address(string $email, string $name = ''): string
{
    $email = mail_clean_address($email);
    $name = trim(preg_replace('/[\r\n"<>]+/', ' ', $name));
    if ($name === '') {
        return $email;
    }
    if (preg_match('/[^\x20-\x7E]/', $name)) {
        return mb_encode_mimeheader($name, 'UTF-8', 'B', "\r\n") . " <$email>";
    }
    return '"' . addcslashes($name, '\\"') . '" <' . $email . '>';
}

function mail_crlf(string $text): string
{
    return preg_replace('/\r\n|\r|\n/', "\r\n", $text);
}

/** Version texte d'un e-mail HTML (liens conservés : « libellé (url) »). */
function mail_html_to_text(string $html): string
{
    $html = preg_replace_callback('#<a\s[^>]*href="([^"]+)"[^>]*>(.*?)</a>#is', function ($m) {
        $label = trim(strip_tags($m[2]));
        return $label === '' || $label === $m[1] ? $m[1] : "$label ($m[1])";
    }, $html);
    $html = preg_replace('#<(br\s*/?|/p|/div|/h[1-6]|/tr|/li)>#i', "\n", $html);
    $html = preg_replace('#<(style|script|head)\b.*?</\1>#is', '', $html);
    $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return trim(preg_replace("/\n{3,}/", "\n\n", preg_replace('/[ \t]+/', ' ', $text)));
}

/** Retourne ['headers' => [nom => valeur], 'body' => texte MIME]. */
function mail_build(string $to, string $subject, string $html, ?string $text = null, array $opts = []): array
{
    $fromAddress = mail_clean_address((string) config('mail.from_address', 'no-reply@localhost'));
    $from = mail_format_address($fromAddress, (string) config('mail.from_name', ''));
    $subject = trim(preg_replace('/[\r\n]+/', ' ', $subject));
    $domain = substr(strrchr($fromAddress, '@'), 1);
    $boundary = '=_rascof_' . bin2hex(random_bytes(12));
    $text = $text ?? mail_html_to_text($html);

    $headers = [
        'Date'         => date('r'),
        'From'         => $from,
        'To'           => mail_format_address($to),
        'Subject'      => mb_encode_mimeheader($subject, 'UTF-8', 'B', "\r\n", 9),
        'Message-ID'   => '<' . bin2hex(random_bytes(12)) . '@' . $domain . '>',
        'MIME-Version' => '1.0',
        'Content-Type' => 'multipart/alternative; boundary="' . $boundary . '"',
    ];
    if (!empty($opts['reply_to'])) {
        $headers['Reply-To'] = mail_format_address($opts['reply_to']);
    }

    $part = fn(string $type, string $content) => "--$boundary\r\n"
        . "Content-Type: $type; charset=UTF-8\r\n"
        . "Content-Transfer-Encoding: quoted-printable\r\n\r\n"
        . quoted_printable_encode(mail_crlf($content)) . "\r\n";

    $body = $part('text/plain', $text) . $part('text/html', $html) . "--$boundary--\r\n";
    return ['headers' => $headers, 'body' => $body];
}

function mail_headers_string(array $headers, array $skip = []): string
{
    $out = '';
    foreach ($headers as $name => $value) {
        if (!in_array($name, $skip, true)) {
            $out .= "$name: $value\r\n";
        }
    }
    return $out;
}

/* ------------------------------------------------------------------ */
/*  Envoi                                                              */
/* ------------------------------------------------------------------ */

/** Envoie l'e-mail et lève une exception en cas d'échec (voir mail_send pour la version silencieuse). */
function mail_deliver(string $to, string $subject, string $html, ?string $text = null, array $opts = []): string
{
    $driver = (string) config('mail.driver', 'log');
    $msg = mail_build($to, $subject, $html, $text, $opts);
    $fromAddress = mail_clean_address((string) config('mail.from_address', 'no-reply@localhost'));
    $toAddress = mail_clean_address($to);

    switch ($driver) {
        case 'smtp':
            smtp_send($fromAddress, [$toAddress], mail_headers_string($msg['headers']) . "\r\n" . $msg['body']);
            break;

        case 'mail':
            $ok = @mail(
                $toAddress,
                $msg['headers']['Subject'],
                $msg['body'],
                mail_headers_string($msg['headers'], ['To', 'Subject'])
            );
            if (!$ok) {
                throw new RuntimeException("mail() a échoué : aucun serveur de mail local n'est configuré (utilisez MAIL_DRIVER=smtp).");
            }
            break;

        case 'log':
            $dir = STORAGE . '/mail';
            if (!is_dir($dir) && !mkdir($dir, 0775, true)) {
                throw new RuntimeException('Impossible de créer storage/mail.');
            }
            $file = $dir . '/' . (new DateTime())->format('Ymd_His_u') . '_' . bin2hex(random_bytes(2)) . '.eml';
            file_put_contents($file, mail_headers_string($msg['headers']) . "\r\n" . $msg['body']);
            break;

        default:
            throw new RuntimeException("Pilote d'e-mail inconnu : $driver (log, mail ou smtp).");
    }
    return $driver;
}

function mail_send(string $to, string $subject, string $html, ?string $text = null, array $opts = []): bool
{
    try {
        mail_deliver($to, $subject, $html, $text, $opts);
        return true;
    } catch (Throwable $e) {
        log_write('E-mail non envoyé : ' . $e->getMessage(), 'error');
        return false;
    }
}

/* ------------------------------------------------------------------ */
/*  Client SMTP                                                        */
/* ------------------------------------------------------------------ */

function smtp_send(string $from, array $recipients, string $data): void
{
    $host = (string) config('mail.host', 'localhost');
    $port = (int) config('mail.port', 587);
    $enc = strtolower((string) config('mail.encryption', 'tls'));   // tls | ssl | none
    $timeout = (int) config('mail.timeout', 15);
    $verify = (bool) config('mail.verify_peer', true);
    $user = (string) config('mail.user', '');
    $pass = (string) config('mail.pass', '');

    $context = stream_context_create(['ssl' => [
        'verify_peer'      => $verify,
        'verify_peer_name' => $verify,
        'SNI_enabled'      => true,
        'peer_name'        => $host,
    ]]);
    $remote = ($enc === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $fp = @stream_socket_client($remote, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $context);
    if (!$fp) {
        throw new RuntimeException("SMTP : connexion impossible à $host:$port ($errstr)");
    }
    stream_set_timeout($fp, $timeout);

    // Lit une réponse (éventuellement sur plusieurs lignes « 250-… » puis « 250 … »).
    $read = function () use ($fp): array {
        $text = '';
        do {
            $line = fgets($fp, 2048);
            if ($line === false) {
                throw new RuntimeException('SMTP : le serveur ne répond pas (délai dépassé ou connexion fermée).');
            }
            $text .= $line;
        } while (isset($line[3]) && $line[3] === '-');
        return [(int) substr($text, 0, 3), trim($text)];
    };
    // Envoie une commande ; $label sert aux messages (on n'y met jamais d'identifiants).
    $cmd = function (string $line, array $expect, string $label) use ($fp, $read): string {
        fwrite($fp, $line . "\r\n");
        [$code, $text] = $read();
        if (!in_array($code, $expect, true)) {
            throw new RuntimeException("SMTP : réponse inattendue ($label) — $text");
        }
        return $text;
    };

    $helo = preg_replace('/[^A-Za-z0-9.-]/', '', (string) ($_SERVER['SERVER_NAME'] ?? gethostname())) ?: 'localhost';

    try {
        [$code, $greeting] = $read();
        if ($code !== 220) {
            throw new RuntimeException("SMTP : accueil inattendu — $greeting");
        }
        $cmd("EHLO $helo", [250], 'commande EHLO');

        if ($enc === 'tls') {
            $cmd('STARTTLS', [220], 'commande STARTTLS');
            if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new RuntimeException('SMTP : échec de la connexion chiffrée (STARTTLS). Vérifiez le port/chiffrement, ou le certificat du serveur.');
            }
            $cmd("EHLO $helo", [250], 'commande EHLO après STARTTLS');
        }

        if ($user !== '') {
            $cmd('AUTH LOGIN', [334], 'commande AUTH');
            $cmd(base64_encode($user), [334], 'identifiant SMTP');
            $cmd(base64_encode($pass), [235], 'mot de passe SMTP : identifiants refusés ?');
        }

        $cmd('MAIL FROM:<' . mail_clean_address($from) . '>', [250], 'commande MAIL FROM');
        foreach ($recipients as $rcpt) {
            $cmd('RCPT TO:<' . mail_clean_address($rcpt) . '>', [250, 251], "destinataire $rcpt");
        }
        $cmd('DATA', [354], 'commande DATA');

        $data = mail_crlf($data);
        $data = preg_replace('/^\./m', '..', $data);          // « dot-stuffing »
        fwrite($fp, rtrim($data, "\r\n") . "\r\n.\r\n");
        [$code, $text] = $read();
        if ($code !== 250) {
            throw new RuntimeException("SMTP : message refusé — $text");
        }
        @fwrite($fp, "QUIT\r\n");
    } finally {
        fclose($fp);
    }
}
