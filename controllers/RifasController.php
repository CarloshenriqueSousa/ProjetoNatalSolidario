<?php
/**
 * Rifas — fluxo simples: Entregar → Acertar contas → Encerrado.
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
        $this->view('rifas/index', [
            'title' => Auth::isScoped() ? 'Rifas da turma' : 'Rifas',
            'f' => $f, 'lotes' => Rifa::list($f), 'totais' => Rifa::totais($f['turma_id']), 'atencao' => Rifa::atencao($f['turma_id']),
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
        if (in_array($l['status'], ['encerrado', 'cancelado'], true)) {
            flash('error', 'Lotes encerrados ou cancelados não podem ser editados.');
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

        $errors = $this->required(['turma_id' => 'Turma', 'quantidade' => 'Quantidade de rifas', 'data_prevista' => 'Prazo para o acerto de contas']);
        $turmaId = input_int('turma_id');
        $turmaOk = $turmaId > 0 && Database::value(
            'SELECT COUNT(*) FROM turmas WHERE id = :id AND (ativo = 1 OR id = :atual)',
            [':id' => $turmaId, ':atual' => (int) ($atual['turma_id'] ?? 0)]
        );
        if ($turmaId > 0 && !$turmaOk) $errors[] = 'Selecione uma turma ativa válida.';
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
        if ($dataEntrega === null) $errors[] = 'Informe uma data de entrega válida.';
        if ($prevista === null) $errors[] = 'Informe um prazo válido para o acerto de contas.';
        if ($prevista !== null && $dataEntrega !== null && $prevista < $dataEntrega) $errors[] = 'O prazo não pode ser anterior à data de entrega.';
        if ($atual && $qtd < ($atual['qtd_vendida'] + $atual['qtd_devolvida'] + $atual['qtd_perdida'])) $errors[] = 'A quantidade não pode ser menor que o total já vendido/devolvido/perdido.';
        $ni = (string) input('numero_inicial', '') !== '' ? input_int('numero_inicial') : null;
        $nf = (string) input('numero_final', '') !== '' ? input_int('numero_final') : null;
        if ($ni !== null && $nf !== null && ($nf - $ni + 1) !== $qtd) $errors[] = 'A numeração inicial/final não confere com a quantidade de rifas.';
        if ($errors) $this->fail($errors, ...$back);

        $data = [
            'turma_id'        => $turmaId,
            'lider_nome'      => input('lider_nome'),
            'recebedor_turma' => input('recebedor_turma'),
            'quantidade'      => $qtd,
            'numero_inicial'  => $ni,
            'numero_final'    => $nf,
            'valor_unitario'  => $unit,
            'data_prevista'   => $prevista,
            'observacoes'     => input('observacoes'),
            'atualizado_em'   => now(),
        ];

        if ($atual) {
            $data['data_entrega'] = $atual['status'] === 'disponivel' ? null : $dataEntrega;
            // Registra no histórico tudo que foi alterado
            $labels = ['turma_id' => 'Turma', 'lider_nome' => 'Líder', 'recebedor_turma' => 'Responsável pelo recebimento', 'quantidade' => 'Quantidade',
                       'valor_unitario' => 'Valor unitário', 'data_prevista' => 'Prazo', 'data_entrega' => 'Data de entrega', 'observacoes' => 'Observações',
                       'numero_inicial' => 'Nº inicial', 'numero_final' => 'Nº final'];
            $diff = [];
            foreach ($labels as $k => $lb) {
                if ((string) ($atual[$k] ?? '') !== (string) ($data[$k] ?? '') && !($k === 'valor_unitario' && Financeiro::toCents($atual[$k]) === Financeiro::toCents($data[$k]))) {
                    $diff[] = "$lb: \"" . ($atual[$k] ?? '—') . '" → "' . ($data[$k] ?? '—') . '"';
                }
            }
            Database::update('lotes_rifas', $id, $data);
            if ($diff) Rifa::historico($id, 'Lote editado', $atual['status'], $atual['status'], implode('; ', $diff));
            if ($atual['data_prestacao']) $this->recalcular($id);
            Rifa::sincronizarStatus(); // prazo alterado pode atrasar ou tirar do atraso
            Audit::log('rifas', 'editou_lote', $id, implode('; ', $diff));
            flash('success', 'Lote atualizado. As alterações foram registradas no histórico.');
        } else {
            $data += [
                'codigo' => Rifa::nextCodigo(), 'status' => 'com_turma', 'data_entrega' => $dataEntrega,
                'usuario_entrega_id' => Auth::id(), 'criado_em' => now(),
            ];
            $id = Database::insert('lotes_rifas', $data);
            Rifa::historico($id, 'Entrega à turma', null, 'com_turma', "$qtd rifas × " . money($unit) . ' = ' . money(money_from_cents($qtd * ($unitCents ?? 0))) . ' · recebido por ' . ($data['recebedor_turma'] ?: $data['lider_nome'] ?: '—'));
            Rifa::sincronizarStatus();
            Audit::log('rifas', 'criou_lote', $id, $data['codigo']);
            flash('success', "Lote {$data['codigo']} entregue à turma.");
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
            'historico' => Rifa::historicoLote((int) $l['id']),
            'calc' => Rifa::calcularLote($l),
        ]);
    }

    public function entregar(): void
    {
        $this->exige('entregar');
        $this->post();
        $l = $this->lote();
        if ($l['status'] !== 'disponivel') { flash('error', 'Este lote já foi entregue.'); back(); }
        Database::update('lotes_rifas', (int) $l['id'], [
            'status' => 'com_turma', 'data_entrega' => today(), 'usuario_entrega_id' => Auth::id(),
            'recebedor_turma' => input('recebedor_turma') ?: $l['recebedor_turma'], 'atualizado_em' => now(),
        ]);
        Rifa::historico((int) $l['id'], 'Entrega à turma', 'disponivel', 'com_turma', 'Recebido por ' . (input('recebedor_turma') ?: $l['recebedor_turma'] ?: '—'));
        Audit::log('rifas', 'entregou_lote', (int) $l['id'], $l['codigo']);
        flash('success', 'Lote entregue à turma.');
        Rifa::sincronizarStatus();
        back();
    }

    /**
     * Acerto de contas: uma tela só para vendidas, devolvidas, perdidas e dinheiro recebido.
     * Se tudo bate, o lote encerra sozinho; se não, fica "Com pendência" e o acerto pode ser refeito.
     */
    public function acerto(): void
    {
        $this->exige('receber');
        $l = $this->lote();
        if (!in_array($l['status'], Rifa::ABERTOS, true)) {
            flash('error', 'Este lote não aceita acerto de contas na situação atual.');
            redirect('rifas/ver', ['id' => $l['id']]);
        }
        if (!is_post()) {
            $this->view('rifas/acerto', ['title' => 'Acerto de contas · ' . $l['codigo'], 'l' => $l]);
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
        if ($v + $d + $p > (int) $l['quantidade']) $errors[] = 'Vendidas + devolvidas + perdidas ultrapassam as ' . $l['quantidade'] . ' rifas do lote.';
        if (!input('prestacao_responsavel')) $errors[] = 'Informe quem da turma está acertando as contas.';
        $minimoCents = Financeiro::toCents(Settings::get('rifa_valor_minimo', '0'));
        if ($entCents !== null && $entCents > 0 && $entCents < $minimoCents) $errors[] = 'Valor abaixo do mínimo configurado (' . money(Settings::get('rifa_valor_minimo', '0')) . ').';
        if ($errors) $this->fail($errors, 'rifas/acerto', ['id' => $l['id']]);

        $ent = money_from_cents($entCents);
        $calc = Rifa::calcular($l, $v, $d, $p, $ent);
        $novo = Rifa::statusAcerto($calc);
        $resumo = Rifa::resumoAcerto($calc);
        Database::transaction(function () use ($l, $v, $d, $p, $ent, $calc, $novo, $resumo) {
            Database::update('lotes_rifas', (int) $l['id'], [
                'qtd_vendida' => $v, 'qtd_devolvida' => $d, 'qtd_perdida' => $p,
                'valor_esperado' => $calc['esperado'], 'valor_entregue' => $ent, 'diferenca' => $calc['diferenca'],
                'data_prestacao' => $l['data_prestacao'] ?: today(), // a primeira data conta para a pontuação de prazo
                'prestacao_responsavel' => input('prestacao_responsavel'), 'usuario_recebimento_id' => Auth::id(),
                'status' => $novo, 'resolucao_divergencia' => null,
                'conferido_por' => $novo === 'encerrado' ? Auth::id() : null, 'conferido_em' => $novo === 'encerrado' ? now() : null,
                'observacoes' => trim(($l['observacoes'] ? $l['observacoes'] . "\n" : '') . (string) input('observacoes')) ?: null,
                'atualizado_em' => now(),
            ]);
            Rifa::historico((int) $l['id'], 'Acerto de contas', $l['status'], $novo, sprintf(
                '%s · vendidas %d, devolvidas %d, perdidas %d · esperado %s, recebido %s · por %s%s',
                $resumo, $v, $d, $p, money($calc['esperado']), money($ent), input('prestacao_responsavel'),
                input('observacoes') ? ' · ' . input('observacoes') : ''
            ));
            Rifa::sincronizarFinanceiro(Database::one('SELECT * FROM lotes_rifas WHERE id = :id', [':id' => $l['id']]));
        });
        Audit::log('rifas', 'acerto_contas', (int) $l['id'], $l['codigo'] . ' · ' . money($ent) . ' · ' . $resumo);
        flash($novo === 'encerrado' ? 'success' : 'warning', $novo === 'encerrado'
            ? 'Tudo certo! O lote foi encerrado.'
            : "Acerto registrado com pendência: $resumo. Quando a turma trouxer o restante, faça o acerto de novo.");
        redirect('rifas/ver', ['id' => $l['id']]);
    }

    /** Recalcula valores após alterações; retorna o status resultante. */
    private function recalcular(int $id): string
    {
        $l = Database::one('SELECT * FROM lotes_rifas WHERE id = :id', [':id' => $id]);
        $c = Rifa::calcularLote($l);
        $status = $l['status'] === 'pendente' ? Rifa::statusAcerto($c) : $l['status'];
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
                if (!$atual || in_array($atual['status'], ['encerrado', 'cancelado'], true)) {
                    throw new DomainException('Lotes encerrados ou já cancelados não podem ser cancelados.');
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

    /** Diretor encerra um lote com pendência (perdoa a falta ou aceita a diferença), com justificativa. */
    public function encerrar(): void
    {
        Auth::requireLogin();
        if (!Auth::isAdmin()) Auth::deny('Somente o diretor pode encerrar um lote com pendência.');
        $this->post();
        $l = $this->lote();
        $justificativa = trim((string) input('justificativa'));
        if ($l['status'] !== 'pendente' || $justificativa === '') {
            flash('error', $l['status'] !== 'pendente' ? 'Somente lotes com pendência podem ser encerrados pelo diretor.' : 'Informe a justificativa.');
            back();
        }
        $calc = Rifa::calcularLote($l);
        $deficitCents = -min(0, Financeiro::toCents($calc['diferenca']));
        Database::update('lotes_rifas', (int) $l['id'], [
            'status' => 'encerrado', 'resolucao_divergencia' => $deficitCents > 0 ? 'perdoada' : 'ressalvada',
            'conferido_por' => Auth::id(), 'conferido_em' => now(), 'atualizado_em' => now(),
        ]);
        $detalhes = Rifa::resumoAcerto($calc) . ($deficitCents > 0 ? ' · valor perdoado: ' . money(money_from_cents($deficitCents)) : '') . ' · ' . $justificativa;
        Rifa::historico((int) $l['id'], 'Encerrado pelo diretor', 'pendente', 'encerrado', $detalhes);
        Audit::log('rifas', 'encerrou_com_pendencia', (int) $l['id'], $detalhes);
        flash('success', 'Lote encerrado. A decisão ficou registrada no histórico.');
        redirect('rifas/ver', ['id' => $l['id']]);
    }
}
