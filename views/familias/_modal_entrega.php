<dialog class="modal" id="modal-entrega"><form method="post" action="<?= url('familias/entregar') ?>"><?= csrf_field() ?><input type="hidden" name="id">
  <div class="modal-head"><div><h3>Registrar entrega da cesta</h3><p data-text="nome"></p></div><button type="button" class="btn btn-ghost btn-icon btn-sm" data-close aria-label="Fechar"><?= icon('x') ?></button></div>
  <div class="modal-body form-grid">
    <div class="field col-8"><label class="req">Recebido por</label><input type="text" name="recebido_por" required></div>
    <div class="field col-4"><label>Documento</label><input type="text" name="documento" placeholder="RG/CPF"></div>
    <div class="field col-12"><label>Observações</label><input type="text" name="observacoes"></div>
    <p class="xs muted col-12">Data e hora registradas automaticamente: <?= date('d/m/Y H:i') ?> · por <?= e(Auth::user()['nome']) ?></p>
  </div>
  <div class="modal-foot"><button type="button" class="btn btn-secondary" data-close>Cancelar</button><button class="btn btn-success"><?= icon('check') ?> Confirmar entrega</button></div></form></dialog>
