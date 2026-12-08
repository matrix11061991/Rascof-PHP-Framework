<div class="row justify-content-center">
  <div class="col-md-6 col-lg-5">
    <h1 class="h3 mb-3">Connexion</h1>
    <div class="card"><div class="card-body">
      <?= form_open('/login') ?>
        <?= form_field('email', 'E-mail', ['type' => 'email', 'required' => true, 'attrs' => ['autocomplete' => 'username', 'autofocus' => '']]) ?>
        <?= form_field('password', 'Mot de passe', ['type' => 'password', 'required' => true, 'attrs' => ['autocomplete' => 'current-password']]) ?>
        <button class="btn btn-primary w-100">Se connecter</button>
        <p class="text-center mt-3 mb-0"><a href="<?= url('/forgot-password') ?>">Mot de passe oublié ?</a></p>
      </form>
    </div></div>
    <?php if (config('auth.allow_register')): ?>
      <p class="text-center mt-3 mb-0">Pas encore de compte ? <a href="<?= url('/register') ?>">Créer un compte</a></p>
    <?php endif ?>
  </div>
</div>
