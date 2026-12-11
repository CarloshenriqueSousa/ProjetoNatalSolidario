<?php
$edit = Auth::can('financeiro', 'editar');
$pal = ['#0f9d6b', '#2f6fe4', '#7457e0', '#0e9aa7', '#d98a00', '#d42a42'];
$mapCat = fn($rows) => array_values(array_map(fn($r, $i) => ['label' => Financeiro::catLabel($r['categoria']), 'value' => (float) $r['total'], 'color' => $pal[$i % 6]], $rows, array_keys($rows)));
$cats = Financeiro::categorias();
// Categorias que o usuário lança manualmente (as do sistema são automáticas).
$manuais = ['entrada' => array_diff_key($cats['entrada'], array_flip(Financeiro::SISTEMA['entrada'])), 'saida' => array_diff_key($cats['saida'], array_flip(Financeiro::SISTEMA['saida']))];
$divLabels = array_map([Financeiro::class, 'catLabel'], Financeiro::categoriasDivisao());
$divTexto = $divLabels ? 'Sobre: ' . implode(', ', $divLabels) : 'Nenhuma categoria selecionada';
?>
<div class="page-head">
  <div><div class="eyebrow"><?= icon('wallet', 'icon-sm') ?> Recursos</div><h1>Financeiro</h1><p>Entradas, saídas, patrocínios e prestação de contas — com divisão automática entre turmas e escola.</p></div>
  <div class="page-actions">
    <?php if (Auth::can('relatorios')): ?>
      <div class="dropdown" data-dropdown>
        <button class="btn btn-secondary" type="button" data-dropdown-toggle><?= icon('download') ?> Exportar para <?= icon('chevron-down', 'icon-sm') ?></button>
        <div class="dropdown-menu">
          <a href="<?= url('relatorios/exportar', ['tipo' => 'financeiro', 'formato' => 'xlsx']) ?>"><?= icon('download') ?> Excel (.xlsx)</a>
          <a href="<?= url('relatorios/exportar', ['tipo' => 'financeiro', 'formato' => 'pdf']) ?>"><?= icon('download') ?> PDF</a>
        </div>
      </div>
    <?php endif; ?>
    <?php if ($edit): ?>
      <button class="btn btn-secondary" data-open="#modal-premio" data-fill='<?= e(json_encode(['modo' => 'unica', 'nome' => '', 'valor' => '', 'turma_id' => '', 'turmas[]' => [], 'data' => today(), 'observacoes' => ''])) ?>'><?= icon('trophy') ?> Distribuir prêmio</button>
      <button class="btn btn-secondary" data-open="#modal-lanc" data-fill='<?= e(json_encode(['id' => '', 'tipo' => 'saida', 'categoria' => array_key_first($manuais['saida']) ?? '', 'descricao' => '', 'valor' => '', 'data' => today(), 'turma_id' => '', 'evento_tipo' => '', 'observacoes' => ''])) ?>'><?= icon('arrow-up') ?> Nova saída</button>
      <button class="btn btn-primary" data-open="#modal-lanc" data-fill='<?= e(json_encode(['id' => '', 'tipo' => 'entrada', 'categoria' => array_key_first($manuais['entrada']) ?? '', 'descricao' => '', 'valor' => '', 'data' => today(), 'turma_id' => '', 'evento_tipo' => '', 'observacoes' => ''])) ?>'><?= icon('arrow-down') ?> Nova entrada</button>
    <?php endif; ?>
  </div>
</div>

<div class="kpis">
  <?= kpi('Total arrecadado', money($resumo['entradas']), 'arrow-down', 'success', money($resumo['rifas']) . ' em rifas') ?>
  <?= kpi('Total utilizado', money($resumo['saidas']), 'arrow-up', 'danger', money($resumo['repasses']) . ' em repasses') ?>
  <?= kpi('Saldo final', money($resumo['saldo']), 'wallet', $resumo['saldo'] >= 0 ? 'info' : 'danger', 'Entradas − saídas') ?>
  <?= kpi('A receber (rifas)', money($rifas['pendente']), 'ticket', 'warning', $rifas['com_turma'] . ' lote(s) com as turmas') ?>
</div>

<div class="grid grid-main mb-3">
  <div class="card">
    <div class="card-head"><div><h3>Fluxo de caixa</h3><p>Últimos 30 dias</p></div><div class="legend"><span><i style="background:#0f9d6b"></i>Entradas</span><span><i style="background:#dc2f45"></i>Saídas</span></div></div>
    <div class="card-body"><div class="chart" data-chart="bar" data-format="money" data-height="240" data-config="<?= chart_config(['labels' => array_column($fluxo, 'label'), 'series' => [['name' => 'Entradas', 'color' => '#0f9d6b', 'values' => array_column($fluxo, 'entrada')], ['name' => 'Saídas', 'color' => '#dc2f45', 'values' => array_column($fluxo, 'saida')]]]) ?>"></div></div>
  </div>
  <div class="card highlight">
    <div class="card-head"><div><h3>Divisão dos recursos</h3><p><?= e($divTexto) ?></p></div>
      <?php if (Auth::can('configuracoes', 'editar')): ?><button class="btn btn-ghost btn-sm" data-open="#modal-perc"><?= icon('sliders') ?> Alterar</button><?php endif; ?></div>
    <div class="card-body">
      <div class="stacked-bar" style="height:14px"><span style="width:<?= $resumo['perc_turma'] ?>%;background:var(--violet)"></span><span style="width:<?= $resumo['perc_escola'] ?>%;background:var(--teal)"></span></div>
      <div class="legend mt-1"><span><i style="background:var(--violet)"></i>Turmas <?= pct($resumo['perc_turma'], 0) ?></span><span><i style="background:var(--teal)"></i>Escola <?= pct($resumo['perc_escola'], 0) ?></span></div>
      <dl class="dl mt-3">
        <dt>Arrecadado nas categorias divididas</dt><dd><?= money($resumo['dividido']) ?></dd>
        <dt>Destinado às turmas</dt><dd><?= money($resumo['parte_turmas']) ?></dd>
        <dt>Já repassado</dt><dd><?= money($resumo['repasses']) ?></dd>
        <dt>A repassar</dt><dd class="<?= $resumo['repasse_pendente'] > 0 ? 'neg' : '' ?>"><?= money($resumo['repasse_pendente']) ?></dd>
        <dt class="total">Destinado à escola</dt><dd class="total"><?= money($resumo['parte_escola']) ?></dd>
        <dt>Gastos da organização</dt><dd>− <?= money($resumo['gastos_escola']) ?></dd>
        <dt class="total">Saldo da escola</dt><dd class="total <?= $resumo['saldo_escola'] < 0 ? 'neg' : 'pos' ?>"><?= money($resumo['saldo_escola']) ?></dd>
      </dl>
      <p class="xs muted mt-2">A parte da escola inclui também as entradas das categorias que não entram na divisão.</p>
    </div>
  </div>
</div>

<div class="tabs" data-tabs>
  <button data-tab="tab-lanc" class="active"><?= icon('receipt', 'icon-sm') ?> Lançamentos</button>
  <button data-tab="tab-div"><?= icon('pie', 'icon-sm') ?> Divisão por turma</button>
  <button data-tab="tab-premios"><?= icon('trophy', 'icon-sm') ?> Prêmios</button>
  <button data-tab="tab-cat"><?= icon('chart', 'icon-sm') ?> Por categoria</button>
</div>

<div class="tab-panel active" id="tab-lanc">
<div class="card">
  <form class="table-toolbar" method="get" data-autosubmit>
    <input type="hidden" name="r" value="financeiro">
    <div class="input-icon search"><?= icon('search') ?><input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Buscar descrição…" data-table-search="#tbl-fin"></div>
    <select name="tipo"><option value="">Entradas e saídas</option><option value="entrada" <?= selected($f['tipo'], 'entrada') ?>>Entradas</option><option value="saida" <?= selected($f['tipo'], 'saida') ?>>Saídas</option></select>
    <select name="categoria"><option value="">Todas as categorias</option>
      <?php foreach ($cats as $t => $lista): ?><optgroup label="<?= $t === 'entrada' ? 'Entradas' : 'Saídas' ?>"><?php foreach ($lista as $k => $l): ?><option value="<?= $k ?>" <?= selected($f['categoria'], $k) ?>><?= e($l) ?></option><?php endforeach; ?></optgroup><?php endforeach; ?></select>
    <input type="date" name="de" value="<?= e($f['de']) ?>" title="De"><input type="date" name="ate" value="<?= e($f['ate']) ?>" title="Até">
  </form>
  <div class="table-wrap">
    <table class="table" id="tbl-fin" data-sortable>
      <thead><tr><th data-sort>Data</th><th data-sort>Descrição</th><th data-sort>Categoria</th><th data-sort>Turma</th><th data-sort="num" class="num">Valor</th><th>Origem</th><th></th></tr></thead>
      <tbody>
      <?php $totCents = 0; foreach ($movs as $m): $totCents += ($m['tipo'] === 'entrada' ? 1 : -1) * Financeiro::toCents($m['valor']); $auto = $m['lote_rifa_id'] || $m['patrocinio_id']; $locked = $auto || ($m['tipo'] === 'saida' && in_array($m['categoria'], ['repasse', 'premio'], true)); ?>
        <tr>
          <td class="small nowrap" data-value="<?= e($m['data']) ?>"><?= br_date($m['data']) ?></td>
          <td><div class="cell-title"><?= e($m['descricao']) ?></div><?php if ($m['evento_tipo']): ?><div class="cell-sub">Evento: <?= e($m['evento_tipo']) ?></div><?php endif; ?><?php if ($m['observacoes']): ?><div class="cell-sub"><?= e($m['observacoes']) ?></div><?php endif; ?></td>
          <td><?= badge(Financeiro::catLabel($m['categoria']), $m['tipo'] === 'entrada' ? 'success' : 'danger') ?></td>
          <td class="small"><?= e($m['turma_nome'] ?? '—') ?></td>
          <td class="num strong <?= $m['tipo'] === 'entrada' ? 'pos' : 'neg' ?>" data-value="<?= $m['tipo'] === 'entrada' ? $m['valor'] : -$m['valor'] ?>"><?= $m['tipo'] === 'entrada' ? '+' : '−' ?> <?= money($m['valor']) ?></td>
          <td class="small"><?php if ($m['lote_rifa_id']): ?><a href="<?= url('rifas/ver', ['id' => $m['lote_rifa_id']]) ?>" class="tag mono"><?= e($m['lote_codigo']) ?></a><?php elseif ($m['patrocinio_id']): ?><a href="<?= url('patrocinio') ?>" class="tag">Patrocínio</a><?php else: ?><span class="muted"><?= e($m['usuario_nome'] ?? 'Manual') ?></span><?php endif; ?></td>
          <td class="actions"><?php if ($edit && !$locked): ?>
            <button class="btn btn-ghost btn-icon btn-sm" data-open="#modal-lanc" data-fill='<?= e(json_encode(['id' => $m['id'], 'tipo' => $m['tipo'], 'categoria' => $m['categoria'], 'descricao' => $m['descricao'], 'valor' => str_replace('.', ',', Financeiro::fromCents(Financeiro::toCents($m['valor']))), 'data' => $m['data'], 'turma_id' => $m['turma_id'], 'evento_tipo' => $m['evento_tipo'], 'observacoes' => $m['observacoes']])) ?>'><?= icon('edit') ?></button>
            <form method="post" action="<?= url('financeiro/excluir') ?>" style="display:inline" data-confirm="Excluir este lançamento?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $m['id'] ?>"><button class="btn btn-ghost btn-icon btn-sm"><?= icon('trash') ?></button></form>
          <?php elseif ($locked): ?><span class="muted" title="<?= $auto ? 'Lançamento automático' : ($m['categoria'] === 'premio' ? 'Prêmio: gerencie na aba Prêmios' : 'Repasse gerenciado pela divisão por turma') ?>"><?= icon('lock', 'icon-sm') ?></span><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$movs): ?><tr data-empty><td colspan="7"><?= empty_state('Nenhum lançamento', '', 'receipt') ?></td></tr><?php endif; ?>
      </tbody>
      <?php if ($movs): ?><tfoot><tr><td colspan="4">Saldo do período filtrado</td><td class="num <?= $totCents < 0 ? 'neg' : 'pos' ?>"><?= money(Financeiro::fromCents($totCents)) ?></td><td colspan="2"></td></tr></tfoot><?php endif; ?>
    </table>
  </div>
</div>
</div>

<div class="tab-panel" id="tab-div">
  <div class="card">
    <div class="card-head"><div><h3>Divisão por turma</h3><p>Cálculo automático: arrecadado (<?= e($divLabels ? implode(', ', $divLabels) : 'nenhuma categoria') ?>) × <?= pct($resumo['perc_turma'], 0) ?> para a turma</p></div></div>
    <div class="table-wrap"><table class="table">
      <thead><tr><th>Turma</th><th class="num">Arrecadado</th><th class="num">Parte da turma</th><th class="num">Parte da escola</th><th class="num">Repassado</th><th class="num">A repassar</th><th></th></tr></thead>
      <tbody><?php foreach ($divisao as $d): ?>
        <tr><td class="cell-title"><?= e($d['nome']) ?><?php if (!(int) $d['ativo']): ?> <span class="muted small">(inativa)</span><?php endif; ?></td><td class="num"><?= money($d['arrecadado']) ?></td><td class="num strong"><?= money($d['parte_turma']) ?></td><td class="num"><?= money($d['parte_escola']) ?></td>
          <td class="num"><?= money($d['repassado']) ?></td><td class="num <?= $d['a_repassar'] > 0 ? 'neg strong' : 'muted' ?>"><?= money($d['a_repassar']) ?></td>
          <td class="actions"><?php if ($edit && $d['a_repassar'] > 0): ?><button class="btn btn-secondary btn-xs" data-open="#modal-repasse" data-fill='<?= e(json_encode(['turma_id' => $d['id'], 'valor' => number_format($d['a_repassar'], 2, ',', ''), 'turma_nome' => $d['nome']])) ?>'><?= icon('arrow-right', 'icon-sm') ?> Repassar</button><?php endif; ?></td></tr>
      <?php endforeach; ?></tbody>
      <tfoot><tr><td>Total</td><td class="num"><?= money(Financeiro::fromCents(array_sum(array_map([Financeiro::class, 'toCents'], array_column($divisao, 'arrecadado'))))) ?></td><td class="num"><?= money(Financeiro::fromCents(array_sum(array_map([Financeiro::class, 'toCents'], array_column($divisao, 'parte_turma'))))) ?></td><td class="num"><?= money(Financeiro::fromCents(array_sum(array_map([Financeiro::class, 'toCents'], array_column($divisao, 'parte_escola'))))) ?></td><td class="num"><?= money(Financeiro::fromCents(array_sum(array_map([Financeiro::class, 'toCents'], array_column($divisao, 'repassado'))))) ?></td><td class="num"><?= money(Financeiro::fromCents(array_sum(array_map([Financeiro::class, 'toCents'], array_column($divisao, 'a_repassar'))))) ?></td><td></td></tr></tfoot>
    </table></div>
  </div>
</div>

<div class="tab-panel" id="tab-premios">
  <div class="card">
    <div class="card-head"><div><h3>Prêmios distribuídos</h3><p>Prêmio de uma única turma ou compartilhado entre salas (dividido em partes iguais). Sai do saldo da escola.</p></div>
      <?php if ($edit): ?><button class="btn btn-primary btn-sm" data-open="#modal-premio" data-fill='<?= e(json_encode(['modo' => 'unica', 'nome' => '', 'valor' => '', 'turma_id' => '', 'turmas[]' => [], 'data' => today(), 'observacoes' => ''])) ?>'><?= icon('plus') ?> Distribuir prêmio</button><?php endif; ?></div>
    <?php if ($premios): ?><div class="table-wrap"><table class="table">
      <thead><tr><th>Data</th><th>Prêmio</th><th>Distribuição</th><th>Turmas</th><th class="num">Total</th><th></th></tr></thead>
      <tbody><?php foreach ($premios as $pr): ?>
        <tr><td class="small nowrap"><?= br_date($pr['data']) ?></td>
          <td><div class="cell-title"><?= e($pr['descricao']) ?></div><?php if ($pr['observacoes']): ?><div class="cell-sub"><?= e($pr['observacoes']) ?></div><?php endif; ?></td>
          <td><?= badge(Financeiro::PREMIO_MODOS[$pr['modo']], $pr['modo'] === 'unica' ? 'info' : 'violet') ?></td>
          <td class="small"><?php foreach ($pr['turmas'] as $t): ?><div><?= e($t['nome']) ?> · <b><?= money($t['valor']) ?></b></div><?php endforeach; ?></td>
          <td class="num strong"><?= money($pr['total']) ?></td>
          <td class="actions"><?php if ($edit): ?><form method="post" action="<?= url('financeiro/excluir-premio') ?>" style="display:inline" data-confirm="Desfazer este prêmio? O lançamento de todas as salas dele será removido."><?= csrf_field() ?><input type="hidden" name="grupo" value="<?= e($pr['grupo']) ?>"><button class="btn btn-ghost btn-icon btn-sm" title="Desfazer prêmio"><?= icon('trash') ?></button></form><?php endif; ?></td></tr>
      <?php endforeach; ?></tbody>
    </table></div>
    <?php else: ?><?= empty_state('Nenhum prêmio distribuído', 'Distribua um prêmio para uma turma ou compartilhe entre várias salas.', 'trophy') ?><?php endif; ?>
  </div>
</div>

<div class="tab-panel" id="tab-cat">
  <div class="grid grid-2">
    <div class="card"><div class="card-head"><h3>Entradas por categoria</h3></div><div class="card-body"><div class="chart" data-chart="donut" data-format="money" data-config="<?= chart_config(['centerLabel' => 'entradas', 'items' => $mapCat($entCat)]) ?>"></div></div></div>
    <div class="card"><div class="card-head"><h3>Saídas por categoria</h3></div><div class="card-body"><div class="chart" data-chart="donut" data-format="money" data-config="<?= chart_config(['centerLabel' => 'saídas', 'items' => $mapCat($saiCat)]) ?>"></div></div></div>
  </div>
</div>

<?php if ($edit): ?>
<dialog class="modal" id="modal-lanc"><form method="post" action="<?= url('financeiro/salvar') ?>" data-scope><?= csrf_field() ?><input type="hidden" name="id">
  <div class="modal-head"><div><h3>Lançamento financeiro</h3><p>Registro de entrada ou saída de recursos.</p></div><button class="btn btn-ghost btn-icon btn-sm" data-close><?= icon('x') ?></button></div>
  <div class="modal-body form-grid">
    <div class="field col-12"><div class="segmented">
      <label><input type="radio" name="tipo" value="entrada"><span><?= icon('arrow-down', 'icon-sm') ?> Entrada</span></label>
      <label><input type="radio" name="tipo" value="saida"><span><?= icon('arrow-up', 'icon-sm') ?> Saída</span></label>
    </div></div>
    <div class="field col-6" data-show-when="tipo=entrada"><label class="req">Categoria</label><select name="categoria"><?php foreach ($manuais['entrada'] as $k => $l): ?><option value="<?= $k ?>"><?= e($l) ?></option><?php endforeach; ?></select></div>
    <div class="field col-6" data-show-when="tipo=saida"><label class="req">Categoria</label><select name="categoria"><?php foreach ($manuais['saida'] as $k => $l): ?><option value="<?= $k ?>"><?= e($l) ?></option><?php endforeach; ?></select></div>
    <div class="field col-6"><label class="req">Valor</label><div class="input-group"><span class="addon">R$</span><input type="text" name="valor" inputmode="decimal" required placeholder="0,00"></div></div>
    <div class="field col-12"><label class="req">Descrição</label><input type="text" name="descricao" required placeholder="Ex.: Compra de itens para as cestas"></div>
    <div class="field col-6"><label class="req">Data</label><input type="date" name="data" required></div>
    <div class="field col-6"><label>Turma relacionada</label><select name="turma_id"><option value="">—</option><?php foreach ($turmas as $t): ?><option value="<?= $t['id'] ?>"><?= e($t['nome']) ?></option><?php endforeach; ?></select></div>
    <div class="field col-12" data-show-when="categoria=evento"><label>Tipo de evento</label><input type="text" name="evento_tipo" maxlength="120" placeholder="Ex.: Bazar, gincana, apresentação, venda de comidas…"></div>
    <div class="field col-12"><label>Observações</label><textarea name="observacoes" style="min-height:64px"></textarea></div>
  </div>
  <div class="modal-foot"><button class="btn btn-secondary" data-close>Cancelar</button><button class="btn btn-primary"><?= icon('check') ?> Salvar</button></div></form></dialog>

<dialog class="modal" id="modal-premio"><form method="post" action="<?= url('financeiro/premio') ?>" data-scope><?= csrf_field() ?>
  <div class="modal-head"><div><h3>Distribuir prêmio</h3><p>Sai do saldo da escola (<?= money($resumo['saldo_escola']) ?> disponível).</p></div><button class="btn btn-ghost btn-icon btn-sm" data-close><?= icon('x') ?></button></div>
  <div class="modal-body form-grid">
    <div class="field col-12"><label class="req">Nome do prêmio</label><input type="text" name="nome" maxlength="200" required placeholder="Ex.: 1º lugar do ranking, turma destaque…"></div>
    <div class="field col-12"><label class="req">Distribuição</label><div class="choice-grid">
      <?php foreach (Financeiro::PREMIO_MODOS as $k => $l): ?><label class="choice"><input type="radio" name="modo" value="<?= $k ?>"><span class="choice-body"><span class="ci"><?= icon($k === 'unica' ? 'trophy' : 'users') ?></span><?= e($l) ?></span></label><?php endforeach; ?></div></div>
    <div class="field col-6"><label class="req">Valor total</label><div class="input-group"><span class="addon">R$</span><input type="text" name="valor" inputmode="decimal" required placeholder="0,00" data-premio-valor></div></div>
    <div class="field col-6"><label>Data</label><input type="date" name="data"></div>
    <div class="field col-12" data-show-when="modo=unica"><label class="req">Turma premiada</label><select name="turma_id"><option value="">Selecione…</option><?php foreach ($turmas as $t): ?><option value="<?= $t['id'] ?>"><?= e($t['nome']) ?></option><?php endforeach; ?></select></div>
    <div class="field col-12" data-show-when="modo=compartilhado"><label class="req">Salas que dividem o prêmio</label>
      <div class="row check-list" style="flex-wrap:wrap;gap:8px 18px"><?php foreach ($turmas as $t): ?><label class="check small"><input type="checkbox" name="turmas[]" value="<?= $t['id'] ?>"> <?= e($t['nome']) ?></label><?php endforeach; ?></div>
      <span class="hint" data-premio-parte>O valor é dividido em partes iguais entre as salas marcadas.</span></div>
    <div class="field col-12"><label>Observações</label><input type="text" name="observacoes" placeholder="Opcional"></div>
  </div>
  <div class="modal-foot"><button class="btn btn-secondary" data-close>Cancelar</button><button class="btn btn-primary"><?= icon('check') ?> Distribuir</button></div></form></dialog>

<dialog class="modal" id="modal-repasse"><form method="post" action="<?= url('financeiro/repasse') ?>"><?= csrf_field() ?><input type="hidden" name="turma_id">
  <div class="modal-head"><div><h3>Repasse à turma</h3><p data-text="turma_nome"></p></div><button class="btn btn-ghost btn-icon btn-sm" data-close><?= icon('x') ?></button></div>
  <div class="modal-body form-grid"><div class="field col-6"><label class="req">Valor</label><div class="input-group"><span class="addon">R$</span><input type="text" name="valor" inputmode="decimal" required></div></div>
    <div class="field col-12"><label>Observações</label><input type="text" name="observacoes"></div></div>
  <div class="modal-foot"><button class="btn btn-secondary" data-close>Cancelar</button><button class="btn btn-primary"><?= icon('check') ?> Registrar repasse</button></div></form></dialog>
<?php endif; ?>

<?php if (Auth::can('configuracoes', 'editar')): ?>
<dialog class="modal" id="modal-perc"><form method="post" action="<?= url('configuracoes/salvar') ?>"><?= csrf_field() ?><input type="hidden" name="_voltar" value="financeiro">
  <div class="modal-head"><div><h3>Divisão percentual</h3><p>As porcentagens podem ser alteradas conforme a necessidade do projeto.</p></div><button class="btn btn-ghost btn-icon btn-sm" data-close><?= icon('x') ?></button></div>
  <div class="modal-body form-grid">
    <div class="field col-6"><label>Destinado às turmas</label><div class="input-group"><input type="number" step="0.5" min="0" max="100" name="cfg[perc_turma]" id="perc-t" value="<?= e(Settings::get('perc_turma')) ?>" data-perc-pair="#perc-e"><span class="addon end">%</span></div></div>
    <div class="field col-6"><label>Destinado à escola</label><div class="input-group"><input type="number" step="0.5" min="0" max="100" name="cfg[perc_escola]" id="perc-e" value="<?= e(Settings::get('perc_escola')) ?>"><span class="addon end">%</span></div></div>
    <div class="field col-12"><label>Categorias de entrada divididas entre turma e escola</label><input type="hidden" name="_divisao" value="1">
      <div class="row" style="flex-wrap:wrap;gap:8px 18px"><?php foreach ($cats['entrada'] as $k => $l): ?><label class="check small"><input type="checkbox" name="div_cat[]" value="<?= e($k) ?>" <?= checked(in_array($k, Financeiro::categoriasDivisao(), true)) ?>> <?= e($l) ?></label><?php endforeach; ?></div>
      <span class="hint">As demais entradas ficam inteiras com a escola.</span></div>
  </div>
  <div class="modal-foot"><button class="btn btn-secondary" data-close>Cancelar</button><button class="btn btn-primary"><?= icon('check') ?> Salvar</button></div></form></dialog>
<?php endif; ?>
