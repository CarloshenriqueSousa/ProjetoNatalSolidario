<?php
/**
 * Financeiro — entradas, saídas, divisão percentual turma/escola, gastos adicionais e saldo final.
 */
class FinanceiroController extends Controller
{
    public function index(): void
    {
        Auth::require('financeiro');
        $f = ['tipo' => input('tipo', ''), 'categoria' => input('categoria', ''), 'de' => input_date('de'), 'ate' => input_date('ate'), 'q' => input('q', '')];
        $this->view('financeiro/index', [
            'title'    => 'Financeiro',
            'f'        => $f,
            'movs'     => Financeiro::list($f),
            'resumo'   => Financeiro::resumo(),
            'divisao'  => Financeiro::divisaoPorTurma(),
            'entCat'   => Financeiro::porCategoria('entrada'),
            'saiCat'   => Financeiro::porCategoria('saida'),
            'fluxo'    => Financeiro::fluxo(30),
            'turmas'   => Database::all('SELECT id, nome FROM turmas WHERE ativo = 1 ORDER BY nome'),
            'rifas'    => Rifa::totais(),
            'premios'  => Financeiro::premios(),
        ]);
    }

    public function salvar(): void
    {
        Auth::require('financeiro', 'editar');
        $this->post();
        $tipo = (string) input('tipo');
        $cat = (string) input('categoria');
        $errors = $this->required(['descricao' => 'Descrição', 'data' => 'Data']);
        if (!in_array($tipo, ['entrada', 'saida'], true)) $errors[] = 'Selecione um tipo de lançamento válido.';
        if (!isset(Financeiro::categorias()[$tipo][$cat])) $errors[] = 'Selecione uma categoria válida.';
        if ($cat === 'rifas') $errors[] = 'Entradas de rifas são lançadas automaticamente pela prestação de contas.';
        if ($cat === 'patrocinio') $errors[] = 'Registre contribuições em dinheiro pelo módulo Patrocínio.';
        if ($cat === 'repasse') $errors[] = 'Use a ação “Repassar” na divisão por turma para registrar repasses.';
        if ($cat === 'premio') $errors[] = 'Use a ação “Distribuir prêmio” para registrar prêmios.';
        $valorCents = input_money_cents('valor');
        if ($valorCents === null) $errors[] = 'Informe um valor válido de até R$ 9.999.999.999,99.';
        elseif ($valorCents <= 0) $errors[] = 'Informe um valor maior que zero.';
        $data = input_date('data');
        if ($data === null) $errors[] = 'Informe uma data válida.';
        $descricao = (string) input('descricao', '');
        if (mb_strlen($descricao) > 255) $errors[] = 'A descrição deve ter no máximo 255 caracteres.';
        $turmaId = input_int('turma_id') ?: null;
        if ($turmaId !== null && !Database::value('SELECT COUNT(*) FROM turmas WHERE id = :id', [':id' => $turmaId])) {
            $errors[] = 'Selecione uma turma válida.';
        }
        if ($errors) $this->fail($errors, 'financeiro');
        $id = input_int('id');
        $data = [
            'tipo' => $tipo, 'categoria' => $cat, 'descricao' => $descricao, 'valor' => money_from_cents($valorCents),
            'data' => $data, 'turma_id' => $turmaId, 'observacoes' => input('observacoes'),
            // Evento / Bazar: tipo do evento descrito livremente (ex.: bazar, gincana, show).
            'evento_tipo' => $cat === 'evento' ? (mb_substr((string) input('evento_tipo', ''), 0, 120) ?: null) : null,
        ];
        if ($id) {
            $atual = Database::one('SELECT * FROM financeiro WHERE id = :id', [':id' => $id]);
            if (!$atual || $atual['lote_rifa_id'] || $atual['patrocinio_id'] || in_array($atual['categoria'], ['repasse', 'premio'], true)) {
                flash('error', 'Lançamentos automáticos (rifas/patrocínio) e repasses não podem ser alterados por aqui.');
                redirect('financeiro');
            }
            Database::update('financeiro', $id, $data);
            Audit::log('financeiro', 'editou_lancamento', $id, $data['descricao'] . ' ' . money($data['valor']));
        } else {
            $data += ['usuario_id' => Auth::id(), 'criado_em' => now()];
            $id = Database::insert('financeiro', $data);
            Audit::log('financeiro', 'novo_lancamento', $id, "$tipo · {$data['descricao']} · " . money($data['valor']));
        }
        flash('success', ($tipo === 'entrada' ? 'Entrada' : 'Saída') . ' de ' . money($data['valor']) . ' registrada.');
        redirect('financeiro');
    }

    public function repasse(): void
    {
        Auth::require('financeiro', 'editar');
        $this->post();
        $tid = input_int('turma_id');
        $valorCents = input_money_cents('valor');
        if ($tid <= 0 || $valorCents === null || $valorCents <= 0) {
            flash('error', 'Informe a turma e um valor válido.');
            redirect('financeiro');
        }
        try {
            [$id, $nomeTurma] = Database::transaction(function () use ($tid, $valorCents): array {
                $lock = Database::driver() === 'mysql' ? ' FOR UPDATE' : '';
                // Turma desativada ainda pode ter valores a receber: o limite é o saldo pendente abaixo.
                $t = Database::one('SELECT nome FROM turmas WHERE id = :id' . $lock, [':id' => $tid]);
                if (!$t) throw new DomainException('Turma não encontrada.');
                $pendenteCents = Financeiro::repassePendenteTurmaCents($tid);
                if ($valorCents > $pendenteCents) {
                    throw new DomainException('O valor do repasse excede o saldo pendente da turma.');
                }
                $id = Database::insert('financeiro', [
                    'tipo' => 'saida', 'categoria' => 'repasse', 'descricao' => 'Repasse à turma ' . $t['nome'],
                    'valor' => money_from_cents($valorCents), 'data' => today(), 'turma_id' => $tid,
                    'observacoes' => input('observacoes'), 'usuario_id' => Auth::id(), 'criado_em' => now(),
                ]);
                return [$id, $t['nome']];
            });
        } catch (DomainException $e) {
            flash('error', $e->getMessage());
            redirect('financeiro');
        }
        Audit::log('financeiro', 'repasse_turma', $id, $nomeTurma . ' ' . money(money_from_cents($valorCents)));
        flash('success', 'Repasse de ' . money(money_from_cents($valorCents)) . ' para ' . $nomeTurma . ' registrado.');
        redirect('financeiro');
    }

    /** Distribui um prêmio: tudo para uma turma ou dividido igualmente entre as salas escolhidas. Sai do saldo da escola. */
    public function premio(): void
    {
        Auth::require('financeiro', 'editar');
        $this->post();
        $modo = (string) input('modo');
        $nome = trim((string) input('nome', ''));
        $valorCents = input_money_cents('valor');
        $data = (string) input('data', '') === '' ? today() : input_date('data');
        $errors = [];
        if (!isset(Financeiro::PREMIO_MODOS[$modo])) $errors[] = 'Escolha se o prêmio é de uma única turma ou compartilhado.';
        if ($nome === '') $errors[] = 'Informe o nome do prêmio.';
        elseif (mb_strlen($nome) > 200) $errors[] = 'O nome do prêmio deve ter no máximo 200 caracteres.';
        if ($valorCents === null || $valorCents <= 0) $errors[] = 'Informe um valor válido e maior que zero.';
        if ($data === null) $errors[] = 'Informe uma data válida.';
        $validas = array_map('intval', array_column(Database::all('SELECT id FROM turmas'), 'id'));
        $turmas = $modo === 'unica'
            ? array_filter([input_int('turma_id')])
            : array_map('intval', (array) ($_POST['turmas'] ?? []));
        $turmas = array_values(array_unique(array_intersect($turmas, $validas)));
        if ($modo === 'unica' && count($turmas) !== 1) $errors[] = 'Selecione a turma que recebe o prêmio.';
        if ($modo === 'compartilhado' && count($turmas) < 2) $errors[] = 'Para compartilhar, marque ao menos duas salas.';
        if ($modo === 'compartilhado' && $valorCents !== null && $valorCents > 0 && $valorCents < count($turmas)) $errors[] = 'O valor é pequeno demais para dividir entre as salas marcadas.';
        if ($errors) $this->fail($errors, 'financeiro');

        try {
            $partes = Database::transaction(function () use ($modo, $nome, $valorCents, $data, $turmas): array {
                $saldoEscola = Financeiro::toCents(Financeiro::resumo()['saldo_escola']);
                if ($valorCents > $saldoEscola) {
                    throw new DomainException('O prêmio (' . money(money_from_cents($valorCents)) . ') é maior que o saldo da escola (' . money(money_from_cents(max(0, $saldoEscola))) . ').');
                }
                $grupo = bin2hex(random_bytes(16));
                $partes = Financeiro::dividirPremio($valorCents, $turmas);
                $nomes = array_column(Database::all('SELECT id, nome FROM turmas'), 'nome', 'id');
                foreach ($partes as $tid => $cents) {
                    Database::insert('financeiro', [
                        'tipo' => 'saida', 'categoria' => 'premio', 'premio_grupo' => $grupo, 'turma_id' => $tid,
                        'descricao' => mb_substr('Prêmio: ' . $nome . ($modo === 'compartilhado' ? ' (compartilhado entre ' . count($partes) . ' salas)' : ''), 0, 255),
                        'valor' => money_from_cents($cents), 'data' => $data, 'observacoes' => input('observacoes'),
                        'usuario_id' => Auth::id(), 'criado_em' => now(),
                    ]);
                }
                Audit::log('financeiro', 'distribuiu_premio', null, $nome . ' · ' . money(money_from_cents($valorCents)) . ' · '
                    . implode(', ', array_map(fn($tid, $c) => ($nomes[$tid] ?? $tid) . ' ' . money(money_from_cents($c)), array_keys($partes), $partes)));
                return $partes;
            });
        } catch (DomainException $e) {
            $this->fail([$e->getMessage()], 'financeiro');
        }
        flash('success', count($partes) > 1
            ? 'Prêmio de ' . money(money_from_cents($valorCents)) . ' dividido entre ' . count($partes) . ' salas.'
            : 'Prêmio de ' . money(money_from_cents($valorCents)) . ' registrado para a turma.');
        redirect('financeiro');
    }

    /** Desfaz uma distribuição de prêmio inteira (todas as salas dela). */
    public function excluirPremio(): void
    {
        Auth::require('financeiro', 'editar');
        $this->post();
        $grupo = (string) input('grupo', '');
        $linhas = preg_match('/^[a-f0-9]{32}$/D', $grupo)
            ? Database::all("SELECT * FROM financeiro WHERE categoria = 'premio' AND premio_grupo = :g", [':g' => $grupo]) : [];
        if (!$linhas) {
            flash('error', 'Prêmio não encontrado.');
            redirect('financeiro');
        }
        Database::run("DELETE FROM financeiro WHERE categoria = 'premio' AND premio_grupo = :g", [':g' => $grupo]);
        $total = money_from_cents(array_sum(array_map([Financeiro::class, 'toCents'], array_column($linhas, 'valor'))));
        Audit::log('financeiro', 'excluiu_premio', null, $linhas[0]['descricao'] . ' · ' . money($total));
        flash('success', 'Prêmio removido: ' . money($total) . ' voltaram ao saldo da escola.');
        redirect('financeiro');
    }

    public function excluir(): void
    {
        Auth::require('financeiro', 'editar');
        $this->post();
        $m = Database::one('SELECT * FROM financeiro WHERE id = :id', [':id' => input_int('id')]);
        if (!$m || $m['lote_rifa_id'] || $m['patrocinio_id'] || in_array($m['categoria'], ['repasse', 'premio'], true)) {
            flash('error', 'Lançamentos automáticos (rifas/patrocínio) e repasses não podem ser removidos por aqui.');
        } else {
            Database::run('DELETE FROM financeiro WHERE id = :id', [':id' => $m['id']]);
            Audit::log('financeiro', 'excluiu_lancamento', (int) $m['id'], $m['descricao'] . ' ' . money($m['valor']));
            flash('success', 'Lançamento excluído.');
        }
        redirect('financeiro');
    }
}
