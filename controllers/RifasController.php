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
        if (!Auth::podeVerTurma((int) $l['turma_id'])) {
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
            'turmas' => array_values(array_filter(Database::all('SELECT id, nome FROM turmas WHERE ativo = 1 ORDER BY nome'), fn($t) => Auth::podeVerTurma((int) $t['id']))),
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
            'recebimentos' => Rifa::recebimentos((int) $l['id']),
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
        if (!Rifa::podeAcertar($l)) {
            flash('error', $l['status'] === 'pendente'
                ? 'O acerto deste lote já foi feito. Registre o pagamento do valor que falta (a segunda prestação de contas está desligada).'
                : 'Este lote não aceita acerto de contas na situação atual.');
            redirect('rifas/ver', ['id' => $l['id']]);
        }
        if (!is_post()) {
            $this->view('rifas/acerto', ['title' => 'Acerto de contas · ' . $l['codigo'], 'l' => $l]);
            return;
        }
        csrf_verify();
        $dados = [
            'qtd_vendida' => input('qtd_vendida'), 'qtd_devolvida' => input('qtd_devolvida'), 'qtd_perdida' => input('qtd_perdida'),
            'prestacao_responsavel' => input('prestacao_responsavel'), 'observacoes' => input('observacoes'),
        ];
        // Segunda prestação: só o que a turma trouxe agora (somado ao já recebido); primeira: o total recebido.
        if ($l['data_prestacao']) $dados['valor_agora'] = (string) input('valor_agora', '');
        else $dados['valor_entregue'] = input('valor_entregue');
        $errors = Rifa::validarAcerto($l, $dados);
        if ($errors) $this->fail($errors, 'rifas/acerto', ['id' => $l['id']]);
        [$novo, $resumo, $falta] = Database::transaction(fn() => Rifa::registrarAcerto($l, $dados));
        flash($novo === 'encerrado' && $resumo === 'Tudo certo' ? 'success' : 'warning', match (true) {
            $falta > 0 => "Acerto registrado com pendência: $resumo. O valor faltante sai da parte da sala até a organização registrar o pagamento.",
            $novo !== 'encerrado' => "Acerto registrado com pendência: $resumo. Faça a segunda prestação de contas quando a turma acertar.",
            $resumo !== 'Tudo certo' => "Lote encerrado: $resumo. A diferença ficou registrada no histórico.",
            default => 'Tudo certo! O lote foi encerrado.',
        });
        redirect('rifas/ver', ['id' => $l['id']]);
    }

    /** Pagamento do valor que a turma ficou devendo (pela tela do lote ou pelo Financeiro). */
    public function pagar(): void
    {
        Auth::requireLogin();
        $this->post();
        if (!Rifa::podePagar()) Auth::deny('Somente quem recebe rifas ou edita o financeiro pode registrar pagamentos de pendência.');
        $l = $this->lote();
        $valor = input_money_cents('valor');
        $data = (string) input('data', '') === '' ? today() : input_date('data');
        if ($valor === null || $data === null) {
            flash('error', $valor === null ? 'Informe um valor válido.' : 'Informe uma data válida.');
            back();
        }
        try {
            $novo = Rifa::registrarPagamento((int) $l['id'], $valor, $data, mb_substr(trim((string) input('observacoes', '')), 0, 255));
        } catch (DomainException $e) {
            flash('error', $e->getMessage());
            back();
        }
        flash('success', 'Pagamento de ' . money(money_from_cents($valor)) . ' registrado' . ($novo === 'encerrado' ? '. Pendência quitada e lote encerrado.' : '. Ainda há valor pendente.'));
        back();
    }

    /** Prestação de contas de todas as turmas de uma vez: uma linha por lote em aberto. */
    public function acertoGeral(): void
    {
        $this->exige('receber');
        $segunda = input_int('segunda') === 1;
        if ($segunda && Settings::get('rifa_segunda_prestacao', '0') !== '1') {
            flash('error', 'A segunda prestação de contas geral está desligada nas configurações.');
            redirect('rifas');
        }
        Rifa::sincronizarStatus();
        $lotes = array_values(array_filter(Database::all(
            "SELECT r.*, t.nome AS turma_nome FROM lotes_rifas r JOIN turmas t ON t.id = r.turma_id
             WHERE r.status " . ($segunda ? "= 'pendente'" : "IN ('com_turma','atrasado')") . " ORDER BY t.nome, r.codigo"
        ), [Rifa::class, 'podeAcertar']));
        if (!is_post()) {
            $this->view('rifas/acerto_geral', ['title' => $segunda ? 'Segunda prestação de contas geral' : 'Prestação de contas geral', 'lotes' => $lotes, 'segunda' => $segunda]);
            return;
        }
        csrf_verify();
        $linhas = is_array($_POST['lotes'] ?? null) ? $_POST['lotes'] : [];
        $porId = array_column($lotes, null, 'id');
        $selecionados = [];
        $errors = [];
        foreach ($linhas as $id => $dados) {
            if (!is_array($dados) || empty($dados['incluir'])) continue;
            $l = $porId[(int) $id] ?? null;
            if (!$l) { $errors[] = 'Um dos lotes não aceita mais acerto. Recarregue a página.'; continue; }
            $dados = array_map(fn($v) => is_string($v) ? trim($v) : $v, $dados);
            // Segunda prestação geral: a linha traz só o valor trazido agora.
            if ($l['data_prestacao']) { $dados['valor_agora'] = (string) ($dados['valor_agora'] ?? ''); unset($dados['valor_entregue']); }
            else unset($dados['valor_agora']);
            foreach (Rifa::validarAcerto($l, $dados) as $err) $errors[] = "{$l['turma_nome']} ({$l['codigo']}): $err";
            $selecionados[] = [$l, $dados];
        }
        if (!$selecionados && !$errors) $errors[] = 'Marque ao menos uma turma para prestar contas.';
        if ($errors) $this->fail($errors, 'rifas/acerto-geral', $segunda ? ['segunda' => 1] : []);

        // Tudo ou nada: se um lote falhar, nenhum acerto é gravado.
        $resultado = Database::transaction(function () use ($selecionados) {
            $r = ['encerrado' => 0, 'pendente' => 0, 'falta' => 0];
            foreach ($selecionados as [$l, $dados]) {
                [$novo, , $falta] = Rifa::registrarAcerto($l, $dados);
                $r[$novo === 'encerrado' ? 'encerrado' : 'pendente']++;
                $r['falta'] += $falta;
            }
            return $r;
        });
        Audit::log('rifas', $segunda ? 'segunda_prestacao_geral' : 'acerto_geral', null, count($selecionados) . ' lote(s) · ' . $resultado['encerrado'] . ' encerrado(s) · ' . $resultado['pendente'] . ' com pendência');
        flash($resultado['pendente'] ? 'warning' : 'success', 'Prestação de contas registrada para ' . count($selecionados) . ' lote(s): ' . $resultado['encerrado'] . ' encerrado(s)'
            . ($resultado['pendente'] ? ', ' . $resultado['pendente'] . ' com pendência' : '')
            . ($resultado['falta'] ? ' · faltam ' . money(money_from_cents($resultado['falta'])) . ', descontados da parte das salas até o pagamento' : '') . '.');
        redirect('rifas');
    }

    public function excluir(): void
    {
        $this->exige('entregar');
        $this->post();
        $l = $this->lote();
        if (!Rifa::podeExcluir((int) $l['id'])) {
            Auth::deny('Este lote tem dinheiro lançado no financeiro. Para excluí-lo é preciso também poder receber prestações de contas.');
        }
        if (strtoupper(trim((string) input('confirmacao'))) !== 'EXCLUIR') {
            flash('error', 'Digite EXCLUIR para confirmar a exclusão.');
            redirect('rifas/ver', ['id' => $l['id']]);
        }
        $excluido = Database::transaction(function () use ($l): bool {
            $lock = Database::driver() === 'mysql' ? ' FOR UPDATE' : '';
            if (!Database::one('SELECT id FROM lotes_rifas WHERE id = :id' . $lock, [':id' => $l['id']])) {
                return false;
            }
            Rifa::excluir((int) $l['id']);
            return true;
        });
        if (!$excluido) {
            flash('error', 'Este lote já foi excluído.');
            redirect('rifas');
        }
        Audit::log('rifas', 'excluiu_lote', (int) $l['id'], $l['codigo'] . ' · ' . $l['turma_nome'] . ' · entrega, histórico e lançamentos financeiros removidos');
        flash('success', 'Entrega do lote ' . $l['codigo'] . ' excluída, incluindo seu histórico e lançamentos financeiros.');
        redirect('rifas', ['turma_id' => $l['turma_id']]);
    }

    /** Recalcula valores após alterações; retorna o status resultante. */
    private function recalcular(int $id): string
    {
        $l = Database::one('SELECT * FROM lotes_rifas WHERE id = :id', [':id' => $id]);
        $c = Rifa::calcularLote($l);
        // Lote com pendência: a edição (ex.: novo valor unitário) pode quitar ou criar falta.
        [$status, $resolucao] = $l['status'] === 'pendente' ? Rifa::situacao($c) : [$l['status'], $l['resolucao_divergencia']];
        Database::update('lotes_rifas', $id, ['valor_esperado' => $c['esperado'], 'diferenca' => $c['diferenca'], 'status' => $status, 'resolucao_divergencia' => $resolucao]);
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
        try {
            // Relê o status com o lote travado (como o cancelar): um clique duplo não grava o histórico duas vezes.
            Database::transaction(function () use ($l, $justificativa): void {
                $lock = Database::driver() === 'mysql' ? ' FOR UPDATE' : '';
                $atual = Database::one('SELECT * FROM lotes_rifas WHERE id = :id' . $lock, [':id' => $l['id']]);
                if (!$atual || $atual['status'] !== 'pendente') {
                    throw new DomainException('Somente lotes com pendência podem ser encerrados pelo diretor.');
                }
                $calc = Rifa::calcularLote($atual);
                $deficitCents = -min(0, Financeiro::toCents($calc['diferenca']));
                Database::update('lotes_rifas', (int) $l['id'], [
                    'status' => 'encerrado', 'resolucao_divergencia' => $deficitCents > 0 ? 'perdoada' : 'ressalvada',
                    'conferido_por' => Auth::id(), 'conferido_em' => now(), 'atualizado_em' => now(),
                ]);
                $detalhes = Rifa::resumoAcerto($calc) . ($deficitCents > 0 ? ' · valor perdoado: ' . money(money_from_cents($deficitCents)) : '') . ' · ' . $justificativa;
                Rifa::historico((int) $l['id'], 'Encerrado pelo diretor', 'pendente', 'encerrado', $detalhes);
                Audit::log('rifas', 'encerrou_com_pendencia', (int) $l['id'], $detalhes);
            });
        } catch (DomainException $e) {
            flash('error', $e->getMessage());
            back();
        }
        flash('success', 'Lote encerrado. A decisão ficou registrada no histórico.');
        redirect('rifas/ver', ['id' => $l['id']]);
    }
}
