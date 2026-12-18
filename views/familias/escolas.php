<?php $edit = Auth::can('familias', 'editar');
$porComunidade = [];
foreach ($escolas as $es) $porComunidade[$es['comunidade_nome'] ?? ''][] = $es; ?>
<div class="page-head">
  <div><div class="eyebrow"><?= icon('home', 'icon-sm') ?> Entrega das cestas</div><h1>Comunidades e escolas</h1><p>Cada comunidade reúne as escolas que destinam cestas às suas famílias. As cestas de cada escola são só a separação (meta): o estoque não muda no cadastro. Cada cesta sai do estoque quando a entrega à família é marcada (validade mais próxima primeiro) e volta se a entrega for desmarcada. <b><?= num($disponiveis) ?></b> cesta(s) disponível(is) dentro da validade.</p></div>
  <?php if ($edit): ?><div class="page-actions">
    <button class="btn btn-secondary" data-open="#modal-comunidade" data-fill='{"id":"","nome":"","observacoes":"","ativo":1}'><?= icon('plus') ?> Nova comunidade</button>
    <button class="btn btn-primary" data-open="#modal-escola" data-fill='{"id":"","comunidade_id":"","nome":"","endereco":"","contato_nome":"","telefone":"","cestas_destinadas":"","observacoes":"","ativo":1}'><?= icon('plus') ?> Nova escola</button></div><?php endif; ?>
</div>
<?php require __DIR__ . '/_nav.php'; ?>
<div class="card mb-3">
  <div class="card-head"><div><h3>Comunidades</h3><p>Ex.: a comunidade A tem as escolas B, C e D, que atendem as famílias da comunidade.</p></div></div>
  <?php if ($comunidades): ?><div class="table-wrap"><table class="table table-compact">
    <thead><tr><th>Comunidade</th><th class="num">Escolas</th><th class="num">Famílias</th><th></th></tr></thead>
    <tbody><?php foreach ($comunidades as $c): ?>
      <tr><td><a class="cell-title" href="<?= url('familias', ['comunidade_id' => $c['id']]) ?>"><?= e($c['nome']) ?></a> <?= $c['ativo'] ? '' : badge('Desativada', 'muted') ?><?php if ($c['observacoes']): ?><div class="cell-sub"><?= e($c['observacoes']) ?></div><?php endif; ?></td>
        <td class="num"><?= $c['escolas'] ?></td><td class="num"><?= $c['familias'] ?></td>
        <td class="actions"><?php if ($edit): ?><button class="btn btn-ghost btn-icon btn-sm" data-open="#modal-comunidade" data-fill='<?= e(json_encode(['id' => $c['id'], 'nome' => $c['nome'], 'observacoes' => $c['observacoes'], 'ativo' => $c['ativo']])) ?>' title="Editar"><?= icon('edit') ?></button>
          <?php if (!$c['escolas']): ?><form method="post" action="<?= url('familias/excluir-comunidade') ?>" style="display:inline" data-confirm="Excluir esta comunidade?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $c['id'] ?>"><button class="btn btn-ghost btn-icon btn-sm" title="Excluir"><?= icon('trash') ?></button></form><?php endif; ?><?php endif; ?></td></tr>
    <?php endforeach; ?></tbody></table></div>
  <?php else: ?><?= empty_state('Nenhuma comunidade cadastrada', 'Cadastre as comunidades e vincule a elas as escolas que atendem suas famílias.', 'home') ?><?php endif; ?>
</div>
<?php foreach ($porComunidade as $com => $lista): ?>
<h2 class="section-title"><?= icon('home', 'icon-sm') ?> <?= e($com !== '' ? $com : 'Escolas sem comunidade') ?></h2>
<div class="grid grid-3 mb-3">
  <?php foreach ($lista as $es): $p = $es['cestas_destinadas'] ? min(100, $es['cestas_cadastradas'] / $es['cestas_destinadas'] * 100) : 0; ?>
    <div class="card"><div class="card-body">
      <div class="row-between"><h3 style="font-size:15px"><?= e($es['nome']) ?> <?= $es['ativo'] ? '' : badge('Desativada', 'muted') ?></h3>
        <?php if ($edit): ?><button class="btn btn-ghost btn-icon btn-sm" data-open="#modal-escola" data-fill='<?= e(json_encode(array_intersect_key($es, array_flip(['id', 'comunidade_id', 'nome', 'endereco', 'contato_nome', 'telefone', 'cestas_destinadas', 'observacoes', 'ativo'])))) ?>'><?= icon('edit') ?></button>
          <?php if (!$es['cadastradas']): ?><form method="post" action="<?= url('familias/excluir-escola') ?>" style="display:inline" data-confirm="Excluir esta escola?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $es['id'] ?>"><button class="btn btn-ghost btn-icon btn-sm" title="Excluir"><?= icon('trash') ?></button></form><?php endif; ?><?php endif; ?></div>
      <p class="small muted"><?= e(implode(' · ', array_filter([$es['contato_nome'], $es['telefone']]))) ?: 'Sem contato' ?></p>
      <div class="row-between mt-2 small"><span class="text-2">Cestas das famílias cadastradas</span><b><?= $es['cestas_cadastradas'] ?> / <?= $es['cestas_destinadas'] ?></b></div>
      <div class="xs muted"><?= $es['cadastradas'] ?> família(s)</div>
      <div class="progress mt-1 <?= $es['cestas_cadastradas'] > $es['cestas_destinadas'] ? 'warning' : '' ?>"><span style="width:<?= $p ?>%"></span></div>
      <dl class="dl mt-2 small"><dt>Famílias que vieram</dt><dd><?= $es['compareceram'] ?></dd><dt>Cestas entregues</dt><dd class="pos"><?= $es['entregues'] ?></dd><dt>Com a escola</dt><dd><?= max(0, $es['cestas_destinadas'] - $es['entregues']) ?></dd></dl>
      <?php if ($es['cestas_cadastradas'] > $es['cestas_destinadas']): ?><div class="alert alert-warning mt-2 small"><?= icon('alert', 'icon-sm') ?> Cadastros acima da cota</div><?php endif; ?>
      <a class="btn btn-secondary btn-sm btn-block mt-2" href="<?= url('familias', ['escola_id' => $es['id']]) ?>">Ver famílias <?= icon('arrow-right') ?></a>
    </div></div>
  <?php endforeach; ?>
</div>
<?php endforeach; ?>
<?php if (!$escolas): ?><div class="card"><?= empty_state('Nenhuma escola cadastrada', 'Cadastre as escolas atendidas e a quantidade de cestas de cada uma.', 'school') ?></div><?php endif; ?>
<?php if ($edit): ?>
<dialog class="modal" id="modal-escola"><form method="post" action="<?= url('familias/salvar-escola') ?>"><?= csrf_field() ?><input type="hidden" name="id">
  <div class="modal-head"><div><h3>Escola</h3><p>Escola atendida e quantas cestas ficam separadas para ela (não mexe no estoque).</p></div><button class="btn btn-ghost btn-icon btn-sm" data-close><?= icon('x') ?></button></div>
  <div class="modal-body form-grid">
    <div class="field col-12"><label>Comunidade atendida</label><select name="comunidade_id"><option value="">Sem comunidade</option><?php foreach ($comunidades as $c): ?><option value="<?= $c['id'] ?>"><?= e($c['nome']) ?><?= $c['ativo'] ? '' : ' (desativada)' ?></option><?php endforeach; ?></select></div>
    <div class="field col-8"><label class="req">Nome da escola</label><input type="text" name="nome" required></div>
    <div class="field col-4"><label class="req">Cestas separadas</label><input type="number" name="cestas_destinadas" min="0" required></div>
    <div class="field col-12"><label>Endereço</label><input type="text" name="endereco"></div>
    <div class="field col-6"><label>Contato</label><input type="text" name="contato_nome"></div>
    <div class="field col-6"><label>Telefone</label><input type="tel" name="telefone"></div>
    <div class="field col-12"><label>Observações</label><textarea name="observacoes" style="min-height:64px"></textarea></div>
    <label class="switch col-12"><input type="checkbox" name="ativo" value="1"><span class="track"></span> Ativa</label>
  </div>
  <div class="modal-foot"><button class="btn btn-secondary" data-close>Cancelar</button><button class="btn btn-primary"><?= icon('check') ?> Salvar</button></div></form></dialog>
<dialog class="modal" id="modal-comunidade"><form method="post" action="<?= url('familias/salvar-comunidade') ?>"><?= csrf_field() ?><input type="hidden" name="id">
  <div class="modal-head"><div><h3>Comunidade</h3><p>Agrupa as escolas que atendem as famílias desta comunidade.</p></div><button class="btn btn-ghost btn-icon btn-sm" data-close><?= icon('x') ?></button></div>
  <div class="modal-body form-grid">
    <div class="field col-12"><label class="req">Nome da comunidade</label><input type="text" name="nome" maxlength="160" required></div>
    <div class="field col-12"><label>Observações</label><textarea name="observacoes" style="min-height:64px"></textarea></div>
    <label class="switch col-12"><input type="checkbox" name="ativo" value="1"><span class="track"></span> Ativa</label>
  </div>
  <div class="modal-foot"><button class="btn btn-secondary" data-close>Cancelar</button><button class="btn btn-primary"><?= icon('check') ?> Salvar</button></div></form></dialog>
<?php endif; ?>
