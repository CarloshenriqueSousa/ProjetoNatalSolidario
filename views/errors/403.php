<div class="card" style="max-width:560px;margin:40px auto">
  <div class="card-body empty">
    <div class="empty-icon" style="background:var(--danger-soft);color:var(--danger-ink)"><?= icon('lock') ?></div>
    <h3>Acesso negado</h3>
    <p><?= e($message ?? 'Você não tem permissão para acessar este recurso.') ?></p>
    <a class="btn btn-secondary mt-2" href="<?= url('dashboard') ?>"><?= icon('arrow-left') ?> Voltar ao painel</a>
  </div>
</div>
