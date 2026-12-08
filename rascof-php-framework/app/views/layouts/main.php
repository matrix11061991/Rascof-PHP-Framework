<?php
$appName = config('name');
$pageTitle = isset($title) ? $title . ' — ' . $appName : $appName;
$localCss = is_file(PUBLIC_DIR . '/assets/vendor/bootstrap.min.css');
$localJs  = is_file(PUBLIC_DIR . '/assets/vendor/bootstrap.bundle.min.js');
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle) ?></title>
  <?php if ($localCss): ?>
    <link rel="stylesheet" href="<?= asset('vendor/bootstrap.min.css') ?>">
  <?php else: ?>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <?php endif ?>
  <link rel="stylesheet" href="<?= asset('css/app.css') ?>">
  <?= section('head') ?>
</head>
<body class="d-flex flex-column min-vh-100">

<nav class="navbar navbar-expand-md navbar-dark bg-dark">
  <div class="container">
    <a class="navbar-brand fw-semibold" href="<?= url('/') ?>"><?= e($appName) ?></a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#nav" aria-controls="nav" aria-expanded="false" aria-label="Menu">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="nav">
      <ul class="navbar-nav me-auto">
        <li class="nav-item"><a class="nav-link<?= is_active('/') ?>" href="<?= url('/') ?>">Accueil</a></li>
        <li class="nav-item"><a class="nav-link<?= is_active('/about') ?>" href="<?= url('/about') ?>">À propos</a></li>
        <?php if (auth_check()): ?>
          <li class="nav-item"><a class="nav-link<?= is_active('/dashboard') ?>" href="<?= url('/dashboard') ?>">Tableau de bord</a></li>
        <?php endif ?>
        <?php if (auth_is('admin')): ?>
          <li class="nav-item"><a class="nav-link<?= is_active('/admin') ?>" href="<?= url('/admin/users') ?>">Utilisateurs</a></li>
        <?php endif ?>
      </ul>
      <ul class="navbar-nav align-items-md-center">
        <?php if (auth_check()): ?>
          <li class="nav-item"><a class="nav-link<?= is_active('/profile') ?>" href="<?= url('/profile') ?>"><?= e(auth_user()['name']) ?></a></li>
          <li class="nav-item">
            <?= form_open('/logout', 'POST', ['class' => 'd-inline']) ?>
              <button class="btn btn-sm btn-outline-light ms-md-2">Déconnexion</button>
            </form>
          </li>
        <?php else: ?>
          <li class="nav-item"><a class="nav-link<?= is_active('/login') ?>" href="<?= url('/login') ?>">Connexion</a></li>
          <?php if (config('auth.allow_register')): ?>
            <li class="nav-item"><a class="btn btn-sm btn-primary ms-md-2" href="<?= url('/register') ?>">Créer un compte</a></li>
          <?php endif ?>
        <?php endif ?>
      </ul>
    </div>
  </div>
</nav>

<main class="container py-4 flex-grow-1">
  <?= partial('partials/flash') ?>
  <?= $content ?>
</main>

<footer class="border-top py-3 text-center text-muted small">
  <?= e($appName) ?> · propulsé par Rascof <?= e(RASCOF_VERSION) ?>
</footer>

<?php if ($localJs): ?>
  <script src="<?= asset('vendor/bootstrap.bundle.min.js') ?>"></script>
<?php else: ?>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?php endif ?>
<script src="<?= asset('js/app.js') ?>"></script>
<?= section('scripts') ?>
</body>
</html>
