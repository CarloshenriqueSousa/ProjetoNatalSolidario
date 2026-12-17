<?php
/**
 * Campos por categoria. $n = prefixo do nome (ex.: "itens[3]" ou ""), $p = valores atuais,
 * $cat = categoria fixa (edição: só os campos dela são renderizados) ou null (formulário dinâmico).
 */
$nm = fn($k) => $n === '' ? $k : $n . '[' . $k . ']';
$v = fn($k) => e($p[$k] ?? '');
$open = function (string $cats, string $col) use ($cat): ?string {
    if ($cat) return in_array($cat, explode('|', $cats), true) ? '<div class="field ' . $col . '">' : null;
    return '<div class="field ' . $col . '" data-show-when="categoria=' . $cats . '">';
};
$select = function (string $name, array $opts, string $label) use ($nm, $p): string {
    $h = '<label class="req">' . $label . '</label><select name="' . $nm($name) . '"><option value="">Selecione…</option>';
    foreach ($opts as $k => $l) $h .= '<option value="' . e($k) . '" ' . selected($p[$name] ?? '', $k) . '>' . e($l) . '</option>';
    return $h . '</select></div>';
};
?>
<?php if ($h = $open('cesta|brinquedo|kit|alimento', 'col-8')): ?><?= $h ?>
  <label>Descrição</label><input type="text" name="<?= $nm('descricao') ?>" value="<?= $v('descricao') ?>" placeholder="Ex.: Cesta básica, Kit de higiene, Boneca, Arroz…"></div>
<?php endif; ?>
<?php if ($h = $open(implode('|', Produto::POR_KG), 'col-4')): ?><?= $h ?>
  <label class="req">Peso total (kg)</label><input type="text" inputmode="decimal" name="<?= $nm('peso_kg') ?>" value="<?= isset($p['peso_kg']) && is_numeric($p['peso_kg']) ? e(number_format((float) $p['peso_kg'], 2, ',', '')) : $v('peso_kg') ?>" placeholder="Ex.: 10 ou 12,5"><span class="hint">Peso de todos os pacotes deste item. A quantidade é o número de pacotes.</span></div>
<?php endif; ?>
<?php if ($h = $open('cesta', 'col-4')): ?><?= $h ?>
  <label class="req">Validade</label><input type="date" name="<?= $nm('validade') ?>" value="<?= $v('validade') ?>"></div>
<?php endif; ?>
<?php foreach (['roupa', 'brinquedo'] as $c): [$generos, $faixas, $estados] = Produto::opcoes($c); ?>
  <?php if ($h = $open($c, 'col-4')): ?><?= $h . $select('genero', $generos, 'Gênero') ?><?php endif; ?>
  <?php if ($h = $open($c, 'col-4')): ?><?= $h . $select('faixa_etaria', $faixas, 'Faixa etária') ?><?php endif; ?>
  <?php if ($h = $open($c, 'col-4')): ?><?= $h . $select('estado', $estados, 'Estado') ?><?php endif; ?>
<?php endforeach; ?>
