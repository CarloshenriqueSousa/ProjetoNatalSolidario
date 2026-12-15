<?php $ints = old('integrantes', $integrantes); ?>
<div class="page-head">
  <div><a href="<?= $fam ? url('familias/ver', ['id' => $fam['id']]) : url('familias') ?>" class="btn btn-ghost btn-sm" style="margin-left:-10px"><?= icon('arrow-left') ?> Voltar</a>
    <h1 class="mt-1"><?= $fam ? 'Editar família' : 'Cadastrar família' ?></h1><p>Cada família é cadastrada pela escola que a indicou, com responsável e integrantes.</p></div>
</div>
<form method="post" action="<?= url('familias/salvar') ?>" class="grid grid-side">
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= e($fam['id'] ?? '') ?>">
  <div class="card"><div class="card-body">
    <div class="form-section">
      <div class="form-section-title">Comunidade e escola</div>
      <div class="form-grid mt-2">
        <div class="field col-12"><label class="req">Escola que indicou a família</label>
          <select name="escola_id" required><option value="">Selecione…</option>
            <?php foreach (array_reduce($escolas, function ($g, $es) { $g[$es['comunidade_nome'] ?? 'Sem comunidade'][] = $es; return $g; }, []) as $com => $lista): ?><optgroup label="<?= e($com) ?>">
              <?php foreach ($lista as $es): $off = !$es['ativo'] && (int) $es['id'] !== (int) ($fam['escola_id'] ?? 0); ?><option value="<?= $es['id'] ?>" <?= selected(old('escola_id', $fam['escola_id'] ?? ''), $es['id']) ?> <?= $off ? 'disabled' : '' ?>><?= e($es['nome']) ?> — <?= $es['cadastradas'] ?>/<?= $es['cestas_destinadas'] ?> cestas<?= $es['ativo'] ? '' : ' (desativada)' ?></option><?php endforeach; ?>
            </optgroup><?php endforeach; ?>
          </select><span class="hint">As escolas estão agrupadas pela comunidade que atendem.</span><?php if (!$escolas): ?><span class="hint">Cadastre antes as escolas em “Escolas e cestas”.</span><?php endif; ?></div>
        <div class="field col-12"><label>Ilha (3º ano responsável)</label>
          <select name="ilha_turma_id"><option value="">Sem ilha</option><?php foreach ($ilhas as $iid => $il): ?><option value="<?= $iid ?>" <?= selected(old('ilha_turma_id', $fam['ilha_turma_id'] ?? ''), $iid) ?>><?= e($il) ?></option><?php endforeach; ?></select>
          <span class="hint"><?= $ilhas ? 'Gera a identificação da família na ilha (ex.: i1-001), usada nas fichas e pulseiras.' : 'Defina o número da ilha das turmas de 3º ano em Turmas.' ?></span></div>
      </div>
    </div>
    <div class="form-section">
      <div class="form-section-title">Responsável pela família</div>
      <div class="form-grid mt-2">
        <div class="field col-8"><label class="req">Nome completo</label><input type="text" name="responsavel_nome" value="<?= e(old('responsavel_nome', $fam['responsavel_nome'] ?? '')) ?>" required data-responsavel><span class="hint">Entra automaticamente nos integrantes como “Responsável”.</span></div>
        <div class="field col-4"><label>CPF / RG</label><input type="text" name="responsavel_documento" value="<?= e(old('responsavel_documento', $fam['responsavel_documento'] ?? '')) ?>"></div>
        <div class="field col-4"><label>Telefone</label><input type="tel" name="telefone" value="<?= e(old('telefone', $fam['telefone'] ?? '')) ?>"></div>
        <div class="field col-8"><label>Endereço</label><input type="text" name="endereco" value="<?= e(old('endereco', $fam['endereco'] ?? '')) ?>"></div>
      </div>
    </div>
    <div class="form-section" data-rows="#tpl-int">
      <div class="row-between mb-2"><div><div class="form-section-title">Integrantes, filhos e dependentes</div><div class="form-section-desc" style="margin:0">Inclua todas as pessoas da família. Para filhos, escolha menino ou menina; para os demais, masculino ou feminino.</div></div></div>
      <div data-rows-list>
        <?php foreach ($ints as $i => $it): ?>
          <div class="lote-row" data-row>
            <button class="remove-row" data-remove-row><?= icon('x', 'icon-sm') ?></button>
            <div class="field col-4"><label>Nome</label><input type="text" name="integrantes[<?= $i ?>][nome]" value="<?= e($it['nome'] ?? '') ?>"></div>
            <div class="field col-2"><label>Parentesco</label><input type="text" name="integrantes[<?= $i ?>][parentesco]" value="<?= e($it['parentesco'] ?? '') ?>" list="parentescos" data-parentesco></div>
            <div class="field col-2"><label>Sexo</label><select name="integrantes[<?= $i ?>][sexo]" data-sexo><option value="">—</option>
              <?php foreach (['M', 'F'] as $sx): ?><option value="<?= $sx ?>" <?= selected($it['sexo'] ?? '', $sx) ?>><?= FamiliasController::sexoLabel($it['parentesco'] ?? '', $sx) ?></option><?php endforeach; ?></select></div>
            <div class="field col-2"><label>Idade</label><input type="number" min="0" max="120" name="integrantes[<?= $i ?>][idade]" value="<?= e($it['idade'] ?? '') ?>"></div>
            <div class="field col-2"><label>Dependente</label><label class="switch" style="height:40px"><input type="checkbox" name="integrantes[<?= $i ?>][dependente]" value="1" <?= checked($it['dependente'] ?? 0) ?>><span class="track"></span></label></div>
          </div>
        <?php endforeach; ?>
      </div>
      <button class="btn btn-secondary btn-sm" data-add-row><?= icon('plus') ?> Adicionar integrante</button>
      <datalist id="parentescos"><option>Responsável</option><option>Cônjuge</option><option>Filho(a)</option><option>Enteado(a)</option><option>Neto(a)</option><option>Avô/Avó</option><option>Irmão(ã)</option><option>Outro</option></datalist>
    </div>
    <div class="form-section"><div class="field"><label>Observações</label><textarea name="observacoes" placeholder="Ex.: necessidades especiais ou restrições alimentares…"><?= e(old('observacoes', $fam['observacoes'] ?? '')) ?></textarea></div>
      <label class="switch mt-2"><input type="checkbox" name="ativo" value="1" <?= checked(old('ativo', $fam['ativo'] ?? 1)) ?>><span class="track"></span> Família ativa</label></div>
  </div></div>
  <div class="stack">
    <div class="card highlight"><div class="card-body">
      <h3 style="font-size:15px">Passo a passo</h3>
      <ol class="small text-2 mt-2" style="padding-left:18px;line-height:1.8">
        <li>As cestas montadas são cadastradas no Estoque.</li><li>A escola é cadastrada com as cestas destinadas a ela.</li><li><b>As famílias são cadastradas pela escola.</b></li><li>No dia da entrega, marca-se se a família veio e se recebeu a cesta.</li><li>Cestas não entregues ficam com a escola.</li>
      </ol>
      <button class="btn btn-primary btn-block mt-3" type="submit"><?= icon('check') ?> Salvar família</button>
      <?php if (!$fam): ?><button class="btn btn-secondary btn-block mt-1" type="submit" name="novo" value="1" data-no-loading><?= icon('plus') ?> Salvar e cadastrar outra</button><?php endif; ?>
    </div></div>
  </div>
</form>
<script>
// Espelha o nome do responsável na linha "Responsável" dos integrantes (criada se não existir). O servidor garante o mesmo ao salvar.
document.addEventListener('DOMContentLoaded', function () {
  var nome = document.querySelector('[data-responsavel]'), box = document.querySelector('[data-rows="#tpl-int"]');
  if (!nome || !box) return;
  var linha = function () {
    return Array.from(box.querySelectorAll('[data-row]')).find(function (r) { return (r.querySelector('[data-parentesco]').value || '').trim().toLowerCase() === 'responsável'; });
  };
  nome.addEventListener('input', function () {
    var r = linha();
    if (!r && nome.value.trim() === '') return;
    if (!r) {
      box.querySelector('[data-add-row]').click();
      var rows = box.querySelectorAll('[data-row]');
      r = rows[rows.length - 1];
      r.querySelector('[data-parentesco]').value = 'Responsável';
      nome.focus(); // a linha nova puxa o foco; quem digita continua no campo do responsável
    }
    r.querySelector('[name$="[nome]"]').value = nome.value;
  });
});
</script>
<template id="tpl-int">
  <div class="lote-row" data-row>
    <button class="remove-row" data-remove-row><?= icon('x', 'icon-sm') ?></button>
    <div class="field col-4"><label>Nome</label><input type="text" name="integrantes[__i__][nome]"></div>
    <div class="field col-2"><label>Parentesco</label><input type="text" name="integrantes[__i__][parentesco]" list="parentescos" data-parentesco></div>
    <div class="field col-2"><label>Sexo</label><select name="integrantes[__i__][sexo]" data-sexo><option value="">—</option><option value="M">Masculino</option><option value="F">Feminino</option></select></div>
    <div class="field col-2"><label>Idade</label><input type="number" min="0" max="120" name="integrantes[__i__][idade]"></div>
    <div class="field col-2"><label>Dependente</label><label class="switch" style="height:40px"><input type="checkbox" name="integrantes[__i__][dependente]" value="1"><span class="track"></span></label></div>
  </div>
</template>
