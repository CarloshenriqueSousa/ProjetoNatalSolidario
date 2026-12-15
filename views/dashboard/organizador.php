<?php $u = Auth::user(); ?>
<div class="welcome">
  <div style="flex:1">
    <h2><?= e($u['turma_nome'] ?? 'Turma do 3º ano') ?> · organização</h2>
    <p>Acompanhe as salas que estão sob a organização da sua turma. Os dados são somente para visualização.</p>
  </div>
</div>

<?php require __DIR__ . '/../rifas/_aviso_diferenca.php'; ?>

<?php if ($metas): ?>
<div class="card mb-3">
  <div class="card-head"><div><h3>Metas</h3><p>Objetivos do evento</p></div><a href="<?= url('metas') ?>" class="btn btn-ghost btn-sm">Ver todas <?= icon('arrow-right') ?></a></div>
  <div class="card-body metas-strip">
    <?php foreach (array_slice($metas, 0, 6) as $m): ?>
      <div class="meta-mini"><div class="row-between small"><b><?= e($m['nome']) ?></b><?= $m['atingida'] ? badge('Alcançada', 'success') : '<span class="text-2">' . pct($m['percentual'], 0) . '</span>' ?></div>
        <div class="progress sm mt-1 <?= $m['atingida'] ? 'success' : '' ?>"><span style="width:<?= $m['percentual'] ?>%"></span></div>
        <div class="xs muted mt-1"><?= Meta::formatar($m, $m['atual']) ?> de <?= Meta::formatar($m, $m['alvo']) ?></div></div>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>

<div class="grid grid-3">
  <?php foreach ($salas as $s): $t = $s['turma']; $r = $s['rifas']; ?>
  <div class="card"><div class="card-head"><div><h3><?= e($t['nome']) ?></h3><p><?= e(implode(' · ', array_filter([$t['curso'], $t['turno'], $t['lider_nome'] ? 'Líder: ' . $t['lider_nome'] : null]))) ?></p></div></div>
    <div class="card-body">
      <dl class="dl">
        <dt>Itens arrecadados</dt><dd><?= num($s['produtos']['doado']) ?></dd>
        <?php foreach ($s['categorias'] as $c): ?><dt class="small"><?= e($c['label']) ?></dt><dd class="small"><?= num($c['doado']) ?></dd><?php endforeach; ?>
        <dt>Rifas vendidas</dt><dd><?= num($r['vendidas']) ?> <span class="muted small">de <?= num($r['entregues']) ?></span></dd>
        <dt>Valor pendente</dt><dd class="<?= $r['pendente'] > 0 ? 'neg' : '' ?>"><?= money($r['pendente']) ?></dd>
      </dl>
      <div class="row mt-2" style="gap:8px">
        <a class="btn btn-secondary btn-sm" href="<?= url('estoque', ['turma_id' => $t['id']]) ?>"><?= icon('box') ?> Estoque</a>
        <a class="btn btn-secondary btn-sm" href="<?= url('rifas', ['turma_id' => $t['id']]) ?>"><?= icon('ticket') ?> Rifas</a>
      </div>
    </div></div>
  <?php endforeach; ?>
</div>
