<?php
/**
 * Produtos e Estoque — cadastro por lote, entradas/saídas, validade e histórico.
 * Responsáveis de Coleta registram e consultam somente a própria turma.
 */
class EstoqueController extends Controller
{
    private function turmas(): array
    {
        return Database::all('SELECT id, nome FROM turmas WHERE ativo = 1 ORDER BY nome');
    }

    /** Garante que perfis restritos só acessem itens da própria turma. */
    private function guardTurma(int $turmaId): void
    {
        if (Auth::isScoped() && $turmaId !== Auth::turmaId()) {
            Auth::deny('Você só pode acessar os produtos da sua turma.');
        }
    }

    public function index(): void
    {
        Auth::require('estoque');
        $f = [
            'turma_id'  => Auth::scopeTurma(input_int('turma_id')),
            'categoria' => input('categoria', ''),
            'genero'    => input('genero', ''),
            'estado'    => input('estado', ''),
            'validade'  => input('validade', ''),
            'q'         => input('q', ''),
            'em_estoque'=> input('em_estoque', ''),
        ];
        $this->view('estoque/index', [
            'title'    => Auth::isScoped() ? 'Produtos da turma' : 'Produtos & Estoque',
            'f'        => $f,
            'produtos' => Produto::list($f),
            'totais'   => Produto::totais($f['turma_id']),
            'cats'     => Produto::totaisPorCategoria($f['turma_id']),
            'turmas'   => $this->turmas(),
        ]);
    }

    public function lotes(): void
    {
        Auth::require('estoque');
        $tid = Auth::scopeTurma(input_int('turma_id'));
        $this->view('estoque/lotes', ['title' => 'Lotes de produtos', 'lotes' => Produto::lotes($tid), 'turmas' => $this->turmas(), 'turmaId' => $tid]);
    }

    public function lote(): void
    {
        Auth::require('estoque');
        $lote = Database::one(
            'SELECT l.*, t.nome AS turma_nome, u.nome AS usuario_nome FROM lotes_produtos l JOIN turmas t ON t.id = l.turma_id
             LEFT JOIN usuarios u ON u.id = l.usuario_id WHERE l.id = :id',
            [':id' => input_int('id')]
        );
        if (!$lote) redirect('estoque/lotes');
        $this->guardTurma((int) $lote['turma_id']);
        $this->view('estoque/lote', ['title' => 'Lote ' . $lote['codigo'], 'lote' => $lote, 'produtos' => Produto::list(['lote_id' => $lote['id']])]);
    }

    public function novo(): void
    {
        Auth::require('estoque', 'editar');
        $this->view('estoque/novo', [
            'title'  => 'Registrar doação',
            'turmas' => $this->turmas(),
            'turmaFixa' => Auth::isScoped() ? Database::one('SELECT id, nome FROM turmas WHERE id = :id', [':id' => Auth::scopeTurma()]) : null,
        ]);
    }

    /** Normaliza e valida um item do formulário conforme a categoria. */
    private function item(array $it, string $cat, int $n, bool $aceitarValidade, array &$errors, ?string $validadeAtual = null): ?array
    {
        $qtd = (int) ($it['quantidade'] ?? 0);
        if (trim((string) ($it['descricao'] ?? '')) === '' && $qtd === 0 && $cat !== 'alimento') return null; // linha vazia

        $row = [
            'descricao' => '', 'quantidade' => $qtd, 'qualidade' => null,
            'genero' => null, 'estado' => null, 'faixa_etaria' => null,
            'subcategoria' => null, 'validade' => null,
        ];

        if ($cat === 'roupa') {
            $genero = (string) ($it['genero'] ?? '');
            $faixa = (string) ($it['faixa_etaria'] ?? '');
            $estado = (string) ($it['estado'] ?? '');
            if (!isset(Produto::ROUPA_GENEROS[$genero])) {
                throw new RuntimeException("Item $n: gênero de roupa inválido.");
            }
            if (!isset(Produto::ROUPA_FAIXAS[$faixa])) {
                throw new RuntimeException("Item $n: faixa etária de roupa inválida.");
            }
            if (!isset(Produto::ROUPA_ESTADOS[$estado])) {
                throw new RuntimeException("Item $n: estado de roupa inválido.");
            }
            $row['genero'] = $genero;
            $row['faixa_etaria'] = $faixa;
            $row['estado'] = $estado;
            $row['descricao'] = mb_substr(Produto::descricaoRoupa($genero, $faixa, $estado), 0, 160);
        } elseif ($cat === 'alimento') {
            $tipo = (string) ($it['subcategoria'] ?? '');
            if (!isset(Produto::ALIMENTO_TIPOS[$tipo])) {
                throw new RuntimeException("Item $n: tipo de alimento inválido.");
            }
            $itemKey = (string) ($it['cesta_item'] ?? '');
            if (!isset(Produto::CESTA_ITENS[$itemKey])) {
                throw new RuntimeException("Item $n: item da cesta inválido.");
            }
            $row['subcategoria'] = $tipo;
            $sabor = (string) ($it['doce_sabor'] ?? '');
            $row['descricao'] = mb_substr(Produto::descricaoAlimento($itemKey, $sabor ?: null), 0, 160);

            $validade = (string) ($it['validade'] ?? '');
            if ($validade === '' || $validade < Produto::VALIDADE_MINIMA_ALIMENTO) {
                throw new RuntimeException('Validade mínima: janeiro de 2027. Itens fora da validade inviabilizam a pontuação da cesta.');
            }
            $row['validade'] = $validade;
        } else {
            $desc = trim((string) ($it['descricao'] ?? ''));
            if ($desc === '') $errors[] = "Item $n: informe a descrição.";
            $row['descricao'] = mb_substr($desc, 0, 160);

            if ($cat === 'brinquedo') {
                $faixaEtariaB = $it['faixa_etaria_b'] ?? null;
                $row['faixa_etaria'] = $faixaEtariaB !== null && isset(Produto::BRINQUEDO_FAIXAS[$faixaEtariaB]) ? $faixaEtariaB : null;
                if (!$row['faixa_etaria']) $errors[] = "Item $n: selecione a faixa etária do brinquedo.";

                $genero = (string) ($it['genero'] ?? '');
                $estado = (string) ($it['estado'] ?? '');
                if (!isset(Produto::BRINQUEDO_GENEROS[$genero])) {
                    throw new RuntimeException("Item $n: gênero de brinquedo inválido.");
                }
                if (!isset(Produto::BRINQUEDO_ESTADOS[$estado])) {
                    throw new RuntimeException("Item $n: estado de brinquedo inválido.");
                }
                $row['genero'] = $genero;
                $row['estado'] = $estado;
            }
        }

        if ($qtd <= 0) $errors[] = "Item $n: a quantidade deve ser maior que zero.";

        if (in_array($cat, Produto::COM_QUALIDADE, true)) {
            $qualidade = (string) ($it['qualidade'] ?? '');
            $row['qualidade'] = isset(Produto::QUALIDADE[$qualidade]) ? $qualidade : null;
            if (!$row['qualidade']) $errors[] = "Item $n: selecione a qualidade.";
        }

        if (in_array($cat, ['alimento', 'higiene'], true)) {
            $v = (string) ($it['validade'] ?? '');
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
                $row['validade'] = $v;
                $min = date('Y-m-d', strtotime('+' . Settings::int('validade_minima_dias') . ' days'));
                if ($v === $validadeAtual) {
                    // validade já registrada anteriormente: permite corrigir os outros campos
                } elseif ($v < today()) {
                    $errors[] = "Item $n: produto vencido (" . br_date($v) . ') não deve ser recebido.';
                } elseif ($v < $min && !$aceitarValidade) {
                    $errors[] = "Item $n: validade (" . br_date($v) . ') abaixo do mínimo exigido (' . Settings::int('validade_minima_dias') . ' dias). Marque “registrar mesmo assim” para aceitar.';
                }
            } elseif ($cat === 'alimento') {
                $errors[] = "Item $n: informe a data de validade do alimento.";
            }
        }
        return $row;
    }

    public function salvarLote(): void
    {
        Auth::require('estoque', 'editar');
        $this->post();
        $turmaId = Auth::isScoped() ? Auth::scopeTurma() : input_int('turma_id');
        $cat = (string) input('categoria');
        $errors = [];
        if (!$turmaId || !Database::value('SELECT COUNT(*) FROM turmas WHERE id = :id', [':id' => $turmaId])) $errors[] = 'Selecione a turma.';
        if (!isset(Produto::categorias()[$cat])) $errors[] = 'Selecione a categoria do lote.';
        $itens = [];
        foreach (array_values($_POST['itens'] ?? []) as $i => $it) {
            if (!is_array($it)) continue;
            $row = $this->item($it, $cat, $i + 1, (bool) input('aceitar_validade'), $errors);
            if ($row) $itens[] = $row;
        }
        if (!$itens && !$errors) $errors[] = 'Adicione ao menos um item ao lote.';
        if ($errors) $this->fail($errors, 'estoque/novo');

        $loteId = Database::transaction(function () use ($turmaId, $cat, $itens) {
            $loteId = Database::insert('lotes_produtos', [
                'codigo' => Produto::nextLoteCodigo($cat), 'turma_id' => $turmaId, 'categoria' => $cat,
                'observacoes' => input('observacoes'), 'usuario_id' => Auth::id(), 'criado_em' => now(),
            ]);
            foreach ($itens as $it) {
                $pid = Database::insert('produtos', [
                    'lote_id' => $loteId, 'turma_id' => $turmaId, 'categoria' => $cat, 'descricao' => $it['descricao'],
                    'subcategoria' => $it['subcategoria'], 'faixa_etaria' => $it['faixa_etaria'], 'genero' => $it['genero'],
                    'estado' => $it['estado'], 'qualidade' => $it['qualidade'], 'quantidade_inicial' => $it['quantidade'], 'quantidade' => $it['quantidade'],
                    'validade' => $it['validade'], 'usuario_id' => Auth::id(), 'criado_em' => now(),
                ]);
                Database::insert('movimentacoes_estoque', ['produto_id' => $pid, 'tipo' => 'entrada', 'quantidade' => $it['quantidade'], 'motivo' => 'Cadastro do lote', 'usuario_id' => Auth::id(), 'criado_em' => now()]);
            }
            return $loteId;
        });
        $total = array_sum(array_column($itens, 'quantidade'));
        Audit::log('estoque', 'registrou_lote', $loteId, count($itens) . " itens · $total unidades");
        flash('success', "Lote registrado com " . count($itens) . " produto(s) e $total unidade(s).");
        if (input('continuar')) redirect('estoque/novo');
        redirect('estoque/lote', ['id' => $loteId]);
    }

    public function produto(): void
    {
        Auth::require('estoque');
        $p = Produto::find(input_int('id'));
        if (!$p) redirect('estoque');
        $this->guardTurma((int) $p['turma_id']);
        $this->view('estoque/produto', ['title' => $p['descricao'], 'p' => $p, 'movs' => Produto::movimentacoes(['produto_id' => $p['id']])]);
    }

    /** Correção de um produto já registrado (conferência). */
    public function salvarProduto(): void
    {
        Auth::require('estoque', 'editar');
        $this->post();
        $p = Produto::find(input_int('id'));
        if (!$p) redirect('estoque');
        $this->guardTurma((int) $p['turma_id']);
        $errors = [];
        $it = $_POST;
        $row = $this->item($it, $p['categoria'], 1, true, $errors, $p['validade']);
        $novaInicial = (int) ($it['quantidade'] ?? 0);
        $saidas = $p['quantidade_inicial'] - $p['quantidade'];
        if ($novaInicial < $saidas) $errors[] = "A quantidade recebida não pode ser menor que o total já destinado ($saidas).";
        if ($errors || !$row) $this->fail($errors ?: ['Dados inválidos.'], 'estoque/produto', ['id' => $p['id']]);
        $delta = $novaInicial - (int) $p['quantidade_inicial'];
        Database::update('produtos', (int) $p['id'], [
            'descricao' => $row['descricao'], 'subcategoria' => $row['subcategoria'], 'faixa_etaria' => $row['faixa_etaria'],
            'genero' => $row['genero'], 'estado' => $row['estado'], 'qualidade' => $row['qualidade'], 'validade' => $row['validade'],
            'quantidade_inicial' => $novaInicial, 'quantidade' => (int) $p['quantidade'] + $delta, 'atualizado_em' => now(),
        ]);
        if ($delta !== 0) {
            Database::insert('movimentacoes_estoque', ['produto_id' => $p['id'], 'tipo' => 'ajuste', 'quantidade' => $delta, 'motivo' => 'Correção da quantidade recebida', 'usuario_id' => Auth::id(), 'criado_em' => now()]);
        }
        Audit::log('estoque', 'corrigiu_produto', (int) $p['id'], $row['descricao']);
        flash('success', 'Produto atualizado.');
        redirect('estoque/produto', ['id' => $p['id']]);
    }

    public function excluir(): void
    {
        Auth::require('estoque', 'editar');
        $this->post();
        $p = Produto::find(input_int('id'));
        if ($p) {
            $this->guardTurma((int) $p['turma_id']);
            if ($p['quantidade'] < $p['quantidade_inicial'] && !Auth::isAdmin()) {
                flash('error', 'Este produto já teve saídas registradas. Somente o diretor pode excluí-lo.');
                back();
            }
            Database::run('DELETE FROM produtos WHERE id = :id', [':id' => $p['id']]);
            if (!Database::value('SELECT COUNT(*) FROM produtos WHERE lote_id = :l', [':l' => $p['lote_id']])) {
                Database::run('DELETE FROM lotes_produtos WHERE id = :l', [':l' => $p['lote_id']]);
            }
            Audit::log('estoque', 'excluiu_produto', (int) $p['id'], $p['descricao'] . ' · lote ' . $p['lote_codigo']);
            flash('success', 'Produto excluído.');
        }
        redirect('estoque');
    }

    public function movimentar(): void
    {
        Auth::require('estoque', 'editar');
        $this->post();
        if (Auth::isScoped()) Auth::deny('Saídas de estoque são registradas pela organização.');
        $id = input_int('produto_id');
        try {
            Produto::movimentar($id, input('tipo') === 'entrada' ? 'entrada' : 'saida', input_int('quantidade'), (string) input('motivo'));
            Audit::log('estoque', 'movimentou_estoque', $id, input('tipo') . ' ' . input_int('quantidade') . ' · ' . input('motivo'));
            flash('success', 'Movimentação registrada.');
        } catch (RuntimeException $e) {
            flash('error', $e->getMessage());
        }
        back();
    }

    public function movimentacoes(): void
    {
        Auth::require('estoque');
        $f = ['turma_id' => Auth::scopeTurma(input_int('turma_id')), 'tipo' => input('tipo', '')];
        $this->view('estoque/movimentacoes', ['title' => 'Histórico de movimentações', 'movs' => Produto::movimentacoes($f, 500), 'f' => $f, 'turmas' => $this->turmas()]);
    }
}
