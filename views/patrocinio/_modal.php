<dialog class="modal" id="modal-pat"><form method="post" action="<?= url('patrocinio/salvar') ?>"><?= csrf_field() ?><input type="hidden" name="id">
  <div class="modal-head"><div><h3>Patrocinador</h3><p>Empresa, comércio ou pessoa que apoia o evento.</p></div><button type="button" class="btn btn-ghost btn-icon btn-sm" data-close aria-label="Fechar"><?= icon('x') ?></button></div>
  <div class="modal-body form-grid">
    <div class="field col-8"><label class="req">Nome</label><input type="text" name="nome" required></div>
    <div class="field col-4"><label>CNPJ / CPF</label><input type="text" name="documento"></div>
    <div class="field col-6"><label>Pessoa de contato</label><input type="text" name="contato_nome"></div>
    <div class="field col-6"><label>Telefone</label><input type="tel" name="telefone"></div>
    <div class="field col-12"><label>E-mail</label><input type="email" name="email"></div>
    <div class="field col-12"><label>Observações</label><textarea name="observacoes" style="min-height:64px"></textarea></div>
    <label class="switch col-12"><input type="checkbox" name="ativo" value="1" checked><span class="track"></span> Patrocinador ativo</label>
  </div>
  <div class="modal-foot"><button type="button" class="btn btn-secondary" data-close>Cancelar</button><button class="btn btn-primary"><?= icon('check') ?> Salvar</button></div></form></dialog>
