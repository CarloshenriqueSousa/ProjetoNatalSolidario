<?php $cobrar = Settings::get('rifa_perdida_cobrar') === '1'; $refazendo = (bool) $l['data_prestacao']; $faltaAntes = Rifa::faltaCents($l); ?>
<div class="page-head">
  <div><a href="<?= url('rifas/ver', ['id' => $l['id']]) ?>" class="btn btn-ghost btn-sm" style="margin-left:-10px"><?= icon('arrow-left') ?> Lote <?= e($l['codigo']) ?></a>
    <h1 class="mt-1"><?= $refazendo ? 'Segunda prestação de contas' : 'Acerto de contas' ?></h1>
    <p><?= e($l['turma_nome']) ?> · <?= num($l['quantidade']) ?> rifas × <?= money($l['valor_unitario']) ?> · prazo <?= br_date($l['data_prevista']) ?></p></div>
</div>

<?php if ($refazendo): ?>
<div class="alert alert-info mb-3"><?= icon('info') ?><div><b>Como fazer a segunda prestação</b>
  Primeira prestação em <?= br_date($l['data_prestacao']) ?>: <?= num($l['qtd_vendida']) ?> vendidas, recebido <strong><?= money($l['valor_entregue']) ?></strong> de <?= money($l['valor_esperado']) ?><?= $faltaAntes > 0 ? ' · <strong>faltavam ' . money(money_from_cents($faltaAntes)) . '</strong>' : '' ?>.
  Corrija as quantidades se mudaram e informe <strong>só o dinheiro que a turma trouxe agora</strong>: o sistema soma ao que já foi recebido.</div></div>
<?php endif; ?>

<form method="post" action="<?= url('rifas/acerto', ['id' => $l['id']]) ?>" class="grid grid-side" data-rifa-calc data-quantidade="<?= (int) $l['quantidade'] ?>" data-unit="<?= (float) $l['valor_unitario'] ?>" data-cobrar-perdidas="<?= $cobrar ? 1 : 0 ?>" data-segunda="<?= Settings::get('rifa_segunda_prestacao') === '1' ? 1 : 0 ?>" data-pct="<?= Rifa::percentualTurma() ?>" data-anterior="<?= $refazendo ? Financeiro::toCents($l['valor_entregue']) : 0 ?>">
  <?= csrf_field() ?>
  <div class="card"><div class="card-body">
    <div class="form-section">
      <div class="form-section-title">1. O que aconteceu com as <?= num($l['quantidade']) ?> rifas?</div>
      <div class="form-grid mt-2">
        <div class="field col-4"><label class="req">Vendidas</label><input type="number" name="qtd_vendida" min="0" max="<?= (int) $l['quantidade'] ?>" value="<?= e(old('qtd_vendida', $refazendo ? $l['qtd_vendida'] : '')) ?>" required autofocus></div>
        <div class="field col-4"><label>Devolvidas sem vender</label><input type="number" name="qtd_devolvida" min="0" value="<?= e(old('qtd_devolvida', $l['qtd_devolvida'])) ?>">
          <button class="btn btn-ghost btn-xs mt-1" data-fill-devolvidas style="align-self:flex-start"><?= icon('refresh', 'icon-sm') ?> O resto foi devolvido</button></div>
        <div class="field col-4"><label>Perdidas</label><input type="number" name="qtd_perdida" min="0" value="<?= e(old('qtd_perdida', $l['qtd_perdida'])) ?>">
          <span class="hint"><?= $cobrar ? 'A turma paga as perdidas' : 'Não são cobradas' ?></span></div>
      </div>
    </div>
    <div class="form-section">
      <div class="form-section-title">2. Quanto dinheiro a turma entregou?</div>
      <div class="form-grid mt-2">
        <?php if ($refazendo): ?>
        <div class="field col-6"><label class="req">Valor trazido agora</label>
          <div class="input-group"><span class="addon">R$</span><input type="text" name="valor_agora" inputmode="decimal" value="<?= e(old('valor_agora', '')) ?>" placeholder="0,00" required></div>
          <span class="hint">Já recebido antes: <?= money($l['valor_entregue']) ?>. Use 0 se a turma só acertou as quantidades.</span>
          <button class="btn btn-ghost btn-xs mt-1" data-fill-esperado style="align-self:flex-start"><?= icon('check', 'icon-sm') ?> Usar o valor que falta</button></div>
        <?php else: ?>
        <div class="field col-6"><label class="req">Total recebido da turma</label>
          <div class="input-group"><span class="addon">R$</span><input type="text" name="valor_entregue" inputmode="decimal" value="<?= e(old('valor_entregue', '')) ?>" required></div>
          <button class="btn btn-ghost btn-xs mt-1" data-fill-esperado style="align-self:flex-start"><?= icon('check', 'icon-sm') ?> Usar o valor esperado</button></div>
        <?php endif; ?>
        <div class="field col-6"><label class="req">Quem da turma entregou</label><input type="text" name="prestacao_responsavel" value="<?= e(old('prestacao_responsavel', $l['prestacao_responsavel'] ?: $l['lider_nome'])) ?>" required></div>
        <div class="field col-12"><label>Observações</label><textarea name="observacoes" placeholder="Opcional"><?= e(old('observacoes')) ?></textarea></div>
      </div>
      <p class="xs muted mt-2">Registrado em <b><?= date('d/m/Y') ?></b> por <b><?= e(Auth::user()['nome']) ?></b></p>
    </div>
  </div></div>

  <div class="stack">
    <div class="calc-box">
      <b>Resultado</b>
      <div class="calc-big mt-2" data-out="resumo" style="font-size:20px">—</div>
      <div class="small text-2 mt-1" data-out="status">—</div>
      <dl class="dl mt-3">
        <dt>Esperado</dt><dd data-out="esperado">R$ 0,00</dd>
        <?php if ($refazendo): ?><dt>Já recebido</dt><dd><?= money($l['valor_entregue']) ?></dd><dt>Trazido agora</dt><dd data-out="agora">R$ 0,00</dd><?php endif; ?>
        <dt><?= $refazendo ? 'Total recebido' : 'Recebido' ?></dt><dd data-out="recebido">R$ 0,00</dd>
        <dt>Diferença</dt><dd data-out="diferenca">R$ 0,00</dd>
        <dt>Rifas sem destino</dt><dd data-out="pendentes">0</dd>
        <dt class="total">Destinado à sala (<?= Rifa::percentualTurma() ?>%)</dt><dd class="total pos" data-out="sala">R$ 0,00</dd>
        <dt>Escola (<?= 100 - Rifa::percentualTurma() ?>%)</dt><dd data-out="escola">R$ 0,00</dd>
      </dl>
      <p class="xs muted mt-2" data-out="saida"></p>
      <p class="xs muted mt-2">Esperado = (vendidas<?= $cobrar ? ' + perdidas' : '' ?>) × <?= money($l['valor_unitario']) ?></p>
    </div>
    <button class="btn btn-primary btn-block" type="submit"><?= icon('check') ?> <?= $refazendo ? 'Registrar segunda prestação' : 'Registrar acerto' ?></button>
  </div>
</form>
