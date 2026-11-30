<?php
/** Campos específicos por categoria. $n = prefixo do nome (ex.: "itens[3]" ou ""), $p = valores atuais, $cat = categoria fixa ou null (dinâmico) */
$nm = fn($k) => $n === '' ? $k : $n . '[' . $k . ']';
$v = fn($k) => e($p[$k] ?? '');
$show = fn($cats) => $cat ? (in_array($cat, explode('|', $cats), true) ? '' : 'hide') : '';
$when = fn($cats) => $cat ? '' : 'data-show-when="categoria=' . $cats . '"';
?>
<div class="field col-4 <?= $show('roupa') ?>" <?= $when('roupa') ?>>
  <label class="req">Faixa etária</label>
  <select name="<?= $nm('faixa_etaria') ?>" data-sizes-for=".sel-tamanho">
    <option value="">Selecione…</option>
    <?php foreach (Produto::ROUPA_FAIXAS as $k => [$l, $sizes]): ?><option value="<?= $k ?>" data-sizes="<?= implode(',', $sizes) ?>" <?= selected($p['faixa_etaria'] ?? '', $k) ?>><?= $l ?> (<?= implode(', ', $sizes) ?>)</option><?php endforeach; ?>
  </select>
</div>
<div class="field col-2 <?= $show('roupa') ?>" <?= $when('roupa') ?>>
  <label>Tamanho</label>
  <select name="<?= $nm('tamanho') ?>" class="sel-tamanho"><option value="<?= $v('tamanho') ?>"><?= $v('tamanho') ?: '—' ?></option></select>
</div>
<div class="field col-4 <?= $show('brinquedo') ?>" <?= $when('brinquedo') ?>>
  <label class="req">Faixa etária</label>
  <select name="<?= $nm('faixa_etaria_b') ?>">
    <option value="">Selecione…</option>
    <?php foreach (Produto::BRINQUEDO_FAIXAS as $k => $l): ?><option value="<?= $k ?>" <?= selected($p['faixa_etaria'] ?? '', $k) ?>><?= $l ?></option><?php endforeach; ?>
  </select>
</div>
<div class="field col-3 <?= $show('alimento') ?>" <?= $when('alimento') ?>>
  <label class="req">Tipo</label>
  <select name="<?= $nm('subcategoria') ?>">
    <?php foreach (Produto::ALIMENTO_TIPOS as $k => $l): ?><option value="<?= $k ?>" <?= selected($p['subcategoria'] ?? '', $k) ?>><?= $l ?></option><?php endforeach; ?>
  </select>
</div>
<div class="field col-3 <?= $show('alimento|higiene') ?>" <?= $when('alimento|higiene') ?>>
  <label>Validade</label>
  <input type="date" name="<?= $nm('validade') ?>" value="<?= $v('validade') ?>" <?= $n === '' ? '' : 'min="' . date('Y-m-d') . '"' ?>>
</div>
<div class="field col-2 <?= $show('alimento|roupa|brinquedo|higiene') ?>" <?= $when('alimento|roupa|brinquedo|higiene') ?>>
  <label>Qualidade</label>
  <select name="<?= $nm('qualidade') ?>">
    <option value="boa" <?= selected($p['qualidade'] ?? 'boa', 'boa') ?>>Boa</option>
    <option value="ruim" <?= selected($p['qualidade'] ?? '', 'ruim') ?>>Ruim</option>
  </select>
</div>
