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
            if (!$atual || $atual['lote_rifa_id'] || $atual['patrocinio_id'] || $atual['categoria'] === 'repasse') {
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

    public function excluir(): void
    {
        Auth::require('financeiro', 'editar');
        $this->post();
        $m = Database::one('SELECT * FROM financeiro WHERE id = :id', [':id' => input_int('id')]);
        if (!$m || $m['lote_rifa_id'] || $m['patrocinio_id'] || $m['categoria'] === 'repasse') {
            flash('error', 'Lançamentos automáticos (rifas/patrocínio) e repasses não podem ser removidos por aqui.');
        } else {
            Database::run('DELETE FROM financeiro WHERE id = :id', [':id' => $m['id']]);
            Audit::log('financeiro', 'excluiu_lancamento', (int) $m['id'], $m['descricao'] . ' ' . money($m['valor']));
            flash('success', 'Lançamento excluído.');
        }
        redirect('financeiro');
    }
}
