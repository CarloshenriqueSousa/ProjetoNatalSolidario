<?php
/**
 * Estoque — registro de doações (cestas, roupas, brinquedos), entradas/saídas, validade, histórico
 * e lotes contabilizados no fim da coleta. Responsáveis de Coleta registram e consultam somente a própria turma.
 */
class EstoqueController extends Controller
{
    private function turmas(): array
    {
        $todas = Database::all('SELECT id, nome FROM turmas WHERE ativo = 1 ORDER BY nome');
        return array_values(array_filter($todas, fn($t) => Auth::podeVerTurma((int) $t['id'])));
    }

    /** Garante que perfis restritos só acessem itens da própria turma. */
    private function guardTurma(int $turmaId): void
    {
        if (!Auth::podeVerTurma($turmaId)) {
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
            'title'    => Auth::isScoped() ? 'Estoque da turma' : 'Estoque',
            'f'        => $f,
            'produtos' => Produto::list($f),
            'totais'   => Produto::totais($f['turma_id']),
            'cats'     => Produto::totaisPorCategoria($f['turma_id']),
            'turmas'   => $this->turmas(),
        ]);
    }

    /** Lista única: quando cada turma doou e quando seu saldo foi contabilizado em lote. */
    public function registros(): void
    {
        Auth::require('estoque');
        $tid = Auth::scopeTurma(input_int('turma_id'));
        $registros = [];
        foreach (Produto::lotes($tid) as $l) {
            $registros[] = ['tipo' => 'doado', 'data' => $l['criado_em'], 'turma_nome' => $l['turma_nome'], 'categoria' => $l['categoria'], 'quantidade' => (int) $l['total_inicial']];
        }
        foreach (Lote::list(['turma_id' => $tid]) as $l) {
            $registros[] = ['tipo' => 'contabilizado', 'data' => $l['criado_em'], 'turma_nome' => $l['turma_nome'], 'categoria' => $l['categoria'], 'quantidade' => (int) $l['quantidade']];
        }
        usort($registros, fn($a, $b) => strcmp($b['data'], $a['data']));
        $this->view('estoque/registros', ['title' => 'Registros', 'registros' => $registros, 'turmas' => $this->turmas(), 'turmaId' => $tid]);
    }

    public function registro(): void
    {
        Auth::require('estoque');
        $lote = Database::one(
            'SELECT l.*, t.nome AS turma_nome, u.nome AS usuario_nome FROM lotes_produtos l JOIN turmas t ON t.id = l.turma_id
             LEFT JOIN usuarios u ON u.id = l.usuario_id WHERE l.id = :id',
            [':id' => input_int('id')]
        );
        if (!$lote) redirect('estoque/registros');
        $this->guardTurma((int) $lote['turma_id']);
        $this->view('estoque/registro', ['title' => 'Registro ' . $lote['codigo'], 'lote' => $lote, 'produtos' => Produto::list(['lote_id' => $lote['id']])]);
    }

    /** Lotes contabilizados: na escola e entregues (com origem e destino). */
    public function lotes(): void
    {
        Auth::require('estoque');
        $f = ['turma_id' => Auth::scopeTurma(input_int('turma_id')), 'categoria' => input('categoria', '')];
        $this->view('estoque/lotes', [
            'title'      => 'Lotes',
            'f'          => $f,
            'naEscola'   => Lote::list($f + ['status' => 'na_escola']),
            'entregues'  => Lote::list($f + ['status' => 'entregue']),
            'pendentes'  => Lote::pendentes($f['turma_id']),
            'totais'     => Lote::totais($f['turma_id']),
            'turmas'     => $this->turmas(),
            'escolas'    => Database::all('SELECT id, nome FROM escolas ORDER BY nome'),
        ]);
    }

    /** Contabilização e entrega de lotes são feitas pela organização, não pelas turmas. */
    private function guardLotes(): void
    {
        Auth::require('estoque', 'editar');
        $this->post();
        if (Auth::isScoped()) Auth::deny('A contabilização dos lotes é feita pela organização.');
    }

    public function contabilizar(): void
    {
        $this->guardLotes();
        $tid = input_int('turma_id') ?: null;
        $cat = (string) input('categoria', '');
        if ($tid && $cat !== '') {
            // Uma linha: quantidade escolhida (o resto fica fora do lote) e peso opcional.
            $pesoRaw = trim((string) input('peso_kg', ''));
            $peso = $pesoRaw === '' ? null : parse_money_cents($pesoRaw);
            try {
                if ($peso !== null && ($peso <= 0 || $peso > 99999999)) throw new RuntimeException('Informe um peso válido em kg (ex.: 12,5) ou deixe em branco.');
                $codigo = Lote::contabilizarUm($tid, $cat, input_int('quantidade'), $peso === null ? null : money_from_cents($peso));
                Audit::log('estoque', 'contabilizou_lotes', $tid, "$codigo · " . input_int('quantidade') . ' unidade(s)' . ($peso ? ' · ' . $pesoRaw . ' kg' : ''));
                flash('success', "Lote $codigo contabilizado com " . num(input_int('quantidade')) . ' unidade(s).');
            } catch (RuntimeException $e) {
                flash('error', $e->getMessage());
            }
            redirect('estoque/lotes');
        }
        [$lotes, $unidades] = Lote::contabilizar($tid);
        if ($lotes) {
            Audit::log('estoque', 'contabilizou_lotes', $tid, "$lotes lote(s) · $unidades unidade(s)");
            flash('success', "$lotes lote(s) contabilizado(s) com " . num($unidades) . ' unidade(s).');
        } else {
            flash('info', 'Não há saldo pendente para contabilizar.');
        }
        redirect('estoque/lotes', array_filter(['turma_id' => $tid]));
    }

    public function entregarLote(): void
    {
        $this->guardLotes();
        $id = input_int('id');
        $destino = mb_substr((string) input('destino', ''), 0, 255);
        try {
            Lote::entregar($id, input_int('escola_id') ?: null, $destino, (string) input('observacoes', ''));
            Audit::log('estoque', 'entregou_lote', $id, $destino);
            flash('success', 'Lote entregue. Veja os detalhes na aba “Entregues”.');
        } catch (RuntimeException $e) {
            flash('error', $e->getMessage());
        }
        redirect('estoque/lotes');
    }

    public function desfazerLote(): void
    {
        $this->guardLotes();
        $id = input_int('id');
        try {
            Lote::desfazer($id);
            Audit::log('estoque', 'desfez_lote', $id);
            flash('success', 'Lote desfeito. O saldo voltou a ficar pendente de contabilização.');
        } catch (RuntimeException $e) {
            flash('error', $e->getMessage());
        }
        redirect('estoque/lotes');
    }

    public function novo(): void
    {
        Auth::require('estoque', 'editar');
        $this->view('estoque/novo', [
            'title'  => 'Registrar doação',
            'turmas' => $this->turmas(),
            // Quem cuida de várias salas escolhe a turma que doou (começa em "Selecione…"); a pontuação vai para ela.
            'turmaFixa' => Auth::isScoped() && !Auth::variasTurmas() ? Database::one('SELECT id, nome FROM turmas WHERE id = :id', [':id' => Auth::scopeTurma()]) : null,
        ]);
    }

    /** Normaliza e valida um item do formulário conforme a categoria. Erros vão para $errors (nunca 500). */
    private function item(array $it, string $cat, int $n, bool $aceitarValidade, array &$errors, ?string $validadeAtual = null): ?array
    {
        $qtd = (int) ($it['quantidade'] ?? 0);
        $desc = trim((string) ($it['descricao'] ?? ''));
        if ($desc === '' && $qtd === 0 && trim((string) ($it['genero'] ?? '')) === '') return null; // linha vazia

        $row = ['descricao' => mb_substr($desc, 0, 160), 'quantidade' => $qtd, 'genero' => null, 'faixa_etaria' => null, 'estado' => null, 'validade' => null, 'peso_kg' => null];
        if ($qtd <= 0) $errors[] = "Item $n: a quantidade deve ser maior que zero.";

        if (in_array($cat, Produto::POR_KG, true)) {
            if ($row['descricao'] === '') $errors[] = "Item $n: informe o alimento (ex.: Arroz).";
            $pesoRaw = trim((string) ($it['peso_kg'] ?? ''));
            $peso = $pesoRaw === '' ? null : parse_money_cents($pesoRaw);
            if ($peso === null || $peso <= 0 || $peso > 99999999) $errors[] = "Item $n: informe o peso total em kg (ex.: 10 ou 12,5).";
            else $row['peso_kg'] = money_from_cents($peso);
            return $row;
        }

        if ($cat === 'cesta') {
            if ($row['descricao'] === '') $row['descricao'] = 'Cesta básica';
            $v = (string) ($it['validade'] ?? '');
            if (!valid_date($v)) {
                $errors[] = "Item $n: informe a data de validade da cesta.";
            } else {
                $row['validade'] = $v;
                $minDias = Settings::int('validade_minima_dias');
                $min = date('Y-m-d', strtotime("+$minDias days"));
                if ($v === $validadeAtual) {
                    // validade já registrada: permite corrigir os outros campos
                } elseif ($v < today()) {
                    $errors[] = "Item $n: cesta vencida (" . br_date($v) . ') não deve ser recebida.';
                } elseif ($v < $min && !$aceitarValidade) {
                    $errors[] = "Item $n: validade (" . br_date($v) . ") abaixo do mínimo exigido ($minDias dias). Marque “registrar mesmo assim” para aceitar.";
                }
            }
            return $row;
        }
        if ($cat === 'kit') {
            if ($row['descricao'] === '') $row['descricao'] = 'Kit de higiene'; // como a cesta: descrição opcional
            return $row;
        }

        [$generos, $faixas, $estados] = Produto::opcoes($cat);
        foreach (['genero' => [$generos, 'o gênero'], 'faixa_etaria' => [$faixas, 'a faixa etária'], 'estado' => [$estados, 'o estado']] as $campo => [$opcoes, $rotulo]) {
            $valor = (string) ($it[$campo] ?? '');
            if (isset($opcoes[$valor])) $row[$campo] = $valor;
            else $errors[] = "Item $n: selecione $rotulo.";
        }
        if ($cat === 'roupa') {
            if ($row['genero'] && $row['faixa_etaria'] && $row['estado']) {
                $row['descricao'] = Produto::descricaoRoupa($row['genero'], $row['faixa_etaria'], $row['estado']);
            }
        } elseif ($row['descricao'] === '') {
            $errors[] = "Item $n: informe a descrição.";
        }
        return $row;
    }

    /** Limite total de cestas definido pelo diretor (no máximo 100.000). Retorna a mensagem de erro, se exceder. */
    public static function excedeMaximoCestas(int $novas): ?string
    {
        if ($novas <= 0) return null;
        $max = min(Lote::TAMANHO_MAXIMO, Settings::int('cestas_maximo') ?: Lote::TAMANHO_MAXIMO);
        $atual = (int) Database::value("SELECT COALESCE(SUM(quantidade_inicial),0) FROM produtos WHERE categoria = 'cesta'");
        return $atual + $novas > $max
            ? 'Limite de ' . num($max) . ' cestas atingido: já há ' . num($atual) . ' registrada(s). O diretor pode ajustar o limite nas Configurações.'
            : null;
    }

    public function salvarLote(): void
    {
        Auth::require('estoque', 'editar');
        $this->post();
        $errors = [];
        if (Auth::isScoped() && !Auth::variasTurmas()) {
            $turmaId = Auth::scopeTurma();
        } else {
            $turmaId = input_int('turma_id');
            if ($turmaId && !Auth::podeVerTurma($turmaId)) {
                $errors[] = 'Você só pode registrar doações das turmas sob sua responsabilidade.';
                $turmaId = 0;
            }
        }
        $cat = (string) input('categoria');
        if (!$errors && (!$turmaId || !Database::value('SELECT COUNT(*) FROM turmas WHERE id = :id', [':id' => $turmaId]))) $errors[] = 'Selecione a turma.';
        if (!isset(Produto::categorias()[$cat])) $errors[] = 'Selecione a categoria da doação.';
        $itens = [];
        foreach ($errors ? [] : array_values((array) ($_POST['itens'] ?? [])) as $i => $it) {
            if (!is_array($it)) continue;
            $row = $this->item($it, $cat, $i + 1, (bool) input('aceitar_validade'), $errors);
            if ($row) $itens[] = $row;
        }
        if (!$itens && !$errors) $errors[] = 'Adicione ao menos um item à doação.';
        if ($cat === 'cesta' && !$errors && ($erro = self::excedeMaximoCestas(array_sum(array_column($itens, 'quantidade'))))) $errors[] = $erro;
        if ($errors) $this->fail($errors, 'estoque/novo');

        $loteId = Database::transaction(function () use ($turmaId, $cat, $itens) {
            $loteId = Database::insert('lotes_produtos', [
                'codigo' => Produto::nextLoteCodigo($cat), 'turma_id' => $turmaId, 'categoria' => $cat,
                'observacoes' => input('observacoes'), 'usuario_id' => Auth::id(), 'criado_em' => now(),
            ]);
            foreach ($itens as $it) {
                $pid = Database::insert('produtos', [
                    'lote_id' => $loteId, 'turma_id' => $turmaId, 'categoria' => $cat, 'descricao' => $it['descricao'],
                    'faixa_etaria' => $it['faixa_etaria'], 'genero' => $it['genero'], 'estado' => $it['estado'],
                    'quantidade_inicial' => $it['quantidade'], 'quantidade' => $it['quantidade'],
                    'validade' => $it['validade'], 'peso_kg' => $it['peso_kg'], 'usuario_id' => Auth::id(), 'criado_em' => now(),
                ]);
                Database::insert('movimentacoes_estoque', ['produto_id' => $pid, 'tipo' => 'entrada', 'quantidade' => $it['quantidade'], 'motivo' => 'Cadastro do lote', 'usuario_id' => Auth::id(), 'criado_em' => now()]);
            }
            return $loteId;
        });
        $total = array_sum(array_column($itens, 'quantidade'));
        Audit::log('estoque', 'registrou_lote', $loteId, count($itens) . " itens · $total unidades");
        flash('success', "Doação registrada com " . count($itens) . " produto(s) e $total unidade(s).");
        if (input('continuar')) redirect('estoque/novo');
        redirect('estoque/registro', ['id' => $loteId]);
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
        if ($p['categoria'] === 'cesta' && ($erro = self::excedeMaximoCestas($novaInicial - (int) $p['quantidade_inicial']))) $errors[] = $erro;
        if ($errors || !$row) $this->fail($errors ?: ['Dados inválidos.'], 'estoque/produto', ['id' => $p['id']]);
        $delta = $novaInicial - (int) $p['quantidade_inicial'];
        Database::transaction(function () use ($p, $row, $novaInicial, $delta) {
            Database::run(
                'UPDATE produtos SET descricao = :d, faixa_etaria = :f, genero = :g, estado = :e, validade = :v, peso_kg = :kg,
                        quantidade_inicial = :qi, quantidade = quantidade + :delta, atualizado_em = :n WHERE id = :id',
                [':d' => $row['descricao'], ':f' => $row['faixa_etaria'], ':g' => $row['genero'], ':e' => $row['estado'], ':v' => $row['validade'], ':kg' => $row['peso_kg'],
                 ':qi' => $novaInicial, ':delta' => $delta, ':n' => now(), ':id' => $p['id']]
            );
            if ($delta !== 0) {
                Database::insert('movimentacoes_estoque', ['produto_id' => $p['id'], 'tipo' => 'ajuste', 'quantidade' => $delta, 'motivo' => 'Correção da quantidade recebida', 'usuario_id' => Auth::id(), 'criado_em' => now()]);
            }
        });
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
            if (Database::value('SELECT COUNT(*) FROM movimentacoes_estoque WHERE produto_id = :p AND escola_id IS NOT NULL', [':p' => $p['id']])) {
                flash('error', 'Há cestas deste item destinadas a escolas. Reduza as cestas da escola antes de excluir.');
                back();
            }
            Database::transaction(function () use ($p) {
                // Remoção explícita: bancos MySQL antigos não têm ON DELETE CASCADE ativo.
                Database::run('DELETE FROM movimentacoes_estoque WHERE produto_id = :id', [':id' => $p['id']]);
                Database::run('DELETE FROM produtos WHERE id = :id', [':id' => $p['id']]);
                if (!Database::value('SELECT COUNT(*) FROM produtos WHERE lote_id = :l', [':l' => $p['lote_id']])) {
                    Database::run('DELETE FROM lotes_produtos WHERE id = :l', [':l' => $p['lote_id']]);
                }
            });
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
            Database::transaction(fn() => Produto::movimentar($id, input('tipo') === 'entrada' ? 'entrada' : 'saida', input_int('quantidade'), (string) input('motivo')));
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
