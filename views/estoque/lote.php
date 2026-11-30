<?php $c = Produto::CATEGORIAS[$lote['categoria']]; $mov = Auth::can('estoque', 'editar') && !Auth::isScoped(); ?>
<div class="page-head">
  <div><a href="<?= url('estoque/lotes') ?>" class="btn btn-ghost btn-sm" style="margin-left:-10px"><?= icon('arrow-left') ?> Lotes</a>
    <h1 class="mt-1 mono"><?= e($lote['codigo']) ?></h1>
    <p><?= e($c[0]) ?> · <?= e($lote['turma_nome']) ?> · registrado por <?= e($lote['usuario_nome'] ?? '—') ?> em <?= br_datetime($lote['criado_em']) ?></p></div>
  <div class="page-actions"><button class="btn btn-secondary" onclick="window.print()"><?= icon('printer') ?> Imprimir</button></div>
</div>
<?php if ($lote['observacoes']): ?><div class="alert alert-info mb-3"><?= icon('info') ?><div><?= nl2br(e($lote['observacoes'])) ?></div></div><?php endif; ?>
<div class="card">
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>Produto</th><th>Detalhes</th><th>Qualidade</th><th>Validade</th><th class="num">Recebido</th><th class="num">Saldo</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($produtos as $p): ?>
        <tr><td class="cell-title"><?= e($p['descricao']) ?></td><td class="text-2"><?= e(Produto::detalhe($p) ?: '—') ?></td>
          <td><?= $p['qualidade'] ? ($p['qualidade'] === 'boa' ? badge('Boa', 'success') : badge('Ruim', 'danger')) : '—' ?></td>
          <td><?= Produto::validadeBadge($p['validade']) ?></td><td class="num"><?= num($p['quantidade_inicial']) ?></td><td class="num strong"><?= num($p['quantidade']) ?></td>
          <td class="actions">
            <?php if ($mov): ?><button type="button" class="btn btn-ghost btn-icon btn-sm" title="Entrada/Saída" data-open="#modal-mov" data-fill='<?= e(json_encode(['produto_id' => $p['id'], 'nome' => $p['descricao'] . ' — saldo ' . $p['quantidade']])) ?>'><?= icon('swap') ?></button><?php endif; ?>
            <a class="btn btn-ghost btn-icon btn-sm" href="<?= url('estoque/produto', ['id' => $p['id']]) ?>"><?= icon('eye') ?></a></td></tr>
      <?php endforeach; ?>
      </tbody>
      <tfoot><tr><td colspan="4">Total do lote</td><td class="num"><?= num(array_sum(array_column($produtos, 'quantidade_inicial'))) ?></td><td class="num"><?= num(array_sum(array_column($produtos, 'quantidade'))) ?></td><td></td></tr></tfoot>
    </table>
  </div>
</div>
<?php if ($mov) require __DIR__ . '/_modal_mov.php'; ?>
