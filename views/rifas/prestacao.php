<?php $cobrar = Settings::get('rifa_perdida_cobrar') === '1'; ?>
<div class="page-head">
  <div><a href="<?= url('rifas/ver', ['id' => $l['id']]) ?>" class="btn btn-ghost btn-sm" style="margin-left:-10px"><?= icon('arrow-left') ?> Lote <?= e($l['codigo']) ?></a>
    <h1 class="mt-1">Prestação de contas</h1>
    <p><?= e($l['turma_nome']) ?> · <?= num($l['quantidade']) ?> rifas entregues em <?= br_date($l['data_entrega']) ?> · prazo <?= br_date($l['data_prevista']) ?><?= $l['data_prevista_2'] ? ' · regularização até ' . br_date($l['data_prevista_2']) : '' ?></p></div>
</div>

<form method="post" action="<?= url('rifas/prestacao', ['id' => $l['id']]) ?>" class="grid grid-side" data-rifa-calc data-quantidade="<?= (int) $l['quantidade'] ?>" data-unit="<?= (float) $l['valor_unitario'] ?>" data-cobrar-perdidas="<?= $cobrar ? 1 : 0 ?>">
  <?= csrf_field() ?>
  <div class="card"><div class="card-body">
    <div class="form-section">
      <div class="form-section-title">Resultado informado pelo líder</div>
      <div class="form-section-desc">Comparação automática entre rifas entregues, vendidas, devolvidas e pendentes.</div>
      <div class="form-grid">
        <div class="field col-4"><label class="req">Rifas vendidas</label><input type="number" name="qtd_vendida" min="0" max="<?= $l['quantidade'] ?>" value="<?= e(old('qtd_vendida', $l['qtd_vendida'] ?: '')) ?>" required autofocus></div>
        <div class="field col-4"><label>Rifas devolvidas (total)</label><input type="number" name="qtd_devolvida" min="<?= (int) $l['qtd_devolvida'] ?>" value="<?= e(old('qtd_devolvida', $l['qtd_devolvida'])) ?>">
          <span class="hint"><?= (int) $l['qtd_devolvida'] ?> já registrada(s)</span></div>
        <div class="field col-4"><label>Rifas perdidas</label><input type="number" name="qtd_perdida" min="0" value="<?= e(old('qtd_perdida', $l['qtd_perdida'])) ?>">
          <span class="hint"><?= $cobrar ? 'Devem ser pagas pela turma' : 'Não são cobradas' ?></span></div>
      </div>
    </div>
    <div class="form-section">
      <div class="form-section-title">Valores</div>
      <div class="form-grid mt-2">
        <div class="field col-6"><label class="req">Valor efetivamente entregue</label>
          <div class="input-group"><span class="addon">R$</span><input type="text" name="valor_entregue" inputmode="decimal" value="<?= e(old('valor_entregue', $l['valor_entregue'] > 0 ? number_format($l['valor_entregue'], 2, ',', '') : '')) ?>" required></div>
          <button class="btn btn-ghost btn-xs mt-1" data-fill-esperado style="align-self:flex-start"><?= icon('check', 'icon-sm') ?> Preencher com o valor esperado</button></div>
        <div class="field col-6"><label class="req">Responsável pela prestação</label><input type="text" name="prestacao_responsavel" value="<?= e(old('prestacao_responsavel', $l['prestacao_responsavel'] ?: $l['lider_nome'])) ?>" required><span class="hint">Quem veio prestar contas</span></div>
        <div class="field col-12"><label>Observações</label><textarea name="observacoes" placeholder="Registre qualquer divergência encontrada"><?= e(old('observacoes')) ?></textarea></div>
      </div>
      <p class="xs muted mt-2">Data da prestação registrada automaticamente: <b><?= date('d/m/Y') ?></b> · recebido por <b><?= e(Auth::user()['nome']) ?></b></p>
    </div>
  </div></div>

  <div class="stack">
    <div class="calc-box">
      <div class="row-between"><b>Cálculo automático</b><span data-out="status" class="badge">—</span></div>
      <dl class="dl mt-2">
        <dt>Entregues</dt><dd><?= num($l['quantidade']) ?></dd>
        <dt>Valor unitário</dt><dd><?= money($l['valor_unitario']) ?></dd>
        <dt>% vendido</dt><dd data-out="percentual">0%</dd>
        <dt class="total">Rifas pendentes</dt><dd class="total" data-out="pendentes">0</dd>
      </dl>
      <div class="mt-3 small text-2">Valor esperado</div>
      <div class="calc-big" data-out="esperado">R$ 0,00</div>
      <div class="row-between mt-2"><span class="small text-2">Diferença (entregue − esperado)</span><b data-out="diferenca">R$ 0,00</b></div>
      <p class="xs muted mt-2">Fórmula: (vendidas<?= $cobrar ? ' + perdidas' : '' ?>) × <?= money($l['valor_unitario']) ?></p>
    </div>
    <button class="btn btn-primary btn-block" type="submit"><?= icon('check') ?> Registrar prestação</button>
    <div class="alert alert-info"><?= icon('info') ?><div class="small">Se houver rifas pendentes ou diferença de valor, o lote fica como <b>Com divergência</b> e aparece no painel de pendências.</div></div>
  </div>
</form>
