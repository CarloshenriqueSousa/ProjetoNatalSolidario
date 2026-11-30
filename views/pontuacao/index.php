<?php $edit = Auth::can('pontuacao', 'editar'); $top = array_slice($ranking, 0, 3); $maxPts = max(1, ...array_map(fn($r) => abs($r['pontos']), $ranking ?: [['pontos' => 1]])); ?>
<div class="page-head">
  <div><div class="eyebrow"><?= icon('lock', 'icon-sm') ?> Exclusivo da direção</div><h1>Pontuação & Ranking</h1><p>Turmas e Responsáveis de Coleta não visualizam esta área.</p></div>
  <div class="page-actions">
    <?php if (Auth::can('relatorios')): ?><a class="btn btn-secondary" href="<?= url('relatorios/exportar', ['tipo' => 'pontuacao', 'formato' => 'pdf', 'ordem' => $ordem]) ?>"><?= icon('download') ?> PDF</a><?php endif; ?>
    <a class="btn btn-secondary" href="<?= url('pontuacao/regras') ?>"><?= icon('sliders') ?> Regras e metas</a>
    <?php if ($edit): ?><button type="button" class="btn btn-primary" data-open="#modal-ajuste"><?= icon('plus') ?> Bônus / penalidade</button><?php endif; ?>
  </div>
</div>

<div class="segmented mb-3">
  <?php foreach (PontuacaoController::ORDENS as $k => $l): ?><a href="<?= url('pontuacao', ['ordem' => $k]) ?>" class="<?= $ordem === $k ? 'active' : '' ?>"><?= e($l) ?></a><?php endforeach; ?>
</div>

<?php if (count($top) === 3): $ord = [$top[1], $top[0], $top[2]]; ?>
<div class="podium">
  <?php foreach ($ord as $r): $p = $r['posicao']; ?>
    <div class="podium-item p<?= $p ?>">
      <div class="medal"><?= $p ?>º</div>
      <h4><?= e($r['turma_nome']) ?></h4>
      <div class="pts"><?= num($r['pontos']) ?> <span class="muted" style="font-size:13px;font-weight:600">pts</span></div>
      <div class="small text-2 mt-1"><?= num($r['itens']) ?> itens · <?= num($r['vendidas']) ?> rifas · <?= money($r['arrecadado']) ?></div>
      <?php if ($r['metas']): ?><div class="mt-1"><?= badge(count($r['metas']) . ' meta(s) batida(s)', 'success') ?></div><?php endif; ?>
    </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="card mb-3">
  <div class="card-head"><div><h3>Classificação geral</h3><p>Ordenado por: <?= e(PontuacaoController::ORDENS[$ordem]) ?></p></div></div>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th style="width:56px">#</th><th>Turma</th><th style="min-width:200px">Pontuação</th><th class="num">Itens doados</th><th class="num">Rifas vendidas</th><th class="num">% vendas</th><th class="num">Arrecadado</th><th class="num">No prazo / atrasos</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($ranking as $r): ?>
        <tr>
          <td><span class="rank-pos <?= $r['posicao'] <= 3 ? 'r' . $r['posicao'] : '' ?>"><?= $r['posicao'] ?></span></td>
          <td><div class="cell-title"><?= e($r['turma_nome']) ?></div><?php if ($r['metas']): ?><div class="cell-sub pos"><?= icon('target', 'icon-sm') ?> <?= e(implode(' · ', $r['metas'])) ?></div><?php endif; ?></td>
          <td><div class="row"><b style="min-width:56px"><?= num($r['pontos']) ?></b><div class="progress sm" style="flex:1"><span style="width:<?= max(0, $r['pontos']) / $maxPts * 100 ?>%;background:var(--gold)"></span></div></div></td>
          <td class="num"><?= num($r['itens']) ?></td><td class="num"><?= num($r['vendidas']) ?></td><td class="num"><?= pct($r['percentual']) ?></td><td class="num"><?= money($r['arrecadado']) ?></td>
          <td class="num"><span class="pos"><?= $r['no_prazo'] ?></span> / <span class="<?= $r['atrasados'] ? 'neg' : 'muted' ?>"><?= $r['atrasados'] ?></span></td>
          <td class="actions"><button type="button" class="btn btn-ghost btn-xs" data-open="#det-<?= $r['turma_id'] ?>">Detalhar</button></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="grid grid-2">
  <div class="card">
    <div class="card-head"><div><h3>Comparativo atual</h3><p>Pontos por turma</p></div></div>
    <div class="card-body"><div class="chart" data-chart="hbar" data-config="<?= chart_config(['items' => array_map(fn($r) => ['label' => $r['posicao'] . 'º · ' . $r['turma_nome'], 'value' => max(0, $r['pontos']), 'color' => $r['posicao'] === 1 ? '#c99712' : '#7457e0'], $ranking)]) ?>"></div></div>
  </div>
  <div class="card">
    <div class="card-head"><div><h3>Bônus e penalidades manuais</h3><p>Ajustes pontuais aplicados pela direção</p></div></div>
    <?php if ($ajustes): ?><ul class="list"><?php foreach ($ajustes as $a): ?>
      <li class="list-item"><span class="li-icon" style="background:var(--<?= $a['pontos'] > 0 ? 'success' : 'danger' ?>-soft);color:var(--<?= $a['pontos'] > 0 ? 'success' : 'danger' ?>-ink)"><?= icon($a['pontos'] > 0 ? 'arrow-up' : 'arrow-down') ?></span>
        <div class="li-main"><div class="li-title"><?= e($a['turma_nome']) ?> · <?= ($a['pontos'] > 0 ? '+' : '') . num($a['pontos'], 1) ?> pts</div><div class="li-sub"><?= e($a['motivo']) ?> · <?= e($a['usuario_nome'] ?? '') ?> · <?= br_date($a['criado_em']) ?></div></div>
        <?php if ($edit): ?><form method="post" action="<?= url('pontuacao/excluir-ajuste') ?>" data-confirm="Remover este ajuste?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $a['id'] ?>"><button class="btn btn-ghost btn-icon btn-sm"><?= icon('trash') ?></button></form><?php endif; ?></li>
    <?php endforeach; ?></ul><?php else: ?><?= empty_state('Nenhum ajuste manual', '', 'star') ?><?php endif; ?>
  </div>
</div>

<?php if (count($evo['series'])): ?>
<div class="card mt-3">
  <div class="card-head"><div><h3>Evolução da pontuação</h3><p>Últimos 30 dias · top 5</p></div>
    <div class="legend"><?php foreach ($evo['series'] as $s): ?><span><i style="background:<?= $s['color'] ?>"></i><?= e($s['name']) ?></span><?php endforeach; ?></div></div>
  <div class="card-body"><div class="chart" data-chart="line" data-height="240" data-config="<?= chart_config($evo + ['area' => false]) ?>"></div></div>
</div>
<?php endif; ?>

<?php foreach ($ranking as $r): ?>
<dialog class="modal" id="det-<?= $r['turma_id'] ?>">
  <div class="modal-head"><div><h3><?= $r['posicao'] ?>º · <?= e($r['turma_nome']) ?></h3><p>Composição da pontuação</p></div><button type="button" class="btn btn-ghost btn-icon btn-sm" data-close aria-label="Fechar"><?= icon('x') ?></button></div>
  <div class="modal-body">
    <table class="table table-compact"><thead><tr><th>Critério</th><th class="num">Base</th><th class="num">Pontos</th></tr></thead><tbody>
      <?php foreach ($r['detalhes'] as $d): ?><tr><td><?= e($d['nome']) ?></td><td class="num muted"><?= $d['base'] === null ? '—' : num($d['base'], 1) ?></td><td class="num strong <?= $d['pontos'] < 0 ? 'neg' : 'pos' ?>"><?= ($d['pontos'] > 0 ? '+' : '') . num($d['pontos'], 1) ?></td></tr><?php endforeach; ?>
      <?php if (!$r['detalhes']): ?><tr><td colspan="3" class="muted center">Nenhum ponto ainda.</td></tr><?php endif; ?>
    </tbody><tfoot><tr><td colspan="2">Total</td><td class="num"><?= num($r['pontos'], 1) ?></td></tr></tfoot></table>
  </div>
</dialog>
<?php endforeach; ?>

<?php if ($edit): ?>
<dialog class="modal" id="modal-ajuste"><form method="post" action="<?= url('pontuacao/ajuste') ?>"><?= csrf_field() ?>
  <div class="modal-head"><div><h3>Bônus ou penalidade</h3><p>Use valores negativos para penalidades.</p></div><button type="button" class="btn btn-ghost btn-icon btn-sm" data-close aria-label="Fechar"><?= icon('x') ?></button></div>
  <div class="modal-body form-grid">
    <div class="field col-8"><label class="req">Turma</label><select name="turma_id" required><option value="">Selecione…</option><?php foreach ($turmas as $t): ?><option value="<?= $t['id'] ?>"><?= e($t['nome']) ?></option><?php endforeach; ?></select></div>
    <div class="field col-4"><label class="req">Pontos</label><input type="number" step="0.5" name="pontos" required placeholder="Ex.: 25 ou -10"></div>
    <div class="field col-12"><label class="req">Motivo</label><input type="text" name="motivo" required></div>
  </div>
  <div class="modal-foot"><button type="button" class="btn btn-secondary" data-close>Cancelar</button><button class="btn btn-primary"><?= icon('check') ?> Aplicar</button></div></form></dialog>
<?php endif; ?>
