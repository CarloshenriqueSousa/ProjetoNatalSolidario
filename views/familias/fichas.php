<?php
/** Fichas/pulseiras de identificação da família, prontas para imprimir. $opc: formato (pulseira|ficha), quais (integrantes|familia), parentesco. */
$cor = valid_hex_color((string) Settings::get('tema_cor', '')) ?? '#35874a';
$evento = Settings::get('evento_nome', 'Natal Solidário') . ' ' . Settings::get('evento_ano', date('Y'));
$link = fn(array $o) => url('familias/fichas', ['id' => $fam['id']] + $o + array_diff_key($opc, $o));
?><!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Fichas · <?= e($fam['responsavel_nome']) ?></title>
<style>
  :root { --cor: <?= $cor ?>; }
  * { box-sizing: border-box; }
  body { margin: 0; font-family: system-ui, "Segoe UI", Roboto, Arial, sans-serif; color: #0e1726; background: #eef1f4; }
  .barra { position: sticky; top: 0; background: #fff; border-bottom: 1px solid #dfe3ea; padding: 12px 16px; display: flex; flex-wrap: wrap; gap: 10px 18px; align-items: center; }
  .barra h1 { font-size: 16px; margin: 0; flex: 1 1 100%; }
  .barra form { display: flex; flex-wrap: wrap; gap: 8px 16px; align-items: center; font-size: 14px; }
  .barra label { display: inline-flex; gap: 6px; align-items: center; }
  .barra select { padding: 6px 8px; border: 1px solid #cfd5e1; border-radius: 8px; font: inherit; }
  .acoes { display: flex; gap: 8px; flex-wrap: wrap; margin-left: auto; }
  .btn { display: inline-block; padding: 8px 14px; border-radius: 8px; border: 1px solid #cfd5e1; background: #fff; color: #0e1726; text-decoration: none; font: inherit; font-size: 14px; cursor: pointer; }
  .btn.primary { background: var(--cor); border-color: var(--cor); color: #fff; }
  .aviso { margin: 12px 16px 0; padding: 10px 12px; border-radius: 8px; background: #fff7e0; border: 1px solid #f0d58a; font-size: 14px; }
  .folha { padding: 16px; display: flex; flex-wrap: wrap; gap: 10px; }
  /* Pulseira: tira de 250 × 25 mm com área de cola na ponta. */
  .pulseira { width: 250mm; max-width: 100%; height: 25mm; background: #fff; border: 1px dashed #9aa4b2; display: flex; align-items: stretch; overflow: hidden; break-inside: avoid; }
  .pulseira .faixa { background: var(--cor); color: #fff; width: 34mm; padding: 2mm 3mm; font-size: 7pt; font-weight: 700; display: flex; align-items: center; text-transform: uppercase; letter-spacing: .3px; }
  .pulseira .nome { flex: 1; padding: 0 4mm; display: flex; flex-direction: column; justify-content: center; min-width: 0; }
  .pulseira .nome b { font-size: 14pt; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .pulseira .nome small { font-size: 7.5pt; color: #4a5568; }
  .pulseira .cod { padding: 0 4mm; display: flex; align-items: center; font: 700 17pt ui-monospace, Consolas, monospace; color: var(--cor); border-left: 1px solid #e3e7ef; }
  .pulseira .cola { width: 22mm; background: repeating-linear-gradient(45deg, #f1f3f6 0 3mm, #fff 3mm 6mm); font-size: 6pt; color: #8a94a3; display: flex; align-items: center; justify-content: center; text-align: center; }
  /* Ficha: cartão de 86 × 54 mm (tamanho de crachá). */
  .ficha { width: 86mm; height: 54mm; background: #fff; border: 1px dashed #9aa4b2; border-top: 5mm solid var(--cor); padding: 3mm 4mm; display: flex; flex-direction: column; break-inside: avoid; }
  .ficha .ev { font-size: 7pt; text-transform: uppercase; color: #4a5568; font-weight: 700; letter-spacing: .3px; }
  .ficha .cod { font: 700 22pt ui-monospace, Consolas, monospace; color: var(--cor); margin: 1mm 0; }
  .ficha b { font-size: 13pt; line-height: 1.15; }
  .ficha small { font-size: 8pt; color: #4a5568; margin-top: auto; }
  @page { size: A4; margin: 8mm; }
  @media print {
    body { background: #fff; }
    .barra, .aviso { display: none; }
    .folha { padding: 0; gap: 3mm; }
    .pulseira, .ficha { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
  }
</style></head>
<body>
<div class="barra">
  <h1>Fichas e pulseiras · <?= e($fam['responsavel_nome']) ?><?= $codigo ? ' · ' . e($codigo) : '' ?></h1>
  <form method="get">
    <input type="hidden" name="r" value="familias/fichas"><input type="hidden" name="id" value="<?= (int) $fam['id'] ?>">
    <label>Formato <select name="formato" onchange="this.form.submit()"><option value="pulseira" <?= selected($opc['formato'], 'pulseira') ?>>Pulseira</option><option value="ficha" <?= selected($opc['formato'], 'ficha') ?>>Ficha (cartão)</option></select></label>
    <label>Imprimir <select name="quais" onchange="this.form.submit()"><option value="integrantes" <?= selected($opc['quais'], 'integrantes') ?>>Uma por integrante (<?= count($integrantes) ?>)</option><option value="familia" <?= selected($opc['quais'], 'familia') ?>>Uma só da família</option></select></label>
    <label><input type="hidden" name="parentesco" value="0"><input type="checkbox" name="parentesco" value="1" <?= $opc['parentesco'] ? 'checked' : '' ?> onchange="this.form.submit()"> Mostrar parentesco</label>
  </form>
  <div class="acoes">
    <button class="btn primary" onclick="window.print()">Imprimir</button>
    <a class="btn" href="<?= url('familias/ver', ['id' => $fam['id']]) ?>">Ver família</a>
    <?php if ($novo): ?><a class="btn" href="<?= url('familias/form') ?>">Cadastrar outra família</a><?php endif; ?>
  </div>
</div>
<?php if (!$codigo): ?><div class="aviso">Esta família ainda não tem ilha. Edite a família e escolha a ilha para a identificação (ex.: i1-001) sair na ficha.</div><?php endif; ?>

<div class="folha">
<?php foreach ($integrantes as $i): $nome = FamiliasController::nomeCurto((string) $i['nome']); $par = $opc['parentesco'] ? trim((string) ($i['parentesco'] ?? '')) : ''; ?>
  <?php if ($opc['formato'] === 'pulseira'): ?>
  <div class="pulseira"><div class="faixa"><?= e($evento) ?></div>
    <div class="nome"><b><?= e($nome) ?></b><small><?= e(implode(' · ', array_filter([$par, $opc['quais'] === 'familia' ? null : 'Família ' . FamiliasController::nomeCurto((string) $fam['responsavel_nome'])]))) ?></small></div>
    <div class="cod"><?= e($codigo ?? '—') ?></div><div class="cola">colar<br>aqui</div></div>
  <?php else: ?>
  <div class="ficha"><div class="ev"><?= e($evento) ?></div><div class="cod"><?= e($codigo ?? '—') ?></div><b><?= e($nome) ?></b>
    <small><?= e(implode(' · ', array_filter([$par, $opc['quais'] === 'familia' ? null : 'Família ' . FamiliasController::nomeCurto((string) $fam['responsavel_nome']), $fam['ilha_turma'] ?? null]))) ?></small></div>
  <?php endif; ?>
<?php endforeach; ?>
</div>
<?php if ($auto): ?><script>window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 300); });</script><?php endif; ?>
</body></html>
