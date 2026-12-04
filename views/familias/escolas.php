<?php $edit = Auth::can('familias', 'editar'); ?>
<div class="page-head">
  <div><div class="eyebrow"><?= icon('home', 'icon-sm') ?> Entrega das cestas</div><h1>Escolas e cestas</h1><p>Ao destinar cestas a uma escola, elas saem do estoque (validade mais próxima primeiro). Reduzir a quantidade devolve as cestas ao estoque. <b><?= num($disponiveis) ?></b> cesta(s) disponível(is) dentro da validade.</p></div>
  <?php if ($edit): ?><div class="page-actions"><button class="btn btn-primary" data-open="#modal-escola" data-fill='{"id":"","nome":"","endereco":"","contato_nome":"","telefone":"","cestas_destinadas":"","observacoes":""}'><?= icon('plus') ?> Nova escola</button></div><?php endif; ?>
</div>
<?php require __DIR__ . '/_nav.php'; ?>
<div class="grid grid-3">
  <?php foreach ($escolas as $es): $p = $es['cestas_destinadas'] ? min(100, $es['cadastradas'] / $es['cestas_destinadas'] * 100) : 0; ?>
    <div class="card"><div class="card-body">
      <div class="row-between"><h3 style="font-size:15px"><?= e($es['nome']) ?></h3>
        <?php if ($edit): ?><button class="btn btn-ghost btn-icon btn-sm" data-open="#modal-escola" data-fill='<?= e(json_encode(array_intersect_key($es, array_flip(['id', 'nome', 'endereco', 'contato_nome', 'telefone', 'cestas_destinadas', 'observacoes'])))) ?>'><?= icon('edit') ?></button>
          <?php if (!$es['cadastradas']): ?><form method="post" action="<?= url('familias/excluir-escola') ?>" style="display:inline" data-confirm="Excluir esta escola? As cestas destinadas voltam ao estoque."><?= csrf_field() ?><input type="hidden" name="id" value="<?= $es['id'] ?>"><button class="btn btn-ghost btn-icon btn-sm" title="Excluir"><?= icon('trash') ?></button></form><?php endif; ?><?php endif; ?></div>
      <p class="small muted"><?= e(implode(' · ', array_filter([$es['contato_nome'], $es['telefone']]))) ?: 'Sem contato' ?></p>
      <div class="row-between mt-2 small"><span class="text-2">Famílias cadastradas</span><b><?= $es['cadastradas'] ?> / <?= $es['cestas_destinadas'] ?></b></div>
      <div class="progress mt-1 <?= $es['cadastradas'] > $es['cestas_destinadas'] ? 'warning' : '' ?>"><span style="width:<?= $p ?>%"></span></div>
      <dl class="dl mt-2 small"><dt>Famílias que vieram</dt><dd><?= $es['compareceram'] ?></dd><dt>Cestas entregues</dt><dd class="pos"><?= $es['entregues'] ?></dd><dt>Com a escola</dt><dd><?= max(0, $es['cestas_destinadas'] - $es['entregues']) ?></dd></dl>
      <?php if ($es['cadastradas'] > $es['cestas_destinadas']): ?><div class="alert alert-warning mt-2 small"><?= icon('alert', 'icon-sm') ?> Cadastros acima da cota</div><?php endif; ?>
      <a class="btn btn-secondary btn-sm btn-block mt-2" href="<?= url('familias', ['escola_id' => $es['id']]) ?>">Ver famílias <?= icon('arrow-right') ?></a>
    </div></div>
  <?php endforeach; ?>
</div>
<?php if (!$escolas): ?><div class="card"><?= empty_state('Nenhuma escola cadastrada', 'Cadastre as escolas atendidas e a quantidade de cestas de cada uma.', 'school') ?></div><?php endif; ?>
<?php if ($edit): ?>
<dialog class="modal" id="modal-escola"><form method="post" action="<?= url('familias/salvar-escola') ?>"><?= csrf_field() ?><input type="hidden" name="id">
  <div class="modal-head"><div><h3>Escola</h3><p>Escola atendida e cestas destinadas (baixa automática no estoque).</p></div><button class="btn btn-ghost btn-icon btn-sm" data-close><?= icon('x') ?></button></div>
  <div class="modal-body form-grid">
    <div class="field col-8"><label class="req">Nome da escola</label><input type="text" name="nome" required></div>
    <div class="field col-4"><label class="req">Cestas destinadas</label><input type="number" name="cestas_destinadas" min="0" required></div>
    <div class="field col-12"><label>Endereço</label><input type="text" name="endereco"></div>
    <div class="field col-6"><label>Contato</label><input type="text" name="contato_nome"></div>
    <div class="field col-6"><label>Telefone</label><input type="tel" name="telefone"></div>
    <div class="field col-12"><label>Observações</label><textarea name="observacoes" style="min-height:64px"></textarea></div>
  </div>
  <div class="modal-foot"><button class="btn btn-secondary" data-close>Cancelar</button><button class="btn btn-primary"><?= icon('check') ?> Salvar</button></div></form></dialog>
<?php endif; ?>
