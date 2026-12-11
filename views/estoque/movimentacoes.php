<div class="page-head">
  <div><div class="eyebrow"><?= icon('swap', 'icon-sm') ?> Estoque</div><h1>Histórico de movimentações</h1><p>Todas as entradas, saídas e ajustes de estoque.</p></div>
</div>
<?php require __DIR__ . '/_nav.php'; ?>
<div class="card">
  <form class="table-toolbar" method="get" data-autosubmit>
    <input type="hidden" name="r" value="estoque/movimentacoes">
    <div class="input-icon search"><?= icon('search') ?><input type="search" placeholder="Filtrar…" data-table-search="#tbl-mov"></div>
    <?php if (!Auth::isScoped() || Auth::role() === 'organizador'): ?><select name="turma_id"><?php if (!Auth::isScoped()): ?><option value="">Escola toda</option><?php endif; ?><?php foreach ($turmas as $t): ?><option value="<?= $t['id'] ?>" <?= selected($f['turma_id'], $t['id']) ?>><?= e($t['nome']) ?></option><?php endforeach; ?></select><?php endif; ?>
    <select name="tipo"><option value="">Todos os tipos</option><option value="entrada" <?= selected($f['tipo'], 'entrada') ?>>Entradas</option><option value="saida" <?= selected($f['tipo'], 'saida') ?>>Saídas</option><option value="ajuste" <?= selected($f['tipo'], 'ajuste') ?>>Ajustes</option></select>
  </form>
  <div class="table-wrap">
    <table class="table table-compact" id="tbl-mov">
      <thead><tr><th>Data</th><th>Tipo</th><th>Produto</th><th>Lote</th><th>Turma</th><th class="num">Qtd.</th><th>Motivo</th><th>Usuário</th></tr></thead>
      <tbody>
      <?php foreach ($movs as $m): ?>
        <tr><td class="small text-2 nowrap"><?= br_datetime($m['criado_em']) ?></td>
          <td><?= ['entrada' => badge('Entrada', 'success'), 'saida' => badge('Saída', 'danger'), 'ajuste' => badge('Ajuste', 'warning')][$m['tipo']] ?></td>
          <td><a href="<?= url('estoque/produto', ['id' => $m['produto_id']]) ?>" class="cell-title"><?= e($m['descricao']) ?></a></td>
          <td><span class="tag mono"><?= e($m['lote_codigo']) ?></span></td><td><?= e($m['turma_nome']) ?></td>
          <?php $neg = $m['tipo'] === 'saida' || $m['quantidade'] < 0; ?><td class="num strong <?= $neg ? 'neg' : 'pos' ?>"><?= $neg ? '−' : '+' ?><?= num(abs($m['quantidade'])) ?></td>
          <td class="small"><?= e($m['motivo'] ?: '—') ?></td><td class="small"><?= e($m['usuario_nome'] ?? '—') ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$movs): ?><tr data-empty><td colspan="8"><?= empty_state('Nenhuma movimentação', '', 'swap') ?></td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
