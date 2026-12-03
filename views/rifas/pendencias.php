<div class="page-head">
  <div><a href="<?= url('rifas') ?>" class="btn btn-ghost btn-sm" style="margin-left:-10px"><?= icon('arrow-left') ?> Rifas</a>
    <h1 class="mt-1">Pendências e atrasos</h1><p>Painel de alertas para a direção e para quem recebe as rifas.</p></div>
</div>

<div class="kpis">
  <?= kpi('Prestações pendentes', (string) count($p['prestacao']), 'clock', 'warning', count(array_filter($p['prestacao'], fn($l) => $l['status'] === 'em_atraso')) . ' em atraso') ?>
  <?= kpi('Aguardando conferência', (string) count($p['conferir']), 'check-circle', 'info') ?>
  <?= kpi('Pagamentos pendentes', (string) count($p['pagamentos']), 'dollar', 'danger', money(Financeiro::fromCents(array_sum(array_map(fn($l) => Financeiro::toCents($l['valor_esperado']) - Financeiro::toCents($l['valor_entregue']), $p['pagamentos']))))) ?>
  <?= kpi('Rifas não devolvidas', num(array_sum(array_map(fn($l) => $l['quantidade'] - $l['qtd_vendida'] - $l['qtd_devolvida'] - $l['qtd_perdida'], $p['naoDevolvidas']))), 'undo', 'violet', count($p['naoDevolvidas']) . ' lote(s)') ?>
</div>

<div class="grid grid-2 mb-3">
  <div class="card">
    <div class="card-head"><div><h3>Turmas com prestação de contas pendente</h3><p>Data atingida ou ultrapassada</p></div></div>
    <?php if ($p['prestacao']): ?><ul class="list"><?php foreach ($p['prestacao'] as $l): $d = days_between($l['data_prevista'], today()); ?>
      <li class="list-item"><span class="li-icon" style="<?= $l['status'] === 'em_atraso' ? 'background:var(--danger-soft);color:var(--danger-ink)' : '' ?>"><?= icon('clock') ?></span>
        <div class="li-main"><div class="li-title"><?= e($l['turma_nome']) ?> · <span class="mono"><?= e($l['codigo']) ?></span></div><div class="li-sub">Prazo <?= br_date($l['data_prevista']) ?><?= $d > 0 ? " · $d dia(s) de atraso" : ' · vence hoje' ?></div></div>
        <?= Rifa::statusBadge($l['status']) ?><a class="btn btn-ghost btn-icon btn-sm" href="<?= url('rifas/ver', ['id' => $l['id']]) ?>"><?= icon('chevron-right') ?></a></li>
    <?php endforeach; ?></ul><?php else: ?><?= empty_state('Nenhuma prestação pendente', 'Todas as turmas estão em dia.', 'check-circle') ?><?php endif; ?>
  </div>
  <div class="card">
    <div class="card-head"><div><h3>Prestações aguardando conferência</h3><p>Aprovar, pendente, divergência ou rejeitar</p></div></div>
    <?php if ($p['conferir']): ?><ul class="list"><?php foreach ($p['conferir'] as $l): ?>
      <li class="list-item"><span class="li-icon"><?= icon('receipt') ?></span>
        <div class="li-main"><div class="li-title"><?= e($l['turma_nome']) ?> · <span class="mono"><?= e($l['codigo']) ?></span></div><div class="li-sub">Entregue <?= money($l['valor_entregue']) ?> de <?= money($l['valor_esperado']) ?> · <?= br_date($l['data_prestacao']) ?></div></div>
        <?= Rifa::statusBadge($l['status']) ?><a class="btn btn-ghost btn-icon btn-sm" href="<?= url('rifas/ver', ['id' => $l['id']]) ?>"><?= icon('chevron-right') ?></a></li>
    <?php endforeach; ?></ul><?php else: ?><?= empty_state('Nada para conferir', '', 'check-circle') ?><?php endif; ?>
  </div>
</div>

<div class="grid grid-2 mb-3">
  <div class="card">
    <div class="card-head"><div><h3>Pagamentos pendentes / atrasados</h3><p>Prazo por lote; tolerância padrão de <?= Settings::int('rifa_prazo_pagamento_dias') ?> dia(s) após a prestação</p></div></div>
    <?php if ($p['pagamentos']): ?><div class="table-wrap"><table class="table table-compact">
      <thead><tr><th>Turma</th><th>Lote</th><th class="num">Pendente</th><th>Limite</th><th></th></tr></thead>
      <tbody><?php foreach ($p['pagamentos'] as $l): ?>
        <tr><td><?= e($l['turma_nome']) ?></td><td><a class="mono" href="<?= url('rifas/ver', ['id' => $l['id']]) ?>"><?= e($l['codigo']) ?></a></td><td class="num neg strong"><?= money(Rifa::valorPendente($l)) ?></td>
          <td class="small"><?= br_date($l['limite_pagamento']) ?></td><td><?= $l['atrasado'] ? badge('Atrasado', 'danger') : badge('No prazo', 'warning') ?></td></tr>
      <?php endforeach; ?></tbody></table></div><?php else: ?><?= empty_state('Nenhum pagamento pendente', '', 'check-circle') ?><?php endif; ?>
  </div>
  <div class="card">
    <div class="card-head"><div><h3>Rifas não devolvidas</h3><p>Entregues − vendidas − devolvidas − perdidas</p></div></div>
    <?php if ($p['naoDevolvidas']): ?><div class="table-wrap"><table class="table table-compact">
      <thead><tr><th>Turma</th><th>Lote</th><th class="num">Entregues</th><th class="num">Devolvidas</th><th class="num">Em aberto</th><th>Status</th></tr></thead>
      <tbody><?php foreach ($p['naoDevolvidas'] as $l): ?>
        <tr><td><?= e($l['turma_nome']) ?></td><td><a class="mono" href="<?= url('rifas/ver', ['id' => $l['id']]) ?>"><?= e($l['codigo']) ?></a></td><td class="num"><?= num($l['quantidade']) ?></td><td class="num"><?= num($l['qtd_devolvida']) ?></td>
          <td class="num strong"><?= num($l['quantidade'] - $l['qtd_vendida'] - $l['qtd_devolvida'] - $l['qtd_perdida']) ?></td><td><?= Rifa::statusBadge($l['status']) ?></td></tr>
      <?php endforeach; ?></tbody></table></div><?php else: ?><?= empty_state('Todas as rifas foram devolvidas ou prestadas', '', 'check-circle') ?><?php endif; ?>
  </div>
</div>

<div class="grid grid-2">
  <div class="card">
    <div class="card-head"><div><h3>Divergências registradas nas devoluções</h3></div></div>
    <?php if ($p['divergencias']): ?><ul class="list"><?php foreach ($p['divergencias'] as $d): ?>
      <li class="list-item"><span class="li-icon" style="background:var(--danger-soft);color:var(--danger-ink)"><?= icon('alert') ?></span>
        <div class="li-main"><div class="li-title"><?= e($d['turma_nome']) ?> · <span class="mono"><?= e($d['codigo']) ?></span></div><div class="li-sub"><?= e($d['observacoes'] ?: 'Sem observação') ?> · <?= br_date($d['data_devolucao']) ?></div></div>
        <a class="btn btn-ghost btn-icon btn-sm" href="<?= url('rifas/ver', ['id' => $d['lote_id']]) ?>"><?= icon('chevron-right') ?></a></li>
    <?php endforeach; ?></ul><?php else: ?><?= empty_state('Nenhuma divergência', '', 'check-circle') ?><?php endif; ?>
  </div>
  <div class="card">
    <div class="card-head"><div><h3>Histórico de pendências e regularizações</h3></div></div>
    <div class="card-body"><?php if ($p['historico']): ?><ul class="timeline"><?php foreach ($p['historico'] as $h): ?>
      <li><span class="tl-dot" style="border-color:var(--<?= $h['status_novo'] === 'finalizado' ? 'success' : 'danger' ?>)"></span>
        <div class="tl-title"><?= e($h['turma_nome']) ?> · <?= e($h['acao']) ?></div>
        <div class="tl-meta"><span class="mono"><?= e($h['codigo']) ?></span> · <?= e($h['usuario_nome'] ?? 'Sistema') ?> · <?= br_datetime($h['criado_em']) ?></div>
        <?php if ($h['detalhes']): ?><div class="tl-text"><?= e($h['detalhes']) ?></div><?php endif; ?></li>
    <?php endforeach; ?></ul><?php else: ?><?= empty_state('Sem histórico ainda', '', 'history') ?><?php endif; ?></div>
  </div>
</div>
