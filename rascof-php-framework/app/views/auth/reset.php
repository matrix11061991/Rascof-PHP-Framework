<div class="row justify-content-center">
  <div class="col-md-6 col-lg-5">
    <h1 class="h3 mb-3">Nouveau mot de passe</h1>
    <div class="card"><div class="card-body">
      <?= form_open('/reset-password/' . $token) ?>
        <?= form_field('password', 'Nouveau mot de passe', ['type' => 'password', 'required' => true, 'help' => '8 caractères minimum.', 'attrs' => ['autocomplete' => 'new-password', 'autofocus' => '']]) ?>
        <?= form_field('password_confirmation', 'Confirmer le mot de passe', ['type' => 'password', 'required' => true, 'attrs' => ['autocomplete' => 'new-password']]) ?>
        <button class="btn btn-primary w-100">Enregistrer</button>
      </form>
    </div></div>
  </div>
</div>
