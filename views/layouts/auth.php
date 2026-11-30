<?php $eventoNome = Settings::get('evento_nome', 'Natal Solidário'); ?><!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e(($title ?? 'Entrar') . ' · ' . $eventoNome) ?></title>
<link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'><rect width='32' height='32' rx='8' fill='%23d42a42'/><path d='M16 7l2.4 5 5.6.8-4 3.9.9 5.5-4.9-2.6-4.9 2.6.9-5.5-4-3.9 5.6-.8z' fill='white'/></svg>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= asset('css/app.css') ?>">
<script>try{var t=localStorage.getItem('ns-theme');if(t){document.documentElement.dataset.theme=t}else if(matchMedia('(prefers-color-scheme: dark)').matches){document.documentElement.dataset.theme='dark'}}catch(e){}</script>
</head>
<body>
<?php require __DIR__ . '/icons.php'; ?>
<div class="auth">
  <section class="auth-hero">
    <div class="row">
      <div class="brand-mark"><?= icon('gift') ?></div>
      <div><div class="brand-name"><?= e($eventoNome) ?></div><div class="brand-sub" style="color:rgba(255,255,255,.65)">Sistema de Gerenciamento · <?= e(Settings::get('evento_ano')) ?></div></div>
    </div>
    <div>
      <h1>Cada doação contada. Cada família atendida.</h1>
      <p class="lead">Arrecadação, estoque, rifas, finanças e entrega das cestas em um só lugar — com transparência para a escola e controle para a direção.</p>
      <div class="auth-feats">
        <div class="auth-feat"><?= icon('box') ?><div><b>Estoque por lote</b><small>Validade, faixa etária e qualidade</small></div></div>
        <div class="auth-feat"><?= icon('ticket') ?><div><b>Rifas consolidadas</b><small>Prestação de contas automática</small></div></div>
        <div class="auth-feat"><?= icon('trophy') ?><div><b>Ranking configurável</b><small>Regras e metas definidas pela direção</small></div></div>
        <div class="auth-feat"><?= icon('home') ?><div><b>Entrega das cestas</b><small>Famílias, integrantes e histórico</small></div></div>
      </div>
    </div>
    <small style="color:rgba(255,255,255,.5)">© <?= date('Y') ?> <?= e(Settings::get('escola_nome')) ?> · Projeto Natal Solidário</small>
  </section>
  <section class="auth-panel">
    <div class="auth-card">
      <div class="auth-brand"><div class="brand-mark"><?= icon('gift') ?></div><div><b><?= e($eventoNome) ?></b><small>Sistema de Gerenciamento</small></div></div>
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
