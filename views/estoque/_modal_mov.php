<dialog class="modal" id="modal-mov">
  <form method="post" action="<?= url('estoque/movimentar') ?>" data-scope>
    <?= csrf_field() ?><input type="hidden" name="produto_id">
    <div class="modal-head"><div><h3>Movimentar estoque</h3><p data-text="nome"></p></div><button class="btn btn-ghost btn-icon btn-sm" data-close><?= icon('x') ?></button></div>
    <div class="modal-body form-grid">
      <div class="field col-12"><div class="segmented">
        <label><input type="radio" name="tipo" value="saida" checked><span><?= icon('arrow-up', 'icon-sm') ?> Saída</span></label>
        <label><input type="radio" name="tipo" value="entrada"><span><?= icon('arrow-down', 'icon-sm') ?> Entrada</span></label>
      </div></div>
      <div class="field col-4"><label class="req">Quantidade</label><input type="number" name="quantidade" min="1" required></div>
      <div class="field col-8"><label class="req">Motivo / destino</label>
        <input type="text" name="motivo" list="motivos" required placeholder="Ex.: Doação entregue">
        <datalist id="motivos"><option>Doação entregue</option><option>Cesta vencida — descarte</option><option>Item danificado</option><option>Correção de contagem</option><option>Doação recebida após conferência</option></datalist></div>
    </div>
    <div class="modal-foot"><button class="btn btn-secondary" data-close>Cancelar</button><button class="btn btn-primary" type="submit"><?= icon('check') ?> Registrar</button></div>
  </form>
</dialog>
