<?php
$st = $l['status'];
$entregar = Auth::canHandleRifas('entregar');
$receber = Auth::canHandleRifas('receber');
$editar = Auth::can('rifas', 'editar');
$prest = (bool) $l['data_prestacao'];
$restante = (int) $l['quantidade'] - (int) $l['qtd_vendida'] - (int) $l['qtd_devolvida'] - (int) $l['qtd_perdida'];
// Stepper do fluxo principal
$flow = ['disponivel' => 'Disponível', 'entregue' => 'Entregue', 'em_andamento' => 'Em andamento', 'aguardando_prestacao' => 'Aguardando prestação', 'prestacao_realizada' => 'Prestação realizada', 'finalizado' => 'Finalizado'];
$pos = ['disponivel' => 0, 'entregue' => 1, 'em_andamento' => 2, 'aguardando_prestacao' => 3, 'em_atraso' => 3, 'prestacao_realizada' => 4, 'com_divergencia' => 4, 'finalizado' => 5, 'cancelado' => -1][$st];
$atrasado = $l['data_prevista'] && !$prest && $l['data_prevista'] < today();
$prazoRegularizacaoVencido = !empty($l['data_prevista_2']) && $l['data_prevista_2'] < today();
?>
<div class="page-head">
  <div><a href="<?= url('rifas') ?>" class="btn btn-ghost btn-sm" style="margin-left:-10px"><?= icon('arrow-left') ?> Rifas</a>
    <h1 class="mt-1"><span class="mono"><?= e($l['codigo']) ?></span> <?= Rifa::statusBadge($st) ?></h1>
    <p><?= e($l['turma_nome']) ?> · líder <?= e($l['lider_nome'] ?: '—') ?> · <?= num($l['quantidade']) ?> rifas × <?= money($l['valor_unitario']) ?></p></div>
  <div class="page-actions">
    <?php if ($st === 'disponivel' && $entregar): ?><button class="btn btn-primary" data-open="#m-entregar"><?= icon('truck') ?> Entregar à turma</button><?php endif; ?>
    <?php if ($st === 'entregue' && $editar && !Auth::isScoped()): ?><form method="post" action="<?= url('rifas/iniciar', ['id' => $l['id']]) ?>"><?= csrf_field() ?><button class="btn btn-secondary"><?= icon('play') ?> Iniciar vendas</button></form><?php endif; ?>
    <?php if (in_array($st, ['entregue', 'em_andamento'], true) && $editar && !Auth::isScoped()): ?><form method="post" action="<?= url('rifas/encerrar', ['id' => $l['id']]) ?>" data-confirm="Encerrar o período de vendas deste lote?"><?= csrf_field() ?><button class="btn btn-secondary"><?= icon('clock') ?> Encerrar vendas</button></form><?php endif; ?>
    <?php if ($receber && in_array($st, array_merge(Rifa::ABERTOS, ['com_divergencia']), true) && $restante > 0): ?><button class="btn btn-secondary" data-open="#m-devolucao"><?= icon('undo') ?> Registrar devolução</button><?php endif; ?>
    <?php if ($receber && in_array($st, array_merge(Rifa::ABERTOS, ['prestacao_realizada', 'com_divergencia']), true) && $l['conferencia'] !== 'aprovada'): ?><a class="btn btn-primary" href="<?= url('rifas/prestacao', ['id' => $l['id']]) ?>"><?= icon('receipt') ?> <?= $prest ? 'Refazer prestação' : 'Prestação de contas' ?></a><?php endif; ?>
    <?php if ($receber && in_array($st, ['prestacao_realizada', 'com_divergencia'], true)): ?><button class="btn btn-success" data-open="#m-conferir"><?= icon('check-circle') ?> Conferir</button><?php endif; ?>
    <?php if (Auth::isAdmin() && $st === 'com_divergencia' && $prest): ?><button class="btn btn-secondary" data-open="#m-resolver-divergencia"><?= icon('shield') ?> Resolver divergência</button><?php endif; ?>
    <?php if ($editar && !Auth::isScoped()): ?>
    <div class="dropdown" data-dropdown>
      <button class="btn btn-secondary btn-icon" data-dropdown-toggle aria-label="Mais ações"><?= icon('more') ?></button>
      <div class="dropdown-menu">
        <?php if ($entregar && !in_array($st, ['finalizado', 'cancelado'], true)): ?><a href="<?= url('rifas/editar', ['id' => $l['id']]) ?>"><?= icon('edit') ?> Editar lote</a><?php endif; ?>
        <?php if ($receber && $prest && Financeiro::toCents(Rifa::valorPendente($l)) > 0 && $st !== 'cancelado'): ?><button data-open="#m-pagamento"><?= icon('dollar') ?> Pagamento complementar</button><?php endif; ?>
        <?php if (Auth::can('relatorios')): ?><a href="<?= url('relatorios/exportar', ['tipo' => 'lote_rifa', 'id' => $l['id'], 'formato' => 'pdf']) ?>"><?= icon('download') ?> Comprovante (PDF)</a><?php endif; ?>
        <button onclick="window.print()"><?= icon('printer') ?> Imprimir</button>
        <?php if ($entregar && !in_array($st, ['finalizado', 'cancelado'], true)): ?><div class="sep"></div><button data-open="#m-cancelar" style="color:var(--danger)"><?= icon('ban') ?> Cancelar / anular lote</button><?php endif; ?>
      </div>
    </div>
    <?php endif; ?>
  </div>
</div>

<?php if ($st === 'cancelado'): ?>
  <div class="alert alert-danger mb-3"><?= icon('ban') ?><div><b>Lote cancelado</b><?= e($l['motivo_cancelamento']) ?></div></div>
<?php else: ?>
<div class="card mb-3"><div class="card-body">
  <div class="stepper">
    <?php $i = 0; foreach ($flow as $k => $lab):
      $cls = $i < $pos ? 'done' : ($i === $pos ? 'current' : '');
      if ($i === $pos && in_array($st, ['em_atraso', 'com_divergencia'], true)) { $cls = 'is-alert'; $lab = Rifa::STATUS[$st][0]; }
      if ($i === $pos && $st === 'finalizado') $cls = 'done'; ?>
      <div class="step <?= $cls ?>"><div class="sd"><?= $cls === 'done' ? '✓' : ($cls === 'is-alert' ? '!' : $i + 1) ?></div><?= e($lab) ?></div>
    <?php $i++; endforeach; ?>
  </div>
  <?php if ($atrasado): ?><div class="alert alert-danger mt-2"><?= icon('alert') ?><div><b>Prestação de contas em atraso</b>O prazo terminou em <?= br_date($l['data_prevista']) ?> (<?= days_between($l['data_prevista'], today()) ?> dia(s) de atraso).</div></div><?php endif; ?>
  <?php if ($st === 'com_divergencia'): ?><div class="alert alert-warning mt-2"><?= icon('alert') ?><div><b>Divergência encontrada</b><?= $calc['pendentes'] ? $calc['pendentes'] . ' rifa(s) sem destino informado. ' : '' ?><?= Financeiro::toCents($l['diferenca']) !== 0 ? 'Diferença de ' . money($l['diferenca']) . ' entre o valor esperado e o entregue.' : '' ?></div></div><?php endif; ?>
  <?php if ($st === 'em_andamento' && $prest && $l['data_prevista_2']): ?><div class="alert alert-info mt-2"><?= icon('clock') ?><div><b>Prazo de regularização em andamento</b>O déficit financeiro pode ser regularizado até <?= br_date($l['data_prevista_2']) ?>.</div></div><?php endif; ?>
  <?php if ($l['resolucao_divergencia'] === 'perdoada'): ?><div class="alert alert-info mt-2"><?= icon('check-circle') ?><div><b>Diferença perdoada pelo diretor</b>Não há valor pendente para cobrança.</div></div><?php endif; ?>
</div></div>
<?php endif; ?>

<div class="kpis">
  <?= kpi('Rifas entregues', num($l['quantidade']), 'ticket', 'info', 'Valor total ' . money(money_from_cents((int) $l['quantidade'] * Financeiro::toCents($l['valor_unitario'])))) ?>
  <?= kpi('Vendidas', $prest ? num($l['qtd_vendida']) : '—', 'trending', 'violet', $prest ? pct($calc['percentual']) . ' do lote' : 'Informado na prestação') ?>
  <?= kpi('Devolvidas / perdidas', num($l['qtd_devolvida']) . ' <span class="muted" style="font-size:16px">/ ' . num($l['qtd_perdida']) . '</span>', 'undo', 'warning', $restante . ' em aberto') ?>
  <?= kpi('Recebido', $prest ? money($l['valor_entregue']) : '—', 'wallet', $prest && $l['diferenca'] < 0 ? 'danger' : 'success', $prest ? 'Esperado ' . money($l['valor_esperado']) : 'Aguardando prestação') ?>
</div>

<div class="grid grid-main">
  <div class="stack">
    <div class="card">
      <div class="card-head"><h3>Dados do lote</h3></div>
      <div class="card-body props">
        <div class="prop"><small>Turma responsável</small><b><?= e($l['turma_nome']) ?></b></div>
        <div class="prop"><small>Líder responsável</small><b><?= e($l['lider_nome'] ?: '—') ?></b></div>
        <div class="prop"><small>Recebido na turma por</small><b><?= e($l['recebedor_turma'] ?: '—') ?></b></div>
        <div class="prop"><small>Entregue por</small><b><?= e($l['entregador_nome'] ?? '—') ?></b></div>
        <div class="prop"><small>Data de entrega</small><b><?= br_date($l['data_entrega']) ?></b></div>
        <div class="prop"><small>Prazo de prestação</small><b><?= br_date($l['data_prevista']) ?></b></div>
        <?php if ($l['data_prevista_2']): ?><div class="prop"><small>Prazo para regularização</small><b><?= br_date($l['data_prevista_2']) ?><?= $prazoRegularizacaoVencido ? ' · vencido' : '' ?></b></div><?php endif; ?>
        <div class="prop"><small>Valor unitário</small><b><?= money($l['valor_unitario']) ?></b></div>
        <?php if ($l['numero_inicial']): ?><div class="prop"><small>Numeração</small><b class="mono"><?= $l['numero_inicial'] ?> – <?= $l['numero_final'] ?></b></div><?php endif; ?>
        <div class="prop"><small>Data da prestação</small><b><?= br_date($l['data_prestacao']) ?></b></div>
        <div class="prop"><small>Prestado por</small><b><?= e($l['prestacao_responsavel'] ?: '—') ?></b></div>
        <div class="prop"><small>Recebido por</small><b><?= e($l['recebedor_nome'] ?? '—') ?></b></div>
        <div class="prop"><small>Conferência</small><b><?= $l['conferencia'] ? badge(Rifa::CONFERENCIA[$l['conferencia']][0], Rifa::CONFERENCIA[$l['conferencia']][1]) : '—' ?></b><?= $l['conferente_nome'] ? '<div class="xs muted">' . e($l['conferente_nome']) . ($l['conferido_em'] ? ' · ' . br_datetime($l['conferido_em']) : '') . '</div>' : '' ?></div>
      </div>
      <?php if ($l['observacoes']): ?><div class="card-foot" style="justify-content:flex-start;background:none"><div class="small"><b>Observações:</b> <?= nl2br(e($l['observacoes'])) ?></div></div><?php endif; ?>
    </div>

    <div class="card">
      <div class="card-head"><div><h3>Devoluções</h3><p>Rifas devolvidas não são contabilizadas como vendidas</p></div><span class="badge badge-plain"><?= num($l['qtd_devolvida']) ?> rifa(s)</span></div>
      <?php if ($devolucoes): ?>
      <div class="table-wrap"><table class="table table-compact">
        <thead><tr><th>Data</th><th class="num">Qtd.</th><th>Devolvido por</th><th>Recebido por</th><th>Observações</th></tr></thead>
        <tbody><?php foreach ($devolucoes as $d): ?>
          <tr><td class="small nowrap"><?= br_date($d['data_devolucao']) ?></td><td class="num strong"><?= num($d['quantidade']) ?></td><td><?= e($d['devolvido_por'] ?: '—') ?></td><td><?= e($d['recebedor'] ?? '—') ?></td>
            <td class="small"><?= $d['divergencia'] ? badge('Divergência', 'danger') . ' ' : '' ?><?= e($d['observacoes'] ?: '') ?><?= $d['numeros'] ? '<div class="xs muted mono">Nº ' . e($d['numeros']) . '</div>' : '' ?></td></tr>
        <?php endforeach; ?></tbody></table></div>
      <?php else: ?><?= empty_state('Nenhuma devolução registrada', '', 'undo') ?><?php endif; ?>
    </div>
  </div>

  <div class="stack">
    <div class="card">
      <div class="card-head"><div><h3>Cálculo da prestação</h3><p>Automático</p></div></div>
      <div class="card-body">
        <dl class="dl">
          <dt>Rifas entregues</dt><dd><?= num($l['quantidade']) ?></dd>
          <dt>− Vendidas</dt><dd><?= num($l['qtd_vendida']) ?></dd>
          <dt>− Devolvidas</dt><dd><?= num($l['qtd_devolvida']) ?></dd>
          <dt>− Perdidas</dt><dd><?= num($l['qtd_perdida']) ?></dd>
          <dt class="total">= Pendentes</dt><dd class="total <?= $restante ? 'neg' : 'pos' ?>"><?= num($restante) ?></dd>
          <dt>Valor esperado</dt><dd><?= money($prest ? $l['valor_esperado'] : 0) ?></dd>
          <dt>Valor entregue</dt><dd><?= money($l['valor_entregue']) ?></dd>
          <dt class="total">Diferença</dt><dd class="total <?= $l['diferenca'] < 0 ? 'neg' : 'pos' ?>"><?= money($l['diferenca']) ?></dd>
        </dl>
      </div>
    </div>
    <div class="card">
      <div class="card-head"><div><h3>Histórico do lote</h3><p>Entregas, alterações e conferências</p></div></div>
      <div class="card-body">
        <ul class="timeline">
          <?php foreach ($historico as $h): ?>
            <li><span class="tl-dot" style="border-color:var(--<?= in_array($h['status_novo'], ['em_atraso', 'com_divergencia', 'cancelado'], true) ? 'danger' : ($h['status_novo'] === 'finalizado' ? 'success' : 'primary') ?>)"></span>
              <div class="tl-title"><?= e($h['acao']) ?></div>
              <div class="tl-meta"><?= e($h['usuario_nome'] ?? 'Sistema') ?> · <?= br_datetime($h['criado_em']) ?></div>
              <?php if ($h['status_anterior'] !== $h['status_novo'] && $h['status_novo']): ?><div class="mt-1"><?= Rifa::statusBadge($h['status_novo']) ?></div><?php endif; ?>
              <?php if ($h['detalhes']): ?><div class="tl-text"><?= e($h['detalhes']) ?></div><?php endif; ?></li>
          <?php endforeach; ?>
        </ul>
      </div>
    </div>
  </div>
</div>

<!-- Modais -->
<dialog class="modal" id="m-entregar"><form method="post" action="<?= url('rifas/entregar', ['id' => $l['id']]) ?>"><?= csrf_field() ?>
  <div class="modal-head"><div><h3>Entregar lote à turma</h3><p><?= num($l['quantidade']) ?> rifas · <?= e($l['turma_nome']) ?></p></div><button class="btn btn-ghost btn-icon btn-sm" data-close><?= icon('x') ?></button></div>
  <div class="modal-body"><div class="field"><label>Responsável pelo recebimento na turma</label><input type="text" name="recebedor_turma" value="<?= e($l['recebedor_turma'] ?: $l['lider_nome']) ?>"></div><p class="small text-2 mt-2">Data de entrega: <b><?= date('d/m/Y') ?></b> · registrado por <b><?= e(Auth::user()['nome']) ?></b></p></div>
  <div class="modal-foot"><button class="btn btn-secondary" data-close>Cancelar</button><button class="btn btn-primary"><?= icon('truck') ?> Confirmar entrega</button></div></form></dialog>

<dialog class="modal" id="m-devolucao"><form method="post" action="<?= url('rifas/devolucao', ['id' => $l['id']]) ?>"><?= csrf_field() ?>
  <div class="modal-head"><div><h3>Registrar devolução</h3><p>Devolução parcial ou total · <?= $restante ?> rifa(s) em aberto</p></div><button class="btn btn-ghost btn-icon btn-sm" data-close><?= icon('x') ?></button></div>
  <div class="modal-body form-grid">
    <div class="field col-4"><label class="req">Quantidade</label><input type="number" name="quantidade" min="1" max="<?= $restante ?>" value="<?= $restante ?>" required></div>
    <div class="field col-8"><label>Devolvido por</label><input type="text" name="devolvido_por" value="<?= e($l['lider_nome']) ?>"></div>
    <div class="field col-12"><label>Números das rifas devolvidas</label><input type="text" name="numeros" placeholder="Opcional (ex.: 051–060)"></div>
    <div class="field col-12"><label>Observações</label><textarea name="observacoes" placeholder="Registre qualquer divergência encontrada"></textarea></div>
    <label class="check col-12"><input type="checkbox" name="divergencia" value="1"> <span>Há divergência (notificar no painel dos administradores)</span></label>
    <p class="xs muted col-12">Data registrada automaticamente: <?= date('d/m/Y') ?>. Recebido por: <?= e(Auth::user()['nome']) ?>.</p>
  </div>
  <div class="modal-foot"><button class="btn btn-secondary" data-close>Cancelar</button><button class="btn btn-primary"><?= icon('check') ?> Registrar</button></div></form></dialog>

<dialog class="modal" id="m-conferir"><form method="post" action="<?= url('rifas/conferir', ['id' => $l['id']]) ?>" data-scope><?= csrf_field() ?>
  <div class="modal-head"><div><h3>Conferência da prestação</h3><p>Esperado <?= money($l['valor_esperado']) ?> · Entregue <?= money($l['valor_entregue']) ?></p></div><button class="btn btn-ghost btn-icon btn-sm" data-close><?= icon('x') ?></button></div>
  <div class="modal-body">
    <div class="choice-grid">
      <?php foreach (Rifa::CONFERENCIA as $k => [$lab, $tone]): if ($k === 'aprovada' && ($calc['divergente'] || $st === 'com_divergencia')) continue; ?>
        <label class="choice"><input type="radio" name="conferencia" value="<?= $k ?>" <?= $k === ($calc['divergente'] ? 'divergencia' : 'aprovada') ? 'checked' : '' ?>><span class="choice-body"><?= badge($lab, $tone) ?></span></label>
      <?php endforeach; ?>
    </div>
    <ul class="small text-2 mt-2" style="padding-left:18px">
      <li><b>Aprovada</b>: finaliza o lote.</li><li><b>Pendente</b>: mantém aguardando nova conferência.</li>
      <li><b>Com divergência</b>: mantém no painel de pendências.</li><li><b>Rejeitada</b>: a turma deve refazer a prestação.</li>
    </ul>
    <?php if (Financeiro::toCents(Rifa::valorPendente($l)) > 0): ?>
      <label class="check mt-2" data-show-when="conferencia=aprovada"><input type="checkbox" name="aprovar_com_pendencia" value="1"> <span>Aprovar mesmo com <?= money(Rifa::valorPendente($l)) ?> pendente</span></label>
    <?php endif; ?>
    <div class="field mt-2"><label>Observações da conferência</label><textarea name="observacoes"></textarea></div>
  </div>
  <div class="modal-foot"><button class="btn btn-secondary" data-close>Cancelar</button><button class="btn btn-primary"><?= icon('check') ?> Registrar conferência</button></div></form></dialog>

<?php if (Auth::isAdmin() && $st === 'com_divergencia' && $prest): ?>
<dialog class="modal" id="m-resolver-divergencia"><form method="post" action="<?= url('rifas/resolver-divergencia', ['id' => $l['id']]) ?>"><?= csrf_field() ?>
  <div class="modal-head"><div><h3>Resolver divergência</h3><p>Decisão exclusiva do diretor · lote <?= e($l['codigo']) ?></p></div><button class="btn btn-ghost btn-icon btn-sm" data-close><?= icon('x') ?></button></div>
  <div class="modal-body">
    <div class="field"><label class="req">Decisão</label><select name="acao_resolucao" required>
      <option value="">Selecione…</option>
      <option value="finalizar_com_ressalva">Finalizar com ressalva</option>
      <?php if ($calc['pendentes'] === 0 && Financeiro::toCents($calc['diferenca']) < 0): ?><option value="perdoar_diferenca">Perdoar diferença financeira</option><?php endif; ?>
      <option value="estornar_para_correcao">Estornar para correção</option>
    </select></div>
    <div class="field mt-2"><label class="req">Justificativa</label><textarea name="justificativa" required></textarea></div>
  </div>
  <div class="modal-foot"><button class="btn btn-secondary" data-close>Voltar</button><button class="btn btn-primary"><?= icon('check') ?> Registrar decisão</button></div></form></dialog>
<?php endif; ?>

<dialog class="modal" id="m-pagamento"><form method="post" action="<?= url('rifas/pagamento', ['id' => $l['id']]) ?>"><?= csrf_field() ?>
  <div class="modal-head"><div><h3>Pagamento complementar</h3><p>Pendente: <?= money(Rifa::valorPendente($l)) ?></p></div><button class="btn btn-ghost btn-icon btn-sm" data-close><?= icon('x') ?></button></div>
  <div class="modal-body form-grid">
    <div class="field col-6"><label class="req">Valor recebido</label><div class="input-group"><span class="addon">R$</span><input type="text" name="valor" inputmode="decimal" value="<?= e(str_replace('.', ',', Rifa::valorPendente($l))) ?>" required></div></div>
    <div class="field col-6"><label>Pago por</label><input type="text" name="pago_por" value="<?= e($l['lider_nome']) ?>"></div>
    <div class="field col-12"><label>Observações</label><input type="text" name="observacoes"></div>
  </div>
  <div class="modal-foot"><button class="btn btn-secondary" data-close>Cancelar</button><button class="btn btn-primary"><?= icon('check') ?> Registrar pagamento</button></div></form></dialog>

<dialog class="modal" id="m-cancelar"><form method="post" action="<?= url('rifas/cancelar', ['id' => $l['id']]) ?>"><?= csrf_field() ?>
  <div class="modal-head"><div><h3>Cancelar / anular lote</h3><p>O registro será mantido no histórico.</p></div><button class="btn btn-ghost btn-icon btn-sm" data-close><?= icon('x') ?></button></div>
  <div class="modal-body"><div class="field"><label class="req">Motivo do cancelamento</label><textarea name="motivo" required></textarea></div>
    <?php if ($l['valor_entregue'] > 0): ?><div class="alert alert-warning mt-2"><?= icon('alert') ?><div class="small">O lançamento financeiro de <?= money($l['valor_entregue']) ?> deste lote será removido.</div></div><?php endif; ?></div>
  <div class="modal-foot"><button class="btn btn-secondary" data-close>Voltar</button><button class="btn btn-danger"><?= icon('ban') ?> Cancelar lote</button></div></form></dialog>
