<?php
/**
 * Instalação do banco e dados iniciais.
 */
require_once __DIR__ . '/schema.php';

class Installer
{
    /** Aumente sempre que migrate() ganhar um passo novo. */
    public const SCHEMA_VERSION = '13';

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
            'cestas' => 'INT NOT NULL DEFAULT 1',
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
        // Alimentos avulsos: pacotes + peso total (kg). A regra de pontos por kg vem desligada (opcional).
        self::ensureColumns('produtos', ['peso_kg' => 'DECIMAL(10,2) NULL']);
        if (Database::value('SELECT COUNT(*) FROM pontuacao_regras')) self::regraKgPadrao();
        // Turmas de 1º/2º ano vinculadas a um 3º ano; cada 3º ano tem uma ilha. Famílias ganham ilha e número na ilha (i1-001).
        self::ensureColumns('turmas', ['vinculada_a' => 'INT NULL', 'ilha' => 'INT NULL', 'ilha_cor' => 'VARCHAR(7) NULL']);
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
        // Escolas passam a só separar cestas: o estoque fica com a saída apenas das já entregues (o resto volta).
        if (Settings::get('escolas_estoque_na_entrega') !== '1') {
            Database::transaction(function () {
                foreach (Database::all('SELECT e.id, e.nome, COALESCE(SUM(f.entregue),0) AS entregues FROM escolas e LEFT JOIN familias f ON f.escola_id = e.id GROUP BY e.id, e.nome') as $es) {
                    Produto::sincronizarCestasEscola((int) $es['id'], $es['nome'], (int) $es['entregues']);
                }
                Settings::set('escolas_estoque_na_entrega', '1');
            });
        }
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

    /** Configurações padrão + regras de pontuação iniciais (sem metas: o diretor cria as suas). */
    public static function seedDefaults(): void
    {
        // Nome da escola e ano vêm da instalação, não de um valor fixo no código.
        $valores = ['escola_nome' => trim((string) ns_env('NS_ESCOLA_NOME')) ?: 'Escola', 'evento_ano' => date('Y')] + Settings::DEFAULTS;
        foreach ($valores as $k => $v) {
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
        }
        self::regraKgPadrao();
    }

    /** Regra opcional de alimentos avulsos (pontos por kg), criada desligada uma única vez. */
    private static function regraKgPadrao(): void
    {
        if (Database::value("SELECT COUNT(*) FROM pontuacao_regras WHERE tipo = 'doacao_kg'")) return;
        Database::insert('pontuacao_regras', [
            'nome' => 'Alimentos avulsos (por kg)', 'tipo' => 'doacao_kg', 'parametro' => null, 'pontos' => 1,
            'descricao' => 'Cada kg de alimento avulso doado (ex.: arroz, feijão). Opcional: ative em Pontuação → Regras.', 'ativo' => 0, 'criado_em' => now(),
        ]);
    }

    public static function createAdmin(string $nome, string $email, string $senha): int
    {
        return Database::insert('usuarios', [
            'nome' => $nome, 'email' => strtolower($email), 'senha_hash' => password_hash($senha, PASSWORD_DEFAULT),
            'perfil' => 'admin', 'pode_entregar_rifas' => 1, 'pode_receber_rifas' => 1, 'ativo' => 1, 'criado_em' => now(),
        ]);
    }
}
