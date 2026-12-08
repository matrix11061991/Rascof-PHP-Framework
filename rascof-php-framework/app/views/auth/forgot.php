<div class="row justify-content-center">
  <div class="col-md-6 col-lg-5">
    <h1 class="h3 mb-3">Mot de passe oublié</h1>
    <p class="text-muted">Indiquez l'adresse de votre compte : nous vous enverrons un lien pour choisir un nouveau mot de passe.</p>
    <div class="card"><div class="card-body">
      <?= form_open('/forgot-password') ?>
        <?= form_field('email', 'E-mail', ['type' => 'email', 'required' => true, 'attrs' => ['autocomplete' => 'username', 'autofocus' => '']]) ?>
        <button class="btn btn-primary w-100">Envoyer le lien</button>
      </form>
    </div></div>
    <p class="text-center mt-3 mb-0"><a href="<?= url('/login') ?>">Retour à la connexion</a></p>
  </div>
</div>
