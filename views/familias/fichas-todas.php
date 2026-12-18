<?php
/** Pulseiras de todas as famílias ativas. Na tela: marcar quais e quantas imprimir (ou só uma ilha) e alterar o texto;
 *  a impressão sai em A4 em pé, com as pulseiras na vertical, lado a lado. */
$corPadrao = valid_hex_color((string) Settings::get('tema_cor', '')) ?? '#35874a';
$evento = Settings::get('evento_nome', 'Natal Solidário') . ' ' . Settings::get('evento_ano', date('Y'));
$ilhas = array_values(array_unique(array_filter(array_map(fn($f) => (int) ($f['ilha_numero'] ?? 0), $familias))));
sort($ilhas);
$semIlha = (bool) array_filter($familias, fn($f) => empty($f['ilha_numero']));
$ed = 'contenteditable="plaintext-only" spellcheck="false"';
?><!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Pulseiras das famílias</title>
<style>
  * { box-sizing: border-box; }
  body { margin: 0; font-family: system-ui, "Segoe UI", Arial, sans-serif; color: #17212b; background: #edf0f2; }
  .barra { position: sticky; top: 0; z-index: 2; background: #fff; border-bottom: 1px solid #d5dbe0; padding: 12px 16px; display: flex; flex-wrap: wrap; align-items: center; gap: 10px 12px; }
  .barra h1 { font-size: 16px; margin: 0 auto 0 0; }
  .controles { padding: 12px 16px 0; display: flex; flex-wrap: wrap; align-items: center; gap: 8px 16px; font-size: 14px; }
  label { display: inline-flex; align-items: center; gap: 6px; }
  select, input[type=number] { padding: 6px 8px; border: 1px solid #c8d0d6; border-radius: 6px; font: inherit; }
  input[type=number] { width: 64px; }
  .btn { border: 1px solid #c8d0d6; border-radius: 6px; background: #fff; color: #17212b; padding: 8px 14px; font: inherit; text-decoration: none; cursor: pointer; }
  .btn.sm { padding: 5px 10px; font-size: 13px; }
  .btn.primary { color: #fff; border-color: <?= $corPadrao ?>; background: <?= $corPadrao ?>; }
  #contador { color: #58656e; font-weight: 600; }
  .dica { margin: 8px 16px 0; font-size: 13px; color: #58656e; }
  .aviso { margin: 20px; padding: 16px; background: #fff; }
  h2 { font-size: 15px; margin: 20px 16px 0; }
  /* Lista para marcar e editar. */
  .itens { padding: 12px 16px; display: flex; flex-direction: column; gap: 8px; overflow-x: auto; }
  .item { display: flex; gap: 12px; align-items: center; }
  .item .sel { flex: none; width: 92px; display: flex; flex-direction: column; gap: 6px; font-size: 13px; }
  .item.fora .peca { opacity: .35; }
  [contenteditable] { outline: none; border-radius: 2px; cursor: text; }
  [contenteditable]:hover { box-shadow: 0 0 0 1px #9aa4b2; }
  [contenteditable]:focus { box-shadow: 0 0 0 2px #2b6cb0; }
  /* Pulseira 250 × 25 mm. Propriedades lógicas: a mesma regra serve na tela (deitada) e na folha (em pé). */
  .pulseira { inline-size: 250mm; block-size: 25mm; flex: none; background: #fff; border: 1px dashed #7d8992; border-inline-start: 5mm solid var(--cor); padding: 2mm 3mm; display: flex; align-items: center; gap: 3mm; overflow: hidden; break-inside: avoid; }
  .dados { min-inline-size: 0; flex: 1; display: flex; flex-direction: column; gap: 1mm; }
  .evento { color: #58656e; font-size: 7pt; font-weight: 700; text-transform: uppercase; }
  .nome { font-size: 12pt; font-weight: 700; line-height: 1.15; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .escola { color: #58656e; font-size: 7.5pt; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .codigo { min-inline-size: 30mm; padding-inline-start: 3mm; border-inline-start: 1px solid #d9dfe3; color: var(--cor); font: 700 13pt ui-monospace, Consolas, monospace; text-align: center; white-space: nowrap; }
  /* Prévia/impressão: A4 em pé, pulseiras na vertical lado a lado. */
  .impressao { padding: 12px 16px 24px; overflow-x: auto; }
  .folha { width: 200mm; height: 285mm; margin: 0 auto 12px; background: #fff; box-shadow: 0 1px 4px rgba(0,0,0,.15); display: flex; justify-content: center; align-items: flex-start; gap: 3mm; padding-top: 2mm; overflow: hidden; break-after: page; page-break-after: always; }
  .folha:last-child { break-after: auto; page-break-after: auto; }
  .folha .pulseira { writing-mode: vertical-rl; }
  @page { size: A4 portrait; margin: 5mm; }
  @media print {
    body { background: #fff; }
    .barra, .controles, .dica, .aviso, h2, .itens { display: none; }
    .impressao { padding: 0; overflow: visible; }
    .folha { margin: 0; box-shadow: none; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
  }
</style></head>
<body>
<div class="barra"><h1>Pulseiras das famílias · <?= count($familias) ?> família(s)</h1>
  <button class="btn primary" data-print>Imprimir</button><a class="btn" href="<?= url('familias') ?>">Voltar</a></div>
<?php if (!$familias): ?><div class="aviso">Nenhuma família cadastrada.</div><?php else: ?>
<div class="controles">
  <button type="button" class="btn sm" data-marcar="todas">Marcar todas</button>
  <button type="button" class="btn sm" data-marcar="nenhuma">Desmarcar todas</button>
  <label>Marcar só <select id="marcar-ilha"><option value="*">—</option><option value="">Todas as ilhas</option><?php foreach ($ilhas as $n): ?><option value="<?= $n ?>">Ilha <?= $n ?></option><?php endforeach; ?><?php if ($semIlha): ?><option value="0">Sem ilha</option><?php endif; ?></select></label>
  <label>Cópias de cada <input type="number" id="copias" min="1" max="20" value="1"></label>
  <label>Pulseiras por folha <select id="por-folha"><?php foreach (range(1, 7) as $qtd): ?><option value="<?= $qtd ?>" <?= selected($porFolha, $qtd) ?>><?= $qtd ?></option><?php endforeach; ?></select></label>
  <span id="contador"></span>
</div>
<p class="dica">Desmarque as que não quer imprimir ou mude a quantidade de cada uma. Clique em um texto da pulseira para alterá-lo; as alterações valem só para esta impressão.</p>

<div class="itens" id="itens" data-por-folha="<?= (int) $porFolha ?>">
<?php foreach ($familias as $fam): $cor = valid_hex_color((string) ($fam['ilha_cor'] ?? '')) ?? $corPadrao; $codigo = FamiliasController::codigo($fam); ?>
  <div class="item" data-ilha="<?= (int) ($fam['ilha_numero'] ?? 0) ?>">
    <div class="sel"><label><input type="checkbox" class="marca" checked> Imprimir</label><label>Qtd <input type="number" class="qtd" min="0" max="20" value="1"></label></div>
    <article class="peca pulseira" style="--cor:<?= e($cor) ?>">
      <div class="dados"><span class="evento" <?= $ed ?>><?= e($evento) ?></span><span class="nome" <?= $ed ?>><?= e($fam['responsavel_nome']) ?></span><span class="escola" <?= $ed ?>><?= e($fam['escola_nome'] ?? 'Sem escola') ?></span></div>
      <div class="codigo" <?= $ed ?>><?= e($codigo ?? '—') ?></div>
    </article>
  </div>
<?php endforeach; ?>
</div>

<h2>Prévia da impressão · A4 em pé</h2>
<div class="impressao" id="impressao"></div>
<?php endif; ?>
<script src="<?= asset('js/fichas.js') ?>"></script>
<script src="<?= asset('js/imprimir.js') ?>"></script>
</body></html>
