<div class="p-5 mb-4 bg-body-tertiary rounded-3">
  <h1 class="display-5 fw-bold">Bienvenue sur <?= e(config('name')) ?></h1>
  <p class="col-md-8 fs-5">
    Votre site fonctionne avec <strong>Rascof</strong>, un petit framework PHP procédural :
    routes, base de données, formulaires, comptes et rôles sont déjà prêts.
  </p>
  <?php if (auth_check()): ?>
    <a class="btn btn-primary btn-lg" href="<?= url('/dashboard') ?>">Aller au tableau de bord</a>
  <?php else: ?>
    <a class="btn btn-primary btn-lg" href="<?= url('/login') ?>">Se connecter</a>
  <?php endif ?>
</div>

<div class="row g-4">
  <div class="col-md-4">
    <h2 class="h5">Créer une page</h2>
    <p class="text-muted">Ajoutez une ligne dans <code>app/routes.php</code> et un fichier dans <code>app/views/</code>.</p>
  </div>
  <div class="col-md-4">
    <h2 class="h5">Générer un CRUD</h2>
    <p class="text-muted"><code>php rascof make:crud articles titre:string:200 contenu:text</code> crée table, pages et routes.</p>
  </div>
  <div class="col-md-4">
    <h2 class="h5">Protéger une route</h2>
    <p class="text-muted">Ajoutez <code>['mw' =&gt; ['auth']]</code> ou <code>'role:admin'</code> à la route.</p>
  </div>
</div>
