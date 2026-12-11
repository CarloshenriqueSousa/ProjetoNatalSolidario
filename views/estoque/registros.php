<div class="page-head">
  <div><div class="eyebrow"><?= icon('layers', 'icon-sm') ?> Estoque</div><h1>Registros</h1><p>Quando cada turma doou e quando foi contabilizado em lote.</p></div>
  <?php if (Auth::can('estoque', 'editar')): ?><div class="page-actions"><a class="btn btn-primary" href="<?= url('estoque/novo') ?>"><?= icon('plus') ?> Registrar doação</a></div><?php endif; ?>
</div>
<?php require __DIR__ . '/_nav.php'; ?>
<div class="card">
  <form class="table-toolbar" method="get" data-autosubmit>
    <input type="hidden" name="r" value="estoque/registros">
    <?php if (!Auth::isScoped() || Auth::role() === 'organizador'): ?><select name="turma_id"><?php if (!Auth::isScoped()): ?><option value="">Escola toda</option><?php endif; ?><?php foreach ($turmas as $t): ?><option value="<?= $t['id'] ?>" <?= selected($turmaId, $t['id']) ?>><?= e($t['nome']) ?></option><?php endforeach; ?></select><?php endif; ?>
    <span class="muted small" style="margin-left:auto"><?= count($registros) ?> registro(s)</span>
  </form>
  <div class="table-wrap">
    <table class="table" data-sortable>
      <thead><tr><th data-sort>Data</th><th data-sort>Turma</th><th data-sort>Registro</th><th data-sort>Categoria</th><th data-sort="num" class="num">Quantidade</th></tr></thead>
      <tbody>
      <?php foreach ($registros as $r): ?>
        <tr><td class="small" data-value="<?= e($r['data']) ?>"><?= br_datetime($r['data']) ?></td>
          <td class="cell-title"><?= e($r['turma_nome']) ?></td>
          <td><?= $r['tipo'] === 'doado' ? badge('Doado', 'success') : badge('Contabilizado em lote', 'info') ?></td>
          <td><?= e(Produto::catLabel($r['categoria'])) ?></td>
          <td class="num strong"><?= num($r['quantidade']) ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$registros): ?><tr data-empty><td colspan="5"><?= empty_state('Nenhum registro ainda', '', 'file') ?></td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
