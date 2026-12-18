<?php
$cobrar = Settings::get('rifa_perdida_cobrar') === '1';
$segundaAtiva = Settings::get('rifa_segunda_prestacao') === '1';
$old = old('lotes', []);
$pct = Rifa::percentualTurma();
?>
<div class="page-head">
  <div><a href="<?= url('rifas') ?>" class="btn btn-ghost btn-sm" style="margin-left:-10px"><?= icon('arrow-left') ?> Rifas</a>
    <h1 class="mt-1"><?= $segunda ? 'Segunda prestação de contas geral' : 'Prestação de contas geral' ?></h1>
    <p><?= $segunda
      ? 'Lotes que ficaram com pendência. Corrija as quantidades se mudaram e informe só o dinheiro que cada turma trouxe agora: o sistema soma ao que já foi recebido.'
      : 'Acerte as contas das turmas de uma vez. Ao digitar numa linha ela é marcada; só as linhas marcadas são registradas.' ?></p></div>
</div>

<div class="alert alert-info mb-3"><?= icon('info') ?><div>
  <b><?= $segunda ? 'Segunda prestação' : 'Como funciona' ?></b>
  Se faltar dinheiro, o lote fica "Com pendência" e o valor faltante sai da parte da sala até ser pago.
  <?= $cobrar ? 'Rifas perdidas são cobradas.' : 'Rifas perdidas não são cobradas.' ?>
  <?php if (!$segunda): ?>Segunda prestação de contas <?= $segundaAtiva ? 'ligada: lotes com pendência poderão ser acertados de novo.' : 'desligada: a falta é quitada registrando o pagamento no lote.' ?><?php endif; ?>
  Se uma linha tiver erro, nada é gravado e a tela volta com o que foi digitado.</div></div>

<?php if (!$lotes): ?>
  <div class="card"><?= empty_state($segunda ? 'Nenhum lote com pendência' : 'Nenhum lote aguardando prestação de contas', $segunda ? 'Não há segunda prestação a fazer.' : 'Todos os lotes entregues já foram acertados.', 'check-circle') ?></div>
<?php else: ?>
<form method="post" action="<?= url('rifas/acerto-geral', $segunda ? ['segunda' => 1] : []) ?>" class="card" data-acerto-geral>
  <?= csrf_field() ?>
  <div class="table-toolbar">
    <label class="check"><input type="checkbox" data-check-rows> <span>Marcar todas as turmas</span></label>
    <button type="button" class="btn btn-ghost btn-sm" data-completar-devolvidas title="Nas linhas com vendidas preenchidas, as rifas que sobraram viram devolvidas"><?= icon('refresh', 'icon-sm') ?> O resto foi devolvido</button>
    <span class="small muted" style="margin-left:auto">Registrado em <b><?= date('d/m/Y') ?></b> por <b><?= e(Auth::user()['nome']) ?></b></span></div>
  <div class="table-wrap">
    <table class="table table-compact" id="tbl-acerto-geral">
      <thead><tr><th></th><th>Turma / lote</th><th class="num">Rifas</th><th>Vendidas</th><th>Devolvidas</th><th>Perdidas</th>
        <?php if ($segunda): ?><th class="num">Já recebido</th><th>Trazido agora</th><?php else: ?><th>Valor recebido</th><?php endif; ?>
        <th>Quem entregou</th><th class="num">Esperado</th><th>Resultado</th></tr></thead>
      <tbody>
      <?php foreach ($lotes as $l): $o = $old[$l['id']] ?? []; $n = 'lotes[' . $l['id'] . ']'; $refaz = (bool) $l['data_prestacao']; ?>
        <tr data-acerto-row data-qtd="<?= (int) $l['quantidade'] ?>" data-unit="<?= (float) $l['valor_unitario'] ?>" data-cobrar="<?= $cobrar ? 1 : 0 ?>" data-pct="<?= $pct ?>" data-anterior="<?= $refaz ? Financeiro::toCents($l['valor_entregue']) : 0 ?>">
          <td><label class="check"><input type="checkbox" name="<?= $n ?>[incluir]" value="1" <?= checked(!empty($o['incluir'])) ?> aria-label="Incluir <?= e($l['turma_nome']) ?>"></label></td>
          <td><div class="cell-title"><?= e($l['turma_nome']) ?></div><a class="mono small" href="<?= url('rifas/ver', ['id' => $l['id']]) ?>"><?= e($l['codigo']) ?></a> <?= Rifa::statusBadge($l['status']) ?></td>
          <td class="num"><?= num($l['quantidade']) ?><div class="cell-sub"><?= money($l['valor_unitario']) ?> cada</div></td>
          <td><input type="number" min="0" max="<?= (int) $l['quantidade'] ?>" name="<?= $n ?>[qtd_vendida]" value="<?= e($o['qtd_vendida'] ?? ($refaz ? $l['qtd_vendida'] : '')) ?>" style="width:76px" data-q="v"></td>
          <td><input type="number" min="0" name="<?= $n ?>[qtd_devolvida]" value="<?= e($o['qtd_devolvida'] ?? $l['qtd_devolvida']) ?>" style="width:76px" data-q="d"></td>
          <td><input type="number" min="0" name="<?= $n ?>[qtd_perdida]" value="<?= e($o['qtd_perdida'] ?? $l['qtd_perdida']) ?>" style="width:76px" data-q="p"></td>
          <?php if ($refaz): ?>
          <td class="num"><?= money($l['valor_entregue']) ?><div class="cell-sub neg">faltam <?= money(Rifa::valorPendente($l)) ?></div></td>
          <td><div class="input-group" style="width:130px"><span class="addon">R$</span><input type="text" inputmode="decimal" name="<?= $n ?>[valor_agora]" value="<?= e($o['valor_agora'] ?? '') ?>" placeholder="0,00" data-q="valor"></div></td>
          <?php else: ?>
          <td><div class="input-group" style="width:130px"><span class="addon">R$</span><input type="text" inputmode="decimal" name="<?= $n ?>[valor_entregue]" value="<?= e($o['valor_entregue'] ?? '') ?>" data-q="valor"></div></td>
          <?php endif; ?>
          <td><input type="text" name="<?= $n ?>[prestacao_responsavel]" value="<?= e($o['prestacao_responsavel'] ?? ($l['prestacao_responsavel'] ?: $l['lider_nome'])) ?>" style="min-width:130px"></td>
          <td class="num strong" data-esperado>—</td>
          <td class="small" data-resultado style="min-width:150px">—</td>
        </tr>
      <?php endforeach; ?>
      </tbody>
      <tfoot><tr><td colspan="<?= $segunda ? 7 : 6 ?>" data-total-marcadas>Nenhuma turma marcada</td>
        <td class="num" data-total-recebido>—</td><td></td><td class="num" data-total-esperado>—</td><td data-total-resultado>—</td></tr></tfoot>
    </table>
  </div>
  <div class="card-foot"><span class="small muted" data-total-sala></span><button class="btn btn-primary"><?= icon('check') ?> Registrar <?= $segunda ? 'segunda prestação' : 'prestação' ?> das turmas marcadas</button></div>
</form>
<?php endif; ?>
