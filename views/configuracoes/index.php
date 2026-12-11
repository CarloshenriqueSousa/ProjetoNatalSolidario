<?php $edit = Auth::can('configuracoes', 'editar'); $dis = $edit ? '' : 'disabled'; $v = fn($k) => e($cfg[$k] ?? '');
$finCats = Financeiro::categorias(); $divCats = Financeiro::categoriasDivisao(); ?>
<div class="page-head">
  <div><div class="eyebrow"><?= icon('settings', 'icon-sm') ?> Regras do evento</div><h1>Configurações</h1><p>Altere valores, prazos, percentuais e critérios sem precisar modificar o sistema.</p></div>
  <div class="page-actions"><a class="btn btn-secondary" href="<?= url('pontuacao/regras') ?>"><?= icon('trophy') ?> Pontuação e metas</a></div>
</div>
<form method="post" action="<?= url('configuracoes/salvar') ?>" class="grid grid-side" enctype="multipart/form-data">
  <?= csrf_field() ?><input type="hidden" name="_completo" value="1">
  <div class="stack">
    <div class="card"><div class="card-head"><div><h3>Evento</h3><p>Identificação exibida no sistema e nos relatórios</p></div></div>
      <div class="card-body form-grid">
        <div class="field col-6"><label class="req">Nome do evento</label><input type="text" name="cfg[evento_nome]" value="<?= $v('evento_nome') ?>" <?= $dis ?>></div>
        <div class="field col-2"><label class="req">Ano</label><input type="number" name="cfg[evento_ano]" value="<?= $v('evento_ano') ?>" <?= $dis ?>></div>
        <div class="field col-4"><label class="req">Escola organizadora</label><input type="text" name="cfg[escola_nome]" value="<?= $v('escola_nome') ?>" <?= $dis ?>></div>
      </div></div>

    <div class="card"><div class="card-head"><div><h3>Aparência</h3><p>Logo da escola e cor principal do sistema (vale para o tema claro e o escuro)</p></div><?= icon('star', 'muted') ?></div>
      <div class="card-body form-grid">
        <div class="field col-6"><label>Logo da escola (opcional)</label>
          <div class="row" style="gap:12px"><?php if ($cfg['escola_logo']): ?><img src="<?= e(base_path() . $cfg['escola_logo']) ?>" alt="Logo atual" class="logo-preview"><?php endif; ?>
            <input type="file" name="escola_logo" accept="image/png,image/jpeg,image/webp,image/gif" <?= $dis ?>></div>
          <span class="hint">PNG, JPG, WEBP ou GIF de até 2 MB. Aparece no menu e na tela de login.</span>
          <?php if ($cfg['escola_logo'] && $edit): ?><label class="check small mt-1"><input type="checkbox" name="remover_logo" value="1"> Remover a logo atual</label><?php endif; ?></div>
        <div class="field col-6"><label class="req">Cor principal</label>
          <div class="row" style="gap:10px"><input type="color" name="cfg[tema_cor]" value="<?= $v('tema_cor') ?>" style="width:56px;height:40px;padding:2px" <?= $dis ?> data-cor-preview>
            <?php foreach (['#0f6cbf' => 'Azul', '#1f7a4d' => 'Verde', '#b81f36' => 'Vermelho', '#6b3fa0' => 'Roxo', '#c25e00' => 'Laranja', '#334155' => 'Grafite'] as $hex => $nome): ?>
              <button type="button" class="swatch" style="background:<?= $hex ?>" title="<?= $nome ?>" data-cor="<?= $hex ?>" <?= $dis ?>></button>
            <?php endforeach; ?></div>
          <span class="hint">Botões, links e destaques. Cada usuário escolhe tema claro ou escuro no topo da página.</span></div>
      </div></div>

    <div class="card"><div class="card-head"><div><h3>Contas e acessos</h3><p>Recursos opcionais de acesso</p></div><?= icon('users', 'muted') ?></div>
      <div class="card-body form-grid">
        <label class="switch col-12"><input type="checkbox" name="cfg[organizador_habilitado]" value="1" <?= checked($cfg['organizador_habilitado'] === '1') ?> <?= $dis ?>><span class="track"></span> Usar contas das turmas de 3º ano (organização)</label>
        <p class="hint col-12" style="margin-top:-8px">Cada turma do 3º ano ganha uma conta que visualiza o estoque, as rifas e as metas das salas sob a sua organização. Crie as contas em Usuários.</p>
      </div></div>

    <div class="card"><div class="card-head"><div><h3>Rifas</h3><p>Valores e prazos usados nos cálculos automáticos</p></div><?= icon('ticket', 'muted') ?></div>
      <div class="card-body form-grid">
        <div class="field col-4"><label class="req">Valor da rifa</label><div class="input-group"><span class="addon">R$</span><input type="text" inputmode="decimal" name="cfg[rifa_valor]" value="<?= number_format((float) $cfg['rifa_valor'], 2, ',', '') ?>" <?= $dis ?>></div><span class="hint">Padrão para novos lotes</span></div>
        <div class="field col-4"><label class="req">Quantidade padrão por turma</label><input type="number" min="0" name="cfg[rifa_qtd_padrao]" value="<?= $v('rifa_qtd_padrao') ?>" <?= $dis ?>></div>
        <div class="field col-4"><label>Valor mínimo do acerto</label><div class="input-group"><span class="addon">R$</span><input type="text" inputmode="decimal" name="cfg[rifa_valor_minimo]" value="<?= number_format((float) $cfg['rifa_valor_minimo'], 2, ',', '') ?>" <?= $dis ?>></div></div>
        <div class="field col-6"><label class="req">Prazo para o acerto de contas</label><div class="input-group"><input type="number" min="0" name="cfg[rifa_prazo_dias]" value="<?= $v('rifa_prazo_dias') ?>" <?= $dis ?>><span class="addon end">dias</span></div><span class="hint">Após a entrega do lote</span></div>
        <label class="switch col-6"><input type="checkbox" name="cfg[rifa_perdida_cobrar]" value="1" <?= checked($cfg['rifa_perdida_cobrar'] === '1') ?> <?= $dis ?>><span class="track"></span> Rifas perdidas devem ser pagas</label>
        <label class="switch col-6"><input type="checkbox" name="cfg[rifa_segunda_prestacao]" value="1" <?= checked($cfg['rifa_segunda_prestacao'] === '1') ?> <?= $dis ?>><span class="track"></span> Permitir segunda prestação de contas</label>
        <p class="hint col-6" style="margin-top:0">Desligado: o acerto encerra o lote e a diferença fica registrada. Ligado: lotes com diferença ficam "Com pendência" até a turma trazer o restante.</p>
        <label class="switch col-6"><input type="checkbox" name="cfg[rifa_usar_numeracao]" value="1" <?= checked($cfg['rifa_usar_numeracao'] === '1') ?> <?= $dis ?>><span class="track"></span> Usar numeração inicial/final (verificação)</label>
      </div></div>

    <div class="card"><div class="card-head"><div><h3>Divisão dos recursos</h3><p>Percentuais e categorias de entrada divididas entre turma e escola</p></div><?= icon('pie', 'muted') ?></div>
      <div class="card-body form-grid">
        <div class="field col-6"><label class="req">Percentual destinado à turma</label><div class="input-group"><input type="number" step="0.5" min="0" max="100" id="pt" name="cfg[perc_turma]" value="<?= $v('perc_turma') ?>" data-perc-pair="#pe" <?= $dis ?>><span class="addon end">%</span></div></div>
        <div class="field col-6"><label class="req">Percentual destinado à escola / organização</label><div class="input-group"><input type="number" step="0.5" min="0" max="100" id="pe" name="cfg[perc_escola]" value="<?= $v('perc_escola') ?>" <?= $dis ?>><span class="addon end">%</span></div></div>
        <div class="field col-12"><label>Categorias de entrada divididas</label><input type="hidden" name="_divisao" value="1">
          <div class="row" style="flex-wrap:wrap;gap:8px 18px"><?php foreach ($finCats['entrada'] as $k => $l): ?><label class="check small"><input type="checkbox" name="div_cat[]" value="<?= e($k) ?>" <?= checked(in_array($k, $divCats, true)) ?> <?= $dis ?>> <?= e($l) ?></label><?php endforeach; ?></div>
          <span class="hint">As entradas das categorias marcadas são divididas pelos percentuais acima; as demais ficam inteiras com a escola.</span></div>
      </div></div>

    <div class="card"><div class="card-head"><div><h3>Categorias do financeiro</h3><p>Renomeie, adicione ou remova as categorias usadas nos lançamentos</p></div><?= icon('wallet', 'muted') ?></div>
      <div class="card-body"><input type="hidden" name="_fin_cat" value="1"><div class="grid grid-2">
        <?php foreach (['entrada' => 'Entradas', 'saida' => 'Saídas'] as $tipo => $titulo): ?>
        <div data-rows="#tpl-fin-<?= $tipo ?>"><div class="form-section-title mb-2"><?= $titulo ?></div>
          <div data-rows-list class="stack" style="gap:8px">
            <?php foreach ($finCats[$tipo] as $k => $l): $sis = in_array($k, Financeiro::SISTEMA[$tipo], true); ?>
              <div class="row" data-row><input type="text" name="fin_cat[<?= $tipo ?>][<?= e($k) ?>]" value="<?= e($l) ?>" maxlength="60" required <?= $sis ? 'readonly title="Lançada automaticamente pelo sistema"' : '' ?> <?= $dis ?> style="flex:1">
                <?php if ($sis): ?><span class="muted" title="Categoria do sistema"><?= icon('lock', 'icon-sm') ?></span><?php elseif ($edit): ?><button class="btn btn-ghost btn-icon btn-sm" data-remove-row title="Remover"><?= icon('trash') ?></button><?php endif; ?></div>
            <?php endforeach; ?>
          </div>
          <?php if ($edit): ?><button class="btn btn-ghost btn-sm mt-1" data-add-row><?= icon('plus') ?> Nova categoria</button><?php endif; ?>
          <template id="tpl-fin-<?= $tipo ?>"><div class="row" data-row><input type="text" name="fin_cat_novo[<?= $tipo ?>][]" maxlength="60" placeholder="Nome da categoria" style="flex:1"><button class="btn btn-ghost btn-icon btn-sm" data-remove-row title="Remover"><?= icon('trash') ?></button></div></template>
        </div>
        <?php endforeach; ?>
      </div>
      <p class="xs muted mt-2">Categorias com lançamentos não podem ser removidas. Rifas, Patrocínio, Repasse e Prêmio são lançadas automaticamente pelo sistema.</p></div></div>

    <div class="card"><div class="card-head"><div><h3>Estoque e lotes</h3><p>Validade das cestas básicas, categorias e contabilização dos lotes</p></div><?= icon('box', 'muted') ?></div>
      <div class="card-body form-grid">
        <div class="field col-6"><label class="req">Alertar vencimento das cestas básicas com antecedência de</label><div class="input-group"><input type="number" min="0" name="cfg[validade_alerta_dias]" value="<?= $v('validade_alerta_dias') ?>" <?= $dis ?>><span class="addon end">dias</span></div></div>
        <div class="field col-6"><label class="req">Validade mínima exigida pelo edital</label><div class="input-group"><input type="number" min="0" name="cfg[validade_minima_dias]" value="<?= $v('validade_minima_dias') ?>" <?= $dis ?>><span class="addon end">dias</span></div><span class="hint">Produtos abaixo disso exigem confirmação ao registrar</span></div>
        <div class="field col-6"><label class="req">Quantidade máxima de cestas</label><input type="number" min="1" max="<?= Lote::TAMANHO_MAXIMO ?>" name="cfg[cestas_maximo]" value="<?= $v('cestas_maximo') ?>" <?= $dis ?>><span class="hint">Limite total de cestas registradas (máximo <?= num(Lote::TAMANHO_MAXIMO) ?>)</span></div>
        <label class="switch col-6" style="align-self:center"><input type="checkbox" name="cfg[kits_habilitado]" value="1" <?= checked($cfg['kits_habilitado'] === '1') ?> <?= $dis ?>><span class="track"></span> Usar kits de higiene (opcional)</label>
        <div class="field col-12"><label>Tamanho de cada lote</label><span class="hint" style="margin:0 0 6px">Quantas unidades formam um lote na contabilização do fim da coleta. 0 = um único lote por turma e categoria.</span></div>
        <?php foreach (['cesta' => 'Cestas básicas', 'roupa' => 'Roupas', 'brinquedo' => 'Brinquedos', 'kit' => 'Kits de higiene'] as $k => $l): ?>
          <div class="field col-3"<?= $k === 'kit' ? ' data-show-when="cfg[kits_habilitado]=1"' : '' ?>><label><?= $l ?> por lote</label><input type="number" min="0" max="<?= Lote::TAMANHO_MAXIMO ?>" name="cfg[lote_tamanho_<?= $k ?>]" value="<?= $v('lote_tamanho_' . $k) ?>" <?= $dis ?>></div>
        <?php endforeach; ?>
      </div></div>
  </div>
  <div class="stack">
    <div class="card highlight"><div class="card-body">
      <h3 style="font-size:15px">Aplicação imediata</h3>
      <p class="small text-2 mt-1">As novas regras valem imediatamente para cálculos, alertas e relatórios. Lotes de rifas já entregues mantêm o valor unitário registrado na entrega.</p>
      <?php if ($edit): ?><button class="btn btn-primary btn-block mt-3" type="submit"><?= icon('check') ?> Salvar configurações</button><?php else: ?><div class="alert alert-info mt-2"><?= icon('lock') ?><div class="small">Somente leitura.</div></div><?php endif; ?>
    </div></div>
    <div class="card"><div class="card-body">
      <h3 style="font-size:15px">Outras regras</h3>
      <ul class="list mt-1" style="margin:0 -20px">
        <li class="list-item"><span class="li-icon"><?= icon('trophy') ?></span><div class="li-main"><a class="li-title" href="<?= url('pontuacao/regras') ?>">Pontuação e metas</a><div class="li-sub">Critérios da competição</div></div></li>
        <li class="list-item"><span class="li-icon"><?= icon('users') ?></span><div class="li-main"><a class="li-title" href="<?= url('usuarios') ?>">Usuários e permissões</a><div class="li-sub">Quem pode acessar o sistema</div></div></li>
        <li class="list-item"><span class="li-icon"><?= icon('home') ?></span><div class="li-main"><a class="li-title" href="<?= url('familias/escolas') ?>">Cestas por escola</a><div class="li-sub">Cotas definidas pelo Liceu</div></div></li>
      </ul>
    </div></div>
  </div>
</form>
