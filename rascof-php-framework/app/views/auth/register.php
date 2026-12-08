<div class="row justify-content-center">
  <div class="col-md-6 col-lg-5">
    <h1 class="h3 mb-3">Créer un compte</h1>
    <div class="card"><div class="card-body">
      <?= form_open('/register') ?>
        <?= form_field('name', 'Nom', ['required' => true, 'attrs' => ['autocomplete' => 'name']]) ?>
        <?= form_field('email', 'E-mail', ['type' => 'email', 'required' => true, 'attrs' => ['autocomplete' => 'username']]) ?>
        <?= form_field('password', 'Mot de passe', ['type' => 'password', 'required' => true, 'help' => '8 caractères minimum.', 'attrs' => ['autocomplete' => 'new-password']]) ?>
        <?= form_field('password_confirmation', 'Confirmer le mot de passe', ['type' => 'password', 'required' => true, 'attrs' => ['autocomplete' => 'new-password']]) ?>
        <button class="btn btn-primary w-100">Créer mon compte</button>
      </form>
    </div></div>
    <p class="text-center mt-3 mb-0">Déjà inscrit ? <a href="<?= url('/login') ?>">Se connecter</a></p>
  </div>
</div>
