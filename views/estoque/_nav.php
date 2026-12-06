<?php $cur = $_GET['r'] ?? 'estoque'; $tq = !Auth::isScoped() && !empty($_GET['turma_id']) ? ['turma_id' => (int) $_GET['turma_id']] : []; ?>
<div class="tabs">
  <a href="<?= url('estoque', $tq) ?>" class="<?= $cur === 'estoque' ? 'active' : '' ?>"><?= icon('package', 'icon-sm') ?> Itens</a>
  <a href="<?= url('estoque/registros', $tq) ?>" class="<?= in_array($cur, ['estoque/registros', 'estoque/registro'], true) ? 'active' : '' ?>"><?= icon('file', 'icon-sm') ?> Registros de doação</a>
  <a href="<?= url('estoque/lotes', $tq) ?>" class="<?= $cur === 'estoque/lotes' ? 'active' : '' ?>"><?= icon('layers', 'icon-sm') ?> Lotes</a>
  <a href="<?= url('estoque/movimentacoes', $tq) ?>" class="<?= $cur === 'estoque/movimentacoes' ? 'active' : '' ?>"><?= icon('swap', 'icon-sm') ?> Movimentações</a>
</div>
