<div class="page-head">
  <div><div class="eyebrow"><?= icon('history', 'icon-sm') ?> Rastreabilidade</div><h1>Histórico de ações</h1><p><?= num($total) ?> registro(s) — quem fez o quê e quando.</p></div>
</div>
<div class="card">
  <form class="table-toolbar" method="get" data-autosubmit>
    <input type="hidden" name="r" value="auditoria">
    <select name="modulo"><option value="">Todos os módulos</option><?php foreach ($modulos as $m): ?><option value="<?= e($m) ?>" <?= selected($f['modulo'], $m) ?>><?= e(Auth::MODULES[$m][0] ?? ucfirst($m)) ?></option><?php endforeach; ?></select>
    <select name="usuario_id"><option value="">Todos os usuários</option><?php foreach ($usuarios as $u): ?><option value="<?= $u['id'] ?>" <?= selected($f['usuario_id'], $u['id']) ?>><?= e($u['nome']) ?></option><?php endforeach; ?></select>
    <input type="date" name="de" value="<?= e($f['de']) ?>"><input type="date" name="ate" value="<?= e($f['ate']) ?>">
  </form>
  <div class="table-wrap"><table class="table table-compact">
    <thead><tr><th>Data</th><th>Usuário</th><th>Módulo</th><th>Ação</th><th>Detalhes</th><th>IP</th></tr></thead>
    <tbody><?php foreach ($logs as $l): ?>
      <tr><td class="small nowrap text-2"><?= br_datetime($l['criado_em']) ?></td><td class="small"><?= e($l['usuario_nome'] ?? 'Sistema') ?></td>
        <td><span class="tag"><?= e(Auth::MODULES[$l['modulo']][0] ?? ucfirst($l['modulo'])) ?></span></td>
        <td class="strong small"><?= e(ucfirst(str_replace('_', ' ', $l['acao']))) ?><?= $l['entidade_id'] ? ' <span class="muted">#' . (int) $l['entidade_id'] . '</span>' : '' ?></td>
        <td class="small text-2" style="max-width:420px"><?= e($l['detalhes']) ?></td><td class="xs muted mono"><?= e($l['ip']) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$logs): ?><tr data-empty><td colspan="6"><?= empty_state('Nenhum registro', '', 'history') ?></td></tr><?php endif; ?></tbody>
  </table></div>
  <?php if ($pages > 1): ?><div class="card-foot" style="justify-content:space-between"><span class="small muted">Página <?= $page ?> de <?= $pages ?></span><div class="btn-group">
    <?php if ($page > 1): ?><a class="btn btn-secondary btn-sm" href="<?= url('auditoria', array_filter($f) + ['p' => $page - 1]) ?>"><?= icon('arrow-left') ?> Anterior</a><?php endif; ?>
    <?php if ($page < $pages): ?><a class="btn btn-secondary btn-sm" href="<?= url('auditoria', array_filter($f) + ['p' => $page + 1]) ?>">Próxima <?= icon('arrow-right') ?></a><?php endif; ?></div></div><?php endif; ?>
</div>
