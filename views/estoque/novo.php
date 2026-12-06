<?php $catOld = old('categoria', 'cesta'); ?>
<div class="page-head">
  <div><div class="eyebrow"><?= icon('plus', 'icon-sm') ?> Entrada no estoque</div><h1>Registrar doação</h1>
    <p>Confira, conte e registre as cestas, roupas e brinquedos entregues pela turma. Os lotes são contabilizados no fim da coleta.</p></div>
</div>

<form method="post" action="<?= url('estoque/salvar-lote') ?>" class="grid grid-side" data-scope>
  <?= csrf_field() ?>
  <div class="stack">
    <div class="card"><div class="card-body">
      <div class="form-section">
        <div class="form-section-title">1. Turma e categoria</div>
        <div class="form-section-desc">Cada registro reúne itens de uma mesma categoria entregues pela turma.</div>
        <div class="form-grid mb-2">
          <div class="field col-6"><label class="req">Turma</label>
            <?php if ($turmaFixa): ?><input type="text" value="<?= e($turmaFixa['nome']) ?>" readonly><input type="hidden" name="turma_id" value="<?= $turmaFixa['id'] ?>">
            <?php else: ?><select name="turma_id" required><option value="">Selecione…</option><?php foreach ($turmas as $t): ?><option value="<?= $t['id'] ?>" <?= selected(old('turma_id'), $t['id']) ?>><?= e($t['nome']) ?></option><?php endforeach; ?></select><?php endif; ?>
          </div>
        </div>
        <div class="choice-grid">
          <?php foreach (Produto::categorias() as $k => [$l, $ic]): ?>
            <label class="choice"><input type="radio" name="categoria" value="<?= $k ?>" <?= $catOld === $k ? 'checked' : '' ?>><span class="choice-body"><span class="ci"><?= icon($ic) ?></span><?= e($l) ?></span></label>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="form-section" data-rows="#tpl-item" data-min="1">
        <div class="row-between mb-2"><div><div class="form-section-title">2. Itens da doação</div><div class="form-section-desc" style="margin:0">Adicione uma linha para cada tipo de item.</div></div>
          <button class="btn btn-secondary btn-sm" data-add-row><?= icon('plus') ?> Adicionar item</button></div>
        <div data-rows-list>
          <?php foreach (old('itens', []) as $i => $it): ?>
            <div class="lote-row" data-row>
              <button class="remove-row" data-remove-row title="Remover"><?= icon('x', 'icon-sm') ?></button>
              <div class="field col-4"><label class="req">Quantidade</label><input type="number" min="1" name="itens[<?= $i ?>][quantidade]" value="<?= e($it['quantidade'] ?? '') ?>"></div>
              <?php $n = "itens[$i]"; $p = is_array($it) ? $it : []; $cat = null; require __DIR__ . '/_campos.php'; ?>
            </div>
          <?php endforeach; ?>
        </div>
        <button class="btn btn-ghost btn-sm" data-add-row><?= icon('plus') ?> Adicionar outro item</button>
      </div>

      <div class="form-section">
        <div class="form-section-title">3. Observações</div>
        <div class="field mt-1"><textarea name="observacoes" placeholder="Opcional: condições da entrega, quem entregou, etc."><?= e(old('observacoes')) ?></textarea></div>
        <label class="check mt-2" data-show-when="categoria=cesta"><input type="checkbox" name="aceitar_validade" value="1"> <span>Registrar mesmo assim cestas com validade abaixo do mínimo (<?= Settings::int('validade_minima_dias') ?> dias)</span></label>
      </div>
    </div></div>
  </div>

  <div class="stack">
    <div class="card highlight"><div class="card-body">
      <h3 style="font-size:15px">Resumo da doação</h3>
      <p class="small text-2 mt-1">O código do registro e a data de cadastro são gerados automaticamente pelo sistema.</p>
      <dl class="dl mt-2"><dt>Itens</dt><dd data-sum-items>0</dd><dt>Unidades</dt><dd data-sum-qty>0</dd><dt>Data</dt><dd><?= date('d/m/Y H:i') ?></dd></dl>
      <button class="btn btn-primary btn-block mt-3" type="submit"><?= icon('check') ?> Salvar doação</button>
      <button class="btn btn-secondary btn-block mt-1" type="submit" name="continuar" value="1" data-no-loading><?= icon('plus') ?> Salvar e registrar outro</button>
    </div></div>
    <div class="alert alert-info"><?= icon('info') ?><div class="small"><b>Dica de conferência</b>Separe os itens por categoria antes de contar. Cestas vencidas não devem ser recebidas.</div></div>
  </div>
</form>

<template id="tpl-item">
  <div class="lote-row" data-row>
    <button class="remove-row" data-remove-row title="Remover"><?= icon('x', 'icon-sm') ?></button>
    <div class="field col-4"><label class="req">Quantidade</label><input type="number" min="1" name="itens[__i__][quantidade]"></div>
    <?php $n = 'itens[__i__]'; $p = []; $cat = null; require __DIR__ . '/_campos.php'; ?>
  </div>
</template>
<script>
document.addEventListener('DOMContentLoaded', function () {
  var box = document.querySelector('[data-rows]');
  var sum = function () {
    var rows = box.querySelectorAll('[data-row]'), q = 0, n = 0;
    rows.forEach(function (r) { var v = +(r.querySelector('[name$="[quantidade]"]').value || 0); if (v > 0) { q += v; n++; } });
    document.querySelector('[data-sum-items]').textContent = n;
    document.querySelector('[data-sum-qty]').textContent = q.toLocaleString('pt-BR');
  };
  box.addEventListener('input', sum); box.addEventListener('rowschange', sum); sum();
});
</script>
