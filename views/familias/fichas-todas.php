<?php
/** Fichas/pulseiras de todas as famílias ativas (responsável e filhos por padrão), em A4 em pé.
 *  $pecas: FamiliasController::pecas(); $opc: formato, quem e ilha; $familias: quantas famílias entraram. */
$tema = valid_hex_color((string) Settings::get('tema_cor', '')) ?? '#35874a';
$evento = Settings::get('evento_nome', 'Natal Solidário');
$ano = Settings::get('evento_ano', date('Y'));
$formato = $opc['formato'];
?><!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Identificação das famílias</title>
<link rel="stylesheet" href="<?= asset('css/fichas.css') ?>">
<style>:root { --tema: <?= $tema ?>; }</style>
</head>
<body>
<div class="barra">
  <h1><?= $formato === 'pulseira' ? 'Pulseiras' : 'Fichas' ?> de identificação das famílias</h1>
  <form method="get" data-autosubmit>
    <input type="hidden" name="r" value="familias/fichas-todas">
    <label>Formato <select name="formato"><option value="pulseira" <?= selected($formato, 'pulseira') ?>>Pulseira</option><option value="ficha" <?= selected($formato, 'ficha') ?>>Ficha (cartão)</option></select></label>
    <fieldset class="segmento"><legend>Imprimir para</legend><?php foreach (FamiliasController::QUEM as $k => $l): ?><label><input type="radio" name="quem" value="<?= $k ?>" <?= $opc['quem'] === $k ? 'checked' : '' ?>><span><?= $l ?></span></label><?php endforeach; ?></fieldset>
    <label>Ilha <select name="ilha"><option value="">Todas</option><?php foreach ($ilhas as $n): ?><option value="<?= $n ?>" <?= selected($opc['ilha'], (string) $n) ?>>Ilha <?= $n ?></option><?php endforeach; ?><option value="sem" <?= selected($opc['ilha'], 'sem') ?>>Sem ilha</option></select></label>
  </form>
  <div class="ajustes">
    <label>Cópias de cada <input type="number" id="copias" min="1" max="20" value="1"></label>
    <?php if ($formato === 'pulseira'): ?><label>Por folha <select id="por-folha"><?php foreach (range(1, 7) as $q): ?><option value="<?= $q ?>" <?= selected($porFolha, $q) ?>><?= $q ?></option><?php endforeach; ?></select></label><?php endif; ?>
  </div>
  <div class="acoes"><button class="btn primary" data-print>Imprimir</button><a class="btn" href="<?= url('familias') ?>">Voltar</a></div>
  <div class="resumo"><?= $familias ?> família(s) · <b id="contador"></b></div>
</div>

<?php $semIlha = count(array_unique(array_map(fn($pc) => strtok($pc['id'], '-'), array_filter($pecas, fn($pc) => $pc['ilha'] === null)))); ?>
<?php if ($semIlha): ?><div class="aviso"><b><?= $semIlha ?> família(s) sem ilha</b> saem na cor padrão do site e sem número. Para a pulseira sair na cor da ilha, escolha a ilha no cadastro de cada família (e o número da ilha na turma de 3º ano, em Turmas).</div><?php endif; ?>
<div class="fonte" id="pecas"><?php foreach ($pecas as $pc) require __DIR__ . '/_peca.php'; ?></div>
<?php if (!$pecas): ?><div class="vazio">Nenhuma família ativa para este filtro.</div><?php endif; ?>
<div class="impressao" id="impressao" data-por-folha="<?= $formato === 'pulseira' ? (int) $porFolha : 10 ?>"></div>
<script src="<?= asset('js/fichas.js') ?>"></script>
<script src="<?= asset('js/imprimir.js') ?>"></script>
</body></html>
