<?php /* Aviso do painel: turmas que devem valor das rifas (perdidas ou diferença no esperado). Cada perfil vê só as turmas que pode ver. */
$difs = Rifa::turmasComDiferenca();
if ($difs): ?>
<div class="alert alert-warning mb-3"><?= icon('alert') ?><div>
  <b><?= count($difs) === 1 ? 'Uma turma está' : count($difs) . ' turmas estão' ?> com diferença no valor das rifas</b>
  <span class="small">O valor que falta sai da parte da sala até a organização registrar o pagamento.</span>
  <ul class="small mt-1" style="margin:4px 0 0;padding-left:18px">
    <?php foreach ($difs as $d): ?><li><a href="<?= url('rifas', ['turma_id' => $d['turma_id']]) ?>"><b><?= e($d['turma_nome']) ?></b></a>: faltam <b><?= money($d['falta']) ?></b><?= $d['perdidas'] ? ' · ' . num($d['perdidas']) . ' rifa(s) perdida(s)' : '' ?> · <?= $d['lotes'] ?> lote(s)</li><?php endforeach; ?>
  </ul>
</div></div>
<?php endif; ?>
