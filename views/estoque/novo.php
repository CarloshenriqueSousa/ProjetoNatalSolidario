<?php $catOld = old('categoria', 'alimento'); ?>
<div class="page-head">
  <div><div class="eyebrow"><?= icon('plus', 'icon-sm') ?> Entrada de produtos</div><h1>Registrar doação</h1>
    <p>Cadastro por lote: confira, conte e registre os produtos entregues pela turma.</p></div>
</div>

<form method="post" action="<?= url('estoque/salvar-lote') ?>" class="grid grid-side" data-scope>
  <?= csrf_field() ?>
  <div class="stack">
    <div class="card"><div class="card-body">
      <div class="form-section">
        <div class="form-section-title">1. Turma e categoria</div>
        <div class="form-section-desc">Cada lote reúne produtos de uma mesma categoria entregues pela turma.</div>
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
        <div class="row-between mb-2"><div><div class="form-section-title">2. Itens do lote</div><div class="form-section-desc" style="margin:0">Adicione uma linha para cada tipo de produto.</div></div>
          <button type="button" class="btn btn-secondary btn-sm" data-add-row><?= icon('plus') ?> Adicionar item</button></div>
        <div data-rows-list>
          <?php foreach (array_values((array) old('itens', [])) as $i => $it): ?>
            <div class="lote-row" data-row>
              <button type="button" class="remove-row" data-remove-row title="Remover"><?= icon('x', 'icon-sm') ?></button>
              <div class="field col-<?= 8 ?>"><label class="req">Descrição</label><input type="text" name="itens[<?= $i ?>][descricao]" value="<?= e($it['descricao'] ?? '') ?>" placeholder="Ex.: Arroz 5kg, Camiseta, Boneca…"></div>
              <div class="field col-4"><label class="req">Quantidade</label><input type="number" min="1" name="itens[<?= $i ?>][quantidade]" value="<?= e($it['quantidade'] ?? '') ?>"></div>
              <?php $n = "itens[$i]"; $p = $it + ['faixa_etaria' => $it['faixa_etaria'] ?? ($it['faixa_etaria_b'] ?? '')]; $cat = null; require __DIR__ . '/_campos.php'; ?>
            </div>
          <?php endforeach; ?>
        </div>
        <button type="button" class="btn btn-ghost btn-sm" data-add-row><?= icon('plus') ?> Adicionar outro item</button>
      </div>

      <div class="form-section">
        <div class="form-section-title">3. Observações</div>
        <div class="field mt-1"><textarea name="observacoes" placeholder="Opcional: condições da entrega, quem entregou, etc."><?= e(old('observacoes')) ?></textarea></div>
        <label class="check mt-2" data-show-when="categoria=alimento|higiene"><input type="checkbox" name="aceitar_validade" value="1"> <span>Registrar mesmo assim itens com validade abaixo do mínimo do edital (<?= Settings::int('validade_minima_dias') ?> dias)</span></label>
      </div>
    </div></div>
  </div>

  <div class="stack">
    <div class="card highlight"><div class="card-body">
      <h3 style="font-size:15px">Resumo do lote</h3>
      <p class="small text-2 mt-1">O código do lote e a data de cadastro são gerados automaticamente pelo sistema.</p>
      <dl class="dl mt-2"><dt>Itens</dt><dd data-sum-items>0</dd><dt>Unidades</dt><dd data-sum-qty>0</dd><dt>Data</dt><dd><?= date('d/m/Y H:i') ?></dd></dl>
      <button class="btn btn-primary btn-block mt-3" type="submit"><?= icon('check') ?> Salvar lote</button>
      <button class="btn btn-secondary btn-block mt-1" type="submit" name="continuar" value="1" data-no-loading><?= icon('plus') ?> Salvar e registrar outro</button>
    </div></div>
    <div class="alert alert-info"><?= icon('info') ?><div class="small"><b>Dica de conferência</b>Separe os produtos por categoria antes de contar. Alimentos vencidos não devem ser recebidos.</div></div>
  </div>
</form>

<template id="tpl-item">
  <div class="lote-row" data-row>
    <button type="button" class="remove-row" data-remove-row title="Remover"><?= icon('x', 'icon-sm') ?></button>
    <div class="field col-8"><label class="req">Descrição</label><input type="text" name="itens[__i__][descricao]" placeholder="Ex.: Arroz 5kg, Camiseta, Boneca…"></div>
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
