<?php $cobrar = Settings::get('rifa_perdida_cobrar') === '1'; $segundaAtiva = Settings::get('rifa_segunda_prestacao') === '1'; $old = old('lotes', []); ?>
<div class="page-head">
  <div><a href="<?= url('rifas') ?>" class="btn btn-ghost btn-sm" style="margin-left:-10px"><?= icon('arrow-left') ?> Rifas</a>
    <h1 class="mt-1"><?= $segunda ? 'Segunda prestação de contas geral' : 'Prestação de contas geral' ?></h1>
    <p><?= $segunda ? 'Registre um novo acerto para os lotes que ficaram com pendência.' : 'Acerte as contas das turmas de uma vez. Marque as linhas que vão ser registradas agora; as demais ficam como estão.' ?></p></div>
</div>

<div class="alert alert-info mb-3"><?= icon('info') ?><div><b>Segunda prestação de contas <?= $segundaAtiva ? 'ligada' : 'desligada' ?></b><?= $segunda
  ? 'Esta tela apresenta somente os lotes com pendência.'
  : 'Este fluxo apresenta lotes ainda sem prestação; lotes com pendência ficam disponíveis na opção de segunda prestação, se ativada.' ?>
  Se faltar dinheiro, o lote fica "Com pendência" e o valor faltante sai da parte da sala até o pagamento ser registrado.
  <?= $cobrar ? 'Rifas perdidas são cobradas.' : 'Rifas perdidas não são cobradas.' ?></div></div>

<?php if (!$lotes): ?>
  <div class="card"><?= empty_state('Nenhum lote aguardando prestação de contas', 'Todos os lotes entregues já foram acertados.', 'check-circle') ?></div>
<?php else: ?>
<form method="post" action="<?= url('rifas/acerto-geral', $segunda ? ['segunda' => 1] : []) ?>" class="card">
  <?= csrf_field() ?>
  <div class="table-toolbar"><label class="check"><input type="checkbox" data-check-rows> <span>Marcar todas as turmas</span></label>
    <span class="small muted">Registrado em <b><?= date('d/m/Y') ?></b> por <b><?= e(Auth::user()['nome']) ?></b></span></div>
  <div class="table-wrap">
    <table class="table table-compact" id="tbl-acerto-geral">
      <thead><tr><th></th><th>Turma / lote</th><th class="num">Rifas</th><th>Vendidas</th><th>Devolvidas</th><th>Perdidas</th><th>Valor recebido</th><th>Quem entregou</th><th class="num">Esperado</th><th class="num">Para a sala (<?= Rifa::percentualTurma() ?>%)</th></tr></thead>
      <tbody>
      <?php foreach ($lotes as $l): $o = $old[$l['id']] ?? []; $n = 'lotes[' . $l['id'] . ']'; $refaz = (bool) $l['data_prestacao']; ?>
        <tr data-acerto-row data-unit="<?= (float) $l['valor_unitario'] ?>" data-cobrar="<?= $cobrar ? 1 : 0 ?>" data-pct="<?= Rifa::percentualTurma() ?>">
          <td><label class="check"><input type="checkbox" name="<?= $n ?>[incluir]" value="1" <?= checked(!empty($o['incluir'])) ?> aria-label="Incluir <?= e($l['turma_nome']) ?>"></label></td>
          <td><div class="cell-title"><?= e($l['turma_nome']) ?></div><a class="mono small" href="<?= url('rifas/ver', ['id' => $l['id']]) ?>"><?= e($l['codigo']) ?></a> <?= Rifa::statusBadge($l['status']) ?></td>
          <td class="num"><?= num($l['quantidade']) ?><div class="cell-sub"><?= money($l['valor_unitario']) ?> cada</div></td>
          <td><input type="number" min="0" max="<?= (int) $l['quantidade'] ?>" name="<?= $n ?>[qtd_vendida]" value="<?= e($o['qtd_vendida'] ?? ($refaz ? $l['qtd_vendida'] : '')) ?>" style="width:84px" data-q="v"></td>
          <td><input type="number" min="0" name="<?= $n ?>[qtd_devolvida]" value="<?= e($o['qtd_devolvida'] ?? $l['qtd_devolvida']) ?>" style="width:84px"></td>
          <td><input type="number" min="0" name="<?= $n ?>[qtd_perdida]" value="<?= e($o['qtd_perdida'] ?? $l['qtd_perdida']) ?>" style="width:84px" data-q="p"></td>
          <td><div class="input-group" style="width:140px"><span class="addon">R$</span><input type="text" inputmode="decimal" name="<?= $n ?>[valor_entregue]" value="<?= e($o['valor_entregue'] ?? ($l['valor_entregue'] > 0 ? number_format((float) $l['valor_entregue'], 2, ',', '') : '')) ?>"></div></td>
          <td><input type="text" name="<?= $n ?>[prestacao_responsavel]" value="<?= e($o['prestacao_responsavel'] ?? ($l['prestacao_responsavel'] ?: $l['lider_nome'])) ?>" style="min-width:140px"></td>
          <td class="num strong" data-esperado>—</td>
          <td class="num pos" data-sala>—</td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div class="card-foot"><button class="btn btn-primary"><?= icon('check') ?> Registrar prestação das turmas marcadas</button></div>
</form>
<?php endif; ?>
