<?php $edit = Auth::can('metas', 'editar');
$vazio = ['id' => '', 'nome' => '', 'tipo' => 'dinheiro', 'categoria' => '', 'turma_id' => '', 'alvo' => '', 'valor_manual' => '', 'publico' => 'todos', 'ativo' => 1];
$vazioFill = $vazio + ['publico_perfis[]' => [], 'publico_turmas[]' => []]; ?>
<div class="page-head">
  <div><div class="eyebrow"><?= icon('target', 'icon-sm') ?> Objetivos do evento</div><h1>Metas</h1>
    <p>Metas de dinheiro, doações, patrocinadores e outras. Quando uma meta é alcançada, todos que podem vê-la recebem uma notificação.</p></div>
  <?php if ($edit): ?><div class="page-actions"><button class="btn btn-primary" data-open="#modal-meta-evento" data-fill='<?= e(json_encode($vazioFill)) ?>'><?= icon('plus') ?> Nova meta</button></div><?php endif; ?>
</div>

<?php if (!$metas): ?>
  <div class="card"><?= empty_state('Nenhuma meta por aqui', $edit ? 'Crie a primeira meta do evento: arrecadação, doações, patrocinadores…' : 'Quando a direção publicar metas para você, elas aparecem aqui.', 'target') ?></div>
<?php else: ?>
<div class="grid grid-3">
  <?php foreach ($metas as $m): $tipo = Meta::TIPOS[$m['tipo']] ?? [$m['tipo']]; ?>
  <div class="card meta-card <?= $m['ativo'] ? '' : 'is-off' ?>"><div class="card-body">
    <div class="row-between" style="align-items:flex-start;gap:8px">
      <div><h3 style="font-size:15px"><?= e($m['nome']) ?></h3>
        <p class="xs muted mt-1"><?= e($tipo[0]) ?><?= $m['categoria'] ? ' · ' . e(Produto::catLabel($m['categoria'])) : '' ?><?= $m['turma_nome'] ? ' · ' . e($m['turma_nome']) : '' ?></p></div>
      <?= $m['atingida'] ? badge('Alcançada', 'success') : ($m['ativo'] ? badge('Em andamento', 'info') : badge('Desativada', 'muted')) ?>
    </div>
    <div class="row-between mt-3 small"><b class="meta-valor"><?= Meta::formatar($m, $m['atual']) ?></b><span class="text-2">de <?= Meta::formatar($m, $m['alvo']) ?></span></div>
    <div class="progress mt-1 <?= $m['atingida'] ? 'success' : '' ?>"><span style="width:<?= $m['percentual'] ?>%"></span></div>
    <div class="row-between mt-1 xs muted"><span><?= pct($m['percentual'], 0) ?></span><?php if ($m['atingida_em']): ?><span>Alcançada em <?= br_datetime($m['atingida_em']) ?></span><?php endif; ?></div>
    <?php if ($edit): ?>
      <div class="row-between mt-2" style="border-top:1px solid var(--border);padding-top:10px">
        <span class="xs muted"><?= icon($m['publico'] === 'todos' ? 'users' : 'lock', 'icon-sm') ?> <?= $m['publico'] === 'todos' ? 'Visível para todos' : 'Público restrito' ?></span>
        <span><button class="btn btn-ghost btn-icon btn-sm" title="Editar" data-open="#modal-meta-evento" data-fill='<?= e(json_encode(array_intersect_key($m, $vazio) + ['publico_perfis[]' => json_decode((string) $m['publico_perfis'], true) ?: [], 'publico_turmas[]' => json_decode((string) $m['publico_turmas'], true) ?: []])) ?>'><?= icon('edit') ?></button>
          <form method="post" action="<?= url('metas/excluir') ?>" style="display:inline" data-confirm="Excluir esta meta e suas notificações?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $m['id'] ?>"><button class="btn btn-ghost btn-icon btn-sm" title="Excluir"><?= icon('trash') ?></button></form></span>
      </div>
    <?php endif; ?>
  </div></div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if ($edit): ?>
<dialog class="modal" id="modal-meta-evento"><form method="post" action="<?= url('metas/salvar') ?>" data-scope><?= csrf_field() ?><input type="hidden" name="id">
  <div class="modal-head"><div><h3>Meta</h3><p>O progresso é calculado sozinho a partir dos módulos (exceto na meta personalizada).</p></div><button class="btn btn-ghost btn-icon btn-sm" data-close><?= icon('x') ?></button></div>
  <div class="modal-body form-grid">
    <div class="field col-12"><label class="req">Nome da meta</label><input type="text" name="nome" maxlength="160" required placeholder="Ex.: Arrecadar R$ 5.000 para as cestas"></div>
    <div class="field col-8"><label class="req">O que será medido</label><select name="tipo"><?php foreach (Meta::TIPOS as $k => [$l]): ?><option value="<?= $k ?>"><?= e($l) ?></option><?php endforeach; ?></select></div>
    <div class="field col-4"><label class="req">Alvo</label><input type="text" name="alvo" inputmode="decimal" required placeholder="Ex.: 5000"></div>
    <div class="field col-6" data-show-when="tipo=doacoes"><label>Categoria</label><select name="categoria"><option value="">Todas</option><?php foreach (Produto::categorias() as $k => $c): ?><option value="<?= $k ?>"><?= e($c[0]) ?></option><?php endforeach; ?></select></div>
    <div class="field col-6" data-show-when="tipo=doacoes|rifas_vendidas"><label>Turma</label><select name="turma_id"><option value="">Evento todo</option><?php foreach ($turmas as $t): ?><option value="<?= $t['id'] ?>"><?= e($t['nome']) ?></option><?php endforeach; ?></select></div>
    <div class="field col-6" data-show-when="tipo=manual"><label>Progresso atual</label><input type="text" name="valor_manual" inputmode="decimal" placeholder="0"><span class="hint">Atualize sempre que avançar</span></div>
    <div class="field col-12"><label class="req">Quem vê esta meta</label><div class="choice-grid">
      <?php foreach (Meta::PUBLICOS as $k => $l): ?><label class="choice"><input type="radio" name="publico" value="<?= $k ?>"><span class="choice-body"><span class="ci"><?= icon($k === 'todos' ? 'users' : 'lock') ?></span><?= e($l) ?></span></label><?php endforeach; ?></div>
      <span class="hint">A direção e quem gerencia as metas sempre veem todas.</span></div>
    <div class="field col-6" data-show-when="publico=restrito"><label>Perfis</label><div class="stack" style="gap:6px">
      <?php foreach (Meta::PERFIS_PUBLICO as $k => $l): ?><label class="check small"><input type="checkbox" name="publico_perfis[]" value="<?= $k ?>"> <?= e($l) ?></label><?php endforeach; ?></div></div>
    <div class="field col-6" data-show-when="publico=restrito"><label>Turmas (salas)</label><div class="stack check-list" style="gap:6px">
      <?php foreach ($turmas as $t): ?><label class="check small"><input type="checkbox" name="publico_turmas[]" value="<?= $t['id'] ?>"> <?= e($t['nome']) ?></label><?php endforeach; ?></div></div>
    <label class="switch col-12"><input type="checkbox" name="ativo" value="1"><span class="track"></span> Meta ativa</label>
  </div>
  <div class="modal-foot"><button class="btn btn-secondary" data-close>Cancelar</button><button class="btn btn-primary"><?= icon('check') ?> Salvar</button></div></form></dialog>
<?php endif; ?>
