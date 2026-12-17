<?php
$evento = Settings::get('evento_nome', 'Natal Solidário') . ' ' . Settings::get('evento_ano', date('Y'));
?><!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Pulseiras das famílias</title>
<style>
  * { box-sizing: border-box; }
  body { margin: 0; font-family: system-ui, "Segoe UI", Arial, sans-serif; color: #17212b; background: #edf0f2; }
  .barra { position: sticky; top: 0; z-index: 1; background: #fff; border-bottom: 1px solid #d5dbe0; padding: 12px 16px; display: flex; align-items: center; gap: 12px; }
  .barra h1 { font-size: 16px; margin: 0 auto 0 0; }
  .btn { border: 1px solid #c8d0d6; border-radius: 6px; background: #fff; color: #17212b; padding: 8px 14px; font: inherit; text-decoration: none; cursor: pointer; }
  .btn.primary { color: #fff; border-color: #35874a; background: #35874a; }
  .aviso { margin: 20px; padding: 16px; background: #fff; }
  .folha { width: 200mm; min-height: 287mm; margin: 12px auto; padding: 8.5mm 1mm; display: grid; grid-template-columns: repeat(2, 98mm); grid-template-rows: repeat(8, 32mm); gap: 2mm; background: #fff; break-after: page; page-break-after: always; }
  .pulseira { height: 32mm; border: 1px dashed #7d8992; border-left: 5mm solid var(--cor); padding: 3mm; display: flex; align-items: center; gap: 3mm; overflow: hidden; break-inside: avoid; }
  .dados { min-width: 0; flex: 1; display: flex; flex-direction: column; gap: 1mm; }
  .evento { color: #58656e; font-size: 7pt; font-weight: 700; text-transform: uppercase; }
  .nome { font-size: 12pt; font-weight: 700; line-height: 1.15; overflow-wrap: anywhere; }
  .escola { color: #58656e; font-size: 7.5pt; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .codigo { min-width: 30mm; padding-left: 3mm; border-left: 1px solid #d9dfe3; color: var(--cor); font: 700 13pt ui-monospace, Consolas, monospace; text-align: center; }
  @page { size: A4 portrait; margin: 5mm; }
  @media print {
    body { background: #fff; }
    .barra, .aviso { display: none; }
    .folha { width: 200mm; height: 287mm; min-height: 0; margin: 0; padding: 8.5mm 1mm; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .folha:last-child { break-after: auto; page-break-after: auto; }
  }
</style></head>
<body>
<div class="barra"><h1>Pulseiras das famílias · <?= count($familias) ?> identificação(ões) · 16 por folha</h1><button class="btn primary" data-print>Imprimir</button><a class="btn" href="<?= url('familias') ?>">Voltar</a></div>
<?php if (!$familias): ?><div class="aviso">Nenhuma família cadastrada.</div><?php endif; ?>
<?php foreach (array_chunk($familias, 16) as $folha): ?><section class="folha">
  <?php foreach ($folha as $fam): $cor = valid_hex_color((string) ($fam['ilha_cor'] ?? '')) ?? '#35874a'; $codigo = FamiliasController::codigo($fam); ?>
    <article class="pulseira" style="--cor:<?= e($cor) ?>">
      <div class="dados"><span class="evento"><?= e($evento) ?></span><span class="nome"><?= e($fam['responsavel_nome']) ?></span><span class="escola"><?= e($fam['escola_nome'] ?? 'Sem escola') ?></span></div>
      <div class="codigo"><?= e($codigo ?? '—') ?></div>
    </article>
  <?php endforeach; ?>
</section><?php endforeach; ?>
<script src="<?= asset('js/imprimir.js') ?>"></script>
</body></html>