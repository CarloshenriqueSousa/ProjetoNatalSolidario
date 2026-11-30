<?php $edit = Auth::can('familias', 'editar'); [$sl, $st] = FamiliasController::STATUS[$fam['status']]; ?>
<div class="page-head">
  <div><a href="<?= url('familias') ?>" class="btn btn-ghost btn-sm" style="margin-left:-10px"><?= icon('arrow-left') ?> Famílias</a>
    <h1 class="mt-1"><?= e($fam['responsavel_nome']) ?> <?= badge($sl, $st) ?></h1>
    <p><?= e($fam['escola_nome'] ?? 'Sem escola') ?><?= $fam['cesta_codigo'] ? ' · cesta <span class="mono">' . e($fam['cesta_codigo']) . '</span>' : '' ?></p></div>
  <?php if ($edit): ?><div class="page-actions">
    <a class="btn btn-secondary" href="<?= url('familias/form', ['id' => $fam['id']]) ?>"><?= icon('edit') ?> Editar</a>
    <?php if ($fam['status'] === 'cadastrada'): ?><form method="post" action="<?= url('familias/separar') ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $fam['id'] ?>"><button class="btn btn-secondary"><?= icon('package') ?> Marcar cesta separada</button></form><?php endif; ?>
    <?php if ($fam['status'] !== 'entregue'): ?><button type="button" class="btn btn-success" data-open="#modal-entrega" data-fill='<?= e(json_encode(['id' => $fam['id'], 'recebido_por' => $fam['coleta_nome'] ?: $fam['responsavel_nome'], 'nome' => $fam['responsavel_nome']])) ?>'><?= icon('check') ?> Registrar entrega</button>
    <?php else: ?><form method="post" action="<?= url('familias/estornar') ?>" data-confirm="Desfazer o registro de entrega desta família?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $fam['id'] ?>"><button class="btn btn-secondary"><?= icon('undo') ?> Desfazer entrega</button></form><?php endif; ?>
  </div><?php endif; ?>
</div>
<div class="grid grid-main">
  <div class="stack">
    <div class="card"><div class="card-head"><h3>Dados da família</h3></div>
      <div class="card-body props">
        <div class="prop"><small>Responsável</small><b><?= e($fam['responsavel_nome']) ?></b></div>
        <div class="prop"><small>Documento</small><b><?= e($fam['responsavel_documento'] ?: '—') ?></b></div>
        <div class="prop"><small>Telefone</small><b><?= e($fam['telefone'] ?: '—') ?></b></div>
        <div class="prop"><small>Endereço</small><b><?= e($fam['endereco'] ?: '—') ?></b></div>
        <div class="prop"><small>Coleta da cesta</small><b><?= e($fam['coleta_nome'] ?: $fam['responsavel_nome']) ?></b><div class="xs muted"><?= e($fam['coleta_documento']) ?></div></div>
        <div class="prop"><small>Cadastrado por</small><b><?= e($fam['usuario_nome'] ?? '—') ?></b><div class="xs muted"><?= br_datetime($fam['criado_em']) ?></div></div>
      </div>
      <?php if ($fam['observacoes']): ?><div class="card-foot" style="justify-content:flex-start;background:none"><div class="small"><b>Observações:</b> <?= nl2br(e($fam['observacoes'])) ?></div></div><?php endif; ?>
    </div>
    <div class="card"><div class="card-head"><div><h3>Integrantes</h3><p><?= count($integrantes) ?> pessoa(s) · <?= count(array_filter($integrantes, fn($i) => $i['dependente'])) ?> dependente(s)</p></div></div>
      <?php if ($integrantes): ?><div class="table-wrap"><table class="table table-compact"><thead><tr><th>Nome</th><th>Parentesco</th><th class="num">Idade</th><th>Dependente</th></tr></thead><tbody>
        <?php foreach ($integrantes as $i): ?><tr><td class="cell-title"><?= e($i['nome']) ?></td><td><?= e($i['parentesco'] ?: '—') ?></td><td class="num"><?= $i['idade'] !== null ? $i['idade'] . ' anos' : '—' ?></td><td><?= $i['dependente'] ? badge('Sim', 'info') : '<span class="muted">Não</span>' ?></td></tr><?php endforeach; ?>
      </tbody></table></div><?php else: ?><?= empty_state('Nenhum integrante informado', '', 'users') ?><?php endif; ?>
    </div>
  </div>
  <div class="card"><div class="card-head"><h3>Histórico de entregas</h3></div><div class="card-body">
    <?php if ($entregas): ?><ul class="timeline"><?php foreach ($entregas as $en): ?>
      <li><span class="tl-dot" style="border-color:var(--<?= $en['estornada'] ? 'muted' : 'success' ?>)"></span>
        <div class="tl-title">Cesta recebida por <?= e($en['recebido_por']) ?> <?= $en['estornada'] ? badge('Desfeita', 'muted') : '' ?></div>
        <div class="tl-meta"><?= br_datetime($en['criado_em']) ?> · registrado por <?= e($en['usuario_nome'] ?? '—') ?></div>
        <?php if ($en['documento'] || $en['observacoes']): ?><div class="tl-text"><?= e(trim(($en['documento'] ? 'Doc. ' . $en['documento'] . ' · ' : '') . $en['observacoes'], ' ·')) ?></div><?php endif; ?></li>
    <?php endforeach; ?></ul><?php else: ?><?= empty_state('Cesta ainda não entregue', '', 'gift') ?><?php endif; ?>
  </div></div>
</div>
<?php if ($edit) require __DIR__ . '/_modal_entrega.php'; ?>
