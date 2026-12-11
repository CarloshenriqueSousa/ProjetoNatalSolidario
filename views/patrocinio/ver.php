<?php $edit = Auth::can('patrocinio', 'editar'); $T = PatrocinioController::TIPOS;
$din = array_sum(array_map(fn($c) => $c['tipo'] === 'dinheiro' ? $c['valor'] : 0, $contrib));
$itens = array_sum(array_map(fn($c) => $c['tipo'] !== 'dinheiro' ? $c['quantidade'] : 0, $contrib)); ?>
<div class="page-head">
  <div><a href="<?= url('patrocinio') ?>" class="btn btn-ghost btn-sm" style="margin-left:-10px"><?= icon('arrow-left') ?> Patrocínio</a>
    <div class="row mt-1" style="gap:14px"><?php if ($p['logo']): ?><img src="<?= e(base_path() . $p['logo']) ?>" alt="Logo de <?= e($p['nome']) ?>" style="width:56px;height:56px;object-fit:contain;border-radius:12px;background:#fff;border:1px solid var(--border)"><?php endif; ?>
      <h1><?= e($p['nome']) ?></h1> <?= badge('Patrocina: ' . PatrocinioController::destinoLabel($p), 'info') ?></div>
    <p><?= e(implode(' · ', array_filter([$p['cnpj'] ? 'CNPJ ' . $p['cnpj'] : null, $p['cpf'] ? 'CPF ' . $p['cpf'] : null, $p['cnpj'] || $p['cpf'] ? null : $p['documento'], $p['contato_nome'], $p['telefone'], $p['email']]))) ?: 'Sem dados de contato' ?></p>
    <?php if ($p['localizacao'] || $p['video_url']): ?><p class="row small" style="gap:16px">
      <?php if ($p['localizacao']): ?><a href="<?= e(preg_match('#^https?://#i', $p['localizacao']) ? $p['localizacao'] : 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($p['localizacao'])) ?>" target="_blank" rel="noopener noreferrer"><?= icon('home', 'icon-sm') ?> <?= e($p['localizacao']) ?></a><?php endif; ?>
      <?php if ($p['video_url']): ?><a href="<?= e($p['video_url']) ?>" target="_blank" rel="noopener noreferrer"><?= icon('eye', 'icon-sm') ?> Ver vídeo</a><?php endif; ?>
    </p><?php endif; ?></div>
  <?php if ($edit): ?><div class="page-actions">
    <button class="btn btn-secondary" data-open="#modal-pat" data-fill='<?= e(json_encode(array_intersect_key($p, array_flip(['id', 'destino', 'turma_id', 'nome', 'cpf', 'cnpj', 'contato_nome', 'telefone', 'email', 'localizacao', 'video_url', 'observacoes'])) + ['tem_logo' => $p['logo'] ? '1' : '0', 'remover_logo' => 0])) ?>'><?= icon('edit') ?> Editar</button>
    <?php if (!$contrib): ?><form method="post" action="<?= url('patrocinio/excluir') ?>" data-confirm="Excluir este patrocinador?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $p['id'] ?>"><button class="btn btn-soft-danger"><?= icon('trash') ?> Excluir</button></form><?php endif; ?>
    <button class="btn btn-primary" data-open="#modal-contrib"><?= icon('plus') ?> Registrar contribuição</button></div><?php endif; ?>
</div>
<div class="kpis">
  <?= kpi('Total em dinheiro', money($din), 'dollar', 'success', 'Lançado automaticamente no Financeiro') ?>
  <?= kpi('Itens doados', num($itens), 'gift', 'primary', 'Cestas, produtos e outros') ?>
  <?= kpi('Contribuições', (string) count($contrib), 'handshake', 'info', $contrib ? 'Última em ' . br_date($contrib[0]['data']) : '—') ?>
</div>
<?php if ($p['observacoes']): ?><div class="alert alert-info mb-3"><?= icon('info') ?><div><?= nl2br(e($p['observacoes'])) ?></div></div><?php endif; ?>
<div class="card">
  <div class="card-head"><h3>Contribuições</h3></div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Data</th><th>Tipo</th><th>Descrição</th><th class="num">Quantidade</th><th class="num">Valor</th><th>Registrado por</th><th></th></tr></thead>
    <tbody><?php foreach ($contrib as $c): [$l, $ic, $tone] = $T[$c['tipo']]; ?>
      <tr><td class="small"><?= br_date($c['data']) ?></td><td><?= badge($l, $tone) ?></td><td><?= e($c['descricao'] ?: '—') ?></td><td class="num"><?= $c['quantidade'] ? num($c['quantidade']) : '—' ?></td>
        <td class="num strong"><?= $c['valor'] > 0 ? money($c['valor']) : '—' ?></td><td class="small"><?= e($c['usuario_nome'] ?? '—') ?></td>
        <td class="actions"><?php if ($edit): ?><form method="post" action="<?= url('patrocinio/excluir-contribuicao') ?>" data-confirm="Remover esta contribuição?<?= $c['tipo'] === 'dinheiro' ? ' O lançamento financeiro também será removido.' : '' ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $c['id'] ?>"><button class="btn btn-ghost btn-icon btn-sm"><?= icon('trash') ?></button></form><?php endif; ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$contrib): ?><tr data-empty><td colspan="7"><?= empty_state('Nenhuma contribuição registrada', '', 'gift') ?></td></tr><?php endif; ?></tbody>
  </table></div>
</div>
<?php if ($edit): require __DIR__ . '/_modal.php'; ?>
<dialog class="modal" id="modal-contrib"><form method="post" action="<?= url('patrocinio/contribuicao') ?>" data-scope><?= csrf_field() ?><input type="hidden" name="patrocinador_id" value="<?= $p['id'] ?>">
  <div class="modal-head"><div><h3>Registrar contribuição</h3><p><?= e($p['nome']) ?></p></div><button class="btn btn-ghost btn-icon btn-sm" data-close><?= icon('x') ?></button></div>
  <div class="modal-body form-grid">
    <div class="field col-12"><label class="req">Tipo de patrocínio</label><div class="choice-grid">
      <?php foreach ($T as $k => [$l, $ic]): ?><label class="choice"><input type="radio" name="tipo" value="<?= $k ?>" <?= $k === 'dinheiro' ? 'checked' : '' ?>><span class="choice-body"><span class="ci"><?= icon($ic) ?></span><?= $l ?></span></label><?php endforeach; ?></div></div>
    <div class="field col-6"><label data-show-when="tipo=dinheiro" class="req">Valor</label><label data-show-when="tipo=cestas|produtos|outros">Valor estimado (opcional)</label>
      <div class="input-group"><span class="addon">R$</span><input type="text" name="valor" inputmode="decimal" placeholder="0,00"></div></div>
    <div class="field col-6" data-show-when="tipo=cestas|produtos|outros"><label class="req">Quantidade</label><input type="number" name="quantidade" min="0"></div>
    <div class="field col-6"><label>Data</label><input type="date" name="data" value="<?= today() ?>"></div>
    <div class="field col-12"><label>Descrição</label><input type="text" name="descricao" placeholder="Ex.: 50 cestas básicas, 100 panetones…"></div>
  </div>
  <div class="modal-foot"><button class="btn btn-secondary" data-close>Cancelar</button><button class="btn btn-primary"><?= icon('check') ?> Registrar</button></div></form></dialog>
<?php endif; ?>
