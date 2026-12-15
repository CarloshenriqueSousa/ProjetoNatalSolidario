<?php
$user = Auth::user();
if ($user) Meta::verificar();
$notifs = $user ? Meta::notificacoes() : [];
// Avisos ao vivo: turmas que devem valor das rifas (cada perfil de turma vê só a sua). Somem quando o pagamento é registrado.
$avisosRifa = $user && (Auth::isScoped() || Auth::can('rifas')) ? Rifa::turmasComDiferenca() : [];
$naoLidas = count(array_filter($notifs, fn($n) => !(int) $n['lida'])) + count($avisosRifa);
$logo = Settings::get('escola_logo');
$active = explode('/', $_GET['r'] ?? 'dashboard')[0] ?: 'dashboard';
$groups = [
    'Visão geral'   => ['dashboard', 'metas'],
    'Operação'      => ['estoque', 'rifas', 'familias'],
    'Gestão'        => ['turmas', 'financeiro', 'patrocinio', 'pontuacao', 'relatorios'],
    'Administração' => ['usuarios', 'configuracoes', 'auditoria'],
];
$labels = Auth::MODULES;
if (Auth::isScoped()) {
    $labels['estoque'][0] = 'Estoque da turma';
    $labels['rifas'][0] = 'Rifas da turma';
}
$counts = [];
if ($user && Auth::can('rifas') && !Auth::isScoped()) {
    $counts['rifas'] = (int) Database::value("SELECT COUNT(*) FROM lotes_rifas WHERE status IN ('atrasado','pendente')");
}
$natal = strtotime(date('Y') . '-12-24');
if ($natal < strtotime('today')) $natal = strtotime((date('Y') + 1) . '-12-24');
$diasNatal = (int) ceil(($natal - strtotime('today')) / 86400);
$eventoNome = Settings::get('evento_nome', 'Natal Solidário');
?><!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e(($title ?? 'Painel') . ' · ' . $eventoNome) ?></title>
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<?= favicon_tag() ?>
<link rel="stylesheet" href="<?= asset('css/app.css') ?>">
<?= theme_style() ?>
<script>try{var t=localStorage.getItem('ns-theme');if(t){document.documentElement.dataset.theme=t}else if(matchMedia('(prefers-color-scheme: dark)').matches){document.documentElement.dataset.theme='dark'}}catch(e){}</script>
</head>
<body>
<?php require __DIR__ . '/icons.php'; ?>
<div class="app">
  <aside class="sidebar" id="sidebar">
    <div class="brand">
      <?php if ($logo): ?><img class="brand-logo" src="<?= e(base_path() . $logo) ?>" alt="Logo da escola"><?php else: ?><div class="brand-mark"><?= icon('gift') ?></div><?php endif; ?>
      <div>
        <div class="brand-name"><?= e($eventoNome) ?></div>
        <div class="brand-sub"><?= e(Settings::get('escola_nome')) ?> · <?= e(Settings::get('evento_ano')) ?></div>
      </div>
    </div>
    <nav class="nav" aria-label="Menu principal">
      <?php foreach ($groups as $g => $mods):
          $visible = array_filter($mods, fn($m) => Auth::can($m));
          if (!$visible) continue; ?>
        <div class="nav-label"><?= e($g) ?></div>
        <?php foreach ($visible as $m): ?>
          <a class="nav-item <?= $active === $m ? 'active' : '' ?>" href="<?= url($m) ?>">
            <?= icon($labels[$m][1]) ?><span><?= e($labels[$m][0]) ?></span>
            <?php if (!empty($counts[$m])): ?><span class="nav-count" title="Pendências"><?= $counts[$m] ?></span><?php endif; ?>
          </a>
        <?php endforeach; ?>
      <?php endforeach; ?>
    </nav>
    <div class="sidebar-footer">
      <div class="event-card">
        <strong><?= icon('snow', 'icon-sm') ?> Contagem para o Natal</strong>
        <small><?= $diasNatal === 0 ? 'É hoje! Feliz Natal 🎄' : 'Faltam ' . $diasNatal . ' dia' . ($diasNatal > 1 ? 's' : '') . ' para a véspera' ?></small>
        <div class="countdown">
          <div><b><?= $diasNatal ?></b><span>dias</span></div>
          <div><b><?= (int) ceil($diasNatal / 7) ?></b><span>semanas</span></div>
        </div>
      </div>
    </div>
  </aside>
  <div class="overlay" data-close-nav></div>

  <div class="main">
    <header class="topbar">
      <button class="btn btn-ghost btn-icon menu-toggle" data-toggle-nav aria-label="Abrir menu"><?= icon('menu') ?></button>
      <div class="crumbs">
        <span class="hide-sm"><?= e($eventoNome) ?></span><span class="hide-sm"><?= icon('chevron-right', 'icon-sm') ?></span>
        <strong><?= e($title ?? 'Painel') ?></strong>
      </div>
      <div class="topbar-right">
        <div class="dropdown" data-dropdown>
          <button class="btn btn-ghost btn-icon notif-btn" data-dropdown-toggle aria-label="Notificações<?= $naoLidas ? " ($naoLidas não lidas)" : '' ?>" title="Notificações">
            <?= icon('bell') ?><?php if ($naoLidas): ?><span class="notif-dot"><?= $naoLidas > 9 ? '9+' : $naoLidas ?></span><?php endif; ?>
          </button>
          <div class="dropdown-menu notif-menu">
            <div class="dropdown-head row-between"><b>Notificações</b>
              <?php if ($naoLidas > count($avisosRifa)): ?><form method="post" action="<?= url('notificacoes/lidas') ?>"><?= csrf_field() ?><button type="submit" class="btn btn-ghost btn-xs" data-no-loading style="width:auto">Marcar como lidas</button></form><?php endif; ?></div>
            <div class="notif-list">
              <?php foreach ($avisosRifa as $a): ?>
                <a class="notif-item unread" href="<?= url('rifas', ['turma_id' => $a['turma_id']]) ?>"><?= icon('alert', 'icon-sm') ?><div><b><?= e($a['turma_nome']) ?>: faltam <?= money($a['falta']) ?> das rifas</b><small><?= $a['perdidas'] ? num($a['perdidas']) . ' rifa(s) perdida(s) · ' : '' ?>valor descontado da parte da sala até o pagamento</small></div></a>
              <?php endforeach; ?>
              <?php foreach ($notifs as $n): ?>
                <a class="notif-item <?= (int) $n['lida'] ? '' : 'unread' ?>" href="<?= url('metas') ?>"><?= icon('target', 'icon-sm') ?><div><b><?= e($n['titulo']) ?></b><small><?= e($n['mensagem']) ?> · <?= br_datetime($n['criado_em']) ?></small></div></a>
              <?php endforeach; ?>
              <?php if (!$notifs && !$avisosRifa): ?><p class="small muted" style="padding:10px">Nenhuma notificação por enquanto. Quando uma meta for alcançada, ela aparece aqui.</p><?php endif; ?>
            </div>
          </div>
        </div>
        <button class="btn btn-ghost btn-icon" data-theme-toggle aria-label="Alternar tema" title="Alternar tema claro/escuro">
          <svg class="icon theme-light"><use href="#i-moon"/></svg><svg class="icon theme-dark hide"><use href="#i-sun"/></svg>
        </button>
        <div class="dropdown" data-dropdown>
          <button class="user-chip" data-dropdown-toggle>
            <span class="avatar"><?= e(initials($user['nome'])) ?></span>
            <span class="meta"><b><?= e($user['nome']) ?></b><small><?= e(Auth::ROLES[$user['perfil']] ?? $user['perfil']) ?></small></span>
            <?= icon('chevron-down', 'icon-sm muted') ?>
          </button>
          <div class="dropdown-menu">
            <div class="dropdown-head">
              <b><?= e($user['nome']) ?></b>
              <small><?= e($user['email']) ?></small>
              <?php if ($user['turma_nome']): ?><div class="mt-1"><?= badge($user['turma_nome'], 'info') ?></div><?php endif; ?>
            </div>
            <a href="<?= url('perfil') ?>"><?= icon('key') ?> Alterar minha senha</a>
            <div class="sep"></div>
            <form method="post" action="<?= url('logout') ?>"><?= csrf_field() ?><button type="submit" data-no-loading><?= icon('logout') ?> Sair</button></form>
          </div>
        </div>
      </div>
    </header>

    <main class="content">
      <?= $content ?>
    </main>
  </div>
</div>

<div class="toasts" id="toasts">
  <?php foreach (flashes() as $f): ?>
    <div class="toast toast-<?= e($f['type']) ?>" data-autohide>
      <span class="ti"><?= icon($f['type'] === 'success' ? 'check' : ($f['type'] === 'error' ? 'alert' : 'info'), 'icon-sm') ?></span>
      <div><?= e($f['message']) ?></div>
      <button class="close" aria-label="Fechar"><?= icon('x', 'icon-sm') ?></button>
    </div>
  <?php endforeach; ?>
</div>
<div class="chart-tip" id="chart-tip"></div>
<script src="<?= asset('js/charts.js') ?>"></script>
<script src="<?= asset('js/app.js') ?>"></script>
</body>
</html>
