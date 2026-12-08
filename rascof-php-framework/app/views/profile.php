<div class="row justify-content-center">
  <div class="col-md-8 col-lg-6">
    <h1 class="h3 mb-3">Mon profil</h1>
    <div class="card"><div class="card-body">
      <?= form_open('/profile') ?>
        <?= form_field('name', 'Nom', ['value' => $user['name'], 'required' => true]) ?>
        <?= form_field('email', 'E-mail', ['type' => 'email', 'value' => $user['email'], 'required' => true]) ?>
        <hr>
        <p class="text-muted small">Laissez vide pour conserver votre mot de passe actuel.</p>
        <?= form_field('password', 'Nouveau mot de passe', ['type' => 'password', 'attrs' => ['autocomplete' => 'new-password']]) ?>
        <?= form_field('password_confirmation', 'Confirmer le nouveau mot de passe', ['type' => 'password', 'attrs' => ['autocomplete' => 'new-password']]) ?>
        <button class="btn btn-primary">Enregistrer</button>
      </form>
    </div></div>
  </div>
</div>
