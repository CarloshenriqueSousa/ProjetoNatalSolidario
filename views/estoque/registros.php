<div class="page-head">
  <div><div class="eyebrow"><?= icon('layers', 'icon-sm') ?> Estoque</div><h1>Registros de doação</h1><p>Cada entrega registrada pela turma gera um código único. Os lotes são contabilizados no fim da coleta.</p></div>
  <?php if (Auth::can('estoque', 'editar')): ?><div class="page-actions"><a class="btn btn-primary" href="<?= url('estoque/novo') ?>"><?= icon('plus') ?> Registrar doação</a></div><?php endif; ?>
</div>
<?php require __DIR__ . '/_nav.php'; ?>
<div class="card">
  <form class="table-toolbar" method="get" data-autosubmit>
    <input type="hidden" name="r" value="estoque/registros">
    <div class="input-icon search"><?= icon('search') ?><input type="search" placeholder="Buscar registro…" data-table-search="#tbl-lotes"></div>
    <?php if (!Auth::isScoped()): ?><select name="turma_id"><option value="">Escola toda</option><?php foreach ($turmas as $t): ?><option value="<?= $t['id'] ?>" <?= selected($turmaId, $t['id']) ?>><?= e($t['nome']) ?></option><?php endforeach; ?></select><?php endif; ?>
    <span class="muted small" style="margin-left:auto"><?= count($lotes) ?> registro(s)</span>
  </form>
  <div class="table-wrap">
    <table class="table" id="tbl-lotes" data-sortable>
      <thead><tr><th data-sort>Código</th><th data-sort>Categoria</th><th data-sort>Turma</th><th data-sort="num" class="num">Itens</th><th data-sort="num" class="num">Recebido</th><th data-sort="num" class="num">Saldo</th><th data-sort>Registrado por</th><th data-sort>Data</th></tr></thead>
      <tbody>
      <?php foreach ($lotes as $l): $c = Produto::categorias(true)[$l['categoria']] ?? [$l['categoria'], 'box', '#64748b']; ?>
        <tr><td><a class="mono strong" href="<?= url('estoque/registro', ['id' => $l['id']]) ?>"><?= e($l['codigo']) ?></a></td>
          <td><span class="row"><i class="dot" style="background:<?= $c[2] ?>"></i><?= e($c[0]) ?></span></td>
          <td><?= e($l['turma_nome']) ?></td><td class="num"><?= num($l['itens']) ?></td><td class="num"><?= num($l['total_inicial']) ?></td><td class="num strong"><?= num($l['total_atual']) ?></td>
          <td class="small"><?= e($l['usuario_nome'] ?? '—') ?></td><td class="small text-2" data-value="<?= e($l['criado_em']) ?>"><?= br_datetime($l['criado_em']) ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$lotes): ?><tr data-empty><td colspan="8"><?= empty_state('Nenhuma doação registrada', '', 'file') ?></td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
