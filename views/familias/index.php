<?php $edit = Auth::can('familias', 'editar'); $dest = array_sum(array_column($escolas, 'cestas_destinadas')); ?>
<div class="page-head">
  <div><div class="eyebrow"><?= icon('home', 'icon-sm') ?> Entrega das cestas</div><h1>Famílias</h1><p>Cadastro das famílias atendidas, integrantes, separação das cestas e registro de entrega no dia do evento.</p></div>
  <div class="page-actions">
    <?php if (Auth::can('relatorios')): ?><a class="btn btn-secondary" href="<?= url('relatorios/exportar', ['tipo' => 'familias', 'formato' => 'pdf']) ?>"><?= icon('download') ?> Lista (PDF)</a><?php endif; ?>
    <?php if ($edit): ?><a class="btn btn-primary" href="<?= url('familias/form') ?>"><?= icon('plus') ?> Cadastrar família</a><?php endif; ?>
  </div>
</div>
<?php require __DIR__ . '/_nav.php'; ?>

<div class="kpis">
  <?= kpi('Famílias cadastradas', num($tot['total']), 'home', '', num($pessoas) . ' pessoas · ' . num($dest) . ' cestas destinadas') ?>
  <?= kpi('Aguardando separação', num($tot['cadastradas']), 'clock', 'warning') ?>
  <?= kpi('Cestas separadas', num($tot['separadas']), 'package', 'info', 'prontas para entrega') ?>
  <?= kpi('Cestas entregues', num($tot['entregues']), 'check-circle', 'success', $tot['total'] ? pct($tot['entregues'] / $tot['total'] * 100, 0) . ' concluído' : '—') ?>
</div>

<div class="card mb-3"><div class="card-body">
  <div class="row-between mb-2"><b>Progresso das entregas</b><span class="small text-2"><?= num($tot['entregues']) ?> de <?= num($tot['total']) ?></span></div>
  <div class="stacked-bar" style="height:12px"><?php $t = max(1, $tot['total']); ?>
    <span style="width:<?= $tot['entregues'] / $t * 100 ?>%;background:var(--success)"></span><span style="width:<?= $tot['separadas'] / $t * 100 ?>%;background:var(--info)"></span><span style="width:<?= $tot['cadastradas'] / $t * 100 ?>%;background:var(--warning)"></span></div>
  <div class="legend mt-2"><span><i style="background:var(--success)"></i>Entregues</span><span><i style="background:var(--info)"></i>Separadas</span><span><i style="background:var(--warning)"></i>Aguardando separação</span></div>
</div></div>

<div class="card">
  <form class="table-toolbar" method="get" data-autosubmit>
    <input type="hidden" name="r" value="familias">
    <div class="input-icon search"><?= icon('search') ?><input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Buscar nome, documento ou nº da cesta…" data-table-search="#tbl-fam" data-autofocus></div>
    <select name="escola_id"><option value="">Todas as escolas</option><?php foreach ($escolas as $es): ?><option value="<?= $es['id'] ?>" <?= selected($f['escola_id'], $es['id']) ?>><?= e($es['nome']) ?></option><?php endforeach; ?></select>
    <select name="status"><option value="">Todos os status</option><?php foreach (FamiliasController::STATUS as $k => $s): ?><option value="<?= $k ?>" <?= selected($f['status'], $k) ?>><?= $s[0] ?></option><?php endforeach; ?></select>
    <?php if ($edit && $tot['cadastradas']): ?><button type="button" class="btn btn-secondary btn-sm" style="margin-left:auto" onclick="document.getElementById('form-separar').requestSubmit()"><?= icon('package') ?> Separar todas pendentes</button><?php endif; ?>
  </form>
  <form id="form-separar" method="post" action="<?= url('familias/separar') ?>" data-confirm="Marcar as cestas de todas as famílias cadastradas<?= $f['escola_id'] ? ' desta escola' : '' ?> como separadas?"><?= csrf_field() ?><input type="hidden" name="escola_id" value="<?= $f['escola_id'] ?>"></form>
  <div class="table-wrap">
    <table class="table" id="tbl-fam" data-sortable>
      <thead><tr><th data-sort>Responsável</th><th data-sort>Escola</th><th data-sort="num" class="num">Integrantes</th><th data-sort>Coleta da cesta</th><th data-sort>Cesta</th><th data-sort>Status</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($familias as $fm): [$sl, $st] = FamiliasController::STATUS[$fm['status']]; ?>
        <tr>
          <td><a class="cell-title" href="<?= url('familias/ver', ['id' => $fm['id']]) ?>"><?= e($fm['responsavel_nome']) ?></a><div class="cell-sub"><?= e($fm['responsavel_documento'] ?: '') ?> <?= $fm['telefone'] ? '· <span class="nowrap">' . e($fm['telefone']) . '</span>' : '' ?></div></td>
          <td class="small"><?= e($fm['escola_nome'] ?? '—') ?></td>
          <td class="num" data-value="<?= $fm['integrantes'] ?>"><?= $fm['integrantes'] ?> <span class="muted small">(<?= $fm['dependentes'] ?> dep.)</span></td>
          <td class="small"><?= e($fm['coleta_nome'] ?: $fm['responsavel_nome']) ?></td>
          <td><?= $fm['cesta_codigo'] ? '<span class="tag mono">' . e($fm['cesta_codigo']) . '</span>' : '<span class="muted">—</span>' ?></td>
          <td><?= badge($sl, $st) ?><?= $fm['entregue_em'] ? '<div class="xs muted">' . br_datetime($fm['entregue_em']) . '</div>' : '' ?></td>
          <td class="actions">
            <?php if ($edit && $fm['status'] === 'cadastrada'): ?><form method="post" action="<?= url('familias/separar') ?>" style="display:inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $fm['id'] ?>"><button class="btn btn-secondary btn-xs"><?= icon('package', 'icon-sm') ?> Separar</button></form><?php endif; ?>
            <?php if ($edit && $fm['status'] !== 'entregue'): ?><button type="button" class="btn btn-success btn-xs" data-open="#modal-entrega" data-fill='<?= e(json_encode(['id' => $fm['id'], 'recebido_por' => $fm['coleta_nome'] ?: $fm['responsavel_nome'], 'nome' => $fm['responsavel_nome'] . ($fm['cesta_codigo'] ? ' · cesta ' . $fm['cesta_codigo'] : '')])) ?>'><?= icon('check', 'icon-sm') ?> Entregar</button><?php endif; ?>
            <a class="btn btn-ghost btn-icon btn-sm" href="<?= url('familias/ver', ['id' => $fm['id']]) ?>"><?= icon('chevron-right') ?></a>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$familias): ?><tr data-empty><td colspan="7"><?= empty_state('Nenhuma família encontrada', 'Cadastre as famílias indicadas pelas escolas.', 'home') ?></td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php if ($edit) require __DIR__ . '/_modal_entrega.php'; ?>
