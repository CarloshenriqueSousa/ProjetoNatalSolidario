<?php $scoped = Auth::isScoped(); $podeEntregar = Auth::canHandleRifas('entregar'); ?>
<div class="page-head">
  <div><div class="eyebrow"><?= icon('ticket', 'icon-sm') ?> Controle das rifas</div><h1><?= e($title) ?></h1>
    <p><?= $scoped ? 'Rifas destinadas à sua turma e valores ainda pendentes de prestação.' : 'Controle consolidado por lote entregue à turma — sem controle individual por número ou aluno.' ?></p></div>
  <div class="page-actions">
    <?php if (!$scoped): ?><a class="btn btn-secondary" href="<?= url('rifas/pendencias') ?>"><?= icon('bell') ?> Pendências <?php $np = ($porStatus['em_atraso'] ?? 0) + ($porStatus['com_divergencia'] ?? 0) + ($porStatus['aguardando_prestacao'] ?? 0); if ($np): ?><span class="nav-count"><?= $np ?></span><?php endif; ?></a><?php endif; ?>
    <?php if (Auth::can('relatorios')): ?><a class="btn btn-secondary" href="<?= url('relatorios/exportar', ['tipo' => 'rifas', 'formato' => 'pdf']) ?>"><?= icon('download') ?> PDF</a><?php endif; ?>
    <?php if ($podeEntregar): ?><a class="btn btn-primary" href="<?= url('rifas/novo') ?>"><?= icon('plus') ?> Entregar rifas</a><?php endif; ?>
  </div>
</div>

<div class="kpis">
  <?= kpi('Rifas entregues', num($totais['entregues']), 'ticket', 'info', num($totais['lotes']) . ' lote(s)' . ($totais['disponiveis'] ? ' · ' . $totais['disponiveis'] . ' disponível(is)' : '')) ?>
  <?= kpi('Vendidas', num($totais['vendidas']), 'trending', 'violet', pct($totais['percentual']) . ' · ' . num($totais['devolvidas']) . ' devolvidas') ?>
  <?= kpi('Valor recebido', money($totais['arrecadado']), 'wallet', 'success', 'de ' . money($totais['esperado']) . ' esperado') ?>
  <?= kpi('Valor pendente', money($totais['pendente']), 'alert', $totais['pendente'] > 0 ? 'danger' : 'success', $totais['aguardando'] . ' aguardando prestação · ' . $totais['atrasados'] . ' em atraso') ?>
</div>

<?php if (!$scoped): ?>
<div class="tabs" data-tabs>
  <button data-tab="tab-lotes" class="active"><?= icon('layers', 'icon-sm') ?> Lotes</button>
  <button data-tab="tab-turmas"><?= icon('school', 'icon-sm') ?> Por turma</button>
  <button data-tab="tab-status"><?= icon('info', 'icon-sm') ?> Status</button>
</div>
<?php endif; ?>

<div class="tab-panel active" id="tab-lotes">
<div class="card">
  <form class="table-toolbar" method="get" data-autosubmit>
    <input type="hidden" name="r" value="rifas">
    <div class="input-icon search"><?= icon('search') ?><input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Buscar lote, turma ou líder…" data-table-search="#tbl-rifas"></div>
    <?php if (!$scoped): ?><select name="turma_id"><option value="">Todas as turmas</option><?php foreach ($turmas as $t): ?><option value="<?= $t['id'] ?>" <?= selected($f['turma_id'], $t['id']) ?>><?= e($t['nome']) ?></option><?php endforeach; ?></select><?php endif; ?>
    <select name="status"><option value="">Todos os status</option><?php foreach (Rifa::STATUS as $k => $s): ?><option value="<?= $k ?>" <?= selected($f['status'], $k) ?>><?= e($s[0]) ?> (<?= $porStatus[$k] ?? 0 ?>)</option><?php endforeach; ?></select>
  </form>
  <div class="table-wrap">
    <table class="table" id="tbl-rifas" data-sortable>
      <thead><tr><th data-sort>Lote</th><?php if (!$scoped): ?><th data-sort>Turma</th><?php endif; ?><th data-sort="num" class="num">Entregues</th><th data-sort="num" class="num">Vendidas</th><th data-sort="num" class="num">Devolvidas</th>
        <th data-sort="num" class="num">Esperado</th><th data-sort="num" class="num">Recebido</th><th data-sort>Prazo</th><th data-sort>Status</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($lotes as $l): $prest = (bool) $l['data_prestacao']; ?>
        <tr>
          <td><a class="mono strong" href="<?= url('rifas/ver', ['id' => $l['id']]) ?>"><?= e($l['codigo']) ?></a><div class="cell-sub"><?= e($l['lider_nome'] ?: '—') ?></div></td>
          <?php if (!$scoped): ?><td><?= e($l['turma_nome']) ?></td><?php endif; ?>
          <td class="num"><?= num($l['quantidade']) ?></td>
          <td class="num"><?= $prest ? num($l['qtd_vendida']) : '<span class="muted">—</span>' ?></td>
          <td class="num"><?= num($l['qtd_devolvida']) ?></td>
          <td class="num" data-value="<?= $l['valor_esperado'] ?>"><?= $prest ? money($l['valor_esperado']) : '<span class="muted" title="Potencial máximo">≤ ' . money(money_from_cents((int) $l['quantidade'] * Financeiro::toCents($l['valor_unitario']))) . '</span>' ?></td>
          <td class="num" data-value="<?= $l['valor_entregue'] ?>"><?= $prest ? '<span class="' . ($l['diferenca'] < 0 ? 'neg' : 'pos') . '">' . money($l['valor_entregue']) . '</span>' : '<span class="muted">—</span>' ?></td>
          <td class="small nowrap" data-value="<?= e($l['data_prevista']) ?>"><?= br_date($l['data_prevista']) ?><?= $l['data_prevista_2'] ? '<div class="cell-sub">Regularização: ' . e(br_date($l['data_prevista_2'])) . '</div>' : '' ?></td>
          <td data-value="<?= e($l['status']) ?>"><?= Rifa::statusBadge($l['status']) ?></td>
          <td class="actions"><a class="btn btn-ghost btn-icon btn-sm" href="<?= url('rifas/ver', ['id' => $l['id']]) ?>"><?= icon('chevron-right') ?></a></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$lotes): ?><tr data-empty><td colspan="10"><?= empty_state('Nenhum lote de rifas', $podeEntregar ? 'Entregue o primeiro lote a uma turma.' : 'Ainda não há rifas destinadas.', 'ticket', $podeEntregar ? '<a class="btn btn-primary btn-sm" href="' . url('rifas/novo') . '">' . icon('plus') . ' Entregar rifas</a>' : '') ?></td></tr><?php endif; ?>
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
        <thead><tr><th data-sort>Turma</th><th data-sort="num" class="num">Lotes</th><th data-sort="num" class="num">Entregues</th><th data-sort="num" class="num" title="Acima da quantidade padrão de <?= Settings::int('rifa_qtd_padrao') ?>">Extras</th><th data-sort="num" class="num">Vendidas</th><th data-sort="num" class="num">Devolvidas</th><th data-sort="num" class="num">Em aberto</th><th data-sort="num">% vendas</th><th data-sort="num" class="num">Recebido</th><th data-sort="num" class="num">Pendente</th><th data-sort="num" class="num">Atrasos</th></tr></thead>
        <tbody>
        <?php foreach ($resumo as $r): ?>
          <tr><td class="cell-title"><a href="<?= url('rifas', ['turma_id' => $r['turma_id']]) ?>"><?= e($r['turma_nome']) ?></a></td>
            <td class="num"><?= $r['lotes'] ?></td><td class="num"><?= num($r['entregues']) ?></td><?php $extra = max(0, $r['entregues'] - Settings::int('rifa_qtd_padrao')); ?><td class="num"><?= $extra ? badge('+' . num($extra), 'info') : '<span class="muted">0</span>' ?></td><td class="num"><?= num($r['vendidas']) ?></td><td class="num"><?= num($r['devolvidas']) ?></td>
            <td class="num"><?= $r['em_aberto'] > 0 ? badge(num($r['em_aberto']), 'warning') : '0' ?></td>
            <td data-value="<?= $r['percentual'] ?>" style="min-width:140px"><div class="row"><div class="progress sm" style="flex:1"><span style="width:<?= min(100, $r['percentual']) ?>%"></span></div><span class="small strong"><?= pct($r['percentual']) ?></span></div></td>
            <td class="num pos"><?= money($r['arrecadado']) ?></td><td class="num <?= $r['pendente_valor'] > 0 ? 'neg' : '' ?>"><?= money($r['pendente_valor']) ?></td>
            <td class="num"><?= $r['atrasados'] + $r['fora_prazo'] ? badge((string) ($r['atrasados'] + $r['fora_prazo']), 'danger') : '0' ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<div class="tab-panel" id="tab-status">
  <div class="grid grid-3">
    <?php foreach (Rifa::STATUS as $k => [$label, $tone, $desc]): ?>
      <a class="card" href="<?= url('rifas', ['status' => $k]) ?>" style="color:inherit"><div class="card-body">
        <div class="row-between"><?= badge($label, $tone) ?><b style="font-size:20px"><?= $porStatus[$k] ?? 0 ?></b></div>
        <p class="small text-2 mt-1"><?= e($desc) ?></p></div></a>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>
