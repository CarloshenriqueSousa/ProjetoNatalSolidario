<?php $cur = $_GET['r'] ?? 'familias'; ?>
<div class="tabs">
  <a href="<?= url('familias') ?>" class="<?= $cur === 'familias' ? 'active' : '' ?>"><?= icon('home', 'icon-sm') ?> Famílias</a>
  <a href="<?= url('familias/escolas') ?>" class="<?= $cur === 'familias/escolas' ? 'active' : '' ?>"><?= icon('school', 'icon-sm') ?> Comunidades e escolas</a>
</div>
