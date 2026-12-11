<dialog class="modal" id="modal-pat"><form method="post" action="<?= url('patrocinio/salvar') ?>" enctype="multipart/form-data" data-scope><?= csrf_field() ?><input type="hidden" name="id">
  <div class="modal-head"><div><h3>Patrocinador</h3><p>Empresa, comércio ou pessoa que apoia uma sala, a escola ou o evento.</p></div><button class="btn btn-ghost btn-icon btn-sm" data-close><?= icon('x') ?></button></div>
  <div class="modal-body form-grid">
    <div class="field col-12"><label class="req">Nome</label><input type="text" name="nome" required></div>
    <div class="field col-6"><label class="req">Patrocinador de</label><select name="destino"><?php foreach (PatrocinioController::DESTINOS as $k => $l): ?><option value="<?= $k ?>"><?= e($l) ?></option><?php endforeach; ?></select><span class="hint">Uma sala específica, a escola ou o evento todo</span></div>
    <div class="field col-6" data-show-when="destino=turma"><label class="req">Sala (turma)</label><select name="turma_id"><option value="">Selecione…</option><?php foreach ($turmas as $t): ?><option value="<?= $t['id'] ?>"><?= e($t['nome']) ?></option><?php endforeach; ?></select></div>
    <div class="field col-6"><label>CNPJ</label><input type="text" name="cnpj" data-mask="cnpj" inputmode="numeric" maxlength="18" placeholder="00.000.000/0000-00"></div>
    <div class="field col-6"><label>CPF</label><input type="text" name="cpf" data-mask="cpf" inputmode="numeric" maxlength="14" placeholder="000.000.000-00"></div>
    <div class="field col-6"><label>Pessoa de contato</label><input type="text" name="contato_nome"></div>
    <div class="field col-6"><label>Telefone</label><input type="tel" name="telefone"></div>
    <div class="field col-12"><label>E-mail</label><input type="email" name="email"></div>
    <div class="field col-6"><label>Logo (opcional)</label><input type="file" name="logo" accept="image/png,image/jpeg,image/webp,image/gif"><span class="hint">PNG, JPG, WEBP ou GIF de até 2 MB</span></div>
    <div class="field col-6"><label>Vídeo (opcional)</label><input type="url" name="video_url" placeholder="https://youtube.com/…"></div>
    <div class="field col-12"><label>Localização (opcional)</label><input type="text" name="localizacao" maxlength="255" placeholder="Endereço ou link do mapa"></div>
    <label class="check col-12" data-show-when="tem_logo=1"><input type="checkbox" name="remover_logo" value="1"> <span>Remover a logo atual</span></label>
    <input type="hidden" name="tem_logo">
    <div class="field col-12"><label>Observações</label><textarea name="observacoes" style="min-height:64px"></textarea></div>
  </div>
  <div class="modal-foot"><button class="btn btn-secondary" data-close>Cancelar</button><button class="btn btn-primary"><?= icon('check') ?> Salvar</button></div></form></dialog>
