<?php
/**
 * Rifas — entrega, venda, devolução, prestação de contas, conferência, pagamento e pendências.
 * Controle consolidado por lote entregue à turma (sem controle individual por número ou aluno).
 */
class RifasController extends Controller
{
    private function lote(): array
    {
        $l = Rifa::find(input_int('id'));
        if (!$l) {
            flash('error', 'Lote de rifas não encontrado.');
            redirect('rifas');
        }
        if (Auth::isScoped() && (int) $l['turma_id'] !== Auth::turmaId()) {
            Auth::deny('Você só pode visualizar as rifas da sua turma.');
        }
        return $l;
    }

    private function exige(string $acao): void
    {
        Auth::require('rifas', 'editar');
        if (!Auth::canHandleRifas($acao)) {
            Auth::deny($acao === 'entregar'
                ? 'Somente pessoas autorizadas pelo diretor podem entregar e editar lotes de rifas.'
                : 'Somente pessoas autorizadas pelo diretor podem receber devoluções e prestações de contas.');
        }
    }

    public function index(): void
    {
        Auth::require('rifas');
        Rifa::sincronizarStatus();
        $f = ['turma_id' => Auth::scopeTurma(input_int('turma_id')), 'status' => input('status', ''), 'q' => input('q', '')];
        $lotes = Rifa::list($f);
        $porStatus = [];
        foreach (Database::all('SELECT status, COUNT(*) c FROM lotes_rifas' . ($f['turma_id'] ? ' WHERE turma_id = :t' : '') . ' GROUP BY status', $f['turma_id'] ? [':t' => $f['turma_id']] : []) as $r) {
            $porStatus[$r['status']] = (int) $r['c'];
        }
        $this->view('rifas/index', [
            'title' => Auth::isScoped() ? 'Rifas da turma' : 'Rifas',
            'f' => $f, 'lotes' => $lotes, 'totais' => Rifa::totais($f['turma_id']), 'porStatus' => $porStatus,
            'turmas' => Database::all('SELECT id, nome FROM turmas WHERE ativo = 1 ORDER BY nome'),
            'resumo' => Auth::isScoped() ? [] : Rifa::resumoPorTurma(),
        ]);
    }

    public function novo(): void
    {
        $this->exige('entregar');
        $this->view('rifas/form', [
            'title' => 'Entregar rifas',
            'l' => null,
            'turmas' => Database::all('SELECT id, nome, lider_nome FROM turmas WHERE ativo = 1 ORDER BY nome'),
        ]);
    }

    public function editar(): void
    {
        $this->exige('entregar');
        $l = $this->lote();
        if (in_array($l['status'], ['finalizado', 'cancelado'], true)) {
            flash('error', 'Lotes finalizados ou cancelados não podem ser editados.');
            redirect('rifas/ver', ['id' => $l['id']]);
        }
        $this->view('rifas/form', [
            'title' => 'Editar lote ' . $l['codigo'], 'l' => $l,
            'turmas' => Database::all('SELECT id, nome, lider_nome FROM turmas WHERE ativo = 1 OR id = :t ORDER BY nome', [':t' => $l['turma_id']]),
        ]);
    }

    public function salvar(): void
    {
        $this->exige('entregar');
        $this->post();
        $id = input_int('id');
        $atual = $id ? Rifa::find($id) : null;
        $back = $id ? ['rifas/editar', ['id' => $id]] : ['rifas/novo', []];

        $errors = $this->required(['turma_id' => 'Turma', 'quantidade' => 'Quantidade de rifas', 'data_prevista' => 'Prazo para prestação de contas']);
        $qtd = input_int('quantidade');
        if ($qtd <= 0) $errors[] = 'A quantidade de rifas deve ser maior que zero.';
        $unitCents = Auth::isAdmin()
            ? input_money_cents('valor_unitario')
            : parse_money_cents((string) ($atual['valor_unitario'] ?? Settings::get('rifa_valor')));
        if ($unitCents === null || $unitCents <= 0) $errors[] = 'Informe um valor unitário válido e maior que zero.';
        elseif ($qtd > 0 && $unitCents > intdiv(999999999999, $qtd)) $errors[] = 'O valor esperado do lote excede o limite financeiro.';
        $unit = $unitCents === null ? '0.00' : money_from_cents($unitCents);
        $dataEntregaRaw = (string) input('data_entrega', '');
        $dataEntrega = $dataEntregaRaw === '' ? today() : input_date('data_entrega');
        $prevista = input_date('data_prevista');
        $prevista2Raw = trim((string) input('data_prevista_2', ''));
        $prevista2 = $prevista2Raw === '' ? null : input_date('data_prevista_2');
        if ($dataEntrega === null) $errors[] = 'Informe uma data de entrega válida.';
        if ($prevista === null) $errors[] = 'Informe um prazo de prestação válido.';
        if ($prevista !== null && $dataEntrega !== null && $prevista < $dataEntrega) $errors[] = 'O prazo de prestação não pode ser anterior à data de entrega.';
        if ($prevista2Raw !== '' && $prevista2 === null) $errors[] = 'Informe uma data de regularização válida.';
        if ($prevista2 !== null && $prevista !== null && $prevista2 <= $prevista) $errors[] = 'O prazo de regularização deve ser posterior ao primeiro prazo.';
        if ($prevista2 !== null && $dataEntrega !== null && $prevista2 < $dataEntrega) $errors[] = 'O prazo de regularização não pode ser anterior à data de entrega.';
        if ($atual && $qtd < ($atual['qtd_vendida'] + $atual['qtd_devolvida'] + $atual['qtd_perdida'])) $errors[] = 'A quantidade não pode ser menor que o total já vendido/devolvido/perdido.';
        $ni = (string) input('numero_inicial', '') !== '' ? input_int('numero_inicial') : null;
        $nf = (string) input('numero_final', '') !== '' ? input_int('numero_final') : null;
        if ($ni !== null && $nf !== null && ($nf - $ni + 1) !== $qtd) $errors[] = 'A numeração inicial/final não confere com a quantidade de rifas.';
        if ($errors) $this->fail($errors, ...$back);

        $data = [
            'turma_id'        => input_int('turma_id'),
            'lider_nome'      => input('lider_nome'),
            'recebedor_turma' => input('recebedor_turma'),
            'quantidade'      => $qtd,
            'numero_inicial'  => $ni,
            'numero_final'    => $nf,
            'valor_unitario'  => $unit,
            'data_prevista'   => $prevista,
            'data_prevista_2' => $prevista2,
            'observacoes'     => input('observacoes'),
            'atualizado_em'   => now(),
        ];

        if ($atual) {
            $data['data_entrega'] = $atual['status'] === 'disponivel' ? null : $dataEntrega;
            // Registra no histórico tudo que foi alterado
            $labels = ['turma_id' => 'Turma', 'lider_nome' => 'Líder', 'recebedor_turma' => 'Responsável pelo recebimento', 'quantidade' => 'Quantidade',
                       'valor_unitario' => 'Valor unitário', 'data_prevista' => 'Prazo', 'data_prevista_2' => 'Prazo de regularização', 'data_entrega' => 'Data de entrega', 'observacoes' => 'Observações',
                       'numero_inicial' => 'Nº inicial', 'numero_final' => 'Nº final'];
            $diff = [];
            foreach ($labels as $k => $lb) {
                if ((string) ($atual[$k] ?? '') !== (string) ($data[$k] ?? '') && !($k === 'valor_unitario' && Financeiro::toCents($atual[$k]) === Financeiro::toCents($data[$k]))) {
                    $diff[] = "$lb: \"" . ($atual[$k] ?? '—') . '" → "' . ($data[$k] ?? '—') . '"';
                }
            }
            Database::update('lotes_rifas', $id, $data);
            if ($diff) Rifa::historico($id, 'Lote editado', $atual['status'], $atual['status'], implode('; ', $diff));
            // Recalcula prestação se já existir
            if ($atual['data_prestacao']) $this->recalcular($id);
            Audit::log('rifas', 'editou_lote', $id, implode('; ', $diff));
            flash('success', 'Lote atualizado. As alterações foram registradas no histórico.');
        } else {
            $entregar = (bool) input('entregar_agora');
            $data += [
                'codigo' => Rifa::nextCodigo(),
                'status' => $entregar ? 'entregue' : 'disponivel',
                'data_entrega' => $entregar ? $dataEntrega : null,
                'usuario_entrega_id' => $entregar ? Auth::id() : null,
                'criado_em' => now(),
            ];
            $id = Database::insert('lotes_rifas', $data);
            Rifa::historico($id, 'Lote cadastrado', null, 'disponivel', "$qtd rifas × " . money($unit) . ' = ' . money(money_from_cents($qtd * ($unitCents ?? 0))));
            if ($entregar) {
                Rifa::historico($id, 'Entrega à turma', 'disponivel', 'entregue', 'Recebido por ' . ($data['recebedor_turma'] ?: $data['lider_nome'] ?: '—'));
            }
            Audit::log('rifas', 'criou_lote', $id, $data['codigo']);
            flash('success', $entregar ? "Lote {$data['codigo']} entregue à turma." : "Lote {$data['codigo']} cadastrado como disponível.");
        }
        redirect('rifas/ver', ['id' => $id]);
    }

    public function ver(): void
    {
        Auth::require('rifas');
        Rifa::sincronizarStatus();
        $l = $this->lote();
        $this->view('rifas/ver', [
            'title' => 'Lote ' . $l['codigo'], 'l' => $l,
            'devolucoes' => Rifa::devolucoes((int) $l['id']),
            'historico' => Rifa::historicoLote((int) $l['id']),
            'calc' => Rifa::calcular($l, (int) $l['qtd_vendida'], (int) $l['qtd_devolvida'], (int) $l['qtd_perdida'], $l['valor_entregue']),
        ]);
    }

    public function entregar(): void
    {
        $this->exige('entregar');
        $this->post();
        $l = $this->lote();
        if ($l['status'] !== 'disponivel') { flash('error', 'Este lote já foi entregue.'); back(); }
        Database::update('lotes_rifas', (int) $l['id'], [
            'status' => 'entregue', 'data_entrega' => today(), 'usuario_entrega_id' => Auth::id(),
            'recebedor_turma' => input('recebedor_turma') ?: $l['recebedor_turma'], 'atualizado_em' => now(),
        ]);
        Rifa::historico((int) $l['id'], 'Entrega à turma', 'disponivel', 'entregue', 'Recebido por ' . (input('recebedor_turma') ?: $l['recebedor_turma'] ?: '—'));
        Audit::log('rifas', 'entregou_lote', (int) $l['id'], $l['codigo']);
        flash('success', 'Lote entregue à turma.');
        Rifa::sincronizarStatus();
        back();
    }

    public function iniciar(): void
    {
        Auth::require('rifas', 'editar');
        $this->post();
        $l = $this->lote();
        if ($l['status'] === 'entregue') {
            Rifa::mudarStatus($l, 'em_andamento', 'Vendas iniciadas');
            flash('success', 'Lote marcado como “Em andamento”.');
        }
        back();
    }

    public function encerrar(): void
    {
        Auth::require('rifas', 'editar');
        $this->post();
        $l = $this->lote();
        if (in_array($l['status'], ['entregue', 'em_andamento'], true)) {
            Rifa::mudarStatus($l, 'aguardando_prestacao', 'Período de vendas encerrado');
            flash('success', 'Vendas encerradas. O lote aguarda a prestação de contas.');
        }
        back();
    }

    /** Devolução parcial ou total de rifas (sem venda). */
    public function devolucao(): void
    {
        $this->exige('receber');
        $this->post();
        $l = $this->lote();
        $qtd = input_int('quantidade');
        $restante = (int) $l['quantidade'] - (int) $l['qtd_vendida'] - (int) $l['qtd_devolvida'] - (int) $l['qtd_perdida'];
        if (!in_array($l['status'], array_merge(Rifa::ABERTOS, ['com_divergencia']), true)) {
            flash('error', 'Não é possível registrar devolução neste status.');
        } elseif ($qtd <= 0 || $qtd > $restante) {
            flash('error', "Quantidade inválida. A turma ainda tem $restante rifa(s) em aberto.");
        } else {
            $div = input('divergencia') ? 1 : 0;
            Database::transaction(function () use ($l, $qtd, $div) {
                Database::insert('rifas_devolucoes', [
                    'lote_id' => $l['id'], 'quantidade' => $qtd, 'numeros' => input('numeros'), 'data_devolucao' => today(),
                    'devolvido_por' => input('devolvido_por'), 'usuario_id' => Auth::id(), 'observacoes' => input('observacoes'),
                    'divergencia' => $div, 'criado_em' => now(),
                ]);
                Database::run('UPDATE lotes_rifas SET qtd_devolvida = qtd_devolvida + :q, atualizado_em = :n WHERE id = :id', [':q' => $qtd, ':n' => now(), ':id' => $l['id']]);
                Rifa::historico((int) $l['id'], 'Devolução de rifas', $l['status'], $l['status'],
                    "$qtd rifa(s) devolvida(s) por " . (input('devolvido_por') ?: '—') . ($div ? ' · DIVERGÊNCIA: ' : '') . (input('observacoes') ? ' · ' . input('observacoes') : ''));
            });
            if ($l['data_prestacao']) $this->recalcular((int) $l['id']);
            Audit::log('rifas', 'registrou_devolucao', (int) $l['id'], "$qtd rifas");
            flash('success', "Devolução de $qtd rifa(s) registrada. Rifas devolvidas não contam como vendidas.");
        }
        redirect('rifas/ver', ['id' => $l['id']]);
    }

    /** Prestação de contas do lote (formulário com cálculo automático). */
    public function prestacao(): void
    {
        $this->exige('receber');
        $l = $this->lote();
        $permitidos = array_merge(Rifa::ABERTOS, ['prestacao_realizada', 'com_divergencia']);
        if (!in_array($l['status'], $permitidos, true) || $l['conferencia'] === 'aprovada') {
            flash('error', 'Este lote não aceita prestação de contas no status atual.');
            redirect('rifas/ver', ['id' => $l['id']]);
        }
        if (!is_post()) {
            $this->view('rifas/prestacao', ['title' => 'Prestação de contas · ' . $l['codigo'], 'l' => $l]);
            return;
        }
        csrf_verify();
        $v = input_int('qtd_vendida');
        $d = input_int('qtd_devolvida');
        $p = input_int('qtd_perdida');
        $entCents = input_money_cents('valor_entregue');
        $errors = [];
        if ($entCents === null) $errors[] = 'Informe um valor válido de até R$ 9.999.999.999,99.';
        elseif ($v < 0 || $d < 0 || $p < 0 || $entCents < 0) $errors[] = 'Os valores não podem ser negativos.';
        if ($d < (int) $l['qtd_devolvida']) $errors[] = 'Já existem ' . $l['qtd_devolvida'] . ' rifas devolvidas registradas. O total devolvido não pode ser menor.';
        if ($v + $d + $p > (int) $l['quantidade']) $errors[] = 'Vendidas + devolvidas + perdidas ultrapassam a quantidade entregue (' . $l['quantidade'] . ').';
        if (!input('prestacao_responsavel')) $errors[] = 'Informe quem está prestando contas.';
        $minimoCents = Financeiro::toCents(Settings::get('rifa_valor_minimo', '0'));
        if ($entCents !== null && $entCents > 0 && $entCents < $minimoCents) $errors[] = 'Valor abaixo do mínimo configurado para prestação (' . money(Settings::get('rifa_valor_minimo', '0')) . ').';
        if ($errors) $this->fail($errors, 'rifas/prestacao', ['id' => $l['id']]);

        $ent = money_from_cents($entCents);
        $calc = Rifa::calcular($l, $v, $d, $p, $ent);
        $novo = Rifa::statusPrestacao($l, $calc);
        $hoje = today();
        Database::transaction(function () use ($l, $v, $d, $p, $ent, $calc, $novo, $hoje) {
            if ($d > (int) $l['qtd_devolvida']) {
                Database::insert('rifas_devolucoes', [
                    'lote_id' => $l['id'], 'quantidade' => $d - (int) $l['qtd_devolvida'], 'data_devolucao' => $hoje,
                    'devolvido_por' => input('prestacao_responsavel'), 'usuario_id' => Auth::id(),
                    'observacoes' => 'Devolução registrada na prestação de contas', 'divergencia' => 0, 'criado_em' => now(),
                ]);
            }
            Database::update('lotes_rifas', (int) $l['id'], [
                'qtd_vendida' => $v, 'qtd_devolvida' => $d, 'qtd_perdida' => $p,
                'valor_esperado' => $calc['esperado'], 'valor_entregue' => $ent, 'diferenca' => $calc['diferenca'],
                'data_prestacao' => $l['data_prestacao'] && $l['conferencia'] !== 'rejeitada' ? $l['data_prestacao'] : $hoje,
                'prestacao_responsavel' => input('prestacao_responsavel'), 'usuario_recebimento_id' => Auth::id(),
                'conferencia' => 'pendente', 'status' => $novo, 'resolucao_divergencia' => null,
                'observacoes' => trim(($l['observacoes'] ? $l['observacoes'] . "\n" : '') . (string) input('observacoes')) ?: null,
                'atualizado_em' => now(),
            ]);
            Rifa::historico((int) $l['id'], 'Prestação de contas', $l['status'], $novo, sprintf(
                'Prestado por %s · vendidas %d, devolvidas %d, perdidas %d · esperado %s, entregue %s, diferença %s%s%s',
                input('prestacao_responsavel'), $v, $d, $p, money($calc['esperado']), money($ent), money($calc['diferenca']),
                input('observacoes') ? ' · ' . input('observacoes') : '',
                $novo === 'em_andamento' ? ' · Prazo de regularização: ' . br_date($l['data_prevista_2']) : ''
            ));
            Rifa::sincronizarFinanceiro(Database::one('SELECT * FROM lotes_rifas WHERE id = :id', [':id' => $l['id']]));
        });
        Audit::log('rifas', 'prestacao_contas', (int) $l['id'], $l['codigo'] . ' · ' . money($ent));
        flash($novo === 'em_andamento' ? 'warning' : ($calc['divergente'] ? 'warning' : 'success'), $novo === 'em_andamento'
            ? 'Déficit registrado. A turma pode regularizar o valor até ' . br_date($l['data_prevista_2']) . '.'
            : ($calc['divergente']
                ? 'Prestação registrada COM DIVERGÊNCIA. O lote aparecerá no painel de pendências para conferência.'
                : 'Prestação registrada. Aguardando conferência para finalizar o lote.'));
        redirect('rifas/ver', ['id' => $l['id']]);
    }

    /** Conferência: Aprovada | Pendente | Com divergência | Rejeitada */
    public function conferir(): void
    {
        $this->exige('receber');
        $this->post();
        $l = $this->lote();
        $res = (string) input('conferencia');
        if (!isset(Rifa::CONFERENCIA[$res]) || !in_array($l['status'], ['prestacao_realizada', 'com_divergencia'], true)) {
            flash('error', 'Conferência inválida para este lote.');
            back();
        }
        $calc = Rifa::calcular($l, (int) $l['qtd_vendida'], (int) $l['qtd_devolvida'], (int) $l['qtd_perdida'], $l['valor_entregue']);
        if ($res === 'aprovada' && ($calc['divergente'] || $l['status'] === 'com_divergencia')) {
            flash('error', 'Use a ação “Resolver divergência” para registrar a decisão do diretor com justificativa.');
            back();
        }
        $obs = (string) input('observacoes');
        $novo = match ($res) {
            'aprovada'    => 'finalizado',
            'divergencia' => 'com_divergencia',
            'rejeitada'   => ($l['data_prevista'] && $l['data_prevista'] < today()) ? 'em_atraso' : 'aguardando_prestacao',
            default       => $l['status'],
        };
        $pendenteCents = Financeiro::toCents(Rifa::valorPendente($l));
        if ($res === 'aprovada' && $pendenteCents > 0 && !input('aprovar_com_pendencia')) {
            flash('error', 'Há ' . money(money_from_cents($pendenteCents)) . ' pendente. Registre o pagamento complementar ou confirme a aprovação com pendência.');
            back();
        }
        Database::update('lotes_rifas', (int) $l['id'], [
            'conferencia' => $res, 'conferido_por' => Auth::id(), 'conferido_em' => now(), 'status' => $novo, 'atualizado_em' => now(),
        ]);
        Rifa::historico((int) $l['id'], 'Conferência: ' . Rifa::CONFERENCIA[$res][0], $l['status'], $novo, $obs);
        Audit::log('rifas', 'conferiu_lote', (int) $l['id'], $res . ($obs ? " · $obs" : ''));
        flash('success', $res === 'aprovada' ? 'Prestação aprovada. Lote finalizado.' : 'Conferência registrada: ' . Rifa::CONFERENCIA[$res][0] . '.');
        redirect('rifas/ver', ['id' => $l['id']]);
    }

    /** Pagamento complementar (regularização de valor pendente). */
    public function pagamento(): void
    {
        $this->exige('receber');
        $this->post();
        $l = $this->lote();
        $valorCents = input_money_cents('valor');
        if ($valorCents === null || $valorCents <= 0 || !$l['data_prestacao'] || $l['status'] === 'cancelado' || $l['resolucao_divergencia'] === 'perdoada') {
            flash('error', $l['resolucao_divergencia'] === 'perdoada'
                ? 'A diferença deste lote foi perdoada e não aceita pagamentos adicionais.'
                : 'Informe um valor válido. O pagamento só pode ser registrado após a prestação de contas.');
            back();
        }
        $valor = money_from_cents($valorCents);
        try {
            $novoStatus = Database::transaction(function () use ($l, $valorCents, $valor): string {
                $lock = Database::driver() === 'mysql' ? ' FOR UPDATE' : '';
                $atual = Database::one('SELECT * FROM lotes_rifas WHERE id = :id' . $lock, [':id' => $l['id']]);
                if (!$atual || !$atual['data_prestacao'] || $atual['status'] === 'cancelado' || $atual['resolucao_divergencia'] === 'perdoada') {
                    throw new DomainException('O lote não aceita pagamentos neste status.');
                }
                $totalCents = Financeiro::toCents($atual['valor_entregue']) + $valorCents;
                if ($totalCents > 999999999999) throw new DomainException('O valor recebido ultrapassa o limite financeiro.');
                Database::update('lotes_rifas', (int) $l['id'], ['valor_entregue' => money_from_cents($totalCents), 'atualizado_em' => now()]);
                $novo = $this->recalcular((int) $l['id']);
                Rifa::historico((int) $l['id'], 'Pagamento complementar', $atual['status'], $novo, money($valor) . ' recebido de ' . (input('pago_por') ?: '—') . (input('observacoes') ? ' · ' . input('observacoes') : ''));
                Audit::log('rifas', 'pagamento_complementar', (int) $l['id'], money($valor));
                return $novo;
            });
        } catch (DomainException $e) {
            flash('error', $e->getMessage());
            back();
        }
        flash('success', 'Pagamento de ' . money($valor) . ' registrado.');
        redirect('rifas/ver', ['id' => $l['id']]);
    }

    /** Recalcula valores após alterações; retorna o status resultante. */
    private function recalcular(int $id): string
    {
        $l = Database::one('SELECT * FROM lotes_rifas WHERE id = :id', [':id' => $id]);
        $c = Rifa::calcular($l, (int) $l['qtd_vendida'], (int) $l['qtd_devolvida'], (int) $l['qtd_perdida'], $l['valor_entregue']);
        $status = $l['status'];
        if (in_array($status, ['prestacao_realizada', 'com_divergencia', 'em_andamento'], true) && $l['data_prestacao']) {
            $status = Rifa::statusPrestacao($l, $c);
        }
        Database::update('lotes_rifas', $id, ['valor_esperado' => $c['esperado'], 'diferenca' => $c['diferenca'], 'status' => $status]);
        $l['valor_esperado'] = $c['esperado'];
        $l['status'] = $status;
        Rifa::sincronizarFinanceiro($l);
        return $status;
    }

    public function cancelar(): void
    {
        $this->exige('entregar');
        $this->post();
        $l = $this->lote();
        $motivo = trim((string) input('motivo'));
        if ($motivo === '') {
            flash('error', 'Informe o motivo do cancelamento.');
            back();
        }
        try {
            Database::transaction(function () use ($l, $motivo): void {
                $lock = Database::driver() === 'mysql' ? ' FOR UPDATE' : '';
                $atual = Database::one('SELECT * FROM lotes_rifas WHERE id = :id' . $lock, [':id' => $l['id']]);
                if (!$atual || in_array($atual['status'], ['finalizado', 'cancelado'], true)) {
                    throw new DomainException('Lotes finalizados ou já cancelados não podem ser cancelados novamente.');
                }
                $anterior = $atual['status'];
                Database::update('lotes_rifas', (int) $l['id'], [
                    'status' => 'cancelado', 'motivo_cancelamento' => $motivo, 'atualizado_em' => now(),
                ]);
                $atual['status'] = 'cancelado';
                Rifa::sincronizarFinanceiro($atual);
                Rifa::historico((int) $l['id'], 'Lote cancelado/anulado', $anterior, 'cancelado', $motivo);
                Audit::log('rifas', 'cancelou_lote', (int) $l['id'], $motivo);
            });
        } catch (DomainException $e) {
            flash('error', $e->getMessage());
            back();
        }
        flash('success', 'Lote cancelado. O registro foi mantido no histórico.');
        redirect('rifas/ver', ['id' => $l['id']]);
    }

    public function resolverDivergencia(): void
    {
        if (!Auth::isAdmin()) Auth::deny('Somente o diretor pode resolver divergências de lotes.');
        $this->post();
        $l = $this->lote();
        $acao = (string) input('acao_resolucao');
        $justificativa = trim((string) input('justificativa'));
        if ($l['status'] !== 'com_divergencia' || !$l['data_prestacao']) {
            flash('error', 'Somente lotes prestados com divergência podem ser resolvidos.');
            back();
        }
        if (!in_array($acao, ['finalizar_com_ressalva', 'perdoar_diferenca', 'estornar_para_correcao'], true) || $justificativa === '') {
            flash('error', 'Escolha uma resolução válida e informe a justificativa.');
            back();
        }
        $calc = Rifa::calcular($l, (int) $l['qtd_vendida'], (int) $l['qtd_devolvida'], (int) $l['qtd_perdida'], $l['valor_entregue']);
        if ($acao === 'perdoar_diferenca' && ($calc['pendentes'] !== 0 || Financeiro::toCents($calc['diferenca']) >= 0)) {
            flash('error', 'A diferença só pode ser perdoada quando todas as rifas têm destino e existe um déficit financeiro.');
            back();
        }

        $resolucoes = [
            'finalizar_com_ressalva' => ['finalizado', 'aprovada', 'ressalvada', 'Divergência aprovada com ressalvas'],
            'perdoar_diferenca' => ['finalizado', 'aprovada', 'perdoada', 'Diferença financeira perdoada institucionalmente'],
            'estornar_para_correcao' => ['em_andamento', 'rejeitada', 'correcao', 'Lote estornado para correção'],
        ];
        [$status, $conferencia, $tipo, $descricao] = $resolucoes[$acao];
        try {
            Database::transaction(function () use ($l, $acao, $status, $conferencia, $tipo, $descricao, $justificativa): void {
                $lock = Database::driver() === 'mysql' ? ' FOR UPDATE' : '';
                $atual = Database::one('SELECT * FROM lotes_rifas WHERE id = :id' . $lock, [':id' => $l['id']]);
                if (!$atual || $atual['status'] !== 'com_divergencia' || !$atual['data_prestacao']) {
                    throw new DomainException('O lote não está mais disponível para resolução.');
                }
                $detalhes = $justificativa;
                if ($acao === 'perdoar_diferenca') {
                    $calcAtual = Rifa::calcular($atual, (int) $atual['qtd_vendida'], (int) $atual['qtd_devolvida'], (int) $atual['qtd_perdida'], $atual['valor_entregue']);
                    if ($calcAtual['pendentes'] !== 0 || Financeiro::toCents($calcAtual['diferenca']) >= 0) {
                        throw new DomainException('O lote não possui mais um déficit financeiro elegível para perdão.');
                    }
                    $detalhes = 'Valor perdoado: ' . money(money_from_cents(abs(Financeiro::toCents($calcAtual['diferenca'])))) . ' · ' . $justificativa;
                }
                Database::update('lotes_rifas', (int) $l['id'], [
                    'status' => $status,
                    'conferencia' => $conferencia,
                    'conferido_por' => Auth::id(),
                    'conferido_em' => now(),
                    'resolucao_divergencia' => $tipo,
                    'atualizado_em' => now(),
                ]);
                Rifa::historico((int) $l['id'], $descricao, $atual['status'], $status, $detalhes);
                Audit::log('rifas', 'resolveu_divergencia', (int) $l['id'], $descricao . ': ' . $detalhes);
            });
        } catch (DomainException $e) {
            flash('error', $e->getMessage());
            back();
        }
        flash('success', $descricao . '. A decisão foi registrada no histórico do lote.');
        redirect('rifas/ver', ['id' => $l['id']]);
    }

    public function pendencias(): void
    {
        Auth::require('rifas');
        if (Auth::isScoped()) Auth::deny();
        Rifa::sincronizarStatus();
        $this->view('rifas/pendencias', ['title' => 'Pendências e atrasos', 'p' => Rifa::pendencias()]);
    }
}
