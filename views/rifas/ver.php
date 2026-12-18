<?php
$st = $l['status'];
$entregar = Auth::canHandleRifas('entregar');
$podeExcluir = Rifa::podeExcluir((int) $l['id']);
$editar = Auth::can('rifas', 'editar') && !Auth::isScoped();
$prest = (bool) $l['data_prestacao'];
$passo = Rifa::proximoPasso($l);
$aberto = !in_array($st, ['encerrado', 'cancelado'], true);
$falta = Rifa::faltaCents($l);
[$parteTurma, $parteEscola] = Rifa::divisao(Financeiro::toCents($l['valor_entregue']));
$pct = Rifa::percentualTurma();
$fillPagar = e(json_encode(['id' => $l['id'], 'info' => $l['codigo'] . ' · ' . $l['turma_nome'] . ' · faltam ' . money(money_from_cents($falta)), 'valor' => str_replace('.', ',', money_from_cents($falta))]));
// Stepper: Entregue → Acerto de contas → Encerrado
$pos = ['disponivel' => 1, 'com_turma' => 2, 'atrasado' => 2, 'pendente' => 2, 'encerrado' => 4][$st] ?? 0; // passo atual (1 a 3); 4 = tudo concluído
// Situação em uma frase: [tom, ícone, título, texto]
$situacao = match ($st) {
    'disponivel' => ['info', 'truck', 'Ainda não entregue', 'Entregue o lote à turma para começar as vendas.'],
    'com_turma'  => ['info', 'clock', 'Com a turma', 'Acerto de contas até ' . br_date($l['data_prevista']) . ' (faltam ' . max(0, days_between(today(), $l['data_prevista'])) . ' dia(s)).'],
    'atrasado'   => ['danger', 'alert', 'Prazo vencido', 'O prazo terminou em ' . br_date($l['data_prevista']) . ' (' . days_between($l['data_prevista'], today()) . ' dia(s) de atraso). Faça o acerto de contas ou prorrogue o prazo editando o lote.'],
    'pendente'   => ['warning', 'alert', 'Com pendência: ' . Rifa::resumoAcerto($calc), ($falta > 0 ? 'O valor faltante (' . money(money_from_cents($falta)) . ') sai da parte da sala até a organização registrar o pagamento.' : 'Faça a segunda prestação de contas quando a turma acertar.') . (Auth::isAdmin() ? ' Se não houver como receber, o diretor pode encerrar mesmo assim.' : '')],
    'encerrado'  => ['success', 'check-circle', $l['resolucao_divergencia'] ? 'Encerrado com diferença' : 'Tudo certo', $l['resolucao_divergencia'] === 'perdoada' ? 'O lote foi encerrado com falta de valor; não há valor a cobrar (veja o histórico).' : ($l['resolucao_divergencia'] ? 'O lote foi encerrado com diferença registrada (veja o histórico).' : 'As contas bateram e o lote foi encerrado.')],
    default      => null,
};
?>
<div class="page-head">
  <div><a href="<?= url('rifas') ?>" class="btn btn-ghost btn-sm" style="margin-left:-10px"><?= icon('arrow-left') ?> Rifas</a>
    <h1 class="mt-1"><span class="mono"><?= e($l['codigo']) ?></span> <?= Rifa::statusBadge($st) ?></h1>
    <p><?= e($l['turma_nome']) ?> · líder <?= e($l['lider_nome'] ?: '—') ?> · <?= num($l['quantidade']) ?> rifas × <?= money($l['valor_unitario']) ?></p></div>
  <div class="page-actions">
    <?php if ($passo && $st === 'disponivel'): ?><button class="btn btn-primary" data-open="#m-entregar"><?= icon('truck') ?> Entregar à turma</button>
    <?php elseif ($passo && $passo[1] === 'rifas/ver'): ?><button class="btn btn-primary" data-open="#m-pagar" data-fill='<?= $fillPagar ?>'><?= icon('dollar') ?> Registrar pagamento</button>
    <?php elseif ($passo): ?><a class="btn btn-primary" href="<?= url($passo[1], ['id' => $l['id']]) ?>"><?= icon($passo[2]) ?> <?= e($passo[0]) ?></a><?php endif; ?>
    <?php if ($st === 'pendente' && $falta > 0 && Rifa::podeAcertar($l) && Auth::canHandleRifas('receber')): ?><a class="btn btn-secondary" href="<?= url('rifas/acerto', ['id' => $l['id']]) ?>"><?= icon('receipt') ?> Segunda prestação de contas</a><?php endif; ?>
    <?php if (Auth::isAdmin() && $st === 'pendente'): ?><button class="btn btn-secondary" data-open="#m-encerrar"><?= icon('check-circle') ?> Encerrar mesmo assim</button><?php endif; ?>
    <?php if ($editar): ?>
    <div class="dropdown" data-dropdown>
      <button class="btn btn-secondary btn-icon" data-dropdown-toggle aria-label="Mais ações"><?= icon('more') ?></button>
      <div class="dropdown-menu">
        <?php if ($entregar && $aberto): ?><a href="<?= url('rifas/editar', ['id' => $l['id']]) ?>"><?= icon('edit') ?> Editar lote / prorrogar prazo</a><?php endif; ?>
        <?php if (Auth::can('relatorios')): ?><a href="<?= url('relatorios/exportar', ['tipo' => 'lote_rifa', 'id' => $l['id'], 'formato' => 'pdf']) ?>"><?= icon('download') ?> Comprovante (PDF)</a><?php endif; ?>
        <button type="button" data-print><?= icon('printer') ?> Imprimir</button>
        <?php if ($entregar && $aberto): ?><div class="sep"></div><button data-open="#m-cancelar" style="color:var(--danger)"><?= icon('ban') ?> Cancelar lote</button><?php endif; ?>
        <?php if ($podeExcluir): ?><div class="sep"></div><button data-open="#m-excluir-lote" style="color:var(--danger)"><?= icon('trash') ?> Excluir entrega</button><?php endif; ?>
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
    <?php foreach (['Entregue', 'Acerto de contas', 'Encerrado'] as $i => $lab):
      $cls = $i + 1 < $pos ? 'done' : ($i + 1 === $pos ? (in_array($st, ['atrasado', 'pendente'], true) ? 'is-alert' : 'current') : ''); ?>
      <div class="step <?= $cls ?>"><div class="sd"><?= $cls === 'done' ? '✓' : ($cls === 'is-alert' ? '!' : $i + 1) ?></div><?= e($lab) ?></div>
    <?php endforeach; ?>
  </div>
  <?php [$tom, $ic, $tit, $txt] = $situacao; ?>
  <div class="alert alert-<?= $tom ?> mt-2"><?= icon($ic) ?><div><b><?= e($tit) ?></b><?= e($txt) ?></div></div>
</div></div>
<?php endif; ?>

<div class="kpis">
  <?= kpi('Rifas do lote', num($l['quantidade']), 'ticket', 'info', 'Valor total ' . money(money_from_cents((int) $l['quantidade'] * Financeiro::toCents($l['valor_unitario'])))) ?>
  <?= kpi('Vendidas', $prest ? num($l['qtd_vendida']) : '—', 'trending', 'violet', $prest ? pct($calc['percentual']) . ' do lote' : 'Informado no acerto') ?>
  <?= kpi('Recebido', $prest ? money($l['valor_entregue']) : '—', 'wallet', $prest && $l['diferenca'] < 0 ? 'danger' : 'success', $prest ? 'de ' . money($l['valor_esperado']) . ' esperado' : 'Informado no acerto') ?>
</div>

<div class="grid grid-main">
  <div class="stack">
    <div class="card">
      <div class="card-head"><h3>Dados do lote</h3></div>
      <div class="card-body props">
        <div class="prop"><small>Turma</small><b><?= e($l['turma_nome']) ?></b></div>
        <div class="prop"><small>Líder</small><b><?= e($l['lider_nome'] ?: '—') ?></b></div>
        <div class="prop"><small>Recebido na turma por</small><b><?= e($l['recebedor_turma'] ?: '—') ?></b></div>
        <div class="prop"><small>Entregue em</small><b><?= br_date($l['data_entrega']) ?></b><div class="xs muted"><?= e($l['entregador_nome'] ?? '') ?></div></div>
        <div class="prop"><small>Prazo do acerto</small><b class="<?= $st === 'atrasado' ? 'neg' : '' ?>"><?= br_date($l['data_prevista']) ?></b></div>
        <div class="prop"><small>Valor unitário</small><b><?= money($l['valor_unitario']) ?></b></div>
        <?php if ($l['numero_inicial']): ?><div class="prop"><small>Numeração</small><b class="mono"><?= $l['numero_inicial'] ?> – <?= $l['numero_final'] ?></b></div><?php endif; ?>
        <?php if ($prest): ?>
        <div class="prop"><small>Acerto de contas</small><b><?= br_date($l['data_prestacao']) ?></b><div class="xs muted">por <?= e($l['prestacao_responsavel'] ?: '—') ?> · recebido por <?= e($l['recebedor_nome'] ?? '—') ?></div></div>
        <?php endif; ?>
      </div>
      <?php if ($l['observacoes']): ?><div class="card-foot" style="justify-content:flex-start;background:none"><div class="small"><b>Observações:</b> <?= nl2br(e($l['observacoes'])) ?></div></div><?php endif; ?>
    </div>
  </div>

  <div class="stack">
    <?php if ($prest): ?>
    <div class="card">
      <div class="card-head"><div><h3>Conta do lote</h3><p>Calculada automaticamente</p></div></div>
      <div class="card-body">
        <dl class="dl">
          <dt>Rifas do lote</dt><dd><?= num($l['quantidade']) ?></dd>
          <dt>Vendidas</dt><dd><?= num($l['qtd_vendida']) ?></dd>
          <dt>Devolvidas</dt><dd><?= num($l['qtd_devolvida']) ?></dd>
          <dt>Perdidas</dt><dd><?= num($l['qtd_perdida']) ?></dd>
          <dt class="total">Sem destino</dt><dd class="total <?= $calc['pendentes'] ? 'neg' : 'pos' ?>"><?= num($calc['pendentes']) ?></dd>
          <dt>Esperado</dt><dd><?= money($l['valor_esperado']) ?></dd>
          <dt>Recebido</dt><dd><?= money($l['valor_entregue']) ?></dd>
          <dt class="total">Diferença</dt><dd class="total <?= $l['diferenca'] < 0 ? 'neg' : 'pos' ?>"><?= money($l['diferenca']) ?></dd>
          <dt>Destinado à sala (<?= $pct ?>%)</dt><dd class="pos"><?= money(money_from_cents($parteTurma)) ?></dd>
          <dt>Escola (<?= 100 - $pct ?>%)</dt><dd><?= money(money_from_cents($parteEscola)) ?></dd>
          <?php if ($falta > 0): ?><dt>Falta pagar (sai da parte da sala)</dt><dd class="neg">− <?= money(money_from_cents($falta)) ?></dd>
          <dt class="total">Saldo da sala</dt><dd class="total <?= $parteTurma - $falta < 0 ? 'neg' : 'pos' ?>"><?= money(money_from_cents($parteTurma - $falta)) ?></dd><?php endif; ?>
        </dl>
      </div>
    </div>
    <?php endif; ?>
    <?php if ($recebimentos): $totRec = array_sum(array_map(fn($r) => Financeiro::toCents($r['valor']), $recebimentos)); ?>
    <div class="card">
      <div class="card-head"><div><h3>Recebimentos</h3><p>Cada entrada de dinheiro do lote, como está no Financeiro</p></div></div>
      <div class="table-wrap">
        <table class="table table-compact">
          <thead><tr><th>Data</th><th>Entrada</th><th class="num">Valor</th></tr></thead>
          <tbody>
          <?php foreach ($recebimentos as $r): ?>
            <tr><td class="small nowrap"><?= br_date($r['data']) ?></td>
              <td class="small"><?= e(str_contains($r['descricao'], 'Segunda prestação') ? 'Segunda prestação de contas' : (str_contains($r['descricao'], 'Pagamento de pendência') ? 'Pagamento de pendência' : 'Prestação de contas')) ?>
                <div class="cell-sub"><?= e(implode(' · ', array_filter([$r['usuario_nome'] ? 'por ' . $r['usuario_nome'] : null, $r['observacoes']]))) ?></div></td>
              <td class="num pos"><?= money($r['valor']) ?></td></tr>
          <?php endforeach; ?>
          </tbody>
          <tfoot><tr><td colspan="2">Total recebido</td><td class="num"><?= money(money_from_cents($totRec)) ?></td></tr></tfoot>
        </table>
      </div>
    </div>
    <?php endif; ?>
    <div class="card">
      <div class="card-head"><div><h3>Histórico</h3><p>Tudo o que aconteceu com o lote</p></div></div>
      <div class="card-body">
        <ul class="timeline">
          <?php foreach ($historico as $h): ?>
            <li><span class="tl-dot" style="border-color:var(--<?= in_array($h['status_novo'], ['atrasado', 'pendente', 'cancelado', 'em_atraso', 'com_divergencia'], true) ? 'danger' : (in_array($h['status_novo'], ['encerrado', 'finalizado'], true) ? 'success' : 'primary') ?>)"></span>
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

<?php if ($st === 'disponivel'): ?>
<dialog class="modal" id="m-entregar"><form method="post" action="<?= url('rifas/entregar', ['id' => $l['id']]) ?>"><?= csrf_field() ?>
  <div class="modal-head"><div><h3>Entregar lote à turma</h3><p><?= num($l['quantidade']) ?> rifas · <?= e($l['turma_nome']) ?></p></div><button class="btn btn-ghost btn-icon btn-sm" data-close><?= icon('x') ?></button></div>
  <div class="modal-body"><div class="field"><label>Quem recebeu na turma</label><input type="text" name="recebedor_turma" value="<?= e($l['recebedor_turma'] ?: $l['lider_nome']) ?>"></div><p class="small text-2 mt-2">Data de entrega: <b><?= date('d/m/Y') ?></b> · registrado por <b><?= e(Auth::user()['nome']) ?></b></p></div>
  <div class="modal-foot"><button class="btn btn-secondary" data-close>Cancelar</button><button class="btn btn-primary"><?= icon('truck') ?> Confirmar entrega</button></div></form></dialog>
<?php endif; ?>

<?php if ($falta > 0 && Rifa::podePagar()) require __DIR__ . '/_modal_pagar.php'; ?>

<?php if (Auth::isAdmin() && $st === 'pendente'): ?>
<dialog class="modal" id="m-encerrar"><form method="post" action="<?= url('rifas/encerrar', ['id' => $l['id']]) ?>"><?= csrf_field() ?>
  <div class="modal-head"><div><h3>Encerrar mesmo assim</h3><p><?= e(Rifa::resumoAcerto($calc)) ?></p></div><button class="btn btn-ghost btn-icon btn-sm" data-close><?= icon('x') ?></button></div>
  <div class="modal-body">
    <p class="small text-2"><?= Financeiro::toCents($calc['diferenca']) < 0 ? 'O valor que falta será <b>perdoado</b> e deixará de ser cobrado da turma.' : 'A diferença será aceita e o lote, encerrado.' ?> A decisão fica registrada no histórico.</p>
    <div class="field mt-2"><label class="req">Justificativa</label><textarea name="justificativa" required></textarea></div>
  </div>
  <div class="modal-foot"><button class="btn btn-secondary" data-close>Voltar</button><button class="btn btn-primary"><?= icon('check') ?> Encerrar lote</button></div></form></dialog>
<?php endif; ?>

<?php if ($entregar && $aberto): ?>
<dialog class="modal" id="m-cancelar"><form method="post" action="<?= url('rifas/cancelar', ['id' => $l['id']]) ?>"><?= csrf_field() ?>
  <div class="modal-head"><div><h3>Cancelar lote</h3><p>O registro será mantido no histórico.</p></div><button class="btn btn-ghost btn-icon btn-sm" data-close><?= icon('x') ?></button></div>
  <div class="modal-body"><div class="field"><label class="req">Motivo do cancelamento</label><textarea name="motivo" required></textarea></div>
    <?php if ($l['valor_entregue'] > 0): ?><div class="alert alert-warning mt-2"><?= icon('alert') ?><div class="small">O lançamento financeiro de <?= money($l['valor_entregue']) ?> deste lote será removido.</div></div><?php endif; ?></div>
  <div class="modal-foot"><button class="btn btn-secondary" data-close>Voltar</button><button class="btn btn-danger"><?= icon('ban') ?> Cancelar lote</button></div></form></dialog>
<?php endif; ?>
  <?php if ($podeExcluir): ?>
  <dialog class="modal" id="m-excluir-lote"><form method="post" action="<?= url('rifas/excluir', ['id' => $l['id']]) ?>">
    <?= csrf_field() ?>
    <div class="modal-head"><div><h3>Excluir entrega de rifas</h3><p><?= e($l['codigo']) ?> · <?= e($l['turma_nome']) ?></p></div><button class="btn btn-ghost btn-icon btn-sm" data-close><?= icon('x') ?></button></div>
    <div class="modal-body">
      <div class="alert alert-danger"><?= icon('alert') ?><div>Esta ação é permanente. A entrega, o histórico, devoluções e todos os lançamentos financeiros vinculados a este lote serão removidos.</div></div>
      <div class="field mt-2"><label class="req">Digite EXCLUIR para confirmar</label><input type="text" name="confirmacao" required autocomplete="off"></div>
    </div>
    <div class="modal-foot"><button class="btn btn-secondary" data-close>Voltar</button><button class="btn btn-danger"><?= icon('trash') ?> Excluir lote</button></div>
  </form></dialog>
  <?php endif; ?>
