<?php
$admin = Auth::isAdmin();
$unit = $l['valor_unitario'] ?? Settings::float('rifa_valor');
$prazo = $l['data_prevista'] ?? date('Y-m-d', strtotime('+' . Settings::int('rifa_prazo_dias') . ' days'));
$regularizacaoDias = Settings::int('rifa_regularizacao_dias');
$prazo2Padrao = !$l && $regularizacaoDias > 0
    ? date('Y-m-d', strtotime('+' . $regularizacaoDias . ' days', strtotime($prazo)))
    : '';
$prazo2 = $l['data_prevista_2'] ?? $prazo2Padrao;
$numeracao = Settings::get('rifa_usar_numeracao') === '1' || !empty($l['numero_inicial']);
?>
<div class="page-head">
  <div><a href="<?= $l ? url('rifas/ver', ['id' => $l['id']]) : url('rifas') ?>" class="btn btn-ghost btn-sm" style="margin-left:-10px"><?= icon('arrow-left') ?> Voltar</a>
    <h1 class="mt-1"><?= $l ? 'Editar lote ' . e($l['codigo']) : 'Entregar rifas à turma' ?></h1>
    <p><?= $l ? 'Toda alteração fica registrada no histórico do lote.' : 'Registre o lote entregue ao líder da turma. O sistema calcula tudo automaticamente.' ?></p></div>
</div>

<form method="post" action="<?= url('rifas/salvar') ?>" class="grid grid-side" data-rifa-entrega>
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= e($l['id'] ?? '') ?>">
  <div class="card"><div class="card-body">
    <div class="form-section">
      <div class="form-section-title">Turma e responsáveis</div>
      <div class="form-grid mt-2">
        <div class="field col-12"><label class="req">Turma</label>
          <select name="turma_id" required id="sel-turma"><option value="">Selecione…</option>
            <?php foreach ($turmas as $t): ?><option value="<?= $t['id'] ?>" data-lider="<?= e($t['lider_nome']) ?>" <?= selected(old('turma_id', $l['turma_id'] ?? ''), $t['id']) ?>><?= e($t['nome']) ?></option><?php endforeach; ?>
          </select></div>
        <div class="field col-6"><label>Líder responsável</label><input type="text" name="lider_nome" id="inp-lider" value="<?= e(old('lider_nome', $l['lider_nome'] ?? '')) ?>"></div>
        <div class="field col-6"><label>Responsável pelo recebimento</label><input type="text" name="recebedor_turma" value="<?= e(old('recebedor_turma', $l['recebedor_turma'] ?? '')) ?>" placeholder="Quem recebeu as rifas na turma"></div>
      </div>
    </div>
    <div class="form-section">
      <div class="form-section-title">Quantidade e valores</div>
      <div class="form-grid mt-2">
        <div class="field col-4"><label class="req">Quantidade de rifas</label><input type="number" name="quantidade" min="1" value="<?= e(old('quantidade', $l['quantidade'] ?? Settings::int('rifa_qtd_padrao'))) ?>" required>
          <span class="hint">Padrão por turma: <?= Settings::int('rifa_qtd_padrao') ?></span></div>
        <div class="field col-4"><label class="req">Valor unitário</label>
          <div class="input-group"><span class="addon">R$</span><input type="text" name="valor_unitario" value="<?= e(number_format((float) old('valor_unitario', $unit), 2, ',', '')) ?>" <?= $admin ? '' : 'readonly' ?> inputmode="decimal"></div>
          <span class="hint"><?= $admin ? 'Somente o diretor altera este valor.' : icon('lock', 'icon-sm') . ' Definido pelo diretor.' ?></span></div>
        <div class="field col-4"><label>Valor total correspondente</label><div class="calc-big" data-out="total" style="font-size:22px;padding-top:6px">R$ 0,00</div></div>
        <?php if ($numeracao): ?>
        <div class="field col-4"><label>Numeração inicial</label><input type="number" name="numero_inicial" value="<?= e(old('numero_inicial', $l['numero_inicial'] ?? '')) ?>"></div>
        <div class="field col-4"><label>Numeração final</label><input type="number" name="numero_final" value="<?= e(old('numero_final', $l['numero_final'] ?? '')) ?>"><span class="hint">Opcional, apenas para verificação.</span></div>
        <?php endif; ?>
      </div>
    </div>
    <div class="form-section">
      <div class="form-section-title">Datas e observações</div>
      <div class="form-grid mt-2">
        <div class="field col-6"><label>Data da entrega</label><input type="date" name="data_entrega" value="<?= e(old('data_entrega', $l['data_entrega'] ?? today())) ?>"></div>
        <div class="field col-6"><label class="req">Prazo para devolução / prestação de contas</label><input type="date" name="data_prevista" value="<?= e(old('data_prevista', $prazo)) ?>" required>
          <span class="hint">Padrão: <?= Settings::int('rifa_prazo_dias') ?> dias após a entrega.</span></div>
        <div class="field col-6"><label>Prazo para regularização (opcional)</label><input type="date" name="data_prevista_2" value="<?= e(old('data_prevista_2', $prazo2)) ?>">
          <span class="hint">Segunda data para corrigir pendência financeira. Deixe em branco para desativar.</span></div>
        <div class="field col-12"><label>Observações</label><textarea name="observacoes"><?= e(old('observacoes', $l['observacoes'] ?? '')) ?></textarea></div>
      </div>
    </div>
  </div></div>

  <div class="stack">
    <div class="card highlight"><div class="card-body">
      <?php if (!$l): ?>
        <label class="switch"><input type="checkbox" name="entregar_agora" value="1" checked><span class="track"></span> Entregar agora à turma</label>
        <p class="xs muted mt-1">Desmarque para apenas cadastrar o lote como <b>Disponível</b>.</p>
      <?php else: ?>
        <div class="row-between"><span class="small text-2">Status atual</span><?= Rifa::statusBadge($l['status']) ?></div>
      <?php endif; ?>
      <dl class="dl mt-2"><dt>Entregue por</dt><dd><?= e($l['entregador_nome'] ?? Auth::user()['nome']) ?></dd><dt>Registro</dt><dd><?= $l ? br_date($l['criado_em']) : date('d/m/Y') ?></dd></dl>
      <button class="btn btn-primary btn-block mt-3" type="submit"><?= icon('check') ?> <?= $l ? 'Salvar alterações' : 'Registrar lote' ?></button>
    </div></div>
    <div class="alert alert-info"><?= icon('info') ?><div class="small"><b>Fórmula padrão</b>Rifas vendidas × valor unitário = valor a receber<?= Settings::get('rifa_perdida_cobrar') === '1' ? '. Rifas perdidas também devem ser pagas.' : '.' ?></div></div>
  </div>
</form>
<script>
document.getElementById('sel-turma').addEventListener('change', function () {
  var l = this.selectedOptions[0] && this.selectedOptions[0].dataset.lider, i = document.getElementById('inp-lider');
  if (l && !i.value) i.value = l;
});
</script>
