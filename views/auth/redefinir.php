<h2>Criar nova senha</h2>
<p class="sub">Conta: <b><?= e($reset['email']) ?></b></p>
<form method="post" action="<?= url('redefinir-senha', ['token' => $token]) ?>">
  <?= csrf_field() ?>
  <div class="field"><label for="senha">Nova senha</label><input type="password" id="senha" name="senha" minlength="<?= Auth::SENHA_MIN ?>" required autofocus><span class="hint">Mínimo de <?= Auth::SENHA_MIN ?> caracteres.</span></div>
  <div class="field"><label for="senha2">Confirmar nova senha</label><input type="password" id="senha2" name="senha_confirmacao" minlength="<?= Auth::SENHA_MIN ?>" required></div>
  <button class="btn btn-primary btn-block" type="submit">Salvar nova senha</button>
</form>
