<?php $edit = Auth::can('turmas', 'editar'); ?>
<?php $editarCorIlha = Auth::canManageIslandColor(); ?>
<div class="page-head">
  <div><div class="eyebrow"><?= icon('school', 'icon-sm') ?> Estrutura</div><h1>Turmas</h1><p>Turmas participantes, responsáveis de coleta e desempenho na arrecadação.</p></div>
  <?php if ($edit): ?><div class="page-actions"><button class="btn btn-primary" data-open="#modal-turma" data-fill='{"id":"","nome":"","serie":"","curso":"","turno":"","lider_nome":"","lider_contato":"","ilha_de":"","ilha":"","ilha_cor":"#35874a","ilha_cor_original":"#35874a","vinculadas[]":[]}'><?= icon('plus') ?> Nova turma</button></div><?php endif; ?>
</div>

<div class="card">
  <div class="table-toolbar">
    <div class="input-icon search"><?= icon('search') ?><input type="search" placeholder="Buscar turma, curso ou líder…" data-table-search="#tbl-turmas"></div>
    <span class="muted small"><?= count($turmas) ?> turma(s)</span>
  </div>
  <?php if ($turmas): ?>
  <div class="table-wrap">
    <table class="table" id="tbl-turmas" data-sortable>
      <thead><tr>
        <th data-sort>Turma</th><th data-sort>Líder</th><th data-sort="num" class="num">Lotes</th><th data-sort="num">Itens arrecadados</th>
        <th data-sort="num" class="num" title="Unidades em lotes contabilizados que ainda estão na escola">Estoque (lotes)</th><th data-sort="num" class="num">Rifas</th><th>Resp. coleta</th><th>Status</th><th></th>
      </tr></thead>
      <tbody>
      <?php $terceiros = array_values(array_filter($turmas, fn($x) => TurmasController::terceiroAno($x))); usort($terceiros, fn($a, $b) => [$a['ilha'] === null, (int) $a['ilha'], $a['nome']] <=> [$b['ilha'] === null, (int) $b['ilha'], $b['nome']]); $porId = array_column($turmas, null, 'id'); ?>
      <?php foreach ($turmas as $t): ?>
        <tr>
          <td><a href="<?= url('turmas/ver', ['id' => $t['id']]) ?>" class="cell-title"><?= e($t['nome']) ?></a>
            <div class="cell-sub"><?= e(implode(' · ', array_filter([$t['curso'], $t['turno']]))) ?: '—' ?></div>
            <?php if ($t['ilha']): ?><span class="tag mono">Ilha <?= (int) $t['ilha'] ?></span><?php endif; ?>
            <?php if (!empty($t['vinculada_a']) && isset($porId[$t['vinculada_a']])): $m = $porId[$t['vinculada_a']]; ?><span class="tag"><?= $m['ilha'] ? 'Ilha ' . (int) $m['ilha'] . ' · ' : '' ?>integrante de <?= e($m['nome']) ?></span><?php endif; ?>
            <?php if (!empty($vinc[$t['id']]['turmas'])): $v = $vinc[$t['id']]; ?><div class="cell-sub"><?= count($v['turmas']) ?> turma(s) vinculada(s): <?= num($v['itens']) ?> itens · <?= num($v['rifas_vendidas']) ?> rifas vendidas</div><?php endif; ?></td>
          <td><?= e($t['lider_nome'] ?: '—') ?><div class="cell-sub"><?= e($t['lider_contato']) ?></div></td>
          <td class="num"><?= num($t['lotes']) ?></td>
          <td data-value="<?= $t['doado'] ?>" style="min-width:180px">
            <div class="row-between small"><b><?= num($t['doado']) ?></b></div>
            <div class="progress sm mt-1"><span style="width:<?= round($t['doado'] / $max * 100) ?>%"></span></div>
          </td>
          <td class="num"><?= num($t['estoque']) ?></td>
          <td class="num" data-value="<?= $t['rifas_vendidas'] ?>"><?= num($t['rifas_vendidas']) ?><span class="muted"> / <?= num($t['rifas_entregues']) ?></span></td>
          <td><?= $t['responsaveis'] ? badge($t['responsaveis'] . ' vinculado(s)', 'success') : badge('Sem responsável', 'warning') ?></td>
          <td><?= $t['ativo'] ? badge('Ativa', 'success') : badge('Inativa', 'muted') ?></td>
          <td class="actions">
            <a class="btn btn-ghost btn-icon btn-sm" href="<?= url('turmas/ver', ['id' => $t['id']]) ?>" title="Detalhes"><?= icon('eye') ?></a>
            <?php if ($edit): ?>
              <button class="btn btn-ghost btn-icon btn-sm" title="Editar" data-open="#modal-turma" data-fill='<?= e(json_encode(array_intersect_key($t, array_flip(['id', 'nome', 'serie', 'curso', 'turno', 'lider_nome', 'lider_contato', 'ilha'])) + ['ilha_cor' => $corT = TurmasController::corIlha($t['ilha'], $t['ilha_cor'] ?? null) ?? '#35874a', 'ilha_cor_original' => $corT] + ['ilha_de' => $t['vinculada_a'] ?? ''] + ['vinculadas[]' => array_column($vinc[$t['id']]['turmas'] ?? [], 'id')])) ?>'><?= icon('edit') ?></button>
              <form method="post" action="<?= url('turmas/status') ?>" style="display:inline" data-confirm="<?= $t['ativo'] ? 'Desativar esta turma? Os dados serão mantidos.' : 'Reativar esta turma?' ?>">
                <?= csrf_field() ?><input type="hidden" name="id" value="<?= $t['id'] ?>">
                <button class="btn btn-ghost btn-icon btn-sm" title="<?= $t['ativo'] ? 'Desativar' : 'Reativar' ?>"><?= icon($t['ativo'] ? 'ban' : 'refresh') ?></button>
              </form>
            <?php endif; ?>
            <?php if ($editarCorIlha && TurmasController::terceiroAno($t)): ?>
              <button class="btn btn-ghost btn-icon btn-sm" title="Alterar cor da <?= $t['ilha'] ? 'Ilha ' . (int) $t['ilha'] : 'ilha' ?>" data-open="#modal-cor-ilha" data-fill='<?= e(json_encode(['id' => $t['id'], 'ilha_cor' => TurmasController::corIlha($t['ilha'], $t['ilha_cor']) ?? '#35874a'])) ?>' style="color:<?= e(TurmasController::corIlha($t['ilha'], $t['ilha_cor']) ?? '#35874a') ?>"><?= icon('edit') ?></button>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php else: ?>
    <?= empty_state('Nenhuma turma cadastrada', 'Cadastre as turmas participantes para começar a registrar doações e rifas.', 'school') ?>
  <?php endif; ?>
</div>

<?php if ($edit): ?>
<dialog class="modal" id="modal-turma">
  <form method="post" action="<?= url('turmas/salvar') ?>">
    <?= csrf_field() ?><input type="hidden" name="id">
    <div class="modal-head"><div><h3>Turma</h3><p>Dados da turma participante.</p></div><button class="btn btn-ghost btn-icon btn-sm" data-close><?= icon('x') ?></button></div>
    <div class="modal-body form-grid">
      <div class="field col-12"><label class="req">Nome da turma</label><input type="text" name="nome" placeholder="Ex.: 3º Ano A" required></div>
      <div class="field col-4"><label>Série</label><select name="serie"><option value="">—</option><option>1º ano</option><option>2º ano</option><option>3º ano</option></select></div>
      <div class="field col-4"><label>Curso</label><input type="text" name="curso" placeholder="Ex.: Informática"></div>
      <div class="field col-4"><label>Turno</label><select name="turno"><option value="">—</option><option>Manhã</option><option>Tarde</option><option>Noite</option><option>Integral</option></select></div>
      <div class="field col-6"><label>Líder da turma</label><input type="text" name="lider_nome"></div>
      <div class="field col-6"><label>Contato do líder</label><input type="text" name="lider_contato" placeholder="Telefone ou e-mail"></div>
      <div class="field col-4" data-show-when="serie=3º ano"><label>Número da ilha</label><input type="number" name="ilha" min="1" placeholder="Ex.: 1"><span class="hint">Famílias desta ilha: i1-001, i1-002…</span></div>
      <?php if ($editarCorIlha): ?><div class="field col-4" data-show-when="serie=3º ano"><label>Cor da ilha</label><input type="color" name="ilha_cor" value="#35874a"><input type="hidden" name="ilha_cor_original" value="#35874a"><span class="hint">Usada nas pulseiras e fichas. Sem escolher, cada ilha ganha uma cor automática pelo número.</span></div><?php endif; ?>
      <div class="field col-8" data-show-when="serie=3º ano"><label>Turmas integrantes desta ilha (1º e 2º ano)</label>
        <div class="row" style="flex-wrap:wrap;gap:6px 16px"><?php foreach ($turmas as $o): if (TurmasController::terceiroAno($o)) continue; ?><label class="check small"><input type="checkbox" name="vinculadas[]" value="<?= $o['id'] ?>"> <?= e($o['nome']) ?></label><?php endforeach; ?></div>
        <span class="hint">Marque quantas turmas de 1º e 2º ano quiser. Também dá para escolher a ilha no cadastro de cada turma de 1º/2º ano.</span></div>
      <div class="field col-12" data-show-when="serie=1º ano|2º ano"><label>Ilha (integrante de)</label>
        <select name="ilha_de"><option value="">Nenhuma</option><?php foreach ($terceiros as $o): ?><option value="<?= $o['id'] ?>"><?= $o['ilha'] ? 'Ilha ' . (int) $o['ilha'] . ' · ' : '' ?><?= e($o['nome']) ?><?= $o['ilha'] ? '' : ' (sem número de ilha)' ?></option><?php endforeach; ?></select>
        <span class="hint">A turma entra na ilha do 3º ano escolhido: o responsável de coleta desse 3º ano registra as doações dela (os pontos continuam da turma).</span></div>
    </div>
    <div class="modal-foot"><button class="btn btn-secondary" data-close>Cancelar</button><button class="btn btn-primary" type="submit"><?= icon('check') ?> Salvar</button></div>
  </form>
</dialog>
<?php endif; ?>
<?php if ($editarCorIlha): ?>
<dialog class="modal" id="modal-cor-ilha">
  <form method="post" action="<?= url('turmas/salvar-cor') ?>">
    <?= csrf_field() ?><input type="hidden" name="id">
    <div class="modal-head"><div><h3>Cor da ilha</h3><p>Essa cor será usada nas fichas e pulseiras vinculadas.</p></div><button class="btn btn-ghost btn-icon btn-sm" data-close><?= icon('x') ?></button></div>
    <div class="modal-body"><div class="field"><label class="req">Cor</label><input type="color" name="ilha_cor" value="#35874a" required></div></div>
    <div class="modal-foot"><button class="btn btn-secondary" data-close>Cancelar</button><button class="btn btn-primary" type="submit"><?= icon('check') ?> Salvar cor</button></div>
  </form>
</dialog>
<?php endif; ?>
