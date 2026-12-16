<?php $u = Auth::user(); ?>
<div class="page-head"><div><h1>Minha conta</h1><p>Seus dados de acesso e segurança.</p></div></div>
<div class="grid grid-side">
  <div class="card">
    <div class="card-head"><div><h3>Alterar senha</h3><p>Use uma senha forte que você não usa em outros sites.</p></div></div>
    <form method="post" action="<?= url('perfil') ?>">
      <?= csrf_field() ?>
      <div class="card-body form-grid">
        <div class="field col-12"><label class="req">Senha atual</label><input type="password" name="senha_atual" required></div>
        <div class="field col-6"><label class="req">Nova senha</label><input type="password" name="senha" minlength="<?= Auth::SENHA_MIN ?>" required></div>
        <div class="field col-6"><label class="req">Confirmar nova senha</label><input type="password" name="senha_confirmacao" minlength="<?= Auth::SENHA_MIN ?>" required></div>
      </div>
      <div class="card-foot"><button class="btn btn-primary"><?= icon('check') ?> Salvar senha</button></div>
    </form>
  </div>
  <div class="card">
    <div class="card-body center">
      <div class="avatar lg" style="margin:0 auto 12px;width:64px;height:64px;font-size:22px"><?= e(initials($u['nome'])) ?></div>
      <h3><?= e($u['nome']) ?></h3>
      <p class="muted small"><?= e($u['email']) ?></p>
      <div class="mt-2"><?= badge(Auth::ROLES[$u['perfil']], 'primary') ?></div>
      <?php if ($u['turma_nome']): ?><p class="mt-2 small">Turma vinculada: <b><?= e($u['turma_nome']) ?></b></p><?php endif; ?>
      <p class="xs muted mt-2">Último acesso: <?= br_datetime($u['ultimo_login']) ?></p>
    </div>
  </div>
</div>
