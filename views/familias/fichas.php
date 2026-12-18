<?php
/** Fichas/pulseiras de identificação da família, prontas para imprimir. $opc: formato (pulseira|ficha), quais (integrantes|familia), parentesco.
 *  Na tela: marcar quais e quantas imprimir e alterar o texto; a impressão sai em A4 em pé (pulseiras na vertical). */
$cor = valid_hex_color((string) ($fam['ilha_cor'] ?? '')) ?? (valid_hex_color((string) Settings::get('tema_cor', '')) ?? '#35874a');
$evento = Settings::get('evento_nome', 'Natal Solidário') . ' ' . Settings::get('evento_ano', date('Y'));
$pulseira = $opc['formato'] === 'pulseira';
$ed = 'contenteditable="plaintext-only" spellcheck="false"';
?><!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Fichas · <?= e($fam['responsavel_nome']) ?></title>
<style>
  :root { --cor: <?= $cor ?>; }
  * { box-sizing: border-box; }
  body { margin: 0; font-family: system-ui, "Segoe UI", Roboto, Arial, sans-serif; color: #0e1726; background: #eef1f4; }
  .barra { position: sticky; top: 0; z-index: 2; background: #fff; border-bottom: 1px solid #dfe3ea; padding: 12px 16px; display: flex; flex-wrap: wrap; gap: 10px 18px; align-items: center; }
  .barra h1 { font-size: 16px; margin: 0; flex: 1 1 100%; }
  .barra form, .controles { display: flex; flex-wrap: wrap; gap: 8px 16px; align-items: center; font-size: 14px; }
  label { display: inline-flex; gap: 6px; align-items: center; }
  select, input[type=number] { padding: 6px 8px; border: 1px solid #cfd5e1; border-radius: 8px; font: inherit; }
  input[type=number] { width: 64px; }
  .acoes { display: flex; gap: 8px; flex-wrap: wrap; margin-left: auto; }
  .btn { display: inline-block; padding: 8px 14px; border-radius: 8px; border: 1px solid #cfd5e1; background: #fff; color: #0e1726; text-decoration: none; font: inherit; font-size: 14px; cursor: pointer; }
  .btn.sm { padding: 5px 10px; font-size: 13px; }
  .btn.primary { background: var(--cor); border-color: var(--cor); color: #fff; }
  .controles { padding: 12px 16px 0; }
  #contador { color: #4a5568; font-weight: 600; }
  .dica { margin: 8px 16px 0; font-size: 13px; color: #4a5568; }
  .aviso { margin: 12px 16px 0; padding: 10px 12px; border-radius: 8px; background: #fff7e0; border: 1px solid #f0d58a; font-size: 14px; }
  h2 { font-size: 15px; margin: 20px 16px 0; }
  /* Lista para marcar e editar. */
  .itens { padding: 12px 16px; display: flex; flex-direction: column; gap: 10px; overflow-x: auto; }
  .item { display: flex; gap: 12px; align-items: center; }
  .item .sel { flex: none; width: 92px; display: flex; flex-direction: column; gap: 6px; font-size: 13px; }
  .item.fora .peca { opacity: .35; }
  [contenteditable] { outline: none; border-radius: 2px; cursor: text; }
  [contenteditable]:hover { box-shadow: 0 0 0 1px #9aa4b2; }
  [contenteditable]:focus { box-shadow: 0 0 0 2px #2b6cb0; }
  /* Pulseira: tira de 250 × 25 mm com área de cola na ponta. Propriedades lógicas: a mesma regra serve na tela (deitada) e na folha (em pé). */
  .pulseira { inline-size: 250mm; block-size: 25mm; flex: none; background: #fff; border: 1px dashed #9aa4b2; display: flex; align-items: stretch; overflow: hidden; break-inside: avoid; }
  .pulseira .faixa { background: var(--cor); color: #fff; inline-size: 34mm; padding: 2mm 3mm; font-size: 7pt; font-weight: 700; display: flex; align-items: center; text-transform: uppercase; letter-spacing: .3px; }
  .pulseira .nome { flex: 1; padding-inline: 4mm; display: flex; flex-direction: column; justify-content: center; min-inline-size: 0; }
  .pulseira .nome b { font-size: 14pt; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .pulseira .nome small { font-size: 7.5pt; color: #4a5568; white-space: nowrap; }
  .pulseira .cod { padding-inline: 4mm; display: flex; align-items: center; font: 700 17pt ui-monospace, Consolas, monospace; color: var(--cor); border-inline-start: 1px solid #e3e7ef; white-space: nowrap; }
  .pulseira .cola { inline-size: 22mm; background: repeating-linear-gradient(45deg, #f1f3f6 0 3mm, #fff 3mm 6mm); font-size: 6pt; color: #8a94a3; display: flex; align-items: center; justify-content: center; text-align: center; }
  /* Ficha: cartão de 86 × 54 mm (tamanho de crachá), 10 por folha. */
  .ficha { width: 86mm; height: 54mm; flex: none; background: #fff; border: 1px dashed #9aa4b2; border-top: 5mm solid var(--cor); padding: 3mm 4mm; display: flex; flex-direction: column; overflow: hidden; break-inside: avoid; }
  .ficha .ev { font-size: 7pt; text-transform: uppercase; color: #4a5568; font-weight: 700; letter-spacing: .3px; }
  .ficha .cod { font: 700 22pt ui-monospace, Consolas, monospace; color: var(--cor); margin: 1mm 0; }
  .ficha b { font-size: 13pt; line-height: 1.15; }
  .ficha small { font-size: 8pt; color: #4a5568; margin-top: auto; }
  /* Prévia/impressão: A4 em pé; pulseiras giradas na vertical, lado a lado. */
  .impressao { padding: 12px 16px 24px; overflow-x: auto; }
  .folha { width: 200mm; height: 285mm; margin: 0 auto 12px; background: #fff; box-shadow: 0 1px 4px rgba(0,0,0,.15); display: flex; flex-wrap: wrap; justify-content: center; align-content: flex-start; gap: 3mm; overflow: hidden; break-after: page; page-break-after: always; }
  .folha:last-child { break-after: auto; page-break-after: auto; }
  .folha .pulseira { writing-mode: vertical-rl; }
  @page { size: A4 portrait; margin: 5mm; }
  @media print {
    body { background: #fff; }
    .barra, .controles, .dica, .aviso, h2, .itens { display: none; }
    .impressao { padding: 0; overflow: visible; }
    .folha { margin: 0; box-shadow: none; }
    .pulseira, .ficha { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
  }
</style></head>
<body>
<div class="barra">
  <h1>Fichas e pulseiras · <?= e($fam['responsavel_nome']) ?><?= $codigo ? ' · ' . e($codigo) : '' ?></h1>
  <form method="get" data-autosubmit>
    <input type="hidden" name="r" value="familias/fichas"><input type="hidden" name="id" value="<?= (int) $fam['id'] ?>">
    <label>Formato <select name="formato"><option value="pulseira" <?= selected($opc['formato'], 'pulseira') ?>>Pulseira</option><option value="ficha" <?= selected($opc['formato'], 'ficha') ?>>Ficha (cartão)</option></select></label>
    <label>Gerar <select name="quais"><option value="integrantes" <?= selected($opc['quais'], 'integrantes') ?>>Uma por integrante (<?= count($integrantes) ?>)</option><option value="familia" <?= selected($opc['quais'], 'familia') ?>>Uma só da família</option></select></label>
    <label><input type="hidden" name="parentesco" value="0"><input type="checkbox" name="parentesco" value="1" <?= $opc['parentesco'] ? 'checked' : '' ?>> Mostrar parentesco</label>
  </form>
  <div class="acoes">
    <button class="btn primary" data-print>Imprimir</button>
    <a class="btn" href="<?= url('familias/ver', ['id' => $fam['id']]) ?>">Ver família</a>
    <?php if ($novo): ?><a class="btn" href="<?= url('familias/form') ?>">Cadastrar outra família</a><?php endif; ?>
  </div>
</div>
<div class="controles">
  <button type="button" class="btn sm" data-marcar="todas">Marcar todas</button>
  <button type="button" class="btn sm" data-marcar="nenhuma">Desmarcar todas</button>
  <label>Cópias de cada <input type="number" id="copias" min="1" max="20" value="1"></label>
  <?php if ($pulseira): ?><label>Pulseiras por folha <select id="por-folha"><?php foreach (range(1, 7) as $q): ?><option value="<?= $q ?>" <?= $q === 7 ? 'selected' : '' ?>><?= $q ?></option><?php endforeach; ?></select></label><?php endif; ?>
  <span id="contador"></span>
</div>
<p class="dica">Clique em um texto da <?= $pulseira ? 'pulseira' : 'ficha' ?> para alterá-lo. As alterações valem só para esta impressão (trocar o formato acima recarrega e desfaz as alterações).</p>
<?php if (!$codigo): ?><div class="aviso">Esta família ainda não tem ilha. Edite a família e escolha a ilha para a identificação (ex.: i1-001) sair na ficha.</div><?php endif; ?>

<div class="itens" id="itens" data-por-folha="<?= $pulseira ? 7 : 10 ?>">
<?php foreach ($integrantes as $i): $nome = FamiliasController::nomeCurto((string) $i['nome']); $par = $opc['parentesco'] ? trim((string) ($i['parentesco'] ?? '')) : ''; ?>
  <div class="item">
    <div class="sel"><label><input type="checkbox" class="marca" checked> Imprimir</label><label>Qtd <input type="number" class="qtd" min="0" max="20" value="1"></label></div>
  <?php if ($pulseira): ?>
    <div class="peca pulseira"><div class="faixa" <?= $ed ?>><?= e($evento) ?></div>
      <div class="nome"><b <?= $ed ?>><?= e($nome) ?></b><small <?= $ed ?>><?= e(implode(' · ', array_filter([$par, $opc['quais'] === 'familia' ? null : 'Família ' . FamiliasController::nomeCurto((string) $fam['responsavel_nome'])]))) ?></small></div>
      <div class="cod" <?= $ed ?>><?= e($codigo ?? '—') ?></div><div class="cola">colar<br>aqui</div></div>
  <?php else: ?>
    <div class="peca ficha"><div class="ev" <?= $ed ?>><?= e($evento) ?></div><div class="cod" <?= $ed ?>><?= e($codigo ?? '—') ?></div><b <?= $ed ?>><?= e($nome) ?></b>
      <small <?= $ed ?>><?= e(implode(' · ', array_filter([$par, $opc['quais'] === 'familia' ? null : 'Família ' . FamiliasController::nomeCurto((string) $fam['responsavel_nome']), $fam['ilha_turma'] ?? null]))) ?></small></div>
  <?php endif; ?>
  </div>
<?php endforeach; ?>
</div>

<h2>Prévia da impressão · A4 em pé</h2>
<div class="impressao" id="impressao"></div>
<script src="<?= asset('js/fichas.js') ?>"></script>
<script src="<?= asset('js/imprimir.js') ?>"<?= $auto ? ' data-auto' : '' ?>></script>
</body></html>
