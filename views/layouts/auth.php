<?php $eventoNome = Settings::get('evento_nome', 'Natal Solidário'); ?><!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e(($title ?? 'Entrar') . ' · ' . $eventoNome) ?></title>
<?= favicon_tag() ?>
<link rel="stylesheet" href="<?= asset('css/app.css') ?>">
<?= theme_style() ?>
<script>try{var t=localStorage.getItem('ns-theme');if(t){document.documentElement.dataset.theme=t}else if(matchMedia('(prefers-color-scheme: dark)').matches){document.documentElement.dataset.theme='dark'}}catch(e){}</script>
</head>
<body>
<?php require __DIR__ . '/icons.php'; ?>
<div class="auth">
  <section class="auth-hero">
    <div class="row">
      <?php if ($logo = Settings::get('escola_logo')): ?><img class="brand-logo" src="<?= e(base_path() . $logo) ?>" alt="Logo da escola" style="background:#fff;border-radius:6px;padding:4px"><?php else: ?><div class="brand-mark"><?= icon('gift') ?></div><?php endif; ?>
      <div><div class="brand-name"><?= e($eventoNome) ?></div><div class="brand-sub" style="color:rgba(255,255,255,.65)">Sistema de Gerenciamento · <?= e(Settings::get('evento_ano')) ?></div></div>
    </div>
    <div>
      <h1>Cada doação contada. Cada família atendida.</h1>
      <p class="lead">Arrecadação, estoque, rifas, finanças e entrega das cestas em um só lugar — com transparência para a escola e controle para a direção.</p>
      <div class="auth-feats">
        <div class="auth-feat"><?= icon('box') ?><div><b>Estoque por lote</b><small>Cestas, roupas e brinquedos com validade</small></div></div>
        <div class="auth-feat"><?= icon('ticket') ?><div><b>Rifas consolidadas</b><small>Prestação de contas automática</small></div></div>
        <div class="auth-feat"><?= icon('trophy') ?><div><b>Ranking configurável</b><small>Regras e metas definidas pela direção</small></div></div>
        <div class="auth-feat"><?= icon('home') ?><div><b>Entrega das cestas</b><small>Famílias, integrantes e histórico</small></div></div>
      </div>
    </div>
    <small style="color:rgba(255,255,255,.5)">© <?= date('Y') ?> <?= e(Settings::get('escola_nome')) ?> · Projeto Natal Solidário</small>
  </section>
  <section class="auth-panel">
    <div class="auth-card">
      <?php foreach (flashes() as $f): ?>
        <div class="alert alert-<?= $f['type'] === 'error' ? 'danger' : e($f['type']) ?> mb-2"><?= icon($f['type'] === 'success' ? 'check-circle' : 'info') ?><div><?= e($f['message']) ?></div></div>
      <?php endforeach; ?>
      <?= $content ?>
    </div>
  </section>
</div>
<script src="<?= asset('js/app.js') ?>"></script>
</body>
</html>
