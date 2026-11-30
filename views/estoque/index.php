<?php $edit = Auth::can('estoque', 'editar'); $scoped = Auth::isScoped(); $mov = $edit && !$scoped; ?>
<div class="page-head">
  <div><div class="eyebrow"><?= icon('box', 'icon-sm') ?> Estoque</div><h1><?= e($title) ?></h1>
    <p><?= $scoped ? 'Produtos registrados pela sua turma — confira e corrija possíveis erros.' : 'Consulta de estoque por turma e da escola toda, com controle por lote e validade.' ?></p></div>
  <div class="page-actions">
    <?php if (Auth::can('relatorios')): ?>
      <a class="btn btn-secondary" href="<?= url('relatorios/exportar', ['tipo' => 'estoque', 'formato' => 'pdf', 'turma_id' => $f['turma_id']]) ?>"><?= icon('download') ?> PDF</a>
      <a class="btn btn-secondary" href="<?= url('relatorios/exportar', ['tipo' => 'estoque', 'formato' => 'xlsx', 'turma_id' => $f['turma_id']]) ?>"><?= icon('download') ?> Excel</a>
    <?php endif; ?>
    <?php if ($edit): ?><a class="btn btn-primary" href="<?= url('estoque/novo') ?>"><?= icon('plus') ?> Registrar doação</a><?php endif; ?>
  </div>
</div>

<?php require __DIR__ . '/_nav.php'; ?>

<div class="kpis">
  <?= kpi('Itens arrecadados', num($totais['doado']), 'gift', '', num($totais['lotes']) . ' lotes · ' . num($totais['itens']) . ' registros') ?>
  <?= kpi('Disponível em estoque', num($totais['estoque']), 'box', 'info', num(max(0, $totais['doado'] - $totais['estoque'])) . ' unidades destinadas') ?>
  <?= kpi('Próximos do vencimento', num($totais['proximos']), 'clock', 'warning', 'até ' . Settings::int('validade_alerta_dias') . ' dias') ?>
  <?= kpi('Vencidos em estoque', num($totais['vencidos']), 'alert', 'danger', num($totais['ruins']) . ' un. em qualidade ruim') ?>
</div>

<div class="card mb-3">
  <div class="card-body">
    <div class="stacked-bar"><?php $tot = max(1, array_sum(array_column($cats, 'estoque'))); foreach (array_intersect_key($cats, Produto::categorias()) as $c): ?><span style="width:<?= $c['estoque'] / $tot * 100 ?>%;background:<?= $c['color'] ?>" title="<?= e($c['label']) ?>"></span><?php endforeach; ?></div>
    <div class="legend mt-2"><?php foreach (array_intersect_key($cats, Produto::categorias()) as $k => $c): ?>
      <a href="<?= url('estoque', array_filter(['categoria' => $k, 'turma_id' => $scoped ? null : $f['turma_id']])) ?>" class="text-2"><span><i style="background:<?= $c['color'] ?>"></i><?= e($c['label']) ?> <b style="color:var(--text)"><?= num($c['estoque']) ?></b> <span class="muted">/ <?= num($c['doado']) ?> doados</span></span></a>
    <?php endforeach; ?></div>
  </div>
</div>

<div class="card">
  <form class="table-toolbar" method="get" data-autosubmit>
    <input type="hidden" name="r" value="estoque">
    <div class="input-icon search"><?= icon('search') ?><input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Buscar produto ou lote… (Enter)" data-table-search="#tbl-prod"></div>
    <?php if (!$scoped): ?><select name="turma_id"><option value="">Escola toda</option><?php foreach ($turmas as $t): ?><option value="<?= $t['id'] ?>" <?= selected($f['turma_id'], $t['id']) ?>><?= e($t['nome']) ?></option><?php endforeach; ?></select><?php endif; ?>
    <select name="categoria"><option value="">Todas as categorias</option><?php foreach (Produto::categorias() as $k => $c): ?><option value="<?= $k ?>" <?= selected($f['categoria'], $k) ?>><?= e($c[0]) ?></option><?php endforeach; ?></select>
    <select name="validade"><option value="">Qualquer validade</option><option value="proximo" <?= selected($f['validade'], 'proximo') ?>>Próximos do vencimento</option><option value="vencido" <?= selected($f['validade'], 'vencido') ?>>Vencidos</option></select>
    <label class="check small"><input type="checkbox" name="em_estoque" value="1" <?= checked($f['em_estoque']) ?>> Só com saldo</label>
    <span class="muted small" style="margin-left:auto"><?= count($produtos) ?> produto(s)</span>
  </form>
  <div class="table-wrap">
    <table class="table" id="tbl-prod" data-sortable>
      <thead><tr><th data-sort>Produto</th><th data-sort>Lote</th><?php if (!$scoped): ?><th data-sort>Turma</th><?php endif; ?><th>Qualidade</th><th data-sort>Validade</th><th data-sort="num" class="num">Recebido</th><th data-sort="num" class="num">Saldo</th><th data-sort>Registro</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($produtos as $p): $c = Produto::CATEGORIAS[$p['categoria']]; ?>
        <tr>
          <td><div class="cell-user"><span class="li-icon" style="width:32px;height:32px;border-radius:9px;display:grid;place-items:center;background:<?= $c[2] ?>1a;color:<?= $c[2] ?>"><?= icon($c[1], 'icon-sm') ?></span>
            <div><a class="cell-title" href="<?= url('estoque/produto', ['id' => $p['id']]) ?>"><?= e($p['descricao']) ?></a><div class="cell-sub"><?= e($c[0]) ?><?= Produto::detalhe($p) ? ' · ' . e(Produto::detalhe($p)) : '' ?></div></div></div></td>
          <td><a class="tag mono" href="<?= url('estoque/lote', ['id' => $p['lote_id']]) ?>"><?= e($p['lote_codigo']) ?></a></td>
          <?php if (!$scoped): ?><td><?= e($p['turma_nome']) ?></td><?php endif; ?>
          <td><?= $p['qualidade'] ? ($p['qualidade'] === 'boa' ? badge('Boa', 'success') : badge('Ruim', 'danger')) : '<span class="muted">—</span>' ?></td>
          <td data-value="<?= e($p['validade'] ?? '9999') ?>"><?= Produto::validadeBadge($p['validade']) ?></td>
          <td class="num"><?= num($p['quantidade_inicial']) ?></td>
          <td class="num strong <?= (int) $p['quantidade'] === 0 ? 'muted' : '' ?>"><?= num($p['quantidade']) ?></td>
          <td class="small text-2" data-value="<?= e($p['criado_em']) ?>"><?= br_date($p['criado_em']) ?></td>
          <td class="actions">
            <?php if ($mov): ?><button type="button" class="btn btn-ghost btn-icon btn-sm" title="Entrada/Saída" data-open="#modal-mov" data-fill='<?= e(json_encode(['produto_id' => $p['id'], 'nome' => $p['descricao'] . ' — saldo ' . $p['quantidade']])) ?>'><?= icon('swap') ?></button><?php endif; ?>
            <a class="btn btn-ghost btn-icon btn-sm" href="<?= url('estoque/produto', ['id' => $p['id']]) ?>" title="Detalhes"><?= icon($edit ? 'edit' : 'eye') ?></a>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$produtos): ?><tr data-empty><td colspan="9"><?= empty_state('Nenhum produto encontrado', 'Ajuste os filtros ou registre uma nova doação.', 'box', $edit ? '<a class="btn btn-primary btn-sm" href="' . url('estoque/novo') . '">' . icon('plus') . ' Registrar doação</a>' : '') ?></td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if ($mov) require __DIR__ . '/_modal_mov.php'; ?>
