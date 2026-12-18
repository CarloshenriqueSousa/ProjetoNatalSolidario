<?php
/**
 * Estrutura do banco de dados — Natal Solidário (Responsável: Banco de Dados).
 * Gera DDL compatível com MySQL/MariaDB e SQLite a partir de uma única definição.
 *
 * Use: php database/install.php           (cria as tabelas)
 */

function schema_statements(string $driver): array
{
    $mysql = $driver === 'mysql';
    $PK  = $mysql ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $END = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    $MONEY = 'DECIMAL(12,2)';

    $tables = [];

    /* ============ CONFIGURAÇÃO E SEGURANÇA ============ */
    $tables['configuracoes'] = "
        chave VARCHAR(100) NOT NULL PRIMARY KEY,
        valor TEXT NOT NULL";

    $tables['turmas'] = "
        id $PK,
        nome VARCHAR(120) NOT NULL,
        serie VARCHAR(40) NULL,
        curso VARCHAR(120) NULL,
        turno VARCHAR(20) NULL,
        lider_nome VARCHAR(120) NULL,
        lider_contato VARCHAR(120) NULL,
        vinculada_a INT NULL,
        ilha INT NULL,
        ilha_cor VARCHAR(7) NULL,
        ativo INT NOT NULL DEFAULT 1,
        criado_em DATETIME NOT NULL";

    $tables['usuarios'] = "
        id $PK,
        nome VARCHAR(120) NOT NULL,
        email VARCHAR(160) NOT NULL UNIQUE,
        senha_hash VARCHAR(255) NOT NULL,
        perfil VARCHAR(20) NOT NULL DEFAULT 'coleta',
        turma_id INT NULL REFERENCES turmas(id) ON DELETE SET NULL,
        telefone VARCHAR(40) NULL,
        pode_entregar_rifas INT NOT NULL DEFAULT 0,
        pode_receber_rifas INT NOT NULL DEFAULT 0,
        ativo INT NOT NULL DEFAULT 1,
        dashboard_widgets TEXT NULL,
        ultimo_login DATETIME NULL,
        criado_em DATETIME NOT NULL,
        atualizado_em DATETIME NULL";

    $tables['permissoes'] = "
        id $PK,
        usuario_id INT NOT NULL REFERENCES usuarios(id) ON DELETE CASCADE,
        modulo VARCHAR(40) NOT NULL,
        nivel VARCHAR(10) NOT NULL DEFAULT 'ver'";

    /* Turmas acompanhadas por uma conta de 3º ano (perfil organizador). */
    $tables['usuario_turmas'] = "
        id $PK,
        usuario_id INT NOT NULL REFERENCES usuarios(id) ON DELETE CASCADE,
        turma_id INT NOT NULL REFERENCES turmas(id) ON DELETE CASCADE";

    $tables['senha_resets'] = "
        id $PK,
        usuario_id INT NOT NULL REFERENCES usuarios(id) ON DELETE CASCADE,
        token_hash VARCHAR(64) NOT NULL,
        expira_em DATETIME NOT NULL,
        usado_em DATETIME NULL,
        ip VARCHAR(64) NULL,
        criado_em DATETIME NOT NULL";

    // Logins errados por IP e e-mail (limite contra força bruta; vale mesmo sem cookie de sessão).
    $tables['login_tentativas'] = "
        id $PK,
        ip VARCHAR(64) NOT NULL,
        email VARCHAR(190) NOT NULL,
        criado_em DATETIME NOT NULL";

    $tables['auditoria'] = "
        id $PK,
        usuario_id INT NULL,
        modulo VARCHAR(40) NOT NULL,
        acao VARCHAR(60) NOT NULL,
        entidade_id INT NULL,
        detalhes TEXT NULL,
        ip VARCHAR(64) NULL,
        criado_em DATETIME NOT NULL";

    /* ============ PRODUTOS E ESTOQUE ============ */
    $tables['lotes_produtos'] = "
        id $PK,
        codigo VARCHAR(40) NOT NULL UNIQUE,
        turma_id INT NOT NULL REFERENCES turmas(id),
        categoria VARCHAR(20) NOT NULL,
        observacoes TEXT NULL,
        usuario_id INT NULL REFERENCES usuarios(id) ON DELETE SET NULL,
        criado_em DATETIME NOT NULL";

    $tables['produtos'] = "
        id $PK,
        lote_id INT NOT NULL REFERENCES lotes_produtos(id) ON DELETE CASCADE,
        turma_id INT NOT NULL REFERENCES turmas(id),
        categoria VARCHAR(20) NOT NULL,
        descricao VARCHAR(160) NOT NULL,
        genero VARCHAR(20) NULL,
        faixa_etaria VARCHAR(20) NULL,
        estado VARCHAR(20) NULL,
        quantidade_inicial INT NOT NULL DEFAULT 0,
        quantidade INT NOT NULL DEFAULT 0,
        validade DATE NULL,
        peso_kg DECIMAL(10,2) NULL,
        usuario_id INT NULL REFERENCES usuarios(id) ON DELETE SET NULL,
        criado_em DATETIME NOT NULL,
        atualizado_em DATETIME NULL";

    $tables['movimentacoes_estoque'] = "
        id $PK,
        produto_id INT NOT NULL REFERENCES produtos(id) ON DELETE CASCADE,
        tipo VARCHAR(10) NOT NULL,
        quantidade INT NOT NULL,
        escola_id INT NULL REFERENCES escolas(id) ON DELETE SET NULL,
        motivo VARCHAR(255) NULL,
        usuario_id INT NULL REFERENCES usuarios(id) ON DELETE SET NULL,
        criado_em DATETIME NOT NULL";

    /* ============ RIFAS (controle consolidado por lote) ============ */
    $tables['lotes_rifas'] = "
        id $PK,
        codigo VARCHAR(40) NOT NULL UNIQUE,
        turma_id INT NOT NULL REFERENCES turmas(id),
        lider_nome VARCHAR(120) NULL,
        recebedor_turma VARCHAR(120) NULL,
        quantidade INT NOT NULL DEFAULT 0,
        numero_inicial INT NULL,
        numero_final INT NULL,
        valor_unitario $MONEY NOT NULL DEFAULT 0,
        data_entrega DATE NULL,
        data_prevista DATE NULL,
        data_prevista_2 DATE NULL,
        status VARCHAR(30) NOT NULL DEFAULT 'disponivel',
        qtd_vendida INT NOT NULL DEFAULT 0,
        qtd_devolvida INT NOT NULL DEFAULT 0,
        qtd_perdida INT NOT NULL DEFAULT 0,
        valor_esperado $MONEY NOT NULL DEFAULT 0,
        valor_entregue $MONEY NOT NULL DEFAULT 0,
        diferenca $MONEY NOT NULL DEFAULT 0,
        resolucao_divergencia VARCHAR(20) NULL,
        data_prestacao DATE NULL,
        prestacao_responsavel VARCHAR(120) NULL,
        conferencia VARCHAR(20) NULL,
        conferido_por INT NULL REFERENCES usuarios(id) ON DELETE SET NULL,
        conferido_em DATETIME NULL,
        observacoes TEXT NULL,
        usuario_entrega_id INT NULL REFERENCES usuarios(id) ON DELETE SET NULL,
        usuario_recebimento_id INT NULL REFERENCES usuarios(id) ON DELETE SET NULL,
        motivo_cancelamento TEXT NULL,
        criado_em DATETIME NOT NULL,
        atualizado_em DATETIME NULL";

    $tables['rifas_devolucoes'] = "
        id $PK,
        lote_id INT NOT NULL REFERENCES lotes_rifas(id) ON DELETE CASCADE,
        quantidade INT NOT NULL,
        numeros VARCHAR(255) NULL,
        data_devolucao DATE NOT NULL,
        devolvido_por VARCHAR(120) NULL,
        usuario_id INT NULL REFERENCES usuarios(id) ON DELETE SET NULL,
        observacoes TEXT NULL,
        divergencia INT NOT NULL DEFAULT 0,
        criado_em DATETIME NOT NULL";

    $tables['rifas_historico'] = "
        id $PK,
        lote_id INT NOT NULL REFERENCES lotes_rifas(id) ON DELETE CASCADE,
        usuario_id INT NULL REFERENCES usuarios(id) ON DELETE SET NULL,
        acao VARCHAR(60) NOT NULL,
        status_anterior VARCHAR(30) NULL,
        status_novo VARCHAR(30) NULL,
        detalhes TEXT NULL,
        criado_em DATETIME NOT NULL";

    /* ============ PATROCÍNIO E FINANCEIRO ============ */
    $tables['patrocinadores'] = "
        id $PK,
        nome VARCHAR(160) NOT NULL,
        documento VARCHAR(40) NULL,
        cpf VARCHAR(14) NULL,
        cnpj VARCHAR(18) NULL,
        contato_nome VARCHAR(120) NULL,
        telefone VARCHAR(40) NULL,
        email VARCHAR(160) NULL,
        localizacao VARCHAR(255) NULL,
        video_url VARCHAR(255) NULL,
        logo VARCHAR(255) NULL,
        destino VARCHAR(10) NOT NULL DEFAULT 'evento',
        turma_id INT NULL REFERENCES turmas(id) ON DELETE SET NULL,
        observacoes TEXT NULL,
        ativo INT NOT NULL DEFAULT 1,
        criado_em DATETIME NOT NULL";

    $tables['patrocinios'] = "
        id $PK,
        patrocinador_id INT NOT NULL REFERENCES patrocinadores(id) ON DELETE CASCADE,
        tipo VARCHAR(20) NOT NULL,
        valor $MONEY NOT NULL DEFAULT 0,
        quantidade INT NOT NULL DEFAULT 0,
        descricao VARCHAR(255) NULL,
        data DATE NOT NULL,
        usuario_id INT NULL REFERENCES usuarios(id) ON DELETE SET NULL,
        criado_em DATETIME NOT NULL";

    $tables['financeiro'] = "
        id $PK,
        tipo VARCHAR(10) NOT NULL,
        categoria VARCHAR(30) NOT NULL,
        descricao VARCHAR(255) NOT NULL,
        evento_tipo VARCHAR(120) NULL,
        valor $MONEY NOT NULL,
        data DATE NOT NULL,
        turma_id INT NULL REFERENCES turmas(id) ON DELETE SET NULL,
        lote_rifa_id INT NULL REFERENCES lotes_rifas(id) ON DELETE SET NULL,
        patrocinio_id INT NULL REFERENCES patrocinios(id) ON DELETE SET NULL,
        premio_grupo VARCHAR(32) NULL,
        rifa_pagamento INT NOT NULL DEFAULT 0,
        observacoes TEXT NULL,
        usuario_id INT NULL REFERENCES usuarios(id) ON DELETE SET NULL,
        criado_em DATETIME NOT NULL";

    /* ============ FAMÍLIAS ============ */
    /* Comunidade atendida: reúne as escolas que destinam cestas às famílias dela. */
    $tables['comunidades'] = "
        id $PK,
        nome VARCHAR(160) NOT NULL,
        observacoes TEXT NULL,
        ativo INT NOT NULL DEFAULT 1,
        criado_em DATETIME NOT NULL";

    $tables['escolas'] = "
        id $PK,
        comunidade_id INT NULL REFERENCES comunidades(id) ON DELETE SET NULL,
        nome VARCHAR(160) NOT NULL,
        endereco VARCHAR(255) NULL,
        contato_nome VARCHAR(120) NULL,
        telefone VARCHAR(40) NULL,
        cestas_destinadas INT NOT NULL DEFAULT 0,
        observacoes TEXT NULL,
        ativo INT NOT NULL DEFAULT 1,
        criado_em DATETIME NOT NULL";

    $tables['familias'] = "
        id $PK,
        escola_id INT NULL REFERENCES escolas(id) ON DELETE SET NULL,
        responsavel_nome VARCHAR(160) NOT NULL,
        responsavel_documento VARCHAR(40) NULL,
        telefone VARCHAR(40) NULL,
        endereco VARCHAR(255) NULL,
        ilha_turma_id INT NULL,
        ilha_seq INT NULL,
        cestas INT NOT NULL DEFAULT 1,
        compareceu INT NOT NULL DEFAULT 0,
        entregue INT NOT NULL DEFAULT 0,
        entregue_em DATETIME NULL,
        observacoes TEXT NULL,
        ativo INT NOT NULL DEFAULT 1,
        usuario_id INT NULL REFERENCES usuarios(id) ON DELETE SET NULL,
        criado_em DATETIME NOT NULL,
        atualizado_em DATETIME NULL";

    $tables['familia_integrantes'] = "
        id $PK,
        familia_id INT NOT NULL REFERENCES familias(id) ON DELETE CASCADE,
        nome VARCHAR(160) NOT NULL,
        parentesco VARCHAR(40) NULL,
        sexo VARCHAR(1) NULL,
        idade INT NULL,
        dependente INT NOT NULL DEFAULT 0,
        observacoes VARCHAR(255) NULL";

    /* Lotes contabilizados no fim da coleta: saldo da turma por categoria, dividido pelo tamanho configurado. */
    $tables['lotes_estoque'] = "
        id $PK,
        codigo VARCHAR(40) NOT NULL UNIQUE,
        turma_id INT NOT NULL REFERENCES turmas(id),
        categoria VARCHAR(20) NOT NULL,
        quantidade INT NOT NULL,
        peso_kg DECIMAL(10,2) NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'na_escola',
        escola_id INT NULL REFERENCES escolas(id) ON DELETE SET NULL,
        destino VARCHAR(255) NULL,
        entregue_em DATETIME NULL,
        entregue_por INT NULL REFERENCES usuarios(id) ON DELETE SET NULL,
        observacoes TEXT NULL,
        usuario_id INT NULL REFERENCES usuarios(id) ON DELETE SET NULL,
        criado_em DATETIME NOT NULL";

    /* ============ PONTUAÇÃO E METAS ============ */
    $tables['pontuacao_regras'] = "
        id $PK,
        nome VARCHAR(120) NOT NULL,
        tipo VARCHAR(40) NOT NULL,
        parametro VARCHAR(40) NULL,
        pontos DECIMAL(10,2) NOT NULL DEFAULT 0,
        descricao VARCHAR(255) NULL,
        ativo INT NOT NULL DEFAULT 1,
        criado_em DATETIME NOT NULL";

    $tables['metas'] = "
        id $PK,
        nome VARCHAR(120) NOT NULL,
        tipo VARCHAR(30) NOT NULL,
        categoria VARCHAR(20) NULL,
        alvo DECIMAL(12,2) NOT NULL DEFAULT 0,
        pontos DECIMAL(10,2) NOT NULL DEFAULT 0,
        ativo INT NOT NULL DEFAULT 1,
        criado_em DATETIME NOT NULL";

    /* Metas do evento (dinheiro, doações, patrocinadores…), com público definido pela direção. */
    $tables['metas_evento'] = "
        id $PK,
        nome VARCHAR(160) NOT NULL,
        tipo VARCHAR(30) NOT NULL,
        categoria VARCHAR(20) NULL,
        turma_id INT NULL REFERENCES turmas(id) ON DELETE SET NULL,
        alvo DECIMAL(14,2) NOT NULL DEFAULT 0,
        valor_manual DECIMAL(14,2) NOT NULL DEFAULT 0,
        publico VARCHAR(10) NOT NULL DEFAULT 'todos',
        publico_perfis TEXT NULL,
        publico_turmas TEXT NULL,
        ativo INT NOT NULL DEFAULT 1,
        atingida_em DATETIME NULL,
        usuario_id INT NULL REFERENCES usuarios(id) ON DELETE SET NULL,
        criado_em DATETIME NOT NULL";

    $tables['notificacoes'] = "
        id $PK,
        meta_id INT NULL REFERENCES metas_evento(id) ON DELETE CASCADE,
        titulo VARCHAR(160) NOT NULL,
        mensagem VARCHAR(255) NULL,
        criado_em DATETIME NOT NULL";

    $tables['notificacoes_lidas'] = "
        id $PK,
        notificacao_id INT NOT NULL REFERENCES notificacoes(id) ON DELETE CASCADE,
        usuario_id INT NOT NULL REFERENCES usuarios(id) ON DELETE CASCADE";

    $tables['pontuacao_ajustes'] = "
        id $PK,
        turma_id INT NOT NULL REFERENCES turmas(id) ON DELETE CASCADE,
        pontos DECIMAL(10,2) NOT NULL,
        motivo VARCHAR(255) NOT NULL,
        usuario_id INT NULL REFERENCES usuarios(id) ON DELETE SET NULL,
        criado_em DATETIME NOT NULL";

    $tables['pontuacao_historico'] = "
        id $PK,
        turma_id INT NOT NULL REFERENCES turmas(id) ON DELETE CASCADE,
        data DATE NOT NULL,
        pontos DECIMAL(12,2) NOT NULL DEFAULT 0";

    $sql = [];
    foreach ($tables as $name => $cols) {
        if ($mysql) {
            // O MySQL ignora REFERENCES escrito na própria coluna: converte em FOREIGN KEY de tabela.
            $fks = [];
            $cols = preg_replace_callback(
                '/^(\s*(\w+)\s.*?)\s+REFERENCES\s+(\w+)\((\w+)\)((?:\s+ON\s+DELETE\s+(?:CASCADE|SET NULL))?)/m',
                function (array $m) use (&$fks): string {
                    $fks[] = "FOREIGN KEY ({$m[2]}) REFERENCES {$m[3]}({$m[4]}){$m[5]}";
                    return $m[1];
                },
                $cols
            );
            if ($fks) $cols .= ",\n        " . implode(",\n        ", $fks);
        }
        $sql[] = "CREATE TABLE IF NOT EXISTS $name ($cols\n)$END";
    }

    $indexes = [
        'idx_usuarios_turma'   => 'usuarios(turma_id)',
        'idx_perm_usuario'     => 'permissoes(usuario_id)',
        'idx_produtos_turma'   => 'produtos(turma_id)',
        'idx_produtos_cat'     => 'produtos(categoria)',
        'idx_produtos_val'     => 'produtos(validade)',
        'idx_produtos_lote'    => 'produtos(lote_id)',
        'idx_mov_produto'      => 'movimentacoes_estoque(produto_id)',
        'idx_mov_escola'       => 'movimentacoes_estoque(escola_id)',
        'idx_rifas_turma'      => 'lotes_rifas(turma_id)',
        'idx_rifas_status'     => 'lotes_rifas(status)',
        'idx_rhist_lote'       => 'rifas_historico(lote_id)',
        'idx_fin_data'         => 'financeiro(data)',
        'idx_fam_escola'       => 'familias(escola_id)',
        'idx_escola_comun'     => 'escolas(comunidade_id)',
        'idx_usu_turmas'       => 'usuario_turmas(usuario_id)',
        'idx_notif_lidas'      => 'notificacoes_lidas(usuario_id, notificacao_id)',
        'idx_lotes_est_turma'  => 'lotes_estoque(turma_id, categoria)',
        'idx_audit_data'       => 'auditoria(criado_em)',
        'idx_login_tent'       => 'login_tentativas(ip, criado_em)',
        'idx_ponthist'         => 'pontuacao_historico(data, turma_id)',
    ];
    foreach ($indexes as $name => $def) {
        $sql[] = $mysql
            ? "CREATE INDEX $name ON $def"
            : "CREATE INDEX IF NOT EXISTS $name ON $def";
    }
    return $sql;
}
