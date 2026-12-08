<div style="font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.5;color:#222;max-width:520px">
  <p>Bonjour <?= e($name) ?>,</p>
  <p>Vous avez demandé à réinitialiser votre mot de passe sur <?= e(config('name')) ?>.</p>
  <p style="margin:24px 0">
    <a href="<?= e($link) ?>" style="background:#0d6efd;color:#fff;text-decoration:none;padding:10px 18px;border-radius:6px;display:inline-block">Choisir un nouveau mot de passe</a>
  </p>
  <p>Ce lien est valable <strong>1 heure</strong> et ne peut servir qu'une fois.</p>
  <p style="color:#666;font-size:13px">Si vous n'êtes pas à l'origine de cette demande, ignorez simplement ce message : votre mot de passe actuel reste inchangé.</p>
</div>
