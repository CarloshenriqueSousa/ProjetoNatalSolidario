<h2>Bem-vindo(a) de volta</h2>
<p class="sub">Entre com seu e-mail e senha para acessar o painel.</p>
<form method="post" action="<?= url('login') ?>" autocomplete="on">
  <?= csrf_field() ?>
  <div class="field">
    <label for="email">E-mail</label>
    <div class="input-icon"><?= icon('mail') ?><input type="email" id="email" name="email" value="<?= e(old('email')) ?>" placeholder="voce@escola.com" required autofocus></div>
  </div>
  <div class="field">
    <div class="row-between"><label for="senha">Senha</label><a class="small" href="<?= url('esqueci-senha') ?>">Esqueceu a senha?</a></div>
    <div class="input-icon" style="position:relative"><?= icon('lock') ?><input type="password" id="senha" name="senha" placeholder="••••••••" required>
      <button type="button" class="btn btn-ghost btn-icon btn-xs pw-toggle" data-pw-toggle aria-label="Mostrar senha"><svg class="icon icon-sm"><use href="#i-eye"/></svg></button></div>
  </div>
  <button class="btn btn-primary btn-block mt-1" type="submit">Entrar <?= icon('arrow-right') ?></button>
</form>
<p class="auth-foot"><?= icon('shield', 'icon-sm') ?> Acesso restrito. Suas ações ficam registradas no histórico.</p>
