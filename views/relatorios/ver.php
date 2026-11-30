<?php $q = array_filter(['tipo' => $tipo, 'turma_id' => $p['turma_id'], 'de' => $p['de'], 'ate' => $p['ate'], 'ordem' => $tipo === 'pontuacao' ? $p['ordem'] : null, 'id' => $p['id'] ?: null]); ?>
<div class="page-head">
  <div><a href="<?= url('relatorios') ?>" class="btn btn-ghost btn-sm" style="margin-left:-10px"><?= icon('arrow-left') ?> Relatórios</a>
    <h1 class="mt-1"><?= e($r['titulo']) ?></h1><p><?= e($r['subtitulo']) ?> · gerado em <?= date('d/m/Y H:i') ?></p></div>
  <div class="page-actions">
    <button class="btn btn-secondary" onclick="window.print()"><?= icon('printer') ?> Imprimir</button>
    <a class="btn btn-secondary" href="<?= url('relatorios/exportar', $q + ['formato' => 'csv']) ?>"><?= icon('download') ?> CSV</a>
    <a class="btn btn-secondary" href="<?= url('relatorios/exportar', $q + ['formato' => 'xlsx']) ?>"><?= icon('download') ?> Excel</a>
    <a class="btn btn-primary" href="<?= url('relatorios/exportar', $q + ['formato' => 'pdf']) ?>"><?= icon('download') ?> PDF</a>
  </div>
</div>
<?php if (in_array($tipo, ['estoque', 'produtos', 'validade', 'turma', 'rifas', 'financeiro'], true)): ?>
<form class="card mb-3 no-print" method="get" data-autosubmit><div class="table-toolbar" style="border:0">
  <input type="hidden" name="r" value="relatorios/ver"><input type="hidden" name="tipo" value="<?= e($tipo) ?>">
  <?php if ($tipo !== 'financeiro' && !Auth::isScoped()): ?><select name="turma_id"><option value=""><?= $tipo === 'turma' ? 'Todas (comparativo)' : 'Escola toda' ?></option><?php foreach ($turmas as $t): ?><option value="<?= $t['id'] ?>" <?= selected($p['turma_id'], $t['id']) ?>><?= e($t['nome']) ?></option><?php endforeach; ?></select><?php endif; ?>
  <?php if ($tipo === 'financeiro'): ?><label class="small text-2">De</label><input type="date" name="de" value="<?= e($p['de']) ?>"><label class="small text-2">Até</label><input type="date" name="ate" value="<?= e($p['ate']) ?>"><?php endif; ?>
</div></form>
<?php endif; ?>
<?php if ($r['resumo']): ?><div class="kpis"><?php foreach ($r['resumo'] as [$k, $v]): ?><div class="kpi"><span class="kpi-label"><?= e($k) ?></span><div class="kpi-value" style="font-size:22px"><?= e($v) ?></div></div><?php endforeach; ?></div><?php endif; ?>
<div class="stack">
<?php foreach ($r['secoes'] as $s): ?>
  <div class="card">
    <div class="card-head"><h3><?= e($s['titulo']) ?></h3><span class="badge badge-plain"><?= count($s['linhas']) ?> registro(s)</span></div>
    <?php if ($s['linhas']): ?>
    <div class="table-wrap"><table class="table table-compact" data-sortable>
      <thead><tr><?php foreach ($s['colunas'] as [$h, $t]): ?><th data-sort="<?= in_array($t, ['int', 'money', 'pct'], true) ? 'num' : '' ?>" class="<?= in_array($t, ['int', 'money', 'pct'], true) ? 'num' : '' ?>"><?= e($h) ?></th><?php endforeach; ?></tr></thead>
      <tbody><?php foreach ($s['linhas'] as $l): ?><tr><?php foreach (array_values($l) as $i => $v): $t = $s['colunas'][$i][1]; ?><td class="<?= in_array($t, ['int', 'money', 'pct'], true) ? 'num' : '' ?> <?= $t === 'money' && $v < 0 ? 'neg' : '' ?>" data-value="<?= e($v) ?>"><?= e(Relatorio::fmt($v, $t)) ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody>
      <?php if (!empty($s['total'])): ?><tfoot><tr><?php foreach (array_values($s['total']) as $i => $v): $t = $s['colunas'][$i][1]; ?><td class="<?= in_array($t, ['int', 'money', 'pct'], true) ? 'num' : '' ?>"><?= $v === '' ? '' : e(Relatorio::fmt($v, $i === 0 ? 'text' : $t)) ?></td><?php endforeach; ?></tr></tfoot><?php endif; ?>
    </table></div>
    <?php else: ?><?= empty_state('Sem registros', '', 'file') ?><?php endif; ?>
  </div>
<?php endforeach; ?>
</div>
