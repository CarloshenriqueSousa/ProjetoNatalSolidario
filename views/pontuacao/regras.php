<?php $edit = Auth::can('pontuacao', 'editar'); ?>
<div class="page-head">
  <div><a href="<?= url('pontuacao') ?>" class="btn btn-ghost btn-sm" style="margin-left:-10px"><?= icon('arrow-left') ?> Ranking</a>
    <h1 class="mt-1">Regras e metas</h1><p>Defina pontos para cada critério, crie regras personalizadas e ative/desative sem modificar o sistema.</p></div>
  <?php if ($edit): ?><div class="page-actions">
    <button type="button" class="btn btn-secondary" data-open="#modal-meta" data-fill='{"id":"","nome":"","tipo":"itens_total","categoria":"","alvo":"","pontos":"","ativo":1}'><?= icon('target') ?> Nova meta</button>
    <button type="button" class="btn btn-primary" data-open="#modal-regra" data-fill='{"id":"","nome":"","tipo":"doacao_item","parametro":"todas","pontos":"","descricao":"","ativo":1}'><?= icon('plus') ?> Nova regra</button></div><?php endif; ?>
</div>

<div class="card mb-3">
  <div class="card-head"><div><h3>Regras de pontuação</h3><p>Pontos negativos funcionam como penalidade (ex.: atrasos).</p></div></div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Regra</th><th>Critério</th><th class="num">Pontos</th><th>Status</th><th></th></tr></thead>
    <tbody><?php foreach ($regras as $r): [$tl, $unid, $hasParam] = Pontuacao::TIPOS[$r['tipo']] ?? [$r['tipo'], '', false]; ?>
      <tr class="<?= $r['ativo'] ? '' : 'muted' ?>"><td><div class="cell-title"><?= e($r['nome']) ?></div><div class="cell-sub"><?= e($r['descricao']) ?></div></td>
        <td><?= e($tl) ?><?= $hasParam ? ' · <span class="tag">' . e($r['parametro'] && $r['parametro'] !== 'todas' ? Produto::catLabel($r['parametro']) : 'Todas') . '</span>' : '' ?><div class="cell-sub"><?= e($unid) ?></div></td>
        <td class="num strong <?= $r['pontos'] < 0 ? 'neg' : 'pos' ?>"><?= ($r['pontos'] > 0 ? '+' : '') . num($r['pontos'], 1) ?></td>
        <td><?= $r['ativo'] ? badge('Ativa', 'success') : badge('Desativada', 'muted') ?></td>
        <td class="actions"><?php if ($edit): ?>
          <button type="button" class="btn btn-ghost btn-icon btn-sm" data-open="#modal-regra" data-fill='<?= e(json_encode(array_intersect_key($r, array_flip(['id', 'nome', 'tipo', 'parametro', 'pontos', 'descricao', 'ativo'])))) ?>'><?= icon('edit') ?></button>
          <form method="post" action="<?= url('pontuacao/excluir-regra') ?>" style="display:inline" data-confirm="Excluir esta regra?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="btn btn-ghost btn-icon btn-sm"><?= icon('trash') ?></button></form>
        <?php endif; ?></td></tr>
    <?php endforeach; ?></tbody>
  </table></div>
</div>

<div class="card">
  <div class="card-head"><div><h3>Metas</h3><p>Bateu a meta, ganha pontos. Não alcançar não tira pontos.</p></div></div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Meta</th><th>Tipo</th><th class="num">Alvo</th><th class="num">Bônus</th><th>Status</th><th></th></tr></thead>
    <tbody><?php foreach ($metas as $m): ?>
      <tr><td class="cell-title"><?= e($m['nome']) ?></td><td><?= e(Pontuacao::META_TIPOS[$m['tipo']] ?? $m['tipo']) ?><?= $m['categoria'] ? ' · <span class="tag">' . e(Produto::catLabel($m['categoria'])) . '</span>' : '' ?></td>
        <td class="num"><?= $m['tipo'] === 'valor_arrecadado' ? money($m['alvo']) : ($m['tipo'] === 'percentual_vendas' ? pct($m['alvo'], 0) : num($m['alvo'])) ?></td>
        <td class="num pos strong">+<?= num($m['pontos'], 1) ?></td><td><?= $m['ativo'] ? badge('Ativa', 'success') : badge('Desativada', 'muted') ?></td>
        <td class="actions"><?php if ($edit): ?>
          <button type="button" class="btn btn-ghost btn-icon btn-sm" data-open="#modal-meta" data-fill='<?= e(json_encode(array_intersect_key($m, array_flip(['id', 'nome', 'tipo', 'categoria', 'alvo', 'pontos', 'ativo'])))) ?>'><?= icon('edit') ?></button>
          <form method="post" action="<?= url('pontuacao/excluir-meta') ?>" style="display:inline" data-confirm="Excluir esta meta?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $m['id'] ?>"><button class="btn btn-ghost btn-icon btn-sm"><?= icon('trash') ?></button></form>
        <?php endif; ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$metas): ?><tr data-empty><td colspan="6"><?= empty_state('Nenhuma meta definida', '', 'target') ?></td></tr><?php endif; ?></tbody>
  </table></div>
</div>

<?php if ($edit): ?>
<dialog class="modal" id="modal-regra"><form method="post" action="<?= url('pontuacao/salvar-regra') ?>" data-scope><?= csrf_field() ?><input type="hidden" name="id">
  <div class="modal-head"><div><h3>Regra de pontuação</h3><p>Pontos por unidade do critério escolhido.</p></div><button type="button" class="btn btn-ghost btn-icon btn-sm" data-close aria-label="Fechar"><?= icon('x') ?></button></div>
  <div class="modal-body form-grid">
    <div class="field col-12"><label class="req">Nome</label><input type="text" name="nome" required></div>
    <div class="field col-8"><label class="req">Critério</label><select name="tipo"><?php foreach (Pontuacao::TIPOS as $k => [$l, $u]): ?><option value="<?= $k ?>"><?= e($l) ?> — <?= e($u) ?></option><?php endforeach; ?></select></div>
    <div class="field col-4"><label class="req">Pontos</label><input type="number" step="0.01" name="pontos" required></div>
    <div class="field col-6" data-show-when="tipo=doacao_item"><label>Categoria</label><select name="parametro"><option value="todas">Todas</option><?php foreach (Produto::CATEGORIAS as $k => $c): ?><option value="<?= $k ?>"><?= e($c[0]) ?></option><?php endforeach; ?></select></div>
    <div class="field col-12"><label>Descrição</label><input type="text" name="descricao"></div>
    <label class="switch col-12"><input type="checkbox" name="ativo" value="1"><span class="track"></span> Regra ativa</label>
  </div>
  <div class="modal-foot"><button type="button" class="btn btn-secondary" data-close>Cancelar</button><button class="btn btn-primary"><?= icon('check') ?> Salvar</button></div></form></dialog>
<dialog class="modal" id="modal-meta"><form method="post" action="<?= url('pontuacao/salvar-meta') ?>" data-scope><?= csrf_field() ?><input type="hidden" name="id">
  <div class="modal-head"><div><h3>Meta</h3><p>Bônus para as turmas que atingirem o alvo.</p></div><button type="button" class="btn btn-ghost btn-icon btn-sm" data-close aria-label="Fechar"><?= icon('x') ?></button></div>
  <div class="modal-body form-grid">
    <div class="field col-12"><label class="req">Nome</label><input type="text" name="nome" required></div>
    <div class="field col-6"><label class="req">Tipo</label><select name="tipo"><?php foreach (Pontuacao::META_TIPOS as $k => $l): ?><option value="<?= $k ?>"><?= e($l) ?></option><?php endforeach; ?></select></div>
    <div class="field col-6" data-show-when="tipo=itens_categoria"><label>Categoria</label><select name="categoria"><?php foreach (Produto::CATEGORIAS as $k => $c): ?><option value="<?= $k ?>"><?= e($c[0]) ?></option><?php endforeach; ?></select></div>
    <div class="field col-6"><label class="req">Alvo</label><input type="text" name="alvo" inputmode="decimal" required></div>
    <div class="field col-6"><label class="req">Pontos de bônus</label><input type="number" step="0.5" min="0" name="pontos" required></div>
    <label class="switch col-12"><input type="checkbox" name="ativo" value="1"><span class="track"></span> Meta ativa</label>
  </div>
  <div class="modal-foot"><button type="button" class="btn btn-secondary" data-close>Cancelar</button><button class="btn btn-primary"><?= icon('check') ?> Salvar</button></div></form></dialog>
<?php endif; ?>
