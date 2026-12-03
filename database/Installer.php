<?php
/**
 * Instalação do banco, dados iniciais e dados de demonstração.
 */
require_once __DIR__ . '/schema.php';

class Installer
{
    public static function createSchema(): void
    {
        $pdo = Database::pdo();
        foreach (schema_statements(Database::driver()) as $sql) {
            try {
                $pdo->exec($sql);
            } catch (PDOException $e) {
                // índice já existente no MySQL (não suporta IF NOT EXISTS em índices)
                if (stripos($sql, 'CREATE INDEX') === false) throw $e;
            }
        }
        self::migrate();
    }

    public static function migrate(): void
    {
        self::ensureColumns('lotes_rifas', [
            'data_prevista_2' => 'DATE NULL',
            'resolucao_divergencia' => 'VARCHAR(20) NULL',
        ]);
    }

    /** Adds columns introduced after an existing installation was created. */
    private static function ensureColumns(string $table, array $columns): void
    {
        if (Database::driver() === 'sqlite') {
            $existing = array_column(Database::all("PRAGMA table_info($table)"), 'name');
        } else {
            $existing = array_column(Database::all("SHOW COLUMNS FROM `$table`"), 'Field');
        }
        foreach ($columns as $column => $definition) {
            if (!in_array($column, $existing, true)) {
                Database::pdo()->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
            }
        }
    }

    /** Configurações padrão + regras de pontuação iniciais. */
    public static function seedDefaults(): void
    {
        foreach (Settings::DEFAULTS as $k => $v) {
            if (!Database::value('SELECT COUNT(*) FROM configuracoes WHERE chave = :k', [':k' => $k])) {
                Database::insert('configuracoes', ['chave' => $k, 'valor' => $v]);
            }
        }
        if (!Database::value('SELECT COUNT(*) FROM pontuacao_regras')) {
            $regras = [
                ['Doações de alimentos', 'doacao_item', 'alimento', 2, 'Cada item de alimento doado'],
                ['Doações de roupas', 'doacao_item', 'roupa', 1, 'Cada peça de roupa doada'],
                ['Doações de brinquedos', 'doacao_item', 'brinquedo', 3, 'Cada brinquedo doado'],
                ['Doações de higiene', 'doacao_item', 'higiene', 1.5, 'Cada item de higiene doado'],
                ['Rifas vendidas', 'rifa_vendida', null, 1, 'Cada rifa vendida'],
                ['Percentual de vendas', 'percentual_vendas', null, 2, 'Cada ponto percentual vendido do total recebido'],
                ['Prestação no prazo', 'prestacao_no_prazo', null, 50, 'Lote prestado até a data prevista'],
                ['Atraso na prestação', 'prestacao_atraso', null, -30, 'Penalidade por lote prestado fora do prazo ou em atraso'],
                ['Pagamento integral', 'pagamento_integral', null, 20, 'Lote com valor totalmente pago'],
                ['Pagamento pendente', 'pagamento_pendente', null, -20, 'Lote com valor ainda pendente'],
            ];
            foreach ($regras as [$nome, $tipo, $param, $pts, $desc]) {
                Database::insert('pontuacao_regras', [
                    'nome' => $nome, 'tipo' => $tipo, 'parametro' => $param, 'pontos' => $pts,
                    'descricao' => $desc, 'ativo' => 1, 'criado_em' => now(),
                ]);
            }
            Database::insert('metas', ['nome' => '500 itens arrecadados', 'tipo' => 'itens_total', 'categoria' => null, 'alvo' => 500, 'pontos' => 100, 'ativo' => 1, 'criado_em' => now()]);
            Database::insert('metas', ['nome' => '80% das rifas vendidas', 'tipo' => 'percentual_vendas', 'categoria' => null, 'alvo' => 80, 'pontos' => 80, 'ativo' => 1, 'criado_em' => now()]);
        }
    }

    public static function createAdmin(string $nome, string $email, string $senha): int
    {
        return Database::insert('usuarios', [
            'nome' => $nome, 'email' => strtolower($email), 'senha_hash' => password_hash($senha, PASSWORD_DEFAULT),
            'perfil' => 'admin', 'pode_entregar_rifas' => 1, 'pode_receber_rifas' => 1, 'ativo' => 1, 'criado_em' => now(),
        ]);
    }

    /** Dados realistas para demonstração e testes da interface. */
    public static function seedDemo(): void
    {
        if (Database::value('SELECT COUNT(*) FROM turmas')) return;
        mt_srand(2026);
        $d = fn(int $daysAgo, string $h = '10:00:00') => date('Y-m-d', strtotime("-$daysAgo days")) . ' ' . $h;
        $day = fn(int $offset) => date('Y-m-d', strtotime(($offset >= 0 ? '+' : '') . $offset . ' days'));

        if (!Database::value("SELECT COUNT(*) FROM usuarios WHERE perfil = 'admin'")) {
            self::createAdmin('Diretor(a) da Escola', 'admin@natal.local', 'admin123');
        }
        $adminId = (int) Database::value("SELECT id FROM usuarios WHERE perfil = 'admin' ORDER BY id LIMIT 1");
        $_SESSION['uid'] = $adminId;

        $turmas = [
            ['3º Ano A', '3º ano', 'Informática', 'Manhã', 'João Pedro'],
            ['3º Ano B', '3º ano', 'Administração', 'Manhã', 'Maria Clara'],
            ['3º Ano C', '3º ano', 'Edificações', 'Tarde', 'Lucas Silva'],
            ['2º Ano A', '2º ano', 'Informática', 'Manhã', 'Ana Beatriz'],
            ['2º Ano B', '2º ano', 'Administração', 'Tarde', 'Rafael Souza'],
            ['1º Ano A', '1º ano', 'Edificações', 'Tarde', 'Júlia Santos'],
        ];
        $tids = [];
        foreach ($turmas as [$nome, $serie, $curso, $turno, $lider]) {
            $tids[] = Database::insert('turmas', [
                'nome' => $nome, 'serie' => $serie, 'curso' => $curso, 'turno' => $turno,
                'lider_nome' => $lider, 'lider_contato' => '(85) 9' . mt_rand(8000, 9999) . '-' . mt_rand(1000, 9999),
                'ativo' => 1, 'criado_em' => $d(20),
            ]);
        }

        $sub = Database::insert('usuarios', [
            'nome' => 'Coordenação Pedagógica', 'email' => 'subadmin@natal.local', 'senha_hash' => password_hash('subadmin123', PASSWORD_DEFAULT),
            'perfil' => 'subadmin', 'pode_entregar_rifas' => 1, 'pode_receber_rifas' => 1, 'ativo' => 1, 'criado_em' => $d(19),
        ]);
        foreach (['dashboard' => 'ver', 'turmas' => 'ver', 'estoque' => 'editar', 'rifas' => 'editar', 'familias' => 'editar', 'patrocinio' => 'ver', 'relatorios' => 'ver'] as $m => $n) {
            Database::insert('permissoes', ['usuario_id' => $sub, 'modulo' => $m, 'nivel' => $n]);
        }
        $coletas = [];
        foreach ([['Pedro Henrique', 'coleta.3a@natal.local', 0], ['Larissa Costa', 'coleta.3b@natal.local', 1], ['Gabriel Lima', 'coleta.3c@natal.local', 2]] as [$n, $e, $ti]) {
            $coletas[$ti] = Database::insert('usuarios', [
                'nome' => $n, 'email' => $e, 'senha_hash' => password_hash('coleta123', PASSWORD_DEFAULT),
                'perfil' => 'coleta', 'turma_id' => $tids[$ti], 'ativo' => 1, 'criado_em' => $d(18),
            ]);
        }
        Database::insert('usuarios', [
            'nome' => 'Turma 3º Ano A', 'email' => 'turma.3a@natal.local', 'senha_hash' => password_hash('turma123', PASSWORD_DEFAULT),
            'perfil' => 'turma', 'turma_id' => $tids[0], 'ativo' => 1, 'criado_em' => $d(18),
        ]);

        /* ---- Produtos ---- */
        $catalogo = [
            'alimento'  => [['Arroz 5kg', 'nao_perecivel'], ['Feijão 1kg', 'nao_perecivel'], ['Macarrão 500g', 'nao_perecivel'], ['Óleo de soja 900ml', 'nao_perecivel'], ['Leite em pó 400g', 'nao_perecivel'], ['Panetone 400g', 'perecivel'], ['Suco de caixa 1L', 'bebida'], ['Biscoito recheado', 'nao_perecivel'], ['Açúcar 1kg', 'nao_perecivel'], ['Café 250g', 'nao_perecivel']],
            'roupa'     => [['Camiseta', 'adulto'], ['Body infantil', 'bebe'], ['Shorts', 'crianca'], ['Vestido', 'crianca'], ['Calça jeans', 'adolescente'], ['Agasalho', 'adulto']],
            'brinquedo' => [['Boneca', '5+'], ['Carrinho', '5+'], ['Bola de futebol', '5+'], ['Chocalho', '0-4'], ['Quebra-cabeça', '5+'], ['Blocos de montar', '0-4'], ['Pelúcia', '0-4']],
            'higiene'   => [['Kit sabonete', null], ['Creme dental', null], ['Escova de dentes', null], ['Shampoo', null]],
        ];
        $loteN = 1;
        foreach ($tids as $idx => $tid) {
            $peso = [1.4, 1.2, 1.0, 0.9, 0.7, 0.5][$idx];
            foreach ($catalogo as $cat => $itens) {
                $nLotes = max(1, (int) round(mt_rand(1, 3) * $peso));
                for ($l = 0; $l < $nLotes; $l++) {
                    $ago = mt_rand(0, 13);
                    $lote = Database::insert('lotes_produtos', [
                        'codigo' => 'LT-' . strtoupper(substr($cat, 0, 3)) . '-' . str_pad((string) $loteN++, 4, '0', STR_PAD_LEFT),
                        'turma_id' => $tid, 'categoria' => $cat, 'observacoes' => null,
                        'usuario_id' => $coletas[$idx] ?? $adminId, 'criado_em' => $d($ago, '0' . mt_rand(8, 9) . ':30:00'),
                    ]);
                    $pick = array_rand($itens, min(count($itens), mt_rand(2, 4)));
                    foreach ((array) $pick as $k) {
                        [$desc, $extra] = $itens[$k];
                        $qtd = (int) round(mt_rand(4, 30) * $peso);
                        $row = [
                            'lote_id' => $lote, 'turma_id' => $tid, 'categoria' => $cat, 'descricao' => $desc,
                            'qualidade' => mt_rand(1, 10) > 8 ? 'ruim' : 'boa',
                            'quantidade_inicial' => $qtd, 'quantidade' => $qtd,
                            'usuario_id' => $coletas[$idx] ?? $adminId, 'criado_em' => $d($ago, '0' . mt_rand(8, 9) . ':45:00'),
                        ];
                        if ($cat === 'alimento') {
                            $row['subcategoria'] = $extra;
                            $row['validade'] = $day($extra === 'perecivel' ? mt_rand(-5, 25) : mt_rand(-10, 300));
                        } elseif ($cat === 'roupa') {
                            $row['faixa_etaria'] = $extra;
                            $sizes = Produto::ROUPA_FAIXAS[$extra][1];
                            $row['tamanho'] = $sizes[array_rand($sizes)];
                        } elseif ($cat === 'brinquedo') {
                            $row['faixa_etaria'] = $extra;
                        } else {
                            $row['validade'] = $day(mt_rand(90, 600));
                        }
                        $pid = Database::insert('produtos', $row);
                        Database::insert('movimentacoes_estoque', ['produto_id' => $pid, 'tipo' => 'entrada', 'quantidade' => $qtd, 'motivo' => 'Cadastro do lote', 'usuario_id' => $row['usuario_id'], 'criado_em' => $row['criado_em']]);
                        if (mt_rand(1, 10) > 7) {
                            $out = max(1, (int) floor($qtd / 3));
                            Database::run('UPDATE produtos SET quantidade = quantidade - :q WHERE id = :id', [':q' => $out, ':id' => $pid]);
                            Database::insert('movimentacoes_estoque', ['produto_id' => $pid, 'tipo' => 'saida', 'quantidade' => $out, 'motivo' => 'Montagem de cestas', 'usuario_id' => $adminId, 'criado_em' => $d(max(0, $ago - 1), '15:00:00')]);
                        }
                    }
                }
            }
        }

        /* ---- Rifas ---- */
        $valor = 5.0;
        $cenarios = [
            // turma idx, qtd, vendidas, devolvidas, perdidas, entregue, status, entrega(dias atrás), prevista(offset), prestacao(offset|null)
            [0, 200, 182, 15, 3, 925.00, 'finalizado', 20, -6, -7],
            [1, 200, 150, 50, 0, 750.00, 'finalizado', 20, -6, -6],
            [2, 150, 120, 20, 2, 590.00, 'com_divergencia', 18, -4, -3],
            [3, 150, 0, 0, 0, 0, 'em_atraso', 18, -2, null],
            [4, 100, 0, 10, 0, 0, 'em_andamento', 10, 5, null],
            [5, 100, 0, 0, 0, 0, 'entregue', 3, 12, null],
            [0, 100, 0, 0, 0, 0, 'em_andamento', 6, 9, null],
            [1, 100, 0, 0, 0, 0, 'disponivel', 0, 14, null],
        ];
        $rn = 1;
        foreach ($cenarios as [$ti, $qtd, $vend, $dev, $perd, $entregue, $status, $entAgo, $prev, $prest]) {
            $esperado = ($vend + $perd) * $valor;
            $lid = Database::insert('lotes_rifas', [
                'codigo' => 'RF-' . Settings::get('evento_ano', date('Y')) . '-' . str_pad((string) $rn++, 4, '0', STR_PAD_LEFT),
                'turma_id' => $tids[$ti], 'lider_nome' => $turmas[$ti][4], 'recebedor_turma' => $turmas[$ti][4],
                'quantidade' => $qtd, 'valor_unitario' => $valor,
                'data_entrega' => $status === 'disponivel' ? null : $day(-$entAgo), 'data_prevista' => $day($prev),
                'status' => $status, 'qtd_vendida' => $vend, 'qtd_devolvida' => $dev, 'qtd_perdida' => $perd,
                'valor_esperado' => $prest !== null ? $esperado : 0, 'valor_entregue' => $entregue,
                'diferenca' => $prest !== null ? $entregue - $esperado : 0,
                'data_prestacao' => $prest !== null ? $day($prest) : null,
                'prestacao_responsavel' => $prest !== null ? $turmas[$ti][4] : null,
                'conferencia' => $status === 'finalizado' ? 'aprovada' : ($status === 'com_divergencia' ? 'divergencia' : null),
                'conferido_por' => in_array($status, ['finalizado', 'com_divergencia'], true) ? $adminId : null,
                'usuario_entrega_id' => $status === 'disponivel' ? null : $adminId,
                'usuario_recebimento_id' => $prest !== null ? $sub : null,
                'observacoes' => $status === 'com_divergencia' ? 'Faltaram 8 rifas sem justificativa e R$ 20,00.' : null,
                'criado_em' => $d($entAgo + 1),
            ]);
            Database::insert('rifas_historico', ['lote_id' => $lid, 'usuario_id' => $adminId, 'acao' => 'Lote cadastrado', 'status_anterior' => null, 'status_novo' => 'disponivel', 'detalhes' => "$qtd rifas × " . money($valor), 'criado_em' => $d($entAgo + 1)]);
            if ($status !== 'disponivel') {
                Database::insert('rifas_historico', ['lote_id' => $lid, 'usuario_id' => $adminId, 'acao' => 'Entrega à turma', 'status_anterior' => 'disponivel', 'status_novo' => 'entregue', 'detalhes' => 'Recebido por ' . $turmas[$ti][4], 'criado_em' => $d($entAgo)]);
            }
            if ($dev > 0) {
                Database::insert('rifas_devolucoes', ['lote_id' => $lid, 'quantidade' => $dev, 'data_devolucao' => $day($prest ?? -1), 'devolvido_por' => $turmas[$ti][4], 'usuario_id' => $sub, 'observacoes' => $ti === 2 ? 'Bloco com 8 rifas faltando.' : null, 'divergencia' => $ti === 2 ? 1 : 0, 'criado_em' => $d(abs($prest ?? 1))]);
            }
            if ($prest !== null) {
                Database::insert('rifas_historico', ['lote_id' => $lid, 'usuario_id' => $sub, 'acao' => 'Prestação de contas', 'status_anterior' => 'aguardando_prestacao', 'status_novo' => $status, 'detalhes' => 'Valor entregue ' . money($entregue), 'criado_em' => $d(abs($prest))]);
                $lote = Database::one('SELECT * FROM lotes_rifas WHERE id = :id', [':id' => $lid]);
                Rifa::sincronizarFinanceiro($lote);
            }
        }

        /* ---- Patrocínio ---- */
        $pats = [
            ['Supermercado Bom Preço', 'dinheiro', 1500, 0, 'Doação em dinheiro para compra de cestas'],
            ['Padaria Pão Quente', 'produtos', 0, 120, '120 panetones'],
            ['Farmácia Vida', 'produtos', 0, 80, 'Kits de higiene'],
            ['Construtora Horizonte', 'dinheiro', 2000, 0, 'Patrocínio master'],
            ['Associação de Pais', 'cestas', 0, 25, '25 cestas básicas completas'],
        ];
        foreach ($pats as $i => [$nome, $tipo, $v, $q, $desc]) {
            $pid = Database::insert('patrocinadores', ['nome' => $nome, 'contato_nome' => 'Contato ' . ($i + 1), 'telefone' => '(85) 3' . mt_rand(100, 999) . '-' . mt_rand(1000, 9999), 'email' => null, 'ativo' => 1, 'criado_em' => $d(15)]);
            $cid = Database::insert('patrocinios', ['patrocinador_id' => $pid, 'tipo' => $tipo, 'valor' => $v, 'quantidade' => $q, 'descricao' => $desc, 'data' => $day(-mt_rand(2, 14)), 'usuario_id' => $adminId, 'criado_em' => $d(10)]);
            if ($tipo === 'dinheiro') {
                Database::insert('financeiro', ['tipo' => 'entrada', 'categoria' => 'patrocinio', 'descricao' => "Patrocínio — $nome", 'valor' => $v, 'data' => $day(-mt_rand(2, 14)), 'patrocinio_id' => $cid, 'usuario_id' => $adminId, 'criado_em' => $d(10)]);
            }
        }
        foreach ([
            ['compras', 'Compra de itens para completar cestas', 980.50, -5],
            ['transporte', 'Frete para entrega das cestas', 250.00, -3],
            ['material', 'Impressão das rifas e cartazes', 180.00, -19],
            ['evento_out', 'Decoração e estrutura do evento', 320.00, -2],
            ['repasse', 'Repasse 3º Ano A', 277.50, -4],
        ] as [$cat, $desc, $v, $off]) {
            Database::insert('financeiro', ['tipo' => 'saida', 'categoria' => $cat, 'descricao' => $desc, 'valor' => $v, 'data' => $day($off), 'turma_id' => $cat === 'repasse' ? $tids[0] : null, 'usuario_id' => $adminId, 'criado_em' => $d(abs($off))]);
        }
        Database::insert('financeiro', ['tipo' => 'entrada', 'categoria' => 'evento', 'descricao' => 'Bazar solidário', 'valor' => 640.00, 'data' => $day(-8), 'usuario_id' => $adminId, 'criado_em' => $d(8)]);

        /* ---- Escolas e famílias ---- */
        $escolas = [];
        foreach ([['EMEF Paulo Freire', 30], ['Escola Municipal Rachel de Queiroz', 25], ['EEF Dom Hélder', 20]] as [$n, $c]) {
            $escolas[] = Database::insert('escolas', ['nome' => $n, 'endereco' => 'Rua ' . mt_rand(1, 300) . ', Centro', 'contato_nome' => 'Secretaria', 'telefone' => '(85) 3' . mt_rand(100, 999) . '-' . mt_rand(1000, 9999), 'cestas_destinadas' => $c, 'criado_em' => $d(16)]);
        }
        $nomes = ['Maria das Graças', 'Francisca Oliveira', 'José Ribeiro', 'Antônia Ferreira', 'Raimunda Alves', 'Francisco Souza', 'Luzia Pereira', 'Cícera Gomes', 'Marcos Batista', 'Sandra Rocha', 'Patrícia Lima', 'Joana Martins', 'Carlos Andrade', 'Rita de Cássia', 'Helena Moura', 'Tereza Cristina', 'Paulo Henrique', 'Vera Lúcia'];
        $filhos = ['Ana', 'Pedro', 'Lucas', 'Sofia', 'Miguel', 'Alice', 'Davi', 'Laura', 'Heitor', 'Valentina', 'Arthur', 'Helena'];
        foreach ($nomes as $i => $n) {
            $status = $i < 6 ? 'entregue' : ($i < 11 ? 'cesta_separada' : 'cadastrada');
            $fid = Database::insert('familias', [
                'escola_id' => $escolas[$i % 3], 'responsavel_nome' => $n, 'responsavel_documento' => sprintf('%03d.%03d.%03d-%02d', mt_rand(100, 999), mt_rand(100, 999), mt_rand(100, 999), mt_rand(10, 99)),
                'telefone' => '(85) 9' . mt_rand(8000, 9999) . '-' . mt_rand(1000, 9999), 'endereco' => 'Rua ' . mt_rand(1, 500) . ', Bairro ' . ['Centro', 'Jardim', 'Vila Nova'][$i % 3],
                'coleta_nome' => $n, 'status' => $status, 'cesta_codigo' => $status !== 'cadastrada' ? 'CS-' . str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT) : null,
                'usuario_id' => $adminId, 'criado_em' => $d(12 - ($i % 10)),
            ]);
            Database::insert('familia_integrantes', ['familia_id' => $fid, 'nome' => $n, 'parentesco' => 'Responsável', 'idade' => mt_rand(28, 60), 'dependente' => 0]);
            for ($k = 0, $nf = mt_rand(1, 4); $k < $nf; $k++) {
                Database::insert('familia_integrantes', ['familia_id' => $fid, 'nome' => $filhos[array_rand($filhos)] . ' ' . explode(' ', $n)[1], 'parentesco' => 'Filho(a)', 'idade' => mt_rand(0, 16), 'dependente' => 1]);
            }
            if ($status === 'entregue') {
                Database::insert('familia_entregas', ['familia_id' => $fid, 'recebido_por' => $n, 'documento' => null, 'usuario_id' => $sub, 'criado_em' => $d(mt_rand(0, 2), '1' . mt_rand(0, 6) . ':' . mt_rand(10, 59) . ':00')]);
            }
        }

        Database::insert('pontuacao_ajustes', ['turma_id' => $tids[2], 'pontos' => 25, 'motivo' => 'Bônus: organização exemplar no dia da coleta', 'usuario_id' => $adminId, 'criado_em' => $d(3)]);
        Rifa::sincronizarStatus();
        foreach (Pontuacao::ranking() as $r) {
            for ($d = 13; $d >= 1; $d--) {
                $f = max(0, (14 - $d) / 14 + (mt_rand(-4, 4) / 100));
                Database::insert('pontuacao_historico', ['turma_id' => $r['turma_id'], 'data' => $day(-$d), 'pontos' => round($r['pontos'] * min(1, $f), 2)]);
            }
        }
        unset($_SESSION['uid']);
    }
}
