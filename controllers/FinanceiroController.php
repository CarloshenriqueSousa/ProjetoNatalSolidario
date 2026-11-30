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
        $tipo = input('tipo') === 'saida' ? 'saida' : 'entrada';
        $cat = (string) input('categoria');
        $errors = $this->required(['descricao' => 'Descrição', 'data' => 'Data']);
        if (!isset(Financeiro::CATEGORIAS[$tipo][$cat])) $errors[] = 'Selecione uma categoria válida.';
        if ($cat === 'rifas') $errors[] = 'Entradas de rifas são lançadas automaticamente pela prestação de contas.';
        $valor = input_money('valor');
        if ($valor <= 0) $errors[] = 'Informe um valor maior que zero.';
        if ($errors) $this->fail($errors, 'financeiro');
        $id = input_int('id');
        $data = [
            'tipo' => $tipo, 'categoria' => $cat, 'descricao' => input('descricao'), 'valor' => $valor,
            'data' => input_date('data') ?: today(), 'turma_id' => input_int('turma_id') ?: null, 'observacoes' => input('observacoes'),
        ];
        if ($id) {
            $atual = Database::one('SELECT * FROM financeiro WHERE id = :id', [':id' => $id]);
            if (!$atual || $atual['lote_rifa_id'] || $atual['patrocinio_id']) {
                flash('error', 'Lançamentos automáticos (rifas/patrocínio) devem ser alterados no módulo de origem.');
                redirect('financeiro');
            }
            Database::update('financeiro', $id, $data);
            Audit::log('financeiro', 'editou_lancamento', $id, $data['descricao'] . ' ' . money($valor));
        } else {
            $data += ['usuario_id' => Auth::id(), 'criado_em' => now()];
            $id = Database::insert('financeiro', $data);
            Audit::log('financeiro', 'novo_lancamento', $id, "$tipo · {$data['descricao']} · " . money($valor));
        }
        flash('success', ($tipo === 'entrada' ? 'Entrada' : 'Saída') . ' de ' . money($valor) . ' registrada.');
        redirect('financeiro');
    }

    public function repasse(): void
    {
        Auth::require('financeiro', 'editar');
        $this->post();
        $tid = input_int('turma_id');
        $valor = input_money('valor');
        $t = Database::one('SELECT nome FROM turmas WHERE id = :id', [':id' => $tid]);
        if (!$t || $valor <= 0) {
            flash('error', 'Informe a turma e um valor válido.');
            redirect('financeiro');
        }
        $id = Database::insert('financeiro', [
            'tipo' => 'saida', 'categoria' => 'repasse', 'descricao' => 'Repasse à turma ' . $t['nome'], 'valor' => $valor,
            'data' => today(), 'turma_id' => $tid, 'observacoes' => input('observacoes'), 'usuario_id' => Auth::id(), 'criado_em' => now(),
        ]);
        Audit::log('financeiro', 'repasse_turma', $id, $t['nome'] . ' ' . money($valor));
        flash('success', 'Repasse de ' . money($valor) . ' para ' . $t['nome'] . ' registrado.');
        redirect('financeiro');
    }

    public function excluir(): void
    {
        Auth::require('financeiro', 'editar');
        $this->post();
        $m = Database::one('SELECT * FROM financeiro WHERE id = :id', [':id' => input_int('id')]);
        if (!$m || $m['lote_rifa_id'] || $m['patrocinio_id']) {
            flash('error', 'Lançamentos automáticos (rifas/patrocínio) devem ser removidos no módulo de origem.');
        } else {
            Database::run('DELETE FROM financeiro WHERE id = :id', [':id' => $m['id']]);
            Audit::log('financeiro', 'excluiu_lancamento', (int) $m['id'], $m['descricao'] . ' ' . money($m['valor']));
            flash('success', 'Lançamento excluído.');
        }
        redirect('financeiro');
    }
}
