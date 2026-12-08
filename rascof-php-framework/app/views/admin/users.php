<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <h1 class="h3 mb-0">Utilisateurs <span class="text-muted fs-6">(<?= (int) $page['total'] ?>)</span></h1>
  <form method="get" action="<?= url('/admin/users') ?>" class="d-flex gap-2">
    <input type="search" name="q" value="<?= e($q) ?>" class="form-control" placeholder="Rechercher…">
    <button class="btn btn-outline-secondary">OK</button>
  </form>
</div>

<div class="table-responsive">
  <table class="table align-middle">
    <thead><tr><th>Nom</th><th>E-mail</th><th>Rôle</th><th>Actif</th><th>Inscrit le</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($page['data'] as $u): $self = (int) $u['id'] === auth_id(); ?>
      <tr>
        <td><?= e($u['name']) ?> <?= $self ? '<span class="badge text-bg-info">vous</span>' : '' ?></td>
        <td><?= e($u['email']) ?></td>
        <?php if ($self): ?>
          <td><?= e($u['role']) ?></td><td>Oui</td><td><?= e(date_fr($u['created_at'])) ?></td><td></td>
        <?php else: ?>
          <?php $fid = 'u' . (int) $u['id']; ?>
          <td>
            <select name="role" form="<?= $fid ?>" class="form-select form-select-sm">
              <?php foreach (['user' => 'Utilisateur', 'admin' => 'Admin'] as $v => $l): ?>
                <option value="<?= $v ?>"<?= $u['role'] === $v ? ' selected' : '' ?>><?= $l ?></option>
              <?php endforeach ?>
            </select>
          </td>
          <td>
            <input type="checkbox" name="active" value="1" form="<?= $fid ?>" class="form-check-input"<?= $u['active'] ? ' checked' : '' ?>>
          </td>
          <td><?= e(date_fr($u['created_at'])) ?></td>
          <td class="text-end text-nowrap">
            <form id="<?= $fid ?>" method="post" action="<?= url('/admin/users/' . (int) $u['id']) ?>" class="d-inline">
              <?= csrf_field() ?>
              <button class="btn btn-sm btn-outline-primary">Enregistrer</button>
            </form>
            <?= form_open('/admin/users/' . (int) $u['id'] . '/delete', 'POST', ['class' => 'd-inline', 'confirm' => 'Supprimer définitivement ce compte ?']) ?>
              <button class="btn btn-sm btn-outline-danger">Supprimer</button>
            </form>
          </td>
        <?php endif ?>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table>
</div>
<?= pagination_links($page) ?>
