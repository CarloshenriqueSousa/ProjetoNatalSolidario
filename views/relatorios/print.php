<!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8"><title><?= e($r['titulo']) ?></title>
<style>
  @page { margin: 28px 30px 40px; }
  body { font-family: "DejaVu Sans", Helvetica, Arial, sans-serif; font-size: 9.5px; color: #0e1726; margin: 0; }
  .head { border-bottom: 3px solid #d42a42; padding-bottom: 10px; margin-bottom: 14px; }
  .brand { font-size: 9px; color: #d42a42; font-weight: bold; text-transform: uppercase; letter-spacing: 1px; }
  h1 { font-size: 18px; margin: 4px 0 2px; }
  .sub { color: #64748b; font-size: 9.5px; }
  .resumo { width: 100%; border-collapse: separate; border-spacing: 6px 0; margin: 0 -6px 14px; }
  .resumo td { background: #f5f6fa; border: 1px solid #e3e7ef; border-radius: 6px; padding: 8px 10px; }
  .resumo small { display: block; color: #64748b; font-size: 8px; text-transform: uppercase; letter-spacing: .5px; }
  .resumo b { font-size: 13px; }
  h2 { font-size: 12px; margin: 16px 0 6px; color: #0d1626; }
  table.t { width: 100%; border-collapse: collapse; }
  table.t th { background: #0d1626; color: #fff; text-align: left; padding: 6px 6px; font-size: 8.5px; text-transform: uppercase; letter-spacing: .3px; }
  table.t td { padding: 5px 6px; border-bottom: 1px solid #e3e7ef; vertical-align: top; }
  table.t tr:nth-child(even) td { background: #f8f9fc; }
  table.t tfoot td { font-weight: bold; background: #eef1f6 !important; border-top: 2px solid #cfd5e1; }
  .num { text-align: right; white-space: nowrap; }
  .neg { color: #a61d31; }
  .foot { margin-top: 20px; color: #94a3b8; font-size: 8px; border-top: 1px solid #e3e7ef; padding-top: 6px; }
  .empty { color: #94a3b8; padding: 8px 0; }
</style></head>
<body>
  <div class="head">
    <div class="brand"><?= e(Settings::get('evento_nome')) ?> <?= e(Settings::get('evento_ano')) ?> · <?= e(Settings::get('escola_nome')) ?></div>
    <h1><?= e($r['titulo']) ?></h1>
    <div class="sub"><?= e($r['subtitulo']) ?> · Gerado em <?= date('d/m/Y H:i') ?><?= Auth::user() ? ' por ' . e(Auth::user()['nome']) : '' ?></div>
  </div>
  <?php if ($r['resumo']): ?><table class="resumo"><tr><?php foreach ($r['resumo'] as [$k, $v]): ?><td><small><?= e($k) ?></small><b><?= e($v) ?></b></td><?php endforeach; ?></tr></table><?php endif; ?>
  <?php foreach ($r['secoes'] as $s): ?>
    <h2><?= e($s['titulo']) ?> (<?= count($s['linhas']) ?>)</h2>
    <?php if ($s['linhas']): ?>
    <table class="t">
      <thead><tr><?php foreach ($s['colunas'] as [$h, $t]): ?><th class="<?= in_array($t, ['int', 'money', 'pct'], true) ? 'num' : '' ?>"><?= e($h) ?></th><?php endforeach; ?></tr></thead>
      <tbody><?php foreach ($s['linhas'] as $l): ?><tr><?php foreach (array_values($l) as $i => $v): $t = $s['colunas'][$i][1]; ?><td class="<?= in_array($t, ['int', 'money', 'pct'], true) ? 'num' : '' ?> <?= $t === 'money' && $v < 0 ? 'neg' : '' ?>"><?= e(Relatorio::fmt($v, $t)) ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody>
      <?php if (!empty($s['total'])): ?><tfoot><tr><?php foreach (array_values($s['total']) as $i => $v): $t = $s['colunas'][$i][1]; ?><td class="<?= in_array($t, ['int', 'money', 'pct'], true) ? 'num' : '' ?>"><?= $v === '' ? '' : e(Relatorio::fmt($v, $i === 0 ? 'text' : $t)) ?></td><?php endforeach; ?></tr></tfoot><?php endif; ?>
    </table>
    <?php else: ?><div class="empty">Sem registros.</div><?php endif; ?>
  <?php endforeach; ?>
  <div class="foot">Documento gerado automaticamente pelo Sistema de Gerenciamento do <?= e(Settings::get('evento_nome')) ?>.</div>
  <?php if (!empty($auto)): ?><script src="<?= asset('js/imprimir.js') ?>" data-auto></script><?php endif; ?>
</body></html>
