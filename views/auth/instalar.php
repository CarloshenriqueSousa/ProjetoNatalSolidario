<h2>Instalação do sistema</h2>
<p class="sub">Primeiro acesso: crie a conta única do <b>Administrador (Diretor)</b>.</p>
<?php if ($erro): ?>
  <div class="alert alert-danger"><?= icon('alert') ?><div><b>Não foi possível conectar ao banco de dados</b>
    <span class="small"><?= e($erro) ?></span>
    <p class="small mt-1">Confira <code>config/config.php</code> (ou crie <code>config/config.local.php</code>). No MySQL, crie antes o banco <code><?= e(DB_NAME) ?></code>. Para testar sem servidor, use <code>'DB_DRIVER' =&gt; 'sqlite'</code>.</p></div></div>
<?php else: ?>
<form method="post" action="<?= url('instalar') ?>">
  <?= csrf_field() ?>
  <div class="field"><label class="req">Nome da escola / organização</label><input type="text" name="escola" value="<?= e(old('escola', 'Liceu')) ?>" required></div>
  <div class="field"><label class="req">Nome do diretor(a)</label><input type="text" name="nome" value="<?= e(old('nome')) ?>" required></div>
  <div class="field"><label class="req">E-mail de acesso</label><input type="email" name="email" value="<?= e(old('email')) ?>" required></div>
  <div class="field"><label class="req">Senha</label><input type="password" name="senha" minlength="6" required></div>
  <label class="check mb-2"><input type="checkbox" name="demo" value="1"> <span>Carregar dados de demonstração (turmas, produtos, rifas e contas de teste)</span></label>
  <button class="btn btn-primary btn-block" type="submit"><?= icon('check') ?> Instalar e criar conta</button>
  <p class="xs muted mt-2">Banco: <b><?= e(Database::driver()) ?></b></p>
</form>
<?php endif; ?>
