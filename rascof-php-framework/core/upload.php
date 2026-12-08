<?php
/**
 * Rascof — envoi de fichiers sécurisé.
 *
 * $r = upload_save('photo', ['exts' => ['jpg', 'png'], 'max' => 2 * 1024 * 1024]);
 * if (!$r['ok'])      → $r['error'] contient le message
 * elseif ($r['path']) → chemin relatif à public/ (ex. uploads/ab12cd.jpg), à afficher avec url($r['path'])
 * (path = null si aucun fichier n'a été envoyé)
 *
 * Le type est contrôlé sur le contenu réel (pas seulement l'extension) ;
 * le fichier reçoit un nom aléatoire. Le SVG est volontairement refusé (risque XSS).
 */

function upload_mime_map(): array
{
    return [
        'jpg'  => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png'  => ['image/png'],
        'gif'  => ['image/gif'],
        'webp' => ['image/webp'],
        'pdf'  => ['application/pdf'],
        'txt'  => ['text/plain'],
        'csv'  => ['text/csv', 'text/plain', 'application/csv'],
    ];
}

function upload_save(string $field, array $opts = []): array
{
    $file = $_FILES[$field] ?? null;
    if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'path' => null, 'error' => null];
    }

    $fail = fn(string $msg) => ['ok' => false, 'path' => null, 'error' => $msg];

    if ($file['error'] !== UPLOAD_ERR_OK) {
        $tooBig = in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true);
        return $fail($tooBig ? 'Le fichier est trop volumineux.' : "Échec de l'envoi du fichier.");
    }

    $max = (int) ($opts['max'] ?? 2 * 1024 * 1024);
    if ($file['size'] > $max) {
        return $fail('Le fichier dépasse ' . round($max / 1048576, 1) . ' Mo.');
    }

    $map = upload_mime_map();
    $allowed = $opts['exts'] ?? ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf'];
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowed, true) || !isset($map[$ext])) {
        return $fail('Type de fichier non autorisé (' . implode(', ', $allowed) . ').');
    }

    if (!is_uploaded_file($file['tmp_name'])) {
        return $fail('Fichier invalide.');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!in_array($mime, $map[$ext], true)) {
        return $fail("Le contenu du fichier ne correspond pas à son extension.");
    }

    $dir = trim((string) ($opts['dir'] ?? 'uploads'), '/');
    if (!preg_match('#^[A-Za-z0-9_/-]+$#', $dir) || str_contains($dir, '..')) {
        throw new InvalidArgumentException('Dossier de destination invalide.');
    }
    $absolute = PUBLIC_DIR . '/' . $dir;
    if (!is_dir($absolute) && !mkdir($absolute, 0775, true)) {
        return $fail("Impossible de créer le dossier d'envoi.");
    }

    $name = bin2hex(random_bytes(8)) . '.' . ($ext === 'jpeg' ? 'jpg' : $ext);
    if (!move_uploaded_file($file['tmp_name'], $absolute . '/' . $name)) {
        return $fail("Impossible d'enregistrer le fichier.");
    }
    return ['ok' => true, 'path' => $dir . '/' . $name, 'error' => null];
}

/** Supprime un fichier envoyé (le chemin doit être dans public/). */
function upload_delete(?string $path): void
{
    if (!$path || str_contains($path, '..')) {
        return;
    }
    $full = realpath(PUBLIC_DIR . '/' . ltrim($path, '/'));
    $root = realpath(PUBLIC_DIR);
    if ($full && $root && str_starts_with($full, $root . DIRECTORY_SEPARATOR) && is_file($full)) {
        @unlink($full);
    }
}
