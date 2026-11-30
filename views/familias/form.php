<?php $ints = old('integrantes', $integrantes); ?>
<div class="page-head">
  <div><a href="<?= $fam ? url('familias/ver', ['id' => $fam['id']]) : url('familias') ?>" class="btn btn-ghost btn-sm" style="margin-left:-10px"><?= icon('arrow-left') ?> Voltar</a>
    <h1 class="mt-1"><?= $fam ? 'Editar família' : 'Cadastrar família' ?></h1><p>Cada família possui um cadastro próprio com responsável, integrantes e quem fará a coleta da cesta.</p></div>
</div>
<form method="post" action="<?= url('familias/salvar') ?>" class="grid grid-side">
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= e($fam['id'] ?? '') ?>">
  <div class="card"><div class="card-body">
    <div class="form-section">
      <div class="form-section-title">Escola de origem</div>
      <div class="form-grid mt-2">
        <div class="field col-12"><label class="req">Escola que indicou a família</label>
          <select name="escola_id" required><option value="">Selecione…</option>
            <?php foreach ($escolas as $es): ?><option value="<?= $es['id'] ?>" <?= selected(old('escola_id', $fam['escola_id'] ?? ''), $es['id']) ?>><?= e($es['nome']) ?> — <?= $es['cadastradas'] ?>/<?= $es['cestas_destinadas'] ?> cestas</option><?php endforeach; ?>
          </select><?php if (!$escolas): ?><span class="hint">Cadastre antes as escolas em “Escolas e cestas”.</span><?php endif; ?></div>
      </div>
    </div>
    <div class="form-section">
      <div class="form-section-title">Responsável pela família</div>
      <div class="form-grid mt-2">
        <div class="field col-8"><label class="req">Nome completo</label><input type="text" name="responsavel_nome" value="<?= e(old('responsavel_nome', $fam['responsavel_nome'] ?? '')) ?>" required></div>
        <div class="field col-4"><label>CPF / RG</label><input type="text" name="responsavel_documento" value="<?= e(old('responsavel_documento', $fam['responsavel_documento'] ?? '')) ?>"></div>
        <div class="field col-4"><label>Telefone</label><input type="tel" name="telefone" value="<?= e(old('telefone', $fam['telefone'] ?? '')) ?>"></div>
        <div class="field col-8"><label>Endereço</label><input type="text" name="endereco" value="<?= e(old('endereco', $fam['endereco'] ?? '')) ?>"></div>
      </div>
    </div>
    <div class="form-section">
      <div class="form-section-title">Responsável pela coleta da cesta</div>
      <div class="form-section-desc">Quem irá buscar a cesta no dia do evento (em branco = o próprio responsável).</div>
      <div class="form-grid">
        <div class="field col-8"><label>Nome</label><input type="text" name="coleta_nome" value="<?= e(old('coleta_nome', $fam['coleta_nome'] ?? '')) ?>"></div>
        <div class="field col-4"><label>Documento</label><input type="text" name="coleta_documento" value="<?= e(old('coleta_documento', $fam['coleta_documento'] ?? '')) ?>"></div>
      </div>
    </div>
    <div class="form-section" data-rows="#tpl-int">
      <div class="row-between mb-2"><div><div class="form-section-title">Integrantes, filhos e dependentes</div><div class="form-section-desc" style="margin:0">Inclua todas as pessoas da família.</div></div><button type="button" class="btn btn-secondary btn-sm" data-add-row><?= icon('plus') ?> Adicionar</button></div>
      <div data-rows-list>
        <?php foreach ($ints as $i => $it): ?>
          <div class="lote-row" data-row>
            <button type="button" class="remove-row" data-remove-row><?= icon('x', 'icon-sm') ?></button>
            <div class="field col-5"><label>Nome</label><input type="text" name="integrantes[<?= $i ?>][nome]" value="<?= e($it['nome'] ?? '') ?>"></div>
            <div class="field col-3"><label>Parentesco</label><input type="text" name="integrantes[<?= $i ?>][parentesco]" value="<?= e($it['parentesco'] ?? '') ?>" list="parentescos"></div>
            <div class="field col-2"><label>Idade</label><input type="number" min="0" max="120" name="integrantes[<?= $i ?>][idade]" value="<?= e($it['idade'] ?? '') ?>"></div>
            <div class="field col-2"><label>Dependente</label><label class="switch" style="height:40px"><input type="checkbox" name="integrantes[<?= $i ?>][dependente]" value="1" <?= checked($it['dependente'] ?? 0) ?>><span class="track"></span></label></div>
          </div>
        <?php endforeach; ?>
      </div>
      <button type="button" class="btn btn-ghost btn-sm" data-add-row><?= icon('plus') ?> Adicionar integrante</button>
      <datalist id="parentescos"><option>Responsável</option><option>Cônjuge</option><option>Filho(a)</option><option>Enteado(a)</option><option>Neto(a)</option><option>Avô/Avó</option><option>Irmão(ã)</option><option>Outro</option></datalist>
    </div>
    <div class="form-section"><div class="field"><label>Observações</label><textarea name="observacoes" placeholder="Ex.: necessidades especiais, restrições alimentares, tamanhos de roupa…"><?= e(old('observacoes', $fam['observacoes'] ?? '')) ?></textarea></div></div>
  </div></div>
  <div class="stack">
    <div class="card highlight"><div class="card-body">
      <h3 style="font-size:15px">Passo a passo</h3>
      <ol class="small text-2 mt-2" style="padding-left:18px;line-height:1.8">
        <li>O Liceu define a quantidade de cestas da escola.</li><li><b>A escola cadastra as famílias.</b></li><li>O sistema registra famílias e integrantes.</li><li>As cestas são separadas conforme o cadastro.</li><li>No evento, registra-se o recebimento.</li>
      </ol>
      <button class="btn btn-primary btn-block mt-3" type="submit"><?= icon('check') ?> Salvar família</button>
      <?php if (!$fam): ?><button class="btn btn-secondary btn-block mt-1" type="submit" name="novo" value="1" data-no-loading><?= icon('plus') ?> Salvar e cadastrar outra</button><?php endif; ?>
    </div></div>
  </div>
</form>
<template id="tpl-int">
  <div class="lote-row" data-row>
    <button type="button" class="remove-row" data-remove-row><?= icon('x', 'icon-sm') ?></button>
    <div class="field col-5"><label>Nome</label><input type="text" name="integrantes[__i__][nome]"></div>
    <div class="field col-3"><label>Parentesco</label><input type="text" name="integrantes[__i__][parentesco]" list="parentescos"></div>
    <div class="field col-2"><label>Idade</label><input type="number" min="0" max="120" name="integrantes[__i__][idade]"></div>
    <div class="field col-2"><label>Dependente</label><label class="switch" style="height:40px"><input type="checkbox" name="integrantes[__i__][dependente]" value="1"><span class="track"></span></label></div>
  </div>
</template>
