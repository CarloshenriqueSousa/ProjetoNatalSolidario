<?php
$gest = Auth::can('estoque', 'editar') && !Auth::isScoped();
$aContabilizar = array_sum(array_column($pendentes, 'a_contabilizar'));
$cat = fn($k) => Produto::categorias(true)[$k] ?? [$k, 'box', '#64748b'];
?>
<div class="page-head">
  <div><div class="eyebrow"><?= icon('layers', 'icon-sm') ?> Estoque</div><h1>Lotes</h1>
    <p>No fim da coleta, o saldo de cada turma vira lotes (<?= e(mb_strtolower(implode(', ', array_column(Produto::categorias(), 0)))) ?>). Contabilize linha a linha, com o peso em kg se quiser; o que não entrar no lote fica fora dele.</p></div>
  <?php if ($gest && $pendentes): ?><div class="page-actions">
    <form method="post" action="<?= url('estoque/contabilizar') ?>" data-confirm="Colocar todo o saldo (<?= num($aContabilizar) ?> unidade(s)) em lotes<?= $f['turma_id'] ? ' desta turma' : ' de todas as turmas' ?>?"><?= csrf_field() ?><input type="hidden" name="turma_id" value="<?= e($f['turma_id']) ?>">
      <button class="btn btn-secondary"><?= icon('layers') ?> Contabilizar tudo</button></form></div><?php endif; ?>
</div>

<?php require __DIR__ . '/_nav.php'; ?>

<div class="kpis">
  <?= kpi('Lotes na escola', num($totais['na_escola']['lotes']), 'layers', 'info', num($totais['na_escola']['unidades']) . ' unidade(s)') ?>
  <?= kpi('Lotes entregues', num($totais['entregue']['lotes']), 'truck', 'success', num($totais['entregue']['unidades']) . ' unidade(s)') ?>
  <?= kpi('Fora de lote', num($aContabilizar), 'clock', $aContabilizar ? 'warning' : '', 'unidade(s) em estoque ainda sem lote') ?>
</div>

<?php if ($pendentes): ?>
<div class="card mb-3">
  <div class="card-head"><div><h3>Saldo a contabilizar</h3><p>Estoque das turmas que ainda não virou lote (cestas vencidas não entram). Ajuste a quantidade se alguns produtos ficarem de fora.</p></div></div>
  <div class="table-wrap"><table class="table table-compact">
    <thead><tr><th>Turma</th><th>Categoria</th><th class="num">Em estoque</th><th class="num">Já em lotes</th><th class="num">Fora de lote</th><th><?= $gest ? 'Contabilizar' : '' ?></th></tr></thead>
    <tbody><?php foreach ($pendentes as $p): $c = $cat($p['categoria']); ?>
      <tr><td class="cell-title"><?= e($p['turma_nome']) ?></td><td><span class="row"><i class="dot" style="background:<?= $c[2] ?>"></i><?= e($c[0]) ?></span></td>
        <td class="num"><?= num($p['saldo']) ?></td><td class="num muted"><?= num($p['em_lotes']) ?></td><td class="num strong"><?= num($p['a_contabilizar']) ?></td>
        <td><?php if ($gest): ?><form method="post" action="<?= url('estoque/contabilizar') ?>" class="row" style="gap:6px;flex-wrap:nowrap"><?= csrf_field() ?>
          <input type="hidden" name="turma_id" value="<?= $p['turma_id'] ?>"><input type="hidden" name="categoria" value="<?= e($p['categoria']) ?>">
          <input type="number" name="quantidade" min="1" max="<?= $p['a_contabilizar'] ?>" value="<?= $p['a_contabilizar'] ?>"<?= $p['kg_unidade'] !== null ? ' data-kg-unidade="' . e(number_format($p['kg_unidade'], 4, '.', '')) . '"' : '' ?> style="width:84px" aria-label="Unidades no lote" title="Unidades no lote">
          <div class="input-group" style="width:110px"><input type="text" name="peso_kg" inputmode="decimal" placeholder="Peso" aria-label="Peso em kg (opcional)" title="<?= $p['kg_estimado'] !== null ? 'Estimado pelo peso registrado nas doações; ajuste se pesar o lote' : 'Peso em kg (opcional)' ?>" value="<?= $p['kg_estimado'] !== null ? e(number_format($p['kg_estimado'], 2, ',', '')) : '' ?>"><span class="addon end">kg</span></div>
          <button class="btn btn-primary btn-xs"><?= icon('layers', 'icon-sm') ?> Gerar lote</button></form><?php endif; ?></td></tr>
    <?php endforeach; ?></tbody>
  </table></div>
</div>
<?php endif; ?>

<div class="card">
  <form class="table-toolbar" method="get" data-autosubmit>
    <input type="hidden" name="r" value="estoque/lotes">
    <?php if (!Auth::isScoped() || Auth::variasTurmas()): ?><select name="turma_id"><?php if (!Auth::isScoped()): ?><option value="">Escola toda</option><?php endif; ?><?php foreach ($turmas as $t): ?><option value="<?= $t['id'] ?>" <?= selected($f['turma_id'], $t['id']) ?>><?= e($t['nome']) ?></option><?php endforeach; ?></select><?php endif; ?>
    <select name="categoria"><option value="">Todas as categorias</option><?php foreach (Produto::categorias() as $k => $c): ?><option value="<?= $k ?>" <?= selected($f['categoria'], $k) ?>><?= e($c[0]) ?></option><?php endforeach; ?></select>
  </form>
  <!-- As abas ficam direto no card: o script procura os painéis no elemento pai das abas. -->
  <div class="tabs" data-tabs style="margin:12px 16px 0">
    <button data-tab="tab-na-escola" class="active"><?= icon('home', 'icon-sm') ?> Na escola (<?= count($naEscola) ?>)</button>
    <button data-tab="tab-entregues"><?= icon('truck', 'icon-sm') ?> Entregues (<?= count($entregues) ?>)</button>
  </div>

  <div class="tab-panel active" id="tab-na-escola"><div class="table-wrap">
    <table class="table" data-sortable>
      <thead><tr><th data-sort>Lote</th><th data-sort>Turma (origem)</th><th data-sort>Categoria</th><th data-sort="num" class="num">Quantidade</th><th data-sort>Contabilizado em</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($naEscola as $l): $c = $cat($l['categoria']); ?>
        <tr><td class="mono strong"><?= e($l['codigo']) ?></td><td><?= e($l['turma_nome']) ?></td>
          <td><span class="row"><i class="dot" style="background:<?= $c[2] ?>"></i><?= e($c[0]) ?></span></td>
          <td class="num strong"><?= num($l['quantidade']) ?><?php if ($l['peso_kg'] !== null): ?><div class="cell-sub"><?= number_format((float) $l['peso_kg'], 2, ',', '.') ?> kg</div><?php endif; ?></td>
          <td class="small text-2" data-value="<?= e($l['criado_em']) ?>"><?= br_datetime($l['criado_em']) ?><div class="cell-sub"><?= e($l['usuario_nome'] ?? '') ?></div></td>
          <td class="actions"><?php if ($gest): ?>
            <button class="btn btn-secondary btn-xs" data-open="#modal-entregar" data-fill='<?= e(json_encode(['id' => $l['id'], 'lote_info' => $l['codigo'] . ' · ' . $c[0] . ' · ' . num($l['quantidade']) . ' un. · ' . $l['turma_nome'], 'escola_id' => '', 'destino' => '', 'observacoes' => ''])) ?>'><?= icon('truck', 'icon-sm') ?> Entregar</button>
            <form method="post" action="<?= url('estoque/desfazer-lote') ?>" style="display:inline" data-confirm="Desfazer o lote <?= e($l['codigo']) ?>? As unidades voltam a ficar pendentes de contabilização."><?= csrf_field() ?><input type="hidden" name="id" value="<?= $l['id'] ?>"><button class="btn btn-ghost btn-icon btn-sm" title="Desfazer lote"><?= icon('undo') ?></button></form>
          <?php endif; ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$naEscola): ?><tr data-empty><td colspan="6"><?= empty_state('Nenhum lote na escola', $pendentes ? 'Use “Contabilizar lotes” quando todas as turmas tiverem entregado as doações.' : 'Os lotes aparecem aqui depois da contabilização do fim da coleta.', 'layers') ?></td></tr><?php endif; ?>
      </tbody>
    </table>
  </div></div>

  <div class="tab-panel" id="tab-entregues"><div class="table-wrap">
    <table class="table" data-sortable>
      <thead><tr><th data-sort>Lote</th><th data-sort>De (turma)</th><th data-sort>Categoria</th><th data-sort="num" class="num">Quantidade</th><th data-sort>Para (destino)</th><th data-sort>Entregue em</th><th>Observações</th></tr></thead>
      <tbody>
      <?php foreach ($entregues as $l): $c = $cat($l['categoria']); ?>
        <tr><td class="mono strong"><?= e($l['codigo']) ?></td><td><?= e($l['turma_nome']) ?></td>
          <td><span class="row"><i class="dot" style="background:<?= $c[2] ?>"></i><?= e($c[0]) ?></span></td>
          <td class="num strong"><?= num($l['quantidade']) ?><?php if ($l['peso_kg'] !== null): ?><div class="cell-sub"><?= number_format((float) $l['peso_kg'], 2, ',', '.') ?> kg</div><?php endif; ?></td>
          <td><div class="cell-title"><?= e($l['escola_nome'] ?: $l['destino']) ?></div><?php if ($l['escola_nome'] && $l['destino']): ?><div class="cell-sub"><?= e($l['destino']) ?></div><?php endif; ?></td>
          <td class="small" data-value="<?= e($l['entregue_em']) ?>"><?= br_datetime($l['entregue_em']) ?><div class="cell-sub">por <?= e($l['entregue_por_nome'] ?? '—') ?></div></td>
          <td class="small text-2"><?= e($l['observacoes'] ?: '—') ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$entregues): ?><tr data-empty><td colspan="7"><?= empty_state('Nenhum lote entregue', '', 'truck') ?></td></tr><?php endif; ?>
      </tbody>
    </table>
  </div></div>
</div>

<?php if ($gest): ?>
<dialog class="modal" id="modal-entregar"><form method="post" action="<?= url('estoque/entregar-lote') ?>"><?= csrf_field() ?><input type="hidden" name="id">
  <div class="modal-head"><div><h3>Entregar lote</h3><p data-text="lote_info"></p></div><button class="btn btn-ghost btn-icon btn-sm" data-close><?= icon('x') ?></button></div>
  <div class="modal-body form-grid">
    <div class="field col-6"><label>Escola de destino</label><select name="escola_id"><option value="">— Outro destino —</option><?php foreach ($escolas as $es): ?><option value="<?= $es['id'] ?>"><?= e($es['nome']) ?></option><?php endforeach; ?></select></div>
    <div class="field col-6"><label>Destino / recebido por</label><input type="text" name="destino" maxlength="255" placeholder="Ex.: Associação do bairro, responsável…"></div>
    <div class="field col-12"><label>Observações</label><textarea name="observacoes" style="min-height:64px"></textarea></div>
    <p class="xs muted col-12">Informe a escola ou o destino. A entrega dá baixa no estoque da turma de origem.</p>
  </div>
  <div class="modal-foot"><button class="btn btn-secondary" data-close>Cancelar</button><button class="btn btn-primary"><?= icon('check') ?> Confirmar entrega</button></div></form></dialog>
<?php endif; ?>
