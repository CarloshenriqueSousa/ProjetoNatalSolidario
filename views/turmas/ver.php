<div class="page-head">
  <div>
    <a href="<?= url('turmas') ?>" class="btn btn-ghost btn-sm" style="margin-left:-10px"><?= icon('arrow-left') ?> Turmas</a>
    <h1 class="mt-1"><?= e($turma['nome']) ?> <?= $turma['ativo'] ? '' : badge('Inativa', 'muted') ?></h1>
    <p><?= e(implode(' · ', array_filter([$turma['serie'], $turma['curso'], $turma['turno']]))) ?> <?= $turma['lider_nome'] ? '· Líder: <b>' . e($turma['lider_nome']) . '</b>' : '' ?></p>
  </div>
  <div class="page-actions">
    <a class="btn btn-secondary" href="<?= url('estoque', ['turma_id' => $turma['id']]) ?>"><?= icon('box') ?> Produtos</a>
    <?php if (Auth::can('relatorios')): ?><a class="btn btn-secondary" href="<?= url('relatorios/ver', ['tipo' => 'turma', 'turma_id' => $turma['id']]) ?>"><?= icon('file') ?> Relatório</a><?php endif; ?>
  </div>
</div>

<div class="kpis">
  <?= kpi('Itens arrecadados', num($produtos['doado']), 'gift', '', num($produtos['lotes']) . ' registros de doação', array_column($evolucao, 'value')) ?>
  <?= kpi('Estoque (lotes na escola)', num($lotesTotais['na_escola']['unidades']), 'layers', 'info', num($lotesTotais['na_escola']['lotes']) . ' lote(s) · ' . num($lotesTotais['entregue']['lotes']) . ' entregue(s)') ?>
  <?= kpi('Rifas vendidas', num($rifas['vendidas']), 'ticket', 'violet', pct($rifas['percentual']) . ' de ' . num($rifas['entregues'])) ?>
  <?= kpi('Arrecadado com rifas', money($rifas['arrecadado']), 'wallet', 'success', $rifas['pendente'] > 0 ? '<span class="neg">' . money($rifas['pendente']) . ' pendente</span>' : 'Sem pendências') ?>
  <?php if ($pontuacao): ?><?= kpi('Pontuação', num($pontuacao['pontos']), 'trophy', 'warning', $pontuacao['posicao'] . 'º lugar no ranking') ?><?php endif; ?>
</div>

<div class="grid grid-main mb-3">
  <div class="card">
    <div class="card-head"><div><h3>Arrecadação por categoria</h3></div></div>
    <div class="card-body"><div class="chart" data-chart="hbar" data-config="<?= chart_config(['items' => array_values(array_map(fn($c) => ['label' => $c['label'], 'value' => $c['doado'], 'color' => $c['color'], 'extra' => num($c['estoque']) . ' em estoque'], $categorias))]) ?>"></div></div>
  </div>
  <div class="card">
    <div class="card-head"><div><h3>Usuários vinculados</h3><p>Responsáveis de coleta e acesso da turma</p></div>
      <?php if (Auth::can('usuarios', 'editar')): ?><a class="btn btn-ghost btn-sm" href="<?= url('usuarios/form', ['turma_id' => $turma['id']]) ?>"><?= icon('plus') ?></a><?php endif; ?></div>
    <?php if ($usuarios): ?>
    <ul class="list">
      <?php foreach ($usuarios as $u): ?>
        <li class="list-item"><span class="avatar"><?= e(initials($u['nome'])) ?></span>
          <div class="li-main"><div class="li-title"><?= e($u['nome']) ?></div><div class="li-sub"><?= e(Auth::ROLES[$u['perfil']] ?? $u['perfil']) ?> · <?= e($u['email']) ?></div></div>
          <?= $u['ativo'] ? badge('Ativo', 'success') : badge('Inativo', 'muted') ?></li>
      <?php endforeach; ?>
    </ul>
    <?php else: ?><?= empty_state('Nenhum usuário vinculado', 'Crie a conta do Responsável de Coleta desta turma.', 'user') ?><?php endif; ?>
  </div>
</div>

<div class="grid grid-2">
  <div class="card">
    <div class="card-head"><div><h3>Estoque: lotes contabilizados</h3><p>Contabilizados no fim da coleta</p></div><a class="btn btn-ghost btn-sm" href="<?= url('estoque/lotes', ['turma_id' => $turma['id']]) ?>">Ver todos <?= icon('arrow-right') ?></a></div>
    <?php if ($lotes): ?>
    <div class="table-wrap"><table class="table table-compact">
      <thead><tr><th>Lote</th><th>Categoria</th><th class="num">Quantidade</th><th>Situação</th></tr></thead>
      <tbody><?php foreach ($lotes as $l): ?>
        <tr><td class="mono strong"><?= e($l['codigo']) ?></td><td><?= e(Produto::catLabel($l['categoria'])) ?></td><td class="num"><?= num($l['quantidade']) ?></td>
          <td><?= Lote::statusBadge($l['status']) ?><?php if ($l['status'] === 'entregue'): ?><div class="cell-sub"><?= e($l['escola_nome'] ?: $l['destino']) ?></div><?php endif; ?></td></tr>
      <?php endforeach; ?></tbody></table></div>
    <?php else: ?><?= empty_state('Nenhum lote contabilizado', 'Os lotes são gerados no fim da coleta, em Estoque › Lotes.', 'layers') ?><?php endif; ?>
  </div>
  <div class="card">
    <div class="card-head"><h3>Lotes de rifas</h3><a class="btn btn-ghost btn-sm" href="<?= url('rifas', ['turma_id' => $turma['id']]) ?>">Ver todos <?= icon('arrow-right') ?></a></div>
    <?php if ($lotesRifa): ?>
    <div class="table-wrap"><table class="table table-compact">
      <thead><tr><th>Lote</th><th class="num">Qtd.</th><th class="num">Vendidas</th><th>Status</th></tr></thead>
      <tbody><?php foreach ($lotesRifa as $l): ?>
        <tr><td><a class="mono strong" href="<?= url('rifas/ver', ['id' => $l['id']]) ?>"><?= e($l['codigo']) ?></a></td><td class="num"><?= num($l['quantidade']) ?></td><td class="num"><?= num($l['qtd_vendida']) ?></td><td><?= Rifa::statusBadge($l['status']) ?></td></tr>
      <?php endforeach; ?></tbody></table></div>
    <?php else: ?><?= empty_state('Nenhum lote de rifas', '', 'ticket') ?><?php endif; ?>
  </div>
</div>
