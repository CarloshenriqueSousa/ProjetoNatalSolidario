<?php $edit = Auth::can('familias', 'editar'); [$sl, $st] = FamiliasController::situacao($fam); ?>
<div class="page-head">
  <div><a href="<?= url('familias') ?>" class="btn btn-ghost btn-sm" style="margin-left:-10px"><?= icon('arrow-left') ?> Famílias</a>
    <h1 class="mt-1"><?php if ($cod = FamiliasController::codigo($fam)): ?><span class="tag mono"><?= e($cod) ?></span> <?php endif; ?><?= e($fam['responsavel_nome']) ?> <?= badge($sl, $st) ?> <?= $fam['ativo'] ? '' : badge('Desativada', 'muted') ?></h1>
    <p><?= e(implode(' · ', array_filter([$fam['comunidade_nome'] ?? null, $fam['escola_nome'] ?? 'Sem escola']))) ?></p></div>
  <div class="page-actions">
    <a class="btn btn-primary" href="<?= url('familias/fichas', ['id' => $fam['id']]) ?>" target="_blank" rel="noopener"><?= icon('printer') ?> Imprimir fichas/pulseiras</a>
  <?php if ($edit): ?>
    <a class="btn btn-secondary" href="<?= url('familias/form', ['id' => $fam['id']]) ?>"><?= icon('edit') ?> Editar</a>
    <?php if (!(int) $fam['entregue']): ?><form method="post" action="<?= url('familias/excluir') ?>" data-confirm="Excluir o cadastro desta família?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $fam['id'] ?>"><button class="btn btn-soft-danger"><?= icon('trash') ?> Excluir</button></form><?php endif; ?>
  <?php endif; ?></div>
</div>
<div class="grid grid-main">
  <div class="stack">
    <div class="card"><div class="card-head"><h3>Dados da família</h3></div>
      <div class="card-body props">
        <div class="prop"><small>Responsável</small><b><?= e($fam['responsavel_nome']) ?></b></div>
        <div class="prop"><small>Documento</small><b><?= e($fam['responsavel_documento'] ?: '—') ?></b></div>
        <div class="prop"><small>Telefone</small><b><?= e($fam['telefone'] ?: '—') ?></b></div>
        <div class="prop"><small>Endereço</small><b><?= e($fam['endereco'] ?: '—') ?></b></div>
        <div class="prop"><small>Cadastrado por</small><b><?= e($fam['usuario_nome'] ?? '—') ?></b><div class="xs muted"><?= br_datetime($fam['criado_em']) ?></div></div>
      </div>
      <?php if ($fam['observacoes']): ?><div class="card-foot" style="justify-content:flex-start;background:none"><div class="small"><b>Observações:</b> <?= nl2br(e($fam['observacoes'])) ?></div></div><?php endif; ?>
    </div>
    <div class="card"><div class="card-head"><div><h3>Integrantes</h3><p><?= count($integrantes) ?> pessoa(s) · <?= count(array_filter($integrantes, fn($i) => $i['dependente'])) ?> dependente(s)</p></div></div>
      <?php if ($integrantes): ?><div class="table-wrap"><table class="table table-compact"><thead><tr><th>Nome</th><th>Parentesco</th><th>Sexo</th><th class="num">Idade</th><th>Dependente</th></tr></thead><tbody>
        <?php foreach ($integrantes as $i): ?><tr><td class="cell-title"><?= e($i['nome']) ?></td><td><?= e($i['parentesco'] ?: '—') ?></td><td><?= e(FamiliasController::sexoLabel($i['parentesco'], $i['sexo'])) ?></td><td class="num"><?= $i['idade'] !== null ? $i['idade'] . ' anos' : '—' ?></td><td><?= $i['dependente'] ? badge('Sim', 'info') : '<span class="muted">Não</span>' ?></td></tr><?php endforeach; ?>
      </tbody></table></div><?php else: ?><?= empty_state('Nenhum integrante informado', '', 'users') ?><?php endif; ?>
    </div>
  </div>
  <div class="card"><div class="card-head"><h3>Entrega da cesta</h3></div><div class="card-body">
    <dl class="dl">
      <dt>Cestas da família</dt><dd><b><?= (int) $fam['cestas'] ?></b></dd>
      <dt>Família veio</dt><dd><?= (int) $fam['compareceu'] ? badge('Sim', 'success') : badge('Não', 'neutral') ?></dd>
      <dt><?= (int) $fam['cestas'] > 1 ? 'Cestas entregues' : 'Cesta entregue' ?></dt><dd><?= (int) $fam['entregue'] ? badge((int) $fam['cestas'] > 1 ? 'Sim, ' . (int) $fam['cestas'] . ' cestas' : 'Sim', 'success') : badge('Não — com a escola', 'warning') ?></dd>
      <?php if ($fam['entregue_em']): ?><dt>Entregue em</dt><dd><?= br_datetime($fam['entregue_em']) ?></dd><?php endif; ?>
    </dl>
    <?php if ($edit): ?><a class="btn btn-secondary btn-sm btn-block mt-2" href="<?= url('familias', ['escola_id' => $fam['escola_id']]) ?>"><?= icon('check') ?> Marcar na lista de entrega</a><?php endif; ?>
  </div></div>
</div>
