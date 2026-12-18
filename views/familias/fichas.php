<?php
/** Fichas/pulseiras de identificação de uma família, prontas para imprimir em A4 em pé.
 *  $pecas: FamiliasController::pecas(); $opc: formato (pulseira|ficha) e quem (resp_filhos|responsaveis|todos). */
$tema = valid_hex_color((string) Settings::get('tema_cor', '')) ?? '#35874a';
$evento = Settings::get('evento_nome', 'Natal Solidário');
$ano = Settings::get('evento_ano', date('Y'));
$formato = $opc['formato'];
?><!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Identificação · <?= e($fam['responsavel_nome']) ?></title>
<link rel="stylesheet" href="<?= asset('css/fichas.css') ?>">
<style>:root { --tema: <?= $tema ?>; }</style>
</head>
<body>
<div class="barra">
  <h1><?= $formato === 'pulseira' ? 'Pulseiras' : 'Fichas' ?> de identificação · <?= e($fam['responsavel_nome']) ?><?= ($c = FamiliasController::codigo($fam)) ? ' · ' . e($c) : '' ?></h1>
  <form method="get" data-autosubmit>
    <input type="hidden" name="r" value="familias/fichas"><input type="hidden" name="id" value="<?= (int) $fam['id'] ?>">
    <label>Formato <select name="formato"><option value="pulseira" <?= selected($formato, 'pulseira') ?>>Pulseira</option><option value="ficha" <?= selected($formato, 'ficha') ?>>Ficha (cartão)</option></select></label>
    <fieldset class="segmento"><legend>Imprimir para</legend><?php foreach (FamiliasController::QUEM as $k => $l): ?><label><input type="radio" name="quem" value="<?= $k ?>" <?= $opc['quem'] === $k ? 'checked' : '' ?>><span><?= $l ?></span></label><?php endforeach; ?></fieldset>
  </form>
  <div class="ajustes">
    <label>Cópias de cada <input type="number" id="copias" min="1" max="20" value="1"></label>
    <?php if ($formato === 'pulseira'): ?><label>Por folha <select id="por-folha"><?php foreach (range(1, 7) as $q): ?><option value="<?= $q ?>" <?= $q === 7 ? 'selected' : '' ?>><?= $q ?></option><?php endforeach; ?></select></label><?php endif; ?>
  </div>
  <div class="acoes">
    <button class="btn primary" data-print>Imprimir</button>
    <a class="btn" href="<?= url('familias/ver', ['id' => $fam['id']]) ?>">Ver família</a>
    <?php if ($novo): ?><a class="btn" href="<?= url('familias/form') ?>">Cadastrar outra família</a><?php endif; ?>
  </div>
  <div class="resumo"><b id="contador"></b> · Clique em um texto para corrigi-lo antes de imprimir (a correção vale só para esta impressão).</div>
</div>
<?php if (!FamiliasController::codigo($fam)): ?><div class="aviso">Esta família ainda não tem ilha. Edite a família e escolha a ilha para a identificação (ex.: i1-001) sair na <?= $formato ?>.</div><?php endif; ?>

<div class="fonte" id="pecas"><?php foreach ($pecas as $pc) require __DIR__ . '/_peca.php'; ?></div>
<?php if (!$pecas): ?><div class="vazio">Nenhum integrante para esta opção. Escolha “Todos os membros” ou cadastre os filhos na família.</div><?php endif; ?>
<div class="impressao" id="impressao" data-por-folha="<?= $formato === 'pulseira' ? 7 : 10 ?>"></div>
<script src="<?= asset('js/fichas.js') ?>"></script>
<script src="<?= asset('js/imprimir.js') ?>"<?= $auto ? ' data-auto' : '' ?>></script>
</body></html>
