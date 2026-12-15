<?php
/**
 * Instalação do banco, dados iniciais e dados de demonstração.
 */
require_once __DIR__ . '/schema.php';

class Installer
{
    /** Aumente sempre que migrate() ganhar um passo novo. */
    public const SCHEMA_VERSION = '8';

    public static function createSchema(): void
    {
        $pdo = Database::pdo();
        $mysql = Database::driver() === 'mysql';
        // Algumas tabelas referenciam outras criadas depois (ex.: movimentacoes_estoque → escolas).
        if ($mysql) $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        try {
            foreach (schema_statements(Database::driver()) as $sql) {
                try {
                    $pdo->exec($sql);
                } catch (PDOException $e) {
                    // índice já existente no MySQL (não suporta IF NOT EXISTS em índices)
                    if (stripos($sql, 'CREATE INDEX') === false) throw $e;
                }
            }
        } finally {
            if ($mysql) $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        }
        self::migrate(true);
    }

    /** Aplica as migrações pendentes. Sem $force, só roda quando a versão gravada no banco é antiga. */
    public static function migrate(bool $force = false): void
    {
        if (!$force && Settings::get('schema_version') === self::SCHEMA_VERSION) {
            return;
        }
        $statements = schema_statements(Database::driver());
        // Tabelas novas (CREATE TABLE IF NOT EXISTS é seguro para as já existentes).
        foreach ($statements as $sql) {
            if (str_starts_with($sql, 'CREATE TABLE')) Database::pdo()->exec($sql);
        }
        self::ensureColumns('lotes_rifas', [
            'data_prevista_2' => 'DATE NULL',
            'resolucao_divergencia' => 'VARCHAR(20) NULL',
        ]);
        self::ensureColumns('produtos', ['genero' => 'VARCHAR(20) NULL', 'estado' => 'VARCHAR(20) NULL']);
        self::ensureColumns('movimentacoes_estoque', ['escola_id' => 'INT NULL']);
        $added = self::ensureColumns('familias', [
            'compareceu' => 'INT NOT NULL DEFAULT 0', 'entregue' => 'INT NOT NULL DEFAULT 0', 'entregue_em' => 'DATETIME NULL',
        ]);
        // Instalações antigas: o status 'entregue' vira o checkbox de entrega.
        if (in_array('entregue', $added, true) && in_array('status', self::columns('familias'), true)) {
            Database::run("UPDATE familias SET entregue = 1, compareceu = 1, entregue_em = atualizado_em WHERE status = 'entregue'");
        }
        self::ensureColumns('financeiro', ['evento_tipo' => 'VARCHAR(120) NULL']);
        $added = self::ensureColumns('patrocinadores', [
            'cpf' => 'VARCHAR(14) NULL', 'cnpj' => 'VARCHAR(18) NULL', 'localizacao' => 'VARCHAR(255) NULL',
            'video_url' => 'VARCHAR(255) NULL', 'logo' => 'VARCHAR(255) NULL',
        ]);
        // O antigo campo único "CNPJ / CPF" é separado conforme a quantidade de dígitos.
        if (in_array('cpf', $added, true)) {
            foreach (Database::all("SELECT id, documento FROM patrocinadores WHERE documento IS NOT NULL AND documento <> ''") as $p) {
                foreach (['cpf', 'cnpj'] as $tipo) {
                    $doc = normalize_document($p['documento'], $tipo);
                    if ($doc) Database::update('patrocinadores', (int) $p['id'], [$tipo => $doc]);
                }
            }
        }
        self::ensureColumns('usuarios', ['dashboard_widgets' => 'TEXT NULL']);
        self::ensureColumns('financeiro', ['premio_grupo' => 'VARCHAR(32) NULL']);
        self::ensureColumns('patrocinadores', ["destino" => "VARCHAR(10) NOT NULL DEFAULT 'evento'", 'turma_id' => 'INT NULL']);
        self::ensureColumns('escolas', ['comunidade_id' => 'INT NULL']);
        self::ensureColumns('familia_integrantes', ['sexo' => 'VARCHAR(1) NULL']);
        foreach (['comunidades', 'escolas', 'familias'] as $t) self::ensureColumns($t, ['ativo' => 'INT NOT NULL DEFAULT 1']);
        self::ensureColumns('lotes_estoque', ['peso_kg' => 'DECIMAL(10,2) NULL']);
        // Turmas de 1º/2º ano vinculadas a um 3º ano; cada 3º ano tem uma ilha. Famílias ganham ilha e número na ilha (i1-001).
        self::ensureColumns('turmas', ['vinculada_a' => 'INT NULL', 'ilha' => 'INT NULL']);
        self::ensureColumns('familias', ['ilha_turma_id' => 'INT NULL', 'ilha_seq' => 'INT NULL']);
        // Nova cor padrão do site (rgb 53,135,74); quem escolheu outra cor mantém a sua.
        if (Settings::get('tema_cor') === '#0f6cbf') Settings::set('tema_cor', '#35874a');
        if (self::ensureColumns('financeiro', ['rifa_pagamento' => 'INT NOT NULL DEFAULT 0'])) {
            // O fluxo antigo perdoava sozinho a falta de dinheiro sem a segunda prestação: a falta volta a ser cobrada.
            foreach (Database::all("SELECT id FROM lotes_rifas WHERE status = 'encerrado' AND resolucao_divergencia = 'perdoada'") as $l) {
                if (Database::value("SELECT COUNT(*) FROM rifas_historico WHERE lote_id = :l AND acao = 'Encerrado pelo diretor'", [':l' => $l['id']])) continue;
                Database::update('lotes_rifas', (int) $l['id'], ['status' => 'pendente', 'resolucao_divergencia' => null, 'conferido_por' => null, 'conferido_em' => null]);
                Database::insert('rifas_historico', [
                    'lote_id' => $l['id'], 'usuario_id' => null, 'acao' => 'Pendência reaberta', 'status_anterior' => 'encerrado', 'status_novo' => 'pendente',
                    'detalhes' => 'O valor faltante volta a ser cobrado da turma até a organização registrar o pagamento.', 'criado_em' => now(),
                ]);
            }
        }
        foreach ($statements as $sql) {
            if (!str_starts_with($sql, 'CREATE INDEX')) continue;
            try {
                Database::pdo()->exec($sql);
            } catch (PDOException $e) {
                // índice já existente no MySQL (não suporta IF NOT EXISTS em índices)
            }
        }
        Rifa::migrarStatusAntigos();
        Settings::set('schema_version', self::SCHEMA_VERSION);
    }

    private static function columns(string $table): array
    {
        return Database::driver() === 'sqlite'
            ? array_column(Database::all("PRAGMA table_info($table)"), 'name')
            : array_column(Database::all("SHOW COLUMNS FROM `$table`"), 'Field');
    }

    /** Adds columns introduced after an existing installation was created; returns the ones added. */
    private static function ensureColumns(string $table, array $columns): array
    {
        $existing = self::columns($table);
        $added = [];
        foreach ($columns as $column => $definition) {
            if (!in_array($column, $existing, true)) {
                Database::pdo()->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
                $added[] = $column;
            }
        }
        return $added;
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
                ['Doações de cestas', 'doacao_item', 'cesta', 10, 'Cada cesta montada e entregue pela turma'],
                ['Doações de roupas', 'doacao_item', 'roupa', 1, 'Cada peça de roupa doada'],
                ['Doações de brinquedos', 'doacao_item', 'brinquedo', 3, 'Cada brinquedo doado'],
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
        // [descrição, gênero, faixa etária, estado]
        $catalogo = [
            'cesta'     => [['Cesta básica', null, null, null], ['Cesta de Natal', null, null, null]],
            'roupa'     => [[null, 'masculina', 'adulto', 'nova'], [null, 'feminina', 'crianca', 'usada'], [null, 'masculina', 'adolescente', 'usada'], [null, 'feminina', 'adulto', 'nova']],
            'brinquedo' => [['Boneca', 'feminino', '5+', 'novo'], ['Carrinho', 'masculino', '5+', 'novo'], ['Bola de futebol', 'masculino', '5+', 'usado'], ['Chocalho', 'feminino', '0-4', 'novo'], ['Pelúcia', 'masculino', '0-4', 'usado']],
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
                        [$desc, $genero, $faixa, $estado] = $itens[$k];
                        $qtd = (int) round(mt_rand(4, 30) * $peso);
                        $row = [
                            'lote_id' => $lote, 'turma_id' => $tid, 'categoria' => $cat,
                            'descricao' => $desc ?? Produto::descricaoRoupa($genero, $faixa, $estado),
                            'genero' => $genero, 'faixa_etaria' => $faixa, 'estado' => $estado,
                            'validade' => $cat === 'cesta' ? $day(mt_rand(1, 20) > 1 ? mt_rand(10, 200) : -3) : null,
                            'quantidade_inicial' => $qtd, 'quantidade' => $qtd,
                            'usuario_id' => $coletas[$idx] ?? $adminId, 'criado_em' => $d($ago, '0' . mt_rand(8, 9) . ':45:00'),
                        ];
                        $pid = Database::insert('produtos', $row);
                        Database::insert('movimentacoes_estoque', ['produto_id' => $pid, 'tipo' => 'entrada', 'quantidade' => $qtd, 'motivo' => 'Cadastro do lote', 'usuario_id' => $row['usuario_id'], 'criado_em' => $row['criado_em']]);
                    }
                }
            }
        }

        /* ---- Rifas ---- */
        $valor = 5.0;
        $cenarios = [
            // turma idx, qtd, vendidas, devolvidas, perdidas, entregue, status, entrega(dias atrás), prevista(offset), prestacao(offset|null)
            [0, 200, 182, 15, 3, 925.00, 'encerrado', 20, -6, -7],
            [1, 200, 150, 50, 0, 750.00, 'encerrado', 20, -6, -6],
            [2, 150, 120, 20, 2, 590.00, 'pendente', 18, -4, -3],
            [3, 150, 0, 0, 0, 0, 'atrasado', 18, -2, null],
            [4, 100, 0, 0, 0, 0, 'com_turma', 10, 5, null],
            [5, 100, 0, 0, 0, 0, 'com_turma', 3, 12, null],
            [0, 100, 0, 0, 0, 0, 'com_turma', 6, 9, null],
        ];
        $rn = 1;
        foreach ($cenarios as [$ti, $qtd, $vend, $dev, $perd, $entregue, $status, $entAgo, $prev, $prest]) {
            $esperado = ($vend + $perd) * $valor;
            $lid = Database::insert('lotes_rifas', [
                'codigo' => 'RF-' . Settings::get('evento_ano', date('Y')) . '-' . str_pad((string) $rn++, 4, '0', STR_PAD_LEFT),
                'turma_id' => $tids[$ti], 'lider_nome' => $turmas[$ti][4], 'recebedor_turma' => $turmas[$ti][4],
                'quantidade' => $qtd, 'valor_unitario' => $valor,
                'data_entrega' => $day(-$entAgo), 'data_prevista' => $day($prev),
                'status' => $status, 'qtd_vendida' => $vend, 'qtd_devolvida' => $dev, 'qtd_perdida' => $perd,
                'valor_esperado' => $prest !== null ? $esperado : 0, 'valor_entregue' => $entregue,
                'diferenca' => $prest !== null ? $entregue - $esperado : 0,
                'data_prestacao' => $prest !== null ? $day($prest) : null,
                'prestacao_responsavel' => $prest !== null ? $turmas[$ti][4] : null,
                'conferido_por' => $status === 'encerrado' ? $sub : null,
                'usuario_entrega_id' => $adminId,
                'usuario_recebimento_id' => $prest !== null ? $sub : null,
                'observacoes' => $status === 'pendente' ? 'Faltaram 8 rifas sem justificativa e R$ 20,00.' : null,
                'criado_em' => $d($entAgo + 1),
            ]);
            Database::insert('rifas_historico', ['lote_id' => $lid, 'usuario_id' => $adminId, 'acao' => 'Entrega à turma', 'status_anterior' => null, 'status_novo' => 'com_turma', 'detalhes' => "$qtd rifas × " . money($valor) . ' · recebido por ' . $turmas[$ti][4], 'criado_em' => $d($entAgo)]);
            if ($prest !== null) {
                Database::insert('rifas_historico', ['lote_id' => $lid, 'usuario_id' => $sub, 'acao' => 'Acerto de contas', 'status_anterior' => 'com_turma', 'status_novo' => $status, 'detalhes' => 'Valor recebido ' . money($entregue), 'criado_em' => $d(abs($prest))]);
                $lote = Database::one('SELECT * FROM lotes_rifas WHERE id = :id', [':id' => $lid]);
                Rifa::sincronizarFinanceiro($lote);
            }
        }

        /* ---- Patrocínio ---- */
        $pats = [
            ['Supermercado Bom Preço', 'dinheiro', 1500, 0, 'Doação em dinheiro para compra de cestas'],
            ['Padaria Pão Quente', 'produtos', 0, 120, '120 panetones'],
            ['Loja Brinque Mais', 'produtos', 0, 80, 'Brinquedos para os kits'],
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
            $c = min($c, Produto::cestasDisponiveis());
            $eid = Database::insert('escolas', ['nome' => $n, 'endereco' => 'Rua ' . mt_rand(1, 300) . ', Centro', 'contato_nome' => 'Secretaria', 'telefone' => '(85) 3' . mt_rand(100, 999) . '-' . mt_rand(1000, 9999), 'cestas_destinadas' => $c, 'criado_em' => $d(16)]);
            if ($c > 0) Produto::destinarCestas($eid, $n, $c);
            $escolas[] = $eid;
        }
        $nomes = ['Maria das Graças', 'Francisca Oliveira', 'José Ribeiro', 'Antônia Ferreira', 'Raimunda Alves', 'Francisco Souza', 'Luzia Pereira', 'Cícera Gomes', 'Marcos Batista', 'Sandra Rocha', 'Patrícia Lima', 'Joana Martins', 'Carlos Andrade', 'Rita de Cássia', 'Helena Moura', 'Tereza Cristina', 'Paulo Henrique', 'Vera Lúcia'];
        $filhos = ['Ana', 'Pedro', 'Lucas', 'Sofia', 'Miguel', 'Alice', 'Davi', 'Laura', 'Heitor', 'Valentina', 'Arthur', 'Helena'];
        foreach ($nomes as $i => $n) {
            $entregue = $i < 6 ? 1 : 0;
            $fid = Database::insert('familias', [
                'escola_id' => $escolas[$i % 3], 'responsavel_nome' => $n, 'responsavel_documento' => sprintf('%03d.%03d.%03d-%02d', mt_rand(100, 999), mt_rand(100, 999), mt_rand(100, 999), mt_rand(10, 99)),
                'telefone' => '(85) 9' . mt_rand(8000, 9999) . '-' . mt_rand(1000, 9999), 'endereco' => 'Rua ' . mt_rand(1, 500) . ', Bairro ' . ['Centro', 'Jardim', 'Vila Nova'][$i % 3],
                'compareceu' => $i < 8 ? 1 : 0, 'entregue' => $entregue, 'entregue_em' => $entregue ? $d(mt_rand(0, 2), '14:30:00') : null,
                'usuario_id' => $adminId, 'criado_em' => $d(12 - ($i % 10)),
            ]);
            Database::insert('familia_integrantes', ['familia_id' => $fid, 'nome' => $n, 'parentesco' => 'Responsável', 'idade' => mt_rand(28, 60), 'dependente' => 0]);
            for ($k = 0, $nf = mt_rand(1, 4); $k < $nf; $k++) {
                Database::insert('familia_integrantes', ['familia_id' => $fid, 'nome' => $filhos[array_rand($filhos)] . ' ' . explode(' ', $n)[1], 'parentesco' => 'Filho(a)', 'idade' => mt_rand(0, 16), 'dependente' => 1]);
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
