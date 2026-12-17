<?php $edit = Auth::can('usuarios', 'editar'); $tones = ['admin' => 'primary', 'subadmin' => 'violet', 'coleta' => 'info', 'turma' => 'teal', 'organizador' => 'warning']; ?>
<div class="page-head">
  <div><div class="eyebrow"><?= icon('shield', 'icon-sm') ?> Acesso</div><h1>Usuários e permissões</h1><p>Contas de acesso, perfis, vínculo com turmas e permissões dos sub-administradores.</p></div>
  <?php if ($edit): ?><div class="page-actions"><a class="btn btn-primary" href="<?= url('usuarios/form') ?>"><?= icon('plus') ?> Novo usuário</a></div><?php endif; ?>
</div>

<?php if ($link): ?>
<div class="alert alert-success mb-3"><?= icon('key') ?><div style="flex:1;min-width:0"><b>Link de redefinição gerado para <?= e($link['nome']) ?> (<?= e($link['email']) ?>)</b>
  <span class="small">Válido por 1 hora e de uso único. Envie para a pessoa por um canal seguro.</span>
  <div class="code-box mt-1"><span style="flex:1"><?= e($link['url']) ?></span><button class="btn btn-secondary btn-xs" data-copy="<?= e($link['url']) ?>"><?= icon('copy', 'icon-sm') ?> Copiar</button></div></div></div>
<?php endif; ?>

<div class="kpis">
  <?php foreach (Auth::ROLES as $k => $label): if ($k === 'organizador' && !Auth::perfilHabilitado($k) && empty($counts[$k])) continue; ?>
    <?= kpi($label, num($counts[$k] ?? 0), ['admin' => 'shield', 'subadmin' => 'key', 'coleta' => 'box', 'turma' => 'users', 'organizador' => 'school'][$k], ['admin' => '', 'subadmin' => 'violet', 'coleta' => 'info', 'turma' => 'teal', 'organizador' => 'warning'][$k], 'contas ativas') ?>
  <?php endforeach; ?>
</div>

<?php if ($resets): ?>
<div class="card mb-3">
  <div class="card-head"><div><h3>Solicitações de redefinição de senha</h3><p>Pedidos feitos em “Esqueceu a senha?” ainda válidos</p></div><span class="badge badge-warning"><?= count($resets) ?></span></div>
  <ul class="list"><?php foreach ($resets as $r): ?>
    <li class="list-item"><span class="li-icon"><?= icon('key') ?></span><div class="li-main"><div class="li-title"><?= e($r['nome']) ?></div><div class="li-sub"><?= e($r['email']) ?> · solicitado em <?= br_datetime($r['criado_em']) ?></div></div>
      <form method="post" action="<?= url('usuarios/link-senha') ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $r['usuario_id'] ?>"><button class="btn btn-secondary btn-sm"><?= icon('refresh') ?> Gerar link para enviar</button></form></li>
  <?php endforeach; ?></ul>
</div>
<?php endif; ?>

<div class="card">
  <form class="table-toolbar" method="get" data-autosubmit>
    <input type="hidden" name="r" value="usuarios">
    <div class="input-icon search"><?= icon('search') ?><input type="search" placeholder="Buscar por nome ou e-mail…" data-table-search="#tbl-usuarios"></div>
    <select name="perfil"><option value="">Todos os perfis</option><?php foreach (Auth::ROLES as $k => $l): ?><option value="<?= $k ?>" <?= selected($f['perfil'], $k) ?>><?= e($l) ?></option><?php endforeach; ?></select>
    <select name="turma_id"><option value="">Todas as turmas</option><?php foreach ($turmas as $t): ?><option value="<?= $t['id'] ?>" <?= selected($f['turma_id'], $t['id']) ?>><?= e($t['nome']) ?></option><?php endforeach; ?></select>
  </form>
  <div class="table-wrap">
    <table class="table" id="tbl-usuarios" data-sortable>
      <thead><tr><th data-sort>Usuário</th><th data-sort>Perfil</th><th data-sort>Turma</th><th>Rifas</th><th data-sort>Último acesso</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($usuarios as $u): ?>
        <tr>
          <td><div class="cell-user"><span class="avatar"><?= e(initials($u['nome'])) ?></span><div><div class="cell-title"><?= e($u['nome']) ?> <?= (int) $u['id'] === Auth::id() ? '<span class="tag">você</span>' : '' ?></div><div class="cell-sub"><?= e($u['email']) ?></div></div></div></td>
          <td><?= badge(Auth::ROLES[$u['perfil']] ?? $u['perfil'], $tones[$u['perfil']] ?? 'neutral') ?></td>
          <td><?= e($u['turma_nome'] ?? '—') ?></td>
          <td class="small"><?php if ($u['perfil'] === 'admin'): ?><span class="muted">Total</span><?php else: ?>
            <?= $u['pode_entregar_rifas'] ? '<span class="tag">Entrega</span> ' : '' ?><?= $u['pode_receber_rifas'] ? '<span class="tag">Recebimento</span>' : '' ?><?= !$u['pode_entregar_rifas'] && !$u['pode_receber_rifas'] ? '<span class="muted">—</span>' : '' ?><?php endif; ?></td>
          <td class="small text-2" data-value="<?= e($u['ultimo_login']) ?>"><?= $u['ultimo_login'] ? br_datetime($u['ultimo_login']) : 'Nunca acessou' ?></td>
          <td><?= $u['ativo'] ? badge('Ativo', 'success') : badge('Inativo', 'muted') ?></td>
          <td class="actions">
            <?php if ($edit && ($u['perfil'] !== 'admin' || Auth::isAdmin()) && ($u['perfil'] !== 'subadmin' || Auth::isAdmin())): ?>
              <a class="btn btn-ghost btn-icon btn-sm" href="<?= url('usuarios/form', ['id' => $u['id']]) ?>" title="Editar"><?= icon('edit') ?></a>
              <?php if (Auth::isAdmin()): ?>
              <form method="post" action="<?= url('usuarios/link-senha') ?>" style="display:inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $u['id'] ?>"><button class="btn btn-ghost btn-icon btn-sm" title="Gerar link de redefinição de senha"><?= icon('key') ?></button></form>
              <?php endif; ?>
              <?php if ($u['perfil'] !== 'admin' && (int) $u['id'] !== Auth::id()): ?>
              <form method="post" action="<?= url('usuarios/status') ?>" style="display:inline" data-confirm="<?= $u['ativo'] ? 'Desativar o acesso deste usuário?' : 'Reativar o acesso deste usuário?' ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $u['id'] ?>"><button class="btn btn-ghost btn-icon btn-sm" title="<?= $u['ativo'] ? 'Desativar' : 'Ativar' ?>"><?= icon($u['ativo'] ? 'ban' : 'refresh') ?></button></form>
              <form method="post" action="<?= url('usuarios/excluir') ?>" style="display:inline" data-confirm="Excluir de vez a conta de <?= e($u['nome']) ?>? Ela perde o acesso e não pode ser recuperada. Doações, rifas e lançamentos feitos por ela continuam no sistema."><?= csrf_field() ?><input type="hidden" name="id" value="<?= $u['id'] ?>"><button class="btn btn-ghost btn-icon btn-sm" title="Excluir conta"><?= icon('trash') ?></button></form>
              <?php endif; ?>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$usuarios): ?><tr data-empty><td colspan="7"><?= empty_state('Nenhum usuário encontrado', '', 'users') ?></td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
