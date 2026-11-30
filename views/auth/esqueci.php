<a href="<?= url('login') ?>" class="btn btn-ghost btn-sm mb-2" style="margin-left:-10px"><?= icon('arrow-left') ?> Voltar ao login</a>
<h2>Recuperar senha</h2>
<p class="sub">Informe o e-mail da sua conta. Vamos gerar um link seguro de redefinição, válido por 1 hora.</p>
<form method="post" action="<?= url('esqueci-senha') ?>">
  <?= csrf_field() ?>
  <div class="field">
    <label for="email">E-mail</label>
    <div class="input-icon"><?= icon('mail') ?><input type="email" id="email" name="email" placeholder="voce@escola.com" required autofocus></div>
  </div>
  <button class="btn btn-primary btn-block" type="submit">Solicitar redefinição</button>
</form>
<div class="alert alert-info mt-3"><?= icon('info') ?><div class="small">Se a escola não tiver envio de e-mail configurado, a direção pode gerar o link de redefinição em <b>Usuários</b> e enviar para você.</div></div>
