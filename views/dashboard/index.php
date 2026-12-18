<?php
$u = Auth::user();
$hora = (int) date('H');
$saud = $hora < 12 ? 'Bom dia' : ($hora < 18 ? 'Boa tarde' : 'Boa noite');
$evoVals = array_column($evolucao, 'value');
$w = fn(string $k): bool => !empty($widgets[$k]['visivel']);
?>
<div class="welcome">
  <div style="flex:1">
    <h2><?= $saud ?>, <?= e(explode(' ', $u['nome'])[0]) ?> 👋</h2>
    <p>Visão geral do <?= e(Settings::get('evento_nome')) ?> <?= e(Settings::get('evento_ano')) ?> — dados atualizados em tempo real a partir de todos os módulos.</p>
  </div>
  <div class="page-actions">
    <?php if (Auth::can('estoque', 'editar')): ?><a class="btn btn-primary" href="<?= url('estoque/novo') ?>"><?= icon('plus') ?> Registrar doação</a><?php endif; ?>
    <?php if (Auth::can('relatorios')): ?><a class="btn btn-secondary" href="<?= url('relatorios') ?>"><?= icon('file') ?> Relatórios</a><?php endif; ?>
    <button class="btn btn-secondary" data-open="#modal-painel"><?= icon('sliders') ?> Personalizar painel</button>
  </div>
</div>

<?php if ($w('kpis')): ?>
<div class="kpis">
  <?= kpi('Itens arrecadados', num($produtos['doado']), 'gift', '', num($produtos['lotes']) . ' lotes · ' . $turmasAtivas . ' turmas', $evoVals) ?>
  <?= kpi('Estoque atual', num($produtos['estoque']), 'box', 'info', num($produtos['doado'] - $produtos['estoque']) . ' já destinados') ?>
  <?php if (isset($fin)): ?>
    <?= kpi('Saldo financeiro', money($fin['saldo']), 'wallet', 'success', money($fin['entradas']) . ' em entradas') ?>
  <?php endif; ?>
  <?php if (isset($rifas)): ?>
    <?= kpi('Rifas vendidas', num($rifas['vendidas']), 'ticket', 'violet', pct($rifas['percentual']) . ' de ' . num($rifas['entregues']) . ' entregues') ?>
  <?php endif; ?>
  <?php if (isset($familias)): ?>
    <?= kpi('Famílias atendidas', num($familias['entregues']) . '<span class="muted" style="font-size:16px"> / ' . num($familias['total']) . '</span>', 'home', 'teal', num(max(0, $familias['destinadas'] - $familias['cestas_entregues'])) . ' cestas com as escolas') ?>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($w('alertas') && isset($atencao)) require __DIR__ . '/../rifas/_aviso_diferenca.php'; ?>
<?php if ($w('alertas') && (!empty($atencao) || $produtos['vencidos'])): ?>
<div class="grid grid-3 mb-3" style="gap:12px">
  <?php if (!empty($atencao)): $natr = count(array_filter($atencao, fn($l) => $l['status'] === 'atrasado')); ?>
    <a class="alert alert-<?= $natr ? 'danger' : 'warning' ?>" href="<?= url('rifas') ?>"><?= icon('alert') ?><div><b><?= count($atencao) ?> lote(s) de rifas precisam de atenção</b><span class="small"><?= $natr ?> atrasado(s) · <?= count($atencao) - $natr ?> com pendência</span></div></a>
  <?php endif; ?>
  <?php if ($produtos['vencidos']): ?>
    <a class="alert alert-warning" href="<?= url('estoque', ['validade' => 'vencido']) ?>"><?= icon('calendar') ?><div><b><?= $produtos['vencidos'] ?> cesta(s) básica(s) vencida(s) em estoque</b><span class="small">Revisar e registrar saída</span></div></a>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($w('metas') && !empty($metas)): ?>
<div class="card mb-3">
  <div class="card-head"><div><h3>Metas do evento</h3><p>Progresso calculado automaticamente</p></div><a href="<?= url('metas') ?>" class="btn btn-ghost btn-sm">Ver todas <?= icon('arrow-right') ?></a></div>
  <div class="card-body metas-strip">
    <?php foreach (array_slice($metas, 0, 6) as $m): ?>
      <div class="meta-mini"><div class="row-between small"><b><?= e($m['nome']) ?></b><?= $m['atingida'] ? badge('Alcançada', 'success') : '<span class="text-2">' . pct($m['percentual'], 0) . '</span>' ?></div>
        <div class="progress sm mt-1 <?= $m['atingida'] ? 'success' : '' ?>"><span style="width:<?= $m['percentual'] ?>%"></span></div>
        <div class="xs muted mt-1"><?= Meta::formatar($m, $m['atual']) ?> de <?= Meta::formatar($m, $m['alvo']) ?></div></div>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>

<div class="dash-grid">
  <?php if ($w('evolucao')): ?>
  <div class="card span-2">
    <div class="card-head"><div><h3>Evolução das doações</h3><p>Itens registrados por dia — últimos 14 dias</p></div>
      <span class="badge badge-success badge-plain"><?= icon('trending', 'icon-sm') ?> <?= num(array_sum($evoVals)) ?> no período</span></div>
    <div class="card-body"><div class="chart" data-chart="line" data-height="250" data-config="<?= chart_config(['labels' => array_column($evolucao, 'label'), 'series' => [['name' => 'Itens', 'values' => $evoVals]]]) ?>"></div></div>
  </div>
  <?php endif; ?>
  <?php if ($w('categorias')): ?>
  <div class="card">
    <div class="card-head"><div><h3>Produtos por categoria</h3><p>Total arrecadado</p></div></div>
    <div class="card-body"><div class="chart" data-chart="donut" data-config="<?= chart_config(['centerLabel' => 'itens', 'items' => array_values(array_map(fn($c) => ['label' => $c['label'], 'value' => $c['doado'], 'color' => $c['color']], $categorias))]) ?>"></div></div>
  </div>
  <?php endif; ?>
  <?php if ($w('porturma')): ?>
  <div class="card span-2">
    <div class="card-head"><div><h3>Arrecadação por turma</h3><p>Itens doados por categoria</p></div>
      <div class="legend"><?php foreach (Produto::categorias() as $k => $c): ?><span><i style="background:<?= $c[2] ?>"></i><?= e($c[0]) ?></span><?php endforeach; ?></div></div>
    <div class="card-body">
      <div class="chart" data-chart="bar" data-height="270" data-config="<?= chart_config([
          'stacked' => true,
          'labels' => array_column($porTurma, 'nome'),
          'series' => array_values(array_map(fn($k, $c) => ['name' => $c[0], 'color' => $c[2], 'values' => array_map(fn($t) => $t['cats'][$k], $porTurma)], array_keys(Produto::categorias()), Produto::categorias())),
      ]) ?>"></div>
    </div>
  </div>
  <?php endif; ?>
  <?php if (isset($ranking) && $w('ranking')): ?>
  <div class="card">
    <div class="card-head"><div><h3>Ranking das turmas</h3><p>Visível apenas para a direção</p></div><a href="<?= url('pontuacao') ?>" class="btn btn-ghost btn-sm">Ver tudo <?= icon('arrow-right') ?></a></div>
    <ul class="list">
      <?php foreach ($ranking as $r): ?>
        <li class="list-item">
          <span class="rank-pos <?= $r['posicao'] <= 3 ? 'r' . $r['posicao'] : '' ?>"><?= $r['posicao'] ?></span>
          <div class="li-main"><div class="li-title"><?= e($r['turma_nome']) ?></div><div class="li-sub"><?= num($r['itens']) ?> itens · <?= num($r['vendidas']) ?> rifas</div></div>
          <b><?= num($r['pontos'], 0) ?> <span class="muted xs">pts</span></b>
        </li>
      <?php endforeach; ?>
    </ul>
  </div>
  <?php endif; ?>
  <?php if ($w('estoque')): ?>
  <div class="card">
    <div class="card-head"><div><h3>Estoque por categoria</h3><p>Arrecadado × disponível em estoque</p></div>
      <div class="legend"><span><i style="background:#94a3b8"></i>Arrecadado</span><span><i style="background:#2f6fe4"></i>Em estoque</span></div></div>
    <div class="card-body"><?php $cv = $categorias; ?>
      <div class="chart" data-chart="bar" data-height="230" data-config="<?= chart_config(['labels' => array_values(array_column($cv, 'label')), 'series' => [['name' => 'Arrecadado', 'color' => '#94a3b8', 'values' => array_values(array_column($cv, 'doado'))], ['name' => 'Em estoque', 'color' => '#2f6fe4', 'values' => array_values(array_column($cv, 'estoque'))]]]) ?>"></div>
    </div>
  </div>
  <?php endif; ?>
  <?php if (isset($evoPontos) && $w('pontos')): ?>
  <div class="card">
    <div class="card-head"><div><h3>Evolução da pontuação</h3><p>Top 5 turmas · registrada diariamente</p></div>
      <div class="legend"><?php foreach ($evoPontos['series'] as $s): ?><span><i style="background:<?= $s['color'] ?>"></i><?= e($s['name']) ?></span><?php endforeach; ?></div></div>
    <div class="card-body">
      <?php if (count($evoPontos['series'])): ?><div class="chart" data-chart="line" data-height="230" data-config="<?= chart_config($evoPontos + ['area' => false]) ?>"></div>
      <?php else: ?><?= empty_state('Sem histórico ainda', 'A pontuação passa a ser registrada a cada dia de uso.', 'trending') ?><?php endif; ?>
    </div>
  </div>
  <?php endif; ?>
  <?php if (isset($fin) && $w('fluxo')): ?>
  <div class="card">
    <div class="card-head"><div><h3>Fluxo financeiro</h3><p>Entradas × saídas (14 dias)</p></div><a href="<?= url('financeiro') ?>" class="btn btn-ghost btn-sm"><?= icon('arrow-right') ?></a></div>
    <div class="card-body">
      <div class="chart" data-chart="bar" data-format="money" data-height="200" data-config="<?= chart_config(['labels' => array_column($fluxo, 'label'), 'series' => [['name' => 'Entradas', 'color' => '#0f9d6b', 'values' => array_column($fluxo, 'entrada')], ['name' => 'Saídas', 'color' => '#dc2f45', 'values' => array_column($fluxo, 'saida')]]]) ?>"></div>
      <dl class="dl mt-2">
        <dt>Prêmios às turmas</dt><dd><?= money($fin['premios']) ?></dd>
        <dt>Saldo da escola</dt><dd class="<?= $fin['saldo'] < 0 ? 'neg' : 'pos' ?>"><?= money($fin['saldo']) ?></dd>
      </dl>
    </div>
  </div>
  <?php endif; ?>

  <?php if ($w('vencimento')): ?>
  <div class="card">
    <div class="card-head"><div><h3>Cestas básicas a vencer</h3><p>Até <?= Settings::int('validade_alerta_dias') ?> dias · em estoque</p></div><span class="badge badge-warning"><?= count($proximos) ?></span></div>
    <?php if ($proximos): ?>
      <ul class="list">
        <?php foreach (array_slice($proximos, 0, 6) as $p): ?>
          <li class="list-item">
            <span class="li-icon"><?= icon(Produto::categorias(true)[$p['categoria']][1]) ?></span>
            <div class="li-main"><div class="li-title"><?= e($p['descricao']) ?></div><div class="li-sub"><?= e($p['turma_nome']) ?> · <?= num($p['quantidade']) ?> un.</div></div>
            <?= Produto::validadeBadge($p['validade']) ?>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php else: ?>
      <?= empty_state('Nada próximo do vencimento', 'Todas as cestas básicas estão dentro da validade.', 'check-circle') ?>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <?php if (isset($rifas) && $w('rifas')): ?>
  <div class="card">
    <div class="card-head"><div><h3>Rifas</h3><p>Controle consolidado por lote</p></div><a href="<?= url('rifas') ?>" class="btn btn-ghost btn-sm"><?= icon('arrow-right') ?></a></div>
    <div class="card-body">
      <div class="row-between small"><span class="text-2">Vendidas</span><b><?= pct($rifas['percentual']) ?></b></div>
      <div class="progress mt-1 mb-2"><span style="width:<?= min(100, $rifas['percentual']) ?>%"></span></div>
      <dl class="dl">
        <dt>Lotes ativos</dt><dd><?= num($rifas['lotes']) ?></dd>
        <dt>Valor esperado</dt><dd><?= money($rifas['esperado']) ?></dd>
        <dt>Valor recebido</dt><dd class="pos"><?= money($rifas['arrecadado']) ?></dd>
        <dt>Valor pendente</dt><dd class="<?= $rifas['pendente'] > 0 ? 'neg' : '' ?>"><?= money($rifas['pendente']) ?></dd>
        <dt>Com as turmas</dt><dd><?= $rifas['com_turma'] ?> <?php if ($rifas['atrasados']): ?><span class="badge badge-danger"><?= $rifas['atrasados'] ?> atraso</span><?php endif; ?></dd>
      </dl>
    </div>
  </div>
  <?php endif; ?>

  <?php if (isset($atividade) && $w('atividade')): ?>
  <div class="card">
    <div class="card-head"><div><h3>Atividade recente</h3><p>Últimas ações no sistema</p></div><a href="<?= url('auditoria') ?>" class="btn btn-ghost btn-sm"><?= icon('arrow-right') ?></a></div>
    <div class="card-body">
      <ul class="timeline">
        <?php foreach ($atividade as $a): ?>
          <li><span class="tl-dot"></span><div class="tl-title"><?= e(ucfirst(str_replace('_', ' ', $a['acao']))) ?> <span class="tag"><?= e($a['modulo']) ?></span></div>
            <div class="tl-meta"><?= e($a['usuario_nome'] ?? 'Sistema') ?> · <?= br_datetime($a['criado_em']) ?></div></li>
        <?php endforeach; ?>
      </ul>
    </div>
  </div>
  <?php endif; ?>
</div>

<?php if (!array_filter(array_column($widgets, 'visivel'))): ?>
  <div class="card mt-3"><?= empty_state('Seu painel está vazio', 'Escolha em "Personalizar painel" o que deve aparecer aqui.', 'sliders') ?></div>
<?php endif; ?>

<dialog class="modal" id="modal-painel"><form method="post" action="<?= url('dashboard/personalizar') ?>"><?= csrf_field() ?>
  <div class="modal-head"><div><h3>Personalizar painel</h3><p>Deixe na página principal só o que interessa a você.</p></div><button class="btn btn-ghost btn-icon btn-sm" data-close><?= icon('x') ?></button></div>
  <div class="modal-body"><div class="widget-list">
    <?php foreach ($widgets as $k => $wg): ?><label class="check"><input type="checkbox" name="widgets[]" value="<?= $k ?>" <?= checked($wg['visivel']) ?>> <span><?= e($wg['label']) ?></span></label><?php endforeach; ?>
  </div></div>
  <div class="modal-foot"><button class="btn btn-ghost" name="restaurar" value="1" data-no-loading>Mostrar tudo</button><button class="btn btn-primary"><?= icon('check') ?> Salvar</button></div></form></dialog>
