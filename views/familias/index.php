<?php $edit = Auth::can('familias', 'editar'); $comEscola = max(0, $tot['destinadas'] - $tot['cestas_entregues']); ?>
<div class="page-head">
  <div><div class="eyebrow"><?= icon('home', 'icon-sm') ?> Entrega das cestas</div><h1>Famílias</h1><p>Famílias separadas por comunidade e pela escola que as atende. No dia da entrega, marque se a família veio e se a cesta foi entregue; as não entregues ficam com a escola.</p></div>
  <div class="page-actions">
    <?php if (Auth::can('relatorios')): ?><a class="btn btn-secondary" href="<?= url('relatorios/exportar', ['tipo' => 'familias', 'formato' => 'pdf']) ?>"><?= icon('download') ?> Lista (PDF)</a><?php endif; ?>
    <a class="btn btn-secondary" href="<?= url('familias/fichas-todas') ?>" target="_blank" rel="noopener"><?= icon('printer') ?> Imprimir pulseiras</a>
    <?php if ($edit): ?><button class="btn btn-secondary" data-open="#modal-cestas"><?= icon('package') ?> Cestas para todas</button><?php endif; ?>
    <?php if ($edit): ?><a class="btn btn-primary" href="<?= url('familias/form') ?>"><?= icon('plus') ?> Cadastrar família</a><?php endif; ?>
  </div>
</div>
<?php require __DIR__ . '/_nav.php'; ?>

<div class="kpis">
  <?= kpi('Famílias cadastradas', num($tot['total']), 'home', '', num($pessoas) . ' pessoas') ?>
  <?= kpi('Cestas separadas', num($tot['destinadas']), 'package', 'info', 'meta das escolas') ?>
  <?= kpi('Cestas entregues', num($tot['cestas_entregues']), 'check-circle', 'success', num($tot['entregues']) . ' família(s) atendida(s) · ' . num($tot['compareceram']) . ' vieram') ?>
  <?= kpi('A entregar', num($comEscola), 'school', 'warning', 'separadas e ainda não entregues') ?>
</div>

<div class="card">
  <form class="table-toolbar" method="get" data-autosubmit>
    <input type="hidden" name="r" value="familias">
    <div class="input-icon search"><?= icon('search') ?><input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Buscar nome ou documento…" data-table-search="#tbl-fam" autofocus></div>
    <select name="comunidade_id"><option value="">Todas as comunidades</option><?php foreach ($comunidades as $c): ?><option value="<?= $c['id'] ?>" <?= selected($f['comunidade_id'], $c['id']) ?>><?= e($c['nome']) ?></option><?php endforeach; ?></select>
    <select name="escola_id"><option value="">Todas as escolas</option><?php foreach ($escolas as $es): ?><option value="<?= $es['id'] ?>" <?= selected($f['escola_id'], $es['id']) ?>><?= e($es['nome']) ?></option><?php endforeach; ?></select>
    <select name="situacao"><option value="">Todas</option><option value="pendente" <?= selected($f['situacao'], 'pendente') ?>>Não entregues</option><option value="entregue" <?= selected($f['situacao'], 'entregue') ?>>Entregues</option><option value="ativas" <?= selected($f['situacao'], 'ativas') ?>>Ativas</option><option value="desativadas" <?= selected($f['situacao'], 'desativadas') ?>>Desativadas</option></select>
    <select name="mostrar" aria-label="Mostrar"><option value="familias" <?= selected($f['mostrar'], 'familias') ?>>Mostrar famílias</option><option value="pessoas" <?= selected($f['mostrar'], 'pessoas') ?>>Todas as pessoas</option><option value="responsaveis" <?= selected($f['mostrar'], 'responsaveis') ?>>Só responsáveis</option><option value="criancas" <?= selected($f['mostrar'], 'criancas') ?>>Só crianças (filhos e enteados)</option></select>
    <select name="sexo" aria-label="Sexo"><option value="">Qualquer sexo</option><option value="F" <?= selected($f['sexo'], 'F') ?>>Feminino / menina</option><option value="M" <?= selected($f['sexo'], 'M') ?>>Masculino / menino</option></select>
    <label class="small">Idade de <input type="number" name="idade_min" min="0" max="120" value="<?= $f['idade_min'] ?? '' ?>" placeholder="0" aria-label="Idade mínima"></label>
    <label class="small">até <input type="number" name="idade_max" min="0" max="120" value="<?= $f['idade_max'] ?? '' ?>" placeholder="120" aria-label="Idade máxima"></label>
    <button class="btn btn-secondary btn-sm">Filtrar</button>
    <?php if ($f['mostrar'] !== 'familias' || $f['q'] || $f['comunidade_id'] || $f['escola_id'] || $f['situacao']): ?><a class="btn btn-ghost btn-sm" href="<?= url('familias') ?>">Limpar filtros</a><?php endif; ?>
  </form>
<?php if ($f['mostrar'] === 'familias'): ?>
  <form method="post" action="<?= url('familias/entrega') ?>">
    <?= csrf_field() ?>
    <div class="table-wrap">
      <table class="table" id="tbl-fam" data-sortable>
        <thead><tr><th data-sort>Responsável</th><th data-sort>Escola</th><th data-sort="num" class="num">Integrantes</th><th data-sort="num" class="num">Cestas</th><th>Família veio</th><th>Cesta entregue</th><th data-sort>Situação</th><th></th></tr></thead>
        <tbody>
        <?php $grupo = false; foreach ($familias as $fm): [$sl, $st] = FamiliasController::situacao($fm); $marca = $edit && $fm['ativo'] ? '' : 'disabled'; ?>
          <?php if ($comunidades && $grupo !== ($fm['comunidade_nome'] ?? '')): $grupo = $fm['comunidade_nome'] ?? ''; ?>
            <tr class="group-row" data-empty><td colspan="8"><?= icon('home', 'icon-sm') ?> <?= e($grupo !== '' ? $grupo : 'Sem comunidade') ?></td></tr>
          <?php endif; ?>
          <tr>
            <td><a class="cell-title" href="<?= url('familias/ver', ['id' => $fm['id']]) ?>"><?php if ($cod = FamiliasController::codigo($fm)): ?><span class="tag mono"><?= e($cod) ?></span> <?php endif; ?><?= e($fm['responsavel_nome']) ?></a><div class="cell-sub"><?= e($fm['responsavel_documento'] ?: '') ?> <?= $fm['telefone'] ? '· ' . e($fm['telefone']) : '' ?></div></td>
            <td class="small"><?= e($fm['escola_nome'] ?? '—') ?></td>
            <td class="num" data-value="<?= $fm['integrantes'] ?>"><?= $fm['integrantes'] ?> <span class="muted small">(<?= $fm['dependentes'] ?> dep.)</span></td>
            <td class="num" data-value="<?= (int) $fm['cestas'] ?>"><?= (int) $fm['cestas'] > 1 ? '<b>' . (int) $fm['cestas'] . '</b>' : 1 ?></td>
            <td><input type="hidden" name="ids[]" value="<?= $fm['id'] ?>"><label class="check"><input type="checkbox" name="compareceu[<?= $fm['id'] ?>]" value="1" <?= checked($fm['compareceu']) ?> <?= $marca ?> aria-label="Família veio: <?= e($fm['responsavel_nome']) ?>"></label></td>
            <td><label class="check"><input type="checkbox" name="entregue[<?= $fm['id'] ?>]" value="1" <?= checked($fm['entregue']) ?> <?= $marca ?> aria-label="<?= (int) $fm['cestas'] > 1 ? (int) $fm['cestas'] . ' cestas entregues' : 'Cesta entregue' ?>: <?= e($fm['responsavel_nome']) ?>"></label></td>
            <td><?= $fm['ativo'] ? badge($sl, $st) : badge('Desativada', 'muted') ?><?= $fm['entregue_em'] ? '<div class="xs muted">' . br_datetime($fm['entregue_em']) . '</div>' : '' ?></td>
            <td class="actions"><a class="btn btn-ghost btn-icon btn-sm" href="<?= url('familias/ver', ['id' => $fm['id']]) ?>" title="Detalhes"><?= icon('chevron-right') ?></a></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$familias): ?><tr data-empty><td colspan="8"><?= empty_state('Nenhuma família encontrada', 'Cadastre as famílias indicadas pelas escolas.', 'home') ?></td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
    <?php if ($edit && $familias): ?><div class="card-foot"><button class="btn btn-primary"><?= icon('check') ?> Salvar entrega</button></div><?php endif; ?>
  </form>
<?php else: $rotulo = ['pessoas' => 'pessoa(s)', 'responsaveis' => 'responsável(is)', 'criancas' => 'criança(s)'][$f['mostrar']]; ?>
  <div class="card-head" style="padding:12px 16px"><strong><?= num(count($listaPessoas)) ?> <?= $rotulo ?></strong>
    <span class="muted small"><?= e(implode(' · ', array_filter([
      $f['sexo'] === 'F' ? 'feminino' : ($f['sexo'] === 'M' ? 'masculino' : null),
      $f['idade_min'] !== null && $f['idade_max'] !== null ? "de {$f['idade_min']} a {$f['idade_max']} anos"
        : ($f['idade_min'] !== null ? "a partir de {$f['idade_min']} anos" : ($f['idade_max'] !== null ? "até {$f['idade_max']} anos" : null)),
    ]))) ?></span></div>
  <div class="table-wrap">
    <table class="table" id="tbl-fam" data-sortable>
      <thead><tr><th data-sort>Nome</th><th data-sort>Parentesco</th><th data-sort>Sexo</th><th data-sort="num" class="num">Idade</th><th data-sort>Família</th><th data-sort>Escola</th></tr></thead>
      <tbody>
      <?php foreach ($listaPessoas as $ps): ?>
        <tr>
          <td><strong><?= e($ps['nome']) ?></strong><?= (int) $ps['dependente'] ? ' <span class="muted xs">(dep.)</span>' : '' ?></td>
          <td class="small"><?= e($ps['parentesco'] ?: '—') ?></td>
          <td class="small"><?= e(FamiliasController::sexoLabel($ps['parentesco'], $ps['sexo'])) ?></td>
          <td class="num" data-value="<?= $ps['idade'] ?? -1 ?>"><?= $ps['idade'] !== null ? (int) $ps['idade'] : '<span class="muted">—</span>' ?></td>
          <td class="small"><a href="<?= url('familias/ver', ['id' => $ps['familia_id']]) ?>"><?php if ($cod = FamiliasController::codigo($ps)): ?><span class="tag mono"><?= e($cod) ?></span> <?php endif; ?><?= e($ps['responsavel_nome']) ?></a><?= (int) $ps['familia_ativa'] ? '' : ' ' . badge('Desativada', 'muted') ?></td>
          <td class="small"><?= e($ps['escola_nome'] ?? '—') ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$listaPessoas): ?><tr data-empty><td colspan="6"><?= empty_state('Ninguém encontrado', 'Nenhuma pessoa cadastrada combina com estes filtros. Pessoas sem idade cadastrada não aparecem quando há filtro de idade.', 'users') ?></td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>
</div>

<?php if ($edit): ?>
<dialog class="modal" id="modal-cestas"><form method="post" action="<?= url('familias/cestas-todas') ?>"><?= csrf_field() ?>
  <div class="modal-head"><div><h3>Cestas para todas as famílias</h3><p>Define quantas cestas cada família recebe, de uma vez.</p></div><button type="button" class="btn btn-ghost btn-icon btn-sm" data-close><?= icon('x') ?></button></div>
  <div class="modal-body form-grid">
    <div class="field col-4"><label class="req">Cestas por família</label><input type="number" name="cestas" min="1" max="<?= FamiliasController::CESTAS_MAX ?>" value="3" required></div>
    <div class="field col-8"><label>Famílias de</label><select name="escola_id"><option value="">Todas as escolas</option><?php foreach ($escolas as $es): ?><option value="<?= $es['id'] ?>" <?= selected($f['escola_id'], $es['id']) ?>><?= e($es['nome']) ?></option><?php endforeach; ?></select></div>
    <label class="switch col-12"><input type="checkbox" name="incluir_entregues" value="1"><span class="track"></span> Incluir as famílias que já receberam a cesta</label>
    <p class="small muted col-12" style="margin:0">Sem essa opção, só mudam as famílias que ainda não receberam. Com ela, o estoque é ajustado pela diferença; se a escola passar do total de cestas separadas, nada é alterado. Famílias desativadas ficam de fora. Depois dá para mudar uma família específica no cadastro dela.</p>
  </div>
  <div class="modal-foot"><button type="button" class="btn btn-secondary" data-close>Cancelar</button><button class="btn btn-primary"><?= icon('check') ?> Aplicar</button></div>
</form></dialog>
<?php endif; ?>
