<h1 class="h3 mb-3">Tableau de bord</h1>
<p>Bonjour <strong><?= e(auth_user()['name']) ?></strong> — rôle : <span class="badge text-bg-secondary"><?= e(auth_user()['role']) ?></span></p>

<?php if (auth_is('admin')): ?>
  <div class="row g-3">
    <div class="col-sm-6 col-lg-3">
      <div class="card"><div class="card-body">
        <div class="text-muted small">Utilisateurs</div>
        <div class="fs-2 fw-semibold"><?= (int) $stats['users'] ?></div>
        <a href="<?= url('/admin/users') ?>">Gérer</a>
      </div></div>
    </div>
  </div>
<?php else: ?>
  <p class="text-muted">Ajoutez ici le contenu de votre site pour vos utilisateurs.</p>
<?php endif ?>
