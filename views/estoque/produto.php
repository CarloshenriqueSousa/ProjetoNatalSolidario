<?php $edit = Auth::can('estoque', 'editar'); $c = Produto::CATEGORIAS[$p['categoria']]; $mov = $edit && !Auth::isScoped(); ?>
<div class="page-head">
  <div><a href="<?= url('estoque') ?>" class="btn btn-ghost btn-sm" style="margin-left:-10px"><?= icon('arrow-left') ?> Produtos</a>
    <h1 class="mt-1"><?= e($p['descricao']) ?></h1>
    <p><?= e($c[0]) ?> · lote <a class="mono" href="<?= url('estoque/lote', ['id' => $p['lote_id']]) ?>"><?= e($p['lote_codigo']) ?></a> · <?= e($p['turma_nome']) ?></p></div>
  <div class="page-actions">
    <?php if ($mov): ?><button type="button" class="btn btn-secondary" data-open="#modal-mov" data-fill='<?= e(json_encode(['produto_id' => $p['id'], 'nome' => $p['descricao'] . ' — saldo ' . $p['quantidade']])) ?>'><?= icon('swap') ?> Entrada/Saída</button><?php endif; ?>
    <?php if ($edit): ?><form method="post" action="<?= url('estoque/excluir') ?>" data-confirm="Excluir este produto? Esta ação não pode ser desfeita."><?= csrf_field() ?><input type="hidden" name="id" value="<?= $p['id'] ?>"><button class="btn btn-soft-danger"><?= icon('trash') ?> Excluir</button></form><?php endif; ?>
  </div>
</div>

<div class="kpis">
  <?= kpi('Recebido', num($p['quantidade_inicial']), 'arrow-down', 'info') ?>
  <?= kpi('Saldo em estoque', num($p['quantidade']), 'box', 'success') ?>
  <?= kpi('Destinado', num($p['quantidade_inicial'] - $p['quantidade']), 'arrow-up', 'violet') ?>
  <?= kpi('Validade', $p['validade'] ? br_date($p['validade']) : '—', 'calendar', Produto::situacaoValidade($p['validade']) === 'vencido' ? 'danger' : 'warning', $p['validade'] ? strip_tags(Produto::validadeBadge($p['validade'])) : 'Não se aplica') ?>
</div>

<div class="grid grid-2">
  <?php if ($edit): ?>
  <div class="card">
    <div class="card-head"><div><h3>Conferência e correção</h3><p>Ajuste os dados registrados caso haja erro.</p></div></div>
    <form method="post" action="<?= url('estoque/salvar-produto') ?>">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= $p['id'] ?>">
      <div class="card-body form-grid">
        <div class="field col-8"><label class="req">Descrição</label><input type="text" name="descricao" value="<?= e($p['descricao']) ?>" required></div>
        <div class="field col-4"><label class="req">Qtd. recebida</label><input type="number" name="quantidade" min="1" value="<?= (int) $p['quantidade_inicial'] ?>" required></div>
        <?php $n = ''; $cat = $p['categoria']; require __DIR__ . '/_campos.php'; ?>
      </div>
      <div class="card-foot"><button class="btn btn-primary"><?= icon('check') ?> Salvar correção</button></div>
    </form>
  </div>
  <?php endif; ?>
  <div class="card">
    <div class="card-head"><div><h3>Histórico de movimentações</h3><p>Registrado por <?= e($p['usuario_nome'] ?? '—') ?> em <?= br_datetime($p['criado_em']) ?></p></div></div>
    <div class="card-body">
      <ul class="timeline">
        <?php foreach ($movs as $m): $tone = ['entrada' => 'var(--success)', 'saida' => 'var(--danger)', 'ajuste' => 'var(--warning)'][$m['tipo']]; ?>
          <li><span class="tl-dot" style="border-color:<?= $tone ?>"></span>
            <div class="tl-title"><?= ['entrada' => 'Entrada', 'saida' => 'Saída', 'ajuste' => 'Ajuste'][$m['tipo']] ?> de <?= num(abs($m['quantidade'])) ?> un.<?= $m['tipo'] === 'ajuste' ? ($m['quantidade'] > 0 ? ' (+)' : ' (−)') : '' ?></div>
            <div class="tl-meta"><?= e($m['usuario_nome'] ?? 'Sistema') ?> · <?= br_datetime($m['criado_em']) ?></div>
            <?php if ($m['motivo']): ?><div class="tl-text"><?= e($m['motivo']) ?></div><?php endif; ?></li>
        <?php endforeach; ?>
      </ul>
    </div>
  </div>
</div>
<?php if ($mov) require __DIR__ . '/_modal_mov.php'; ?>
