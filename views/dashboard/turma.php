<?php $u = Auth::user(); ?>
<div class="welcome">
  <div style="flex:1">
    <h2><?= e($turma['nome']) ?> <?= $turma['curso'] ? '· ' . e($turma['curso']) : '' ?></h2>
    <p><?= Auth::role() === 'coleta' ? 'Você é o(a) Responsável de Coleta desta turma. Confira, conte e registre tudo o que for entregue.' : 'Acompanhe os produtos e as rifas da sua turma.' ?></p>
  </div>
  <?php if (Auth::can('estoque', 'editar')): ?>
    <a class="btn btn-primary" href="<?= url('estoque/novo') ?>"><?= icon('plus') ?> Registrar doação</a>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/../rifas/_aviso_diferenca.php'; ?>

<div class="kpis">
  <?= kpi('Itens arrecadados', num($produtos['doado']), 'gift', '', num($produtos['lotes']) . ' lotes registrados', array_column($evolucao, 'value')) ?>
  <?php foreach (Produto::categorias() as $k => $c): ?>
    <?= kpi($c[0], num($categorias[$k]['doado']), $c[1], ['cesta' => 'success', 'roupa' => 'info', 'brinquedo' => 'warning'][$k] ?? 'violet') ?>
  <?php endforeach; ?>
</div>

<div class="grid grid-main">
  <div class="card">
    <div class="card-head"><div><h3>Últimos registros da turma</h3><p>Confira e corrija possíveis erros</p></div><a class="btn btn-ghost btn-sm" href="<?= url('estoque') ?>">Ver todos <?= icon('arrow-right') ?></a></div>
    <?php if ($recentes): ?>
    <div class="table-wrap"><table class="table">
      <thead><tr><th>Produto</th><th>Lote</th><th class="num">Qtd.</th><th>Registro</th></tr></thead>
      <tbody>
      <?php foreach ($recentes as $p): ?>
        <tr><td><div class="cell-title"><?= e($p['descricao']) ?></div><div class="cell-sub"><?= e(Produto::catLabel($p['categoria'])) ?> <?= Produto::detalhe($p) ? '· ' . e(Produto::detalhe($p)) : '' ?></div></td>
          <td><span class="tag mono"><?= e($p['lote_codigo']) ?></span></td><td class="num"><?= num($p['quantidade_inicial']) ?></td><td class="small text-2"><?= br_datetime($p['criado_em']) ?></td></tr>
      <?php endforeach; ?>
      </tbody></table></div>
    <?php else: ?>
      <?= empty_state('Nenhum produto registrado ainda', 'Os produtos registrados pela turma aparecem aqui.', 'box') ?>
    <?php endif; ?>
  </div>

  <div class="stack">
    <?php if ($metas): ?>
    <div class="card">
      <div class="card-head"><div><h3>Metas</h3><p>Objetivos do evento</p></div><a class="btn btn-ghost btn-sm" href="<?= url('metas') ?>"><?= icon('arrow-right') ?></a></div>
      <div class="card-body stack" style="gap:12px">
        <?php foreach (array_slice($metas, 0, 4) as $m): ?>
          <div><div class="row-between small"><b><?= e($m['nome']) ?></b><?= $m['atingida'] ? badge('Alcançada', 'success') : '<span class="text-2">' . pct($m['percentual'], 0) . '</span>' ?></div>
            <div class="progress sm mt-1 <?= $m['atingida'] ? 'success' : '' ?>"><span style="width:<?= $m['percentual'] ?>%"></span></div></div>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>
    <div class="card">
      <div class="card-head"><h3>Distribuição</h3></div>
      <div class="card-body"><div class="chart" data-chart="donut" data-config="<?= chart_config(['centerLabel' => 'itens', 'items' => array_values(array_map(fn($c) => ['label' => $c['label'], 'value' => $c['doado'], 'color' => $c['color']], $categorias))]) ?>"></div></div>
    </div>
    <?php if ($rifas): ?>
    <div class="card">
      <div class="card-head"><div><h3>Rifas da turma</h3><p><?= count($lotesRifa) ?> lote(s)</p></div><a class="btn btn-ghost btn-sm" href="<?= url('rifas') ?>"><?= icon('arrow-right') ?></a></div>
      <div class="card-body">
        <dl class="dl">
          <dt>Rifas recebidas</dt><dd><?= num($rifas['entregues']) ?></dd>
          <dt>Vendidas (prestadas)</dt><dd><?= num($rifas['vendidas']) ?></dd>
          <dt>Devolvidas</dt><dd><?= num($rifas['devolvidas']) ?></dd>
          <dt>Recebido</dt><dd><?= money($rifas['arrecadado']) ?></dd>
          <dt>Parte da sala (<?= Rifa::percentualTurma() ?>%)</dt><dd class="pos"><?= money($rifas['parte_turma']) ?></dd>
          <dt class="total">Valor pendente</dt><dd class="total <?= $rifas['pendente'] > 0 ? 'neg' : '' ?>"><?= money($rifas['pendente']) ?></dd>
          <dt class="total">Saldo da sala</dt><dd class="total <?= $rifas['saldo_turma'] < 0 ? 'neg' : '' ?>"><?= money($rifas['saldo_turma']) ?></dd>
        </dl>
      </div>
    </div>
    <?php endif; ?>
  </div>
</div>
