<?php
$isAdminAcc = $u && $u['perfil'] === 'admin';
$perfil = old('perfil', $u['perfil'] ?? 'coleta');
$descr = [
    'subadmin' => 'Acessa somente os módulos liberados abaixo pelo diretor.',
    'coleta'   => 'Aluno do 3º ano. Registra e confere os produtos entregues pela sua turma. Não vê pontuação, ranking, relatórios nem dados de outras turmas.',
    'turma'    => 'Acesso somente leitura aos produtos e às rifas da própria turma.',
    'organizador' => 'Conta da turma do 3º ano. Visualiza (somente leitura) os dados das salas que estão sob a sua organização.',
];
$organizador = Auth::perfilHabilitado('organizador') || $perfil === 'organizador';
?>
<div class="page-head">
  <div><a href="<?= url('usuarios') ?>" class="btn btn-ghost btn-sm" style="margin-left:-10px"><?= icon('arrow-left') ?> Usuários</a>
    <h1 class="mt-1"><?= $u ? 'Editar usuário' : 'Novo usuário' ?></h1><p>Defina o perfil de acesso e, se necessário, a turma vinculada.</p></div>
</div>

<form method="post" action="<?= url('usuarios/salvar') ?>" class="grid grid-side" data-scope>
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= e($u['id'] ?? '') ?>">
  <div class="stack">
    <div class="card"><div class="card-body">
      <div class="form-section">
        <div class="form-section-title">Dados da conta</div>
        <div class="form-section-desc">O e-mail é usado para entrar no sistema.</div>
        <div class="form-grid">
          <div class="field col-6"><label class="req">Nome completo</label><input type="text" name="nome" value="<?= e(old('nome', $u['nome'] ?? '')) ?>" required></div>
          <div class="field col-6"><label class="req">E-mail</label><input type="email" name="email" value="<?= e(old('email', $u['email'] ?? '')) ?>" required></div>
          <div class="field col-6"><label>Telefone</label><input type="tel" name="telefone" value="<?= e(old('telefone', $u['telefone'] ?? '')) ?>"></div>
          <div class="field col-6"><label class="<?= $u ? '' : 'req' ?>"><?= $u ? 'Nova senha' : 'Senha inicial' ?></label><input type="password" name="senha" minlength="6" <?= $u ? 'placeholder="Deixe em branco para manter"' : 'required' ?> autocomplete="new-password"></div>
        </div>
      </div>

      <?php if (!$isAdminAcc): ?>
      <div class="form-section">
        <div class="form-section-title">Perfil de acesso</div>
        <div class="form-section-desc">Cada usuário acessa somente as funções permitidas para sua função.</div>
        <div class="choice-grid">
          <?php foreach (['subadmin' => ['Sub-Administrador', 'key'], 'coleta' => ['Responsável de Coleta', 'box'], 'turma' => ['Turma (leitura)', 'users'], 'organizador' => ['Turma do 3º ano', 'school']] as $k => [$l, $ic]):
              if (($k === 'subadmin' && !Auth::isAdmin()) || ($k === 'organizador' && !$organizador)) continue; ?>
            <label class="choice"><input type="radio" name="perfil" value="<?= $k ?>" <?= $perfil === $k ? 'checked' : '' ?>><span class="choice-body"><span class="ci"><?= icon($ic) ?></span><?= e($l) ?></span></label>
          <?php endforeach; ?>
        </div>
        <?php foreach ($descr as $k => $d): ?><p class="small text-2 mt-2" data-show-when="perfil=<?= $k ?>"><?= icon('info', 'icon-sm') ?> <?= e($d) ?></p><?php endforeach; ?>
        <div class="form-grid mt-2" data-show-when="perfil=coleta|turma|organizador">
          <div class="field col-6"><label class="req">Turma vinculada</label>
            <select name="turma_id"><option value="">Selecione…</option>
              <?php foreach ($turmas as $t): ?><option value="<?= $t['id'] ?>" data-terceiro="<?= TurmasController::terceiroAno($t) ? 1 : 0 ?>" <?= selected(old('turma_id', $u['turma_id'] ?? $turmaPre), $t['id']) ?>><?= e($t['nome']) ?></option><?php endforeach; ?>
            </select><span class="hint">Coleta e 3º ano: turmas de 3º ano. Turma (leitura): 1º e 2º ano.</span></div>
        </div>
        <?php if ($organizador): ?>
        <div class="field mt-2" data-show-when="perfil=organizador"><label>Outras salas sob a organização desta conta</label>
          <div class="row" style="flex-wrap:wrap;gap:8px 18px"><?php foreach ($turmas as $t): ?><label class="check small"><input type="checkbox" name="acompanha[]" value="<?= $t['id'] ?>" <?= checked(in_array((int) $t['id'], array_map('intval', (array) old('acompanha', $acompanha)), true)) ?>> <?= e($t['nome']) ?></label><?php endforeach; ?></div>
          <span class="hint">As turmas vinculadas ao 3º ano (em Turmas) já entram sozinhas. Marque aqui só salas extras. A conta vê, somente leitura, o estoque, as rifas e as metas dessas salas.</span></div>
        <?php endif; ?>
      </div>
      <script>
      // Mostra só as turmas permitidas para o perfil escolhido (o servidor valida o mesmo).
      document.addEventListener('DOMContentLoaded', function () {
        var sel = document.querySelector('select[name="turma_id"]');
        var sync = function () {
          var p = (document.querySelector('input[name="perfil"]:checked') || {}).value;
          sel.querySelectorAll('option[data-terceiro]').forEach(function (o) {
            var ok = p === 'turma' ? o.dataset.terceiro === '0' : (p === 'coleta' || p === 'organizador') ? o.dataset.terceiro === '1' : true;
            o.hidden = o.disabled = !ok;
            if (!ok && o.selected) sel.value = '';
          });
        };
        document.querySelectorAll('input[name="perfil"]').forEach(function (r) { r.addEventListener('change', sync); });
        sync();
      });
      </script>
      <?php else: ?>
        <input type="hidden" name="perfil" value="admin">
        <div class="alert alert-info"><?= icon('shield') ?><div>Esta é a conta única do <b>Administrador (Diretor)</b>, com acesso total ao sistema.</div></div>
      <?php endif; ?>
    </div></div>

    <?php if (Auth::isAdmin() && !$isAdminAcc): ?>
    <div class="card" data-show-when="perfil=subadmin">
      <div class="card-head"><div><h3>Permissões do sub-administrador</h3><p>Escolha o que esta conta pode ver e editar.</p></div></div>
      <div class="table-wrap">
        <table class="table perm-table">
          <thead><tr><th>Módulo</th><th class="center">Sem acesso</th><th class="center">Visualizar</th><th class="center">Editar</th></tr>
            <tr><th class="small text-2">Aplicar a todos os módulos</th>
              <?php foreach (['' => 'Sem acesso a tudo', 'ver' => 'Visualizar tudo', 'editar' => 'Editar tudo'] as $v => $l): ?>
                <th class="center"><button type="button" class="btn btn-secondary btn-xs" data-check-all="<?= $v ?>"><?= e($l) ?></button></th>
              <?php endforeach; ?></tr></thead>
          <tbody>
          <?php foreach (UsuariosController::MODULOS_SUBADMIN as $m): $cur = $perms[$m] ?? ''; ?>
            <tr><td><span class="row"><?= icon(Auth::MODULES[$m][1], 'muted') ?><b><?= e(Auth::MODULES[$m][0]) ?></b></span></td>
              <?php foreach (['' => 'Sem acesso', 'ver' => 'Visualizar', 'editar' => 'Editar'] as $v => $l): ?>
                <td class="center"><input type="radio" name="perm[<?= $m ?>]" value="<?= $v ?>" <?= $cur === $v ? 'checked' : '' ?> aria-label="<?= e($l) ?>" style="accent-color:var(--primary);width:17px;height:17px"></td>
              <?php endforeach; ?></tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
    <?php endif; ?>
  </div>

  <div class="stack">
    <?php if (Auth::isAdmin() && !$isAdminAcc): ?>
    <div class="card" data-show-when="perfil=subadmin">
      <div class="card-head"><div><h3>Rifas</h3><p>Quem pode entregar e receber rifas das turmas</p></div></div>
      <div class="card-body stack" style="gap:14px">
        <label class="switch"><input type="checkbox" name="pode_entregar_rifas" value="1" <?= checked($u['pode_entregar_rifas'] ?? 0) ?>><span class="track"></span> Pode <b>entregar</b> lotes às turmas</label>
        <label class="switch"><input type="checkbox" name="pode_receber_rifas" value="1" <?= checked($u['pode_receber_rifas'] ?? 0) ?>><span class="track"></span> Pode <b>receber</b> devoluções e prestações</label>
        <p class="xs muted">Exige também a permissão “Rifas: Editar”.</p>
      </div>
    </div>
    <?php endif; ?>
    <div class="card"><div class="card-body">
      <button class="btn btn-primary btn-block" type="submit"><?= icon('check') ?> <?= $u ? 'Salvar alterações' : 'Criar usuário' ?></button>
      <a class="btn btn-ghost btn-block mt-1" href="<?= url('usuarios') ?>">Cancelar</a>
      <?php if ($u): ?><p class="xs muted mt-2 center">Criado em <?= br_datetime($u['criado_em']) ?></p><?php endif; ?>
    </div></div>
  </div>
</form>
