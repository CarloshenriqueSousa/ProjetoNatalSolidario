<div class="page-head">
  <div><div class="eyebrow"><?= icon('file', 'icon-sm') ?> Acompanhamento e prestação de contas</div><h1>Relatórios</h1><p>Visualize na tela ou exporte para PDF, Excel ou CSV.</p></div>
</div>
<div class="grid grid-3">
  <?php foreach ($tipos as $k => [$t, $d, $ic]): ?>
    <div class="card"><div class="card-body">
      <div class="row"><span class="kpi-icon"><?= icon($ic) ?></span><div><h3 style="font-size:15px"><?= e($t) ?></h3><p class="small muted"><?= e($d) ?></p></div></div>
      <div class="row wrap mt-2" style="gap:6px">
        <a class="btn btn-secondary btn-sm" href="<?= url('relatorios/ver', ['tipo' => $k]) ?>"><?= icon('eye') ?> Visualizar</a>
        <a class="btn btn-ghost btn-sm" href="<?= url('relatorios/exportar', ['tipo' => $k, 'formato' => 'pdf']) ?>">PDF</a>
        <a class="btn btn-ghost btn-sm" href="<?= url('relatorios/exportar', ['tipo' => $k, 'formato' => 'xlsx']) ?>">Excel</a>
        <a class="btn btn-ghost btn-sm" href="<?= url('relatorios/exportar', ['tipo' => $k, 'formato' => 'csv']) ?>">CSV</a>
      </div>
    </div></div>
  <?php endforeach; ?>
</div>
