<?php
/** Uma peça de identificação (pulseira ou ficha). $pc: dados de FamiliasController::pecas(); $formato; $evento; $ano.
 *  Os textos não são editáveis: saem como estão no cadastro. */
$idade = match (true) { $pc['idade'] === null => null, $pc['idade'] === 0 => 'menos de 1 ano', $pc['idade'] === 1 => '1 ano', default => $pc['idade'] . ' anos' };
$detalhe = implode(' · ', array_filter([$pc['papel'], $idade]));
$gift = '<svg class="gift" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M20 7h-2.2A3 3 0 0 0 12 3.8 3 3 0 0 0 6.2 7H4a1 1 0 0 0-1 1v3a1 1 0 0 0 1 1v8a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-8a1 1 0 0 0 1-1V8a1 1 0 0 0-1-1Zm-5-2a1 1 0 1 1 0 2h-2V6a1 1 0 0 1 2-1ZM9 5a1 1 0 0 1 1 1v1H9a1 1 0 0 1 0-2Zm-4 4h6v2H5V9Zm1 4h5v6H6v-6Zm7 6v-6h5v6h-5Zm6-8h-6V9h6v2Z"/></svg>';
?>
<?php if ($formato === 'pulseira'): ?>
<div class="peca pulseira" data-id="<?= e($pc['id']) ?>" style="--cor:<?= e($pc['cor']) ?>">
  <div class="p-topo"><?= $gift ?><b><?= e($evento) ?></b><small><?= e($ano) ?> · Identificação</small></div>
  <div class="p-cod"><small>Nº</small><b><?= e($pc['codigo'] ?? '—') ?></b></div>
  <div class="p-pessoa">
    <b><?= e($pc['nome']) ?></b>
    <span><?= e($detalhe) ?></span>
    <small><?= e(implode(' · ', array_filter(['Família ' . $pc['familia'], $pc['escola']]))) ?></small>
  </div>
  <div class="p-ilha"><small>Ilha</small><b><?= $pc['ilha'] ?? '—' ?></b></div>
  <div class="p-cola">cole aqui</div>
</div>
<?php else: ?>
<div class="peca ficha" data-id="<?= e($pc['id']) ?>" style="--cor:<?= e($pc['cor']) ?>">
  <div class="f-topo"><?= $gift ?><b><?= e($evento . ' ' . $ano) ?></b><small>Identificação</small></div>
  <div class="f-corpo">
    <div class="f-cod"><small>Nº</small><b><?= e($pc['codigo'] ?? '—') ?></b><span>Ilha <b><?= $pc['ilha'] ?? '—' ?></b></span></div>
    <div class="f-dados">
      <small>Nome</small><b class="f-nome"><?= e($pc['nome']) ?></b>
      <span><?= e($detalhe) ?></span>
      <small>Família</small><span><?= e($pc['familia']) ?></span>
      <?php if ($pc['escola']): ?><small>Escola</small><span><?= e($pc['escola']) ?></span><?php endif; ?>
    </div>
  </div>
  <div class="f-rodape">Apresente na entrega da cesta</div>
</div>
<?php endif; ?>
