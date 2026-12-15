<?php /* Modal de pagamento do valor faltante. Abra com data-open="#m-pagar" e data-fill='{"id":…,"info":…,"valor":…}'. */ ?>
<dialog class="modal" id="m-pagar"><form method="post" action="<?= url('rifas/pagar') ?>"><?= csrf_field() ?><input type="hidden" name="id">
  <div class="modal-head"><div><h3>Registrar pagamento da pendência</h3><p data-text="info"></p></div><button class="btn btn-ghost btn-icon btn-sm" data-close><?= icon('x') ?></button></div>
  <div class="modal-body form-grid">
    <div class="field col-6"><label class="req">Valor pago</label><div class="input-group"><span class="addon">R$</span><input type="text" name="valor" inputmode="decimal" required></div><span class="hint">Pode ser parcial</span></div>
    <div class="field col-6"><label>Data</label><input type="date" name="data" value="<?= today() ?>"></div>
    <div class="field col-12"><label>Observações</label><input type="text" name="observacoes" maxlength="255" placeholder="Ex.: quem trouxe o dinheiro"></div>
    <p class="xs muted col-12">O valor entra no Financeiro como receita de rifas e deixa de ser descontado da parte da sala.</p>
  </div>
  <div class="modal-foot"><button class="btn btn-secondary" data-close>Cancelar</button><button class="btn btn-primary"><?= icon('check') ?> Registrar pagamento</button></div></form></dialog>
