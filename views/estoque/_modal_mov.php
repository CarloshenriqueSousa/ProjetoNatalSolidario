<dialog class="modal" id="modal-mov">
  <form method="post" action="<?= url('estoque/movimentar') ?>" data-scope>
    <?= csrf_field() ?><input type="hidden" name="produto_id">
    <div class="modal-head"><div><h3>Movimentar estoque</h3><p data-text="nome"></p></div><button type="button" class="btn btn-ghost btn-icon btn-sm" data-close aria-label="Fechar"><?= icon('x') ?></button></div>
    <div class="modal-body form-grid">
      <div class="field col-12"><div class="segmented">
        <label><input type="radio" name="tipo" value="saida" checked><span><?= icon('arrow-up', 'icon-sm') ?> Saída</span></label>
        <label><input type="radio" name="tipo" value="entrada"><span><?= icon('arrow-down', 'icon-sm') ?> Entrada</span></label>
      </div></div>
      <div class="field col-4"><label class="req">Quantidade</label><input type="number" name="quantidade" min="1" required></div>
      <div class="field col-8"><label class="req">Motivo / destino</label>
        <input type="text" name="motivo" list="motivos" required placeholder="Ex.: Montagem de cestas">
        <datalist id="motivos"><option>Montagem de cestas</option><option>Entrega às famílias</option><option>Produto vencido — descarte</option><option>Produto danificado</option><option>Transferência entre turmas</option><option>Doação recebida após conferência</option></datalist></div>
    </div>
    <div class="modal-foot"><button type="button" class="btn btn-secondary" data-close>Cancelar</button><button class="btn btn-primary" type="submit"><?= icon('check') ?> Registrar</button></div>
  </form>
</dialog>
