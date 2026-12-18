<?php
$scoped = Auth::isScoped();
$podeEntregar = Auth::canHandleRifas('entregar');
/** Célula "O que fazer": botão da próxima ação ou a situação em uma frase. */
$oQueFazer = function (array $l): string {
    $calc = Rifa::calcularLote($l);
    $frase = match ($l['status']) {
        'com_turma' => 'Prazo ' . br_date($l['data_prevista']),
        'atrasado'  => days_between($l['data_prevista'], today()) . ' dia(s) de atraso',
        'pendente'  => Rifa::resumoAcerto($calc),
        'encerrado' => $l['resolucao_divergencia'] ? 'Encerrado com diferença' : 'Tudo certo',
        default     => '',
    };
    $passo = Rifa::proximoPasso($l);
    $html = $passo ? '<a class="btn btn-' . ($l['status'] === 'com_turma' ? 'secondary' : 'primary') . ' btn-sm" href="' . url($passo[1], ['id' => $l['id']]) . '">' . icon($passo[2], 'icon-sm') . ' ' . e($passo[0]) . '</a>' : '';
    return $html . ($frase ? '<div class="cell-sub">' . e($frase) . '</div>' : '');
};
?>
<div class="page-head">
  <div><div class="eyebrow"><?= icon('ticket', 'icon-sm') ?> Controle das rifas</div><h1><?= e($title) ?></h1>
    <p>Entregar → Acertar contas → Encerrado. O sistema calcula tudo e avisa o que falta.</p></div>
  <div class="page-actions">
    <?php if (Auth::can('relatorios')): ?><a class="btn btn-secondary" href="<?= url('relatorios/exportar', ['tipo' => 'rifas', 'formato' => 'pdf']) ?>"><?= icon('download') ?> PDF</a><?php endif; ?>
    <?php if (!$scoped && Auth::canHandleRifas('receber')): ?>
      <a class="btn btn-secondary" href="<?= url('rifas/acerto-geral') ?>"><?= icon('receipt') ?> Prestação de contas geral</a>
      <?php if (Settings::get('rifa_segunda_prestacao', '0') === '1'): ?><a class="btn btn-secondary" href="<?= url('rifas/acerto-geral', ['segunda' => 1]) ?>"><?= icon('receipt') ?> 2ª prestação geral</a><?php endif; ?>
    <?php endif; ?>
    <?php if ($podeEntregar): ?><a class="btn btn-primary" href="<?= url('rifas/novo') ?>"><?= icon('plus') ?> Entregar rifas</a><?php endif; ?>
  </div>
</div>

<div class="kpis">
  <?= kpi('Rifas entregues', num($totais['entregues']), 'ticket', 'info', num($totais['lotes']) . ' lote(s) · ' . $totais['com_turma'] . ' com as turmas') ?>
  <?= kpi('Vendidas', num($totais['vendidas']), 'trending', 'violet', pct($totais['percentual']) . ' do total entregue') ?>
  <?= kpi('Recebido', money($totais['arrecadado']), 'wallet', 'success', 'de ' . money($totais['esperado']) . ' esperado') ?>
  <?= kpi('Falta receber', money($totais['pendente']), 'alert', $totais['pendente'] > 0 ? 'danger' : 'success', $totais['atrasados'] . ' atrasado(s) · ' . $totais['pendentes'] . ' com pendência') ?>
</div>

<?php if ($atencao): ?>
<div class="card mb-3">
  <div class="card-head"><div><h3>Precisa de atenção</h3><p>Lotes atrasados ou com pendência</p></div><span class="badge badge-danger"><?= count($atencao) ?></span></div>
  <ul class="list"><?php foreach ($atencao as $l): ?>
    <li class="list-item"><span class="li-icon" style="background:var(--<?= $l['status'] === 'atrasado' ? 'danger' : 'warning' ?>-soft);color:var(--<?= $l['status'] === 'atrasado' ? 'danger' : 'warning' ?>-ink)"><?= icon($l['status'] === 'atrasado' ? 'clock' : 'alert') ?></span>
      <div class="li-main"><div class="li-title"><?= e($l['turma_nome']) ?> · <a class="mono" href="<?= url('rifas/ver', ['id' => $l['id']]) ?>"><?= e($l['codigo']) ?></a> <?= Rifa::statusBadge($l['status']) ?></div></div>
      <div style="text-align:right"><?= $oQueFazer($l) ?></div></li>
  <?php endforeach; ?></ul>
</div>
<?php endif; ?>

<?php if (!$scoped): ?>
<div class="tabs" data-tabs>
  <button data-tab="tab-lotes" class="active"><?= icon('layers', 'icon-sm') ?> Lotes</button>
  <button data-tab="tab-turmas"><?= icon('school', 'icon-sm') ?> Por turma</button>
  <button data-tab="tab-contab"><?= icon('wallet', 'icon-sm') ?> Contabilização</button>
</div>
<?php endif; ?>

<div class="tab-panel active" id="tab-lotes">
<div class="card">
  <form class="table-toolbar" method="get" data-autosubmit>
    <input type="hidden" name="r" value="rifas">
    <div class="input-icon search"><?= icon('search') ?><input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Buscar lote, turma ou líder…" data-table-search="#tbl-rifas"></div>
    <?php if (!$scoped || Auth::variasTurmas()): ?><select name="turma_id"><?php if (!$scoped): ?><option value="">Todas as turmas</option><?php endif; ?><?php foreach ($turmas as $t): ?><option value="<?= $t['id'] ?>" <?= selected($f['turma_id'], $t['id']) ?>><?= e($t['nome']) ?></option><?php endforeach; ?></select><?php endif; ?>
    <select name="status"><option value="">Todas as situações</option><?php foreach (Rifa::STATUS as $k => $s): ?><option value="<?= $k ?>" <?= selected($f['status'], $k) ?>><?= e($s[0]) ?></option><?php endforeach; ?></select>
  </form>
  <div class="table-wrap">
    <table class="table" id="tbl-rifas" data-sortable>
      <thead><tr><th data-sort><?= $scoped ? 'Lote' : 'Turma' ?></th><th data-sort="num" class="num">Rifas</th><th data-sort="num" class="num">Recebido / esperado</th><th data-sort>Prazo</th><th data-sort>Situação</th><th>O que fazer</th></tr></thead>
      <tbody>
      <?php foreach ($lotes as $l): $prest = (bool) $l['data_prestacao']; ?>
        <tr>
          <td><?php if (!$scoped): ?><div class="cell-title"><?= e($l['turma_nome']) ?></div><?php endif; ?><a class="mono <?= $scoped ? 'strong' : 'small' ?>" href="<?= url('rifas/ver', ['id' => $l['id']]) ?>"><?= e($l['codigo']) ?></a></td>
          <td class="num"><?= num($l['quantidade']) ?><?= $prest ? '<div class="cell-sub">' . num($l['qtd_vendida']) . ' vendidas</div>' : '' ?></td>
          <td class="num" data-value="<?= $l['valor_entregue'] ?>"><?= $prest ? '<b class="' . ($l['diferenca'] < 0 ? 'neg' : 'pos') . '">' . money($l['valor_entregue']) . '</b><div class="cell-sub">de ' . money($l['valor_esperado']) . '</div>' : '<span class="muted">até ' . money(money_from_cents((int) $l['quantidade'] * Financeiro::toCents($l['valor_unitario']))) . '</span>' ?></td>
          <td class="small nowrap <?= $l['status'] === 'atrasado' ? 'neg' : '' ?>" data-value="<?= e($l['data_prevista']) ?>"><?= br_date($l['data_prevista']) ?></td>
          <td data-value="<?= e($l['status']) ?>"><?= Rifa::statusBadge($l['status']) ?></td>
          <td><?= $oQueFazer($l) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$lotes): ?><tr data-empty><td colspan="6"><?= empty_state('Nenhum lote de rifas', $podeEntregar ? 'Entregue o primeiro lote a uma turma.' : 'Ainda não há rifas destinadas.', 'ticket', $podeEntregar ? '<a class="btn btn-primary btn-sm" href="' . url('rifas/novo') . '">' . icon('plus') . ' Entregar rifas</a>' : '') ?></td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
</div>

<?php if (!$scoped): ?>
<div class="tab-panel" id="tab-turmas">
  <div class="card">
    <div class="table-wrap">
      <table class="table" data-sortable>
        <thead><tr><th data-sort>Turma</th><th data-sort="num" class="num">Rifas</th><th data-sort="num">Vendidas</th><th data-sort="num" class="num">Recebido</th><th data-sort="num" class="num">Falta receber</th><th data-sort="num" class="num">Atrasos</th></tr></thead>
        <tbody>
        <?php foreach ($resumo as $r): ?>
          <tr><td class="cell-title"><a href="<?= url('rifas', ['turma_id' => $r['turma_id']]) ?>"><?= e($r['turma_nome']) ?></a></td>
            <td class="num"><?= num($r['entregues']) ?></td>
            <td data-value="<?= $r['percentual'] ?>" style="min-width:160px"><div class="row"><div class="progress sm" style="flex:1"><span style="width:<?= min(100, $r['percentual']) ?>%"></span></div><span class="small strong"><?= num($r['vendidas']) ?> · <?= pct($r['percentual']) ?></span></div></td>
            <td class="num pos"><?= money($r['arrecadado']) ?></td><td class="num <?= $r['pendente_valor'] > 0 ? 'neg' : '' ?>"><?= money($r['pendente_valor']) ?></td>
            <td class="num"><?= $r['atrasados'] + $r['fora_prazo'] ? badge((string) ($r['atrasados'] + $r['fora_prazo']), 'danger') : '0' ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php $pct = Rifa::percentualTurma(); ?>
<div class="tab-panel" id="tab-contab">
  <div class="kpis">
    <?= kpi('Total recebido', money($totais['arrecadado']), 'wallet', 'success', 'Todas as prestações de contas') ?>
    <?= kpi("Para as turmas ($pct%)", money($totais['parte_turma']), 'school', 'info', 'Parte das salas sobre o recebido') ?>
    <?= kpi('Para a escola (' . (100 - $pct) . '%)', money($totais['parte_escola']), 'home', 'violet', 'Parte da escola sobre o recebido') ?>
    <?= kpi('Faltante das salas', money($totais['pendente']), 'alert', $totais['pendente'] > 0 ? 'danger' : 'success', 'Sai da parte da sala até ser pago') ?>
  </div>
  <div class="card">
    <div class="card-head"><div><h3>Divisão do valor das rifas</h3><p><?= $pct ?>% do recebido é da turma e <?= 100 - $pct ?>% da escola. O valor que a turma ficou devendo (perdidas ou diferença no esperado) é descontado da parte da sala até a organização registrar o pagamento.</p></div></div>
    <div class="table-wrap">
      <table class="table" data-sortable>
        <thead><tr><th data-sort>Turma</th><th data-sort="num" class="num">Recebido</th><th data-sort="num" class="num">Turma (<?= $pct ?>%)</th><th data-sort="num" class="num">Escola (<?= 100 - $pct ?>%)</th><th data-sort="num" class="num">Saídas: faltante</th><th data-sort="num" class="num">Saldo da sala</th></tr></thead>
        <tbody>
        <?php foreach ($resumo as $r): if ((int) $r['lotes'] === 0) continue; ?>
          <tr><td class="cell-title"><a href="<?= url('rifas', ['turma_id' => $r['turma_id']]) ?>"><?= e($r['turma_nome']) ?></a><?php if ($r['perdidas']): ?><div class="cell-sub"><?= num($r['perdidas']) ?> rifa(s) perdida(s)</div><?php endif; ?></td>
            <td class="num" data-value="<?= $r['arrecadado'] ?>"><?= money($r['arrecadado']) ?></td>
            <td class="num pos" data-value="<?= $r['parte_turma'] ?>"><?= money($r['parte_turma']) ?></td>
            <td class="num" data-value="<?= $r['parte_escola'] ?>"><?= money($r['parte_escola']) ?></td>
            <td class="num <?= $r['pendente'] > 0 ? 'neg' : 'muted' ?>" data-value="<?= $r['pendente'] ?>"><?= $r['pendente'] > 0 ? '− ' . money($r['pendente']) : '—' ?></td>
            <td class="num strong <?= $r['saldo_turma'] < 0 ? 'neg' : '' ?>" data-value="<?= $r['saldo_turma'] ?>"><?= money($r['saldo_turma']) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
        <tfoot><tr><td>Total</td><td class="num"><?= money($totais['arrecadado']) ?></td><td class="num"><?= money($totais['parte_turma']) ?></td><td class="num"><?= money($totais['parte_escola']) ?></td>
          <td class="num neg"><?= $totais['pendente'] > 0 ? '− ' . money($totais['pendente']) : '—' ?></td><td class="num"><?= money($totais['saldo_turma']) ?></td></tr></tfoot>
      </table>
    </div>
  </div>
</div>
<?php endif; ?>
