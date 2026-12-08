<?php foreach (flash_messages() as $type => $messages): ?>
  <?php foreach ($messages as $message): ?>
    <div class="alert alert-<?= e($type) ?> alert-dismissible fade show" role="alert">
      <?= e($message) ?>
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fermer"></button>
    </div>
  <?php endforeach ?>
<?php endforeach ?>
