<?php $edit = Auth::can('patrocinio', 'editar'); $T = PatrocinioController::TIPOS; ?>
<div class="page-head">
  <div><div class="eyebrow"><?= icon('handshake', 'icon-sm') ?> Parcerias</div><h1>Patrocínio</h1><p>Patrocinadores e contribuições em dinheiro, cestas, produtos e outros.</p></div>
  <?php if ($edit): ?><div class="page-actions"><button class="btn btn-primary" data-open="#modal-pat" data-fill='{"id":"","destino":"evento","turma_id":"","nome":"","cpf":"","cnpj":"","contato_nome":"","telefone":"","email":"","localizacao":"","video_url":"","observacoes":"","tem_logo":"0","remover_logo":0}'><?= icon('plus') ?> Novo patrocinador</button></div><?php endif; ?>
</div>

<div class="kpis">
  <?= kpi('Patrocinadores', num(count($pats)), 'handshake', '', num(count(array_filter($pats, fn($p) => $p['contribuicoes'] > 0))) . ' com contribuições') ?>
  <?php foreach ($T as $k => [$l, $ic, $tone]): $r = $porTipo[$k] ?? ['n' => 0, 'v' => 0, 'q' => 0]; ?>
    <?= kpi($l, $k === 'dinheiro' ? money($r['v']) : num($r['q']) . ' <span class="muted" style="font-size:14px">un.</span>', $ic, $tone, $r['n'] . ' contribuição(ões)' . ($k !== 'dinheiro' && $r['v'] > 0 ? ' · ~' . money($r['v']) : '')) ?>
  <?php endforeach; ?>
</div>

<div class="grid grid-main">
  <div class="card">
    <form class="table-toolbar" method="get" data-autosubmit><input type="hidden" name="r" value="patrocinio">
      <div class="input-icon search"><?= icon('search') ?><input type="search" placeholder="Buscar patrocinador…" data-table-search="#tbl-pat"></div>
      <select name="destino"><option value="">Todos os destinos</option><?php foreach (PatrocinioController::DESTINOS as $k => $l): ?><option value="<?= $k ?>" <?= selected($destino, $k) ?>><?= e($l) ?> (<?= (int) ($porDestino[$k] ?? 0) ?>)</option><?php endforeach; ?></select></form>
    <div class="table-wrap"><table class="table" id="tbl-pat" data-sortable>
      <thead><tr><th data-sort>Patrocinador</th><th data-sort>Patrocina</th><th data-sort>Contato</th><th data-sort="num" class="num">Contribuições</th><th data-sort="num" class="num">Dinheiro</th><th data-sort="num" class="num">Itens</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($pats as $p): ?>
        <tr><td><div class="cell-user"><?php if ($p['logo']): ?><img class="avatar" src="<?= e(base_path() . $p['logo']) ?>" alt="" style="object-fit:contain;background:#fff"><?php else: ?><span class="avatar" style="background:linear-gradient(135deg,#0f9d6b,#0e9aa7)"><?= e(initials($p['nome'])) ?></span><?php endif; ?><div><a class="cell-title" href="<?= url('patrocinio/ver', ['id' => $p['id']]) ?>"><?= e($p['nome']) ?></a><div class="cell-sub"><?= e($p['cnpj'] ?: $p['cpf'] ?: $p['documento'] ?: '') ?></div></div></div></td>
          <td><?= badge(PatrocinioController::destinoLabel($p), ['turma' => 'info', 'escola' => 'violet', 'evento' => 'neutral'][$p['destino']] ?? 'neutral') ?></td>
          <td class="small"><?= e($p['contato_nome'] ?: '—') ?><div class="cell-sub"><?= e($p['telefone']) ?></div></td>
          <td class="num"><?= $p['contribuicoes'] ?></td><td class="num strong"><?= money($p['total_dinheiro']) ?></td><td class="num"><?= num($p['total_itens']) ?></td>
          <td class="actions"><a class="btn btn-ghost btn-icon btn-sm" href="<?= url('patrocinio/ver', ['id' => $p['id']]) ?>"><?= icon('chevron-right') ?></a></td></tr>
      <?php endforeach; ?>
      <?php if (!$pats): ?><tr data-empty><td colspan="7"><?= empty_state('Nenhum patrocinador', 'Cadastre empresas e pessoas que apoiam o evento.', 'handshake') ?></td></tr><?php endif; ?>
      </tbody></table></div>
  </div>
  <div class="card">
    <div class="card-head"><div><h3>Contribuições recentes</h3></div></div>
    <?php if ($recentes): ?><ul class="list"><?php foreach ($recentes as $c): [$l, $ic, $tone] = $T[$c['tipo']]; ?>
      <li class="list-item"><span class="li-icon" style="background:var(--<?= $tone ?>-soft);color:var(--<?= $tone ?>-ink)"><?= icon($ic) ?></span>
        <div class="li-main"><div class="li-title"><?= e($c['nome']) ?></div><div class="li-sub"><?= e($c['descricao'] ?: $l) ?> · <?= br_date($c['data']) ?></div></div>
        <b class="small"><?= $c['tipo'] === 'dinheiro' ? money($c['valor']) : num($c['quantidade']) . ' un.' ?></b></li>
    <?php endforeach; ?></ul><?php else: ?><?= empty_state('Sem contribuições', '', 'gift') ?><?php endif; ?>
  </div>
</div>
<?php if ($edit) require __DIR__ . '/_modal.php'; ?>
