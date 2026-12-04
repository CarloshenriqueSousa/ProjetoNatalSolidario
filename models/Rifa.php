<?php
/**
 * Rifas — controle consolidado por LOTE entregue à turma.
 * Não existe controle individual por número de rifa ou por aluno.
 */
class Rifa
{
    public const STATUS = [
        'disponivel'           => ['Disponível', 'neutral', 'Lote disponível para ser entregue.'],
        'entregue'             => ['Entregue à turma', 'info', 'Lote entregue ao líder da turma.'],
        'em_andamento'         => ['Em andamento', 'primary', 'Turma está vendendo ou regularizando um déficit financeiro até a segunda data.'],
        'aguardando_prestacao' => ['Aguardando prestação de contas', 'warning', 'Período de vendas encerrado ou data de prestação atingida.'],
        'prestacao_realizada'  => ['Prestação realizada', 'teal', 'Líder informou os resultados do lote.'],
        'com_divergencia'      => ['Com divergência', 'danger', 'Diferenças entre valores/quantidades informados e esperados.'],
        'em_atraso'            => ['Em atraso', 'danger', 'Prestação de contas não realizada dentro da data estabelecida.'],
        'finalizado'           => ['Finalizado', 'success', 'Prestação conferida e lote encerrado.'],
        'cancelado'            => ['Cancelado', 'muted', 'Lote cancelado pelo responsável.'],
    ];

    public const CONFERENCIA = [
        'aprovada'   => ['Aprovada', 'success'],
        'pendente'   => ['Pendente', 'warning'],
        'divergencia'=> ['Com divergência', 'danger'],
        'rejeitada'  => ['Rejeitada', 'danger'],
    ];

    /** Status que ainda permitem registrar ou refazer a prestação de contas. */
    public const ABERTOS = ['entregue', 'em_andamento', 'aguardando_prestacao', 'em_atraso'];

    public static function statusBadge(string $s): string
    {
        [$label, $tone] = self::STATUS[$s] ?? [$s, 'neutral'];
        return badge($label, $tone);
    }

    public static function find(int $id): ?array
    {
        return Database::one(
            'SELECT r.*, t.nome AS turma_nome, ue.nome AS entregador_nome, ur.nome AS recebedor_nome, uc.nome AS conferente_nome
             FROM lotes_rifas r
             JOIN turmas t ON t.id = r.turma_id
             LEFT JOIN usuarios ue ON ue.id = r.usuario_entrega_id
             LEFT JOIN usuarios ur ON ur.id = r.usuario_recebimento_id
             LEFT JOIN usuarios uc ON uc.id = r.conferido_por
             WHERE r.id = :id',
            [':id' => $id]
        );
    }

    public static function list(array $f = []): array
    {
        $where = ['1=1'];
        $p = [];
        if (!empty($f['turma_id'])) { $where[] = 'r.turma_id = :t'; $p[':t'] = $f['turma_id']; }
        if (!empty($f['status']))   { $where[] = 'r.status = :s';   $p[':s'] = $f['status']; }
        if (!empty($f['q'])) {
            $where[] = '(r.codigo LIKE :q OR t.nome LIKE :q OR r.lider_nome LIKE :q)';
            $p[':q'] = '%' . $f['q'] . '%';
        }
        return Database::all(
            'SELECT r.*, t.nome AS turma_nome FROM lotes_rifas r JOIN turmas t ON t.id = r.turma_id
             WHERE ' . implode(' AND ', $where) . ' ORDER BY r.id DESC',
            $p
        );
    }

    public static function nextCodigo(): string
    {
        $n = (int) Database::value('SELECT COUNT(*) FROM lotes_rifas') + 1;
        do {
            $code = 'RF-' . Settings::get('evento_ano', date('Y')) . '-' . str_pad((string) $n, 4, '0', STR_PAD_LEFT);
            $n++;
        } while (Database::value('SELECT COUNT(*) FROM lotes_rifas WHERE codigo = :c', [':c' => $code]));
        return $code;
    }

    /**
     * Cálculo automático da prestação de contas.
     * Valor esperado = (vendidas + perdidas*) × valor unitário   (*perdidas devem ser pagas, se configurado)
     */
    public static function calcular(array $lote, int $vendidas, int $devolvidas, int $perdidas, $entregue): array
    {
        $qtd = (int) $lote['quantidade'];
        $unitCents = Financeiro::toCents($lote['valor_unitario']);
        $cobrarPerdidas = Settings::get('rifa_perdida_cobrar', '1') === '1';
        $pendentes = $qtd - $vendidas - $devolvidas - $perdidas;
        $esperadoCents = ($vendidas + ($cobrarPerdidas ? $perdidas : 0)) * $unitCents;
        $diferencaCents = Financeiro::toCents($entregue) - $esperadoCents;
        return [
            'pendentes'  => $pendentes,
            'esperado'   => Financeiro::fromCents($esperadoCents),
            'diferenca'  => Financeiro::fromCents($diferencaCents),
            'divergente' => $pendentes !== 0 || $diferencaCents !== 0,
            'percentual' => $qtd > 0 ? round($vendidas / $qtd * 100, 1) : 0,
        ];
    }

    public static function statusPrestacao(array $lote, array $calculo, ?string $hoje = null): string
    {
        if (!$calculo['divergente']) return 'prestacao_realizada';
        $hoje = $hoje ?? today();
        $deficit = Financeiro::toCents($calculo['diferenca']) < 0;
        $dentroDoPrazo = !empty($lote['data_prevista_2']) && $lote['data_prevista_2'] >= $hoje;
        return $calculo['pendentes'] === 0 && $deficit && $dentroDoPrazo ? 'em_andamento' : 'com_divergencia';
    }

    public static function historico(int $loteId, string $acao, ?string $de, ?string $para, string $detalhes = ''): void
    {
        Database::insert('rifas_historico', [
            'lote_id'         => $loteId,
            'usuario_id'      => Auth::id(),
            'acao'            => $acao,
            'status_anterior' => $de,
            'status_novo'     => $para,
            'detalhes'        => $detalhes,
            'criado_em'       => now(),
        ]);
    }

    public static function mudarStatus(array $lote, string $novo, string $acao, string $detalhes = ''): void
    {
        if ($lote['status'] === $novo) return;
        Database::update('lotes_rifas', (int) $lote['id'], ['status' => $novo, 'atualizado_em' => now()]);
        self::historico((int) $lote['id'], $acao, $lote['status'], $novo, $detalhes);
    }

    /**
     * Atualização automática de status por data:
     *  - data prevista atingida  -> Aguardando prestação de contas
     *  - data prevista ultrapassada sem prestação -> Em atraso
     */
    public static function sincronizarStatus(): void
    {
        $hoje = today();
        $lotes = Database::all(
            "SELECT * FROM lotes_rifas
             WHERE status IN ('entregue','em_andamento','aguardando_prestacao')
               AND data_prestacao IS NULL AND data_prevista IS NOT NULL AND data_prevista <= :h",
            [':h' => $hoje]
        );
        foreach ($lotes as $l) {
            $novo = $l['data_prevista'] < $hoje ? 'em_atraso' : 'aguardando_prestacao';
            if ($novo !== $l['status']) {
                Database::update('lotes_rifas', (int) $l['id'], ['status' => $novo, 'atualizado_em' => now()]);
                Database::insert('rifas_historico', [
                    'lote_id' => $l['id'], 'usuario_id' => null, 'acao' => 'Atualização automática',
                    'status_anterior' => $l['status'], 'status_novo' => $novo,
                    'detalhes' => $novo === 'em_atraso' ? 'Data de prestação ultrapassada.' : 'Data de prestação atingida.',
                    'criado_em' => now(),
                ]);
            }
        }
        $regularizacoesVencidas = Database::all(
            "SELECT * FROM lotes_rifas
             WHERE status = 'em_andamento' AND data_prestacao IS NOT NULL
               AND (data_prevista_2 IS NULL OR data_prevista_2 < :h)",
            [':h' => $hoje]
        );
        foreach ($regularizacoesVencidas as $l) {
            $novo = 'com_divergencia';
            Database::update('lotes_rifas', (int) $l['id'], ['status' => $novo, 'atualizado_em' => now()]);
            Database::insert('rifas_historico', [
                'lote_id' => $l['id'], 'usuario_id' => null, 'acao' => 'Prazo de regularização expirado',
                'status_anterior' => $l['status'], 'status_novo' => $novo,
                'detalhes' => $l['data_prevista_2']
                    ? 'A pendência financeira não foi regularizada até ' . br_date($l['data_prevista_2']) . '.'
                    : 'O lote voltou para correção sem prazo adicional de regularização.',
                'criado_em' => now(),
            ]);
        }
    }

    public static function devolucoes(int $loteId): array
    {
        return Database::all(
            'SELECT d.*, u.nome AS recebedor FROM rifas_devolucoes d LEFT JOIN usuarios u ON u.id = d.usuario_id
             WHERE d.lote_id = :l ORDER BY d.data_devolucao DESC, d.id DESC',
            [':l' => $loteId]
        );
    }

    public static function historicoLote(int $loteId): array
    {
        return Database::all(
            'SELECT h.*, u.nome AS usuario_nome FROM rifas_historico h LEFT JOIN usuarios u ON u.id = h.usuario_id
             WHERE h.lote_id = :l ORDER BY h.id DESC',
            [':l' => $loteId]
        );
    }

    /** Valor ainda pendente de recebimento de um lote. */
    public static function valorPendente(array $l): string
    {
        if ($l['status'] === 'cancelado' || ($l['resolucao_divergencia'] ?? null) === 'perdoada') return '0.00';
        if ($l['status'] === 'disponivel' || (in_array($l['status'], self::ABERTOS, true) && empty($l['data_prestacao']))) {
            return '0.00'; // ainda não há base de cálculo (vendas não informadas)
        }
        return Financeiro::fromCents(max(0, Financeiro::toCents($l['valor_esperado']) - Financeiro::toCents($l['valor_entregue'])));
    }

    /** Lançamento financeiro do valor recebido do lote (cria ou atualiza). */
    public static function sincronizarFinanceiro(array $lote): void
    {
        $valorCents = Financeiro::toCents($lote['valor_entregue']);
        $existing = Database::one('SELECT id FROM financeiro WHERE lote_rifa_id = :l AND categoria = :c', [':l' => $lote['id'], ':c' => 'rifas']);
        if ($lote['status'] === 'cancelado' || $valorCents <= 0) {
            if ($existing) Database::run('DELETE FROM financeiro WHERE id = :id', [':id' => $existing['id']]);
            return;
        }
        $data = [
            'tipo'         => 'entrada',
            'categoria'    => 'rifas',
            'descricao'    => 'Prestação de contas — lote ' . $lote['codigo'],
            'valor'        => Financeiro::fromCents($valorCents),
            'data'         => $lote['data_prestacao'] ?: today(),
            'turma_id'     => $lote['turma_id'],
            'lote_rifa_id' => $lote['id'],
        ];
        if ($existing) {
            Database::update('financeiro', (int) $existing['id'], $data);
        } else {
            $data['usuario_id'] = Auth::id();
            $data['criado_em'] = now();
            Database::insert('financeiro', $data);
        }
    }

    /** Resumo consolidado por turma (usado em ranking, financeiro e relatórios). */
    public static function resumoPorTurma(): array
    {
        $rows = Database::all(
            "SELECT t.id AS turma_id, t.nome AS turma_nome,
                    COUNT(r.id) AS lotes,
                    COALESCE(SUM(r.quantidade),0) AS entregues,
                    COALESCE(SUM(r.qtd_vendida),0) AS vendidas,
                    COALESCE(SUM(r.qtd_devolvida),0) AS devolvidas,
                    COALESCE(SUM(r.qtd_perdida),0) AS perdidas,
                    COALESCE(SUM(CASE WHEN r.status IN ('aguardando_prestacao','em_atraso') THEN 1 ELSE 0 END),0) AS pendentes_prestacao,
                    COALESCE(SUM(CASE WHEN r.status = 'em_atraso' THEN 1 ELSE 0 END),0) AS atrasados,
                    COALESCE(SUM(CASE WHEN r.data_prestacao IS NOT NULL AND r.data_prestacao <= r.data_prevista THEN 1 ELSE 0 END),0) AS no_prazo,
                    COALESCE(SUM(CASE WHEN r.data_prestacao IS NOT NULL AND r.data_prestacao > r.data_prevista THEN 1 ELSE 0 END),0) AS fora_prazo
             FROM turmas t
             LEFT JOIN lotes_rifas r ON r.turma_id = t.id AND r.status NOT IN ('cancelado','disponivel')
             WHERE t.ativo = 1
             GROUP BY t.id, t.nome
             ORDER BY t.nome"
        );
        $valoresPorTurma = [];
        foreach (Database::all(
            "SELECT turma_id, valor_esperado, valor_entregue, resolucao_divergencia FROM lotes_rifas
             WHERE status NOT IN ('cancelado','disponivel')"
        ) as $lote) {
            $id = (int) $lote['turma_id'];
            $valoresPorTurma[$id] ??= ['esperado' => 0, 'arrecadado' => 0, 'perdoado' => 0];
            $valoresPorTurma[$id]['esperado'] += Financeiro::toCents($lote['valor_esperado']);
            $valoresPorTurma[$id]['arrecadado'] += Financeiro::toCents($lote['valor_entregue']);
            if ($lote['resolucao_divergencia'] === 'perdoada') {
                $valoresPorTurma[$id]['perdoado'] += max(0, Financeiro::toCents($lote['valor_esperado']) - Financeiro::toCents($lote['valor_entregue']));
            }
        }
        foreach ($rows as &$r) {
            $r['percentual'] = $r['entregues'] > 0 ? round($r['vendidas'] / $r['entregues'] * 100, 1) : 0;
            $valores = $valoresPorTurma[(int) $r['turma_id']] ?? ['esperado' => 0, 'arrecadado' => 0, 'perdoado' => 0];
            $r['esperado'] = Financeiro::fromCents($valores['esperado']);
            $r['arrecadado'] = Financeiro::fromCents($valores['arrecadado']);
            $r['pendente_valor'] = Financeiro::fromCents(max(0, $valores['esperado'] - $valores['arrecadado'] - $valores['perdoado']));
            $r['em_aberto'] = (int) $r['entregues'] - (int) $r['vendidas'] - (int) $r['devolvidas'] - (int) $r['perdidas'];
        }
        unset($r);
        return $rows;
    }

    /** Pendências e alertas para o painel do administrador. */
    public static function pendencias(): array
    {
        $hoje = today();
        $tolerancia = Settings::int('rifa_prazo_pagamento_dias');
        $prestacao = Database::all(
            "SELECT r.*, t.nome AS turma_nome FROM lotes_rifas r JOIN turmas t ON t.id = r.turma_id
             WHERE r.status IN ('aguardando_prestacao','em_atraso') ORDER BY r.data_prevista"
        );
        $pagamentos = [];
        foreach (Database::all(
            "SELECT r.*, t.nome AS turma_nome FROM lotes_rifas r JOIN turmas t ON t.id = r.turma_id
             WHERE (r.status IN ('prestacao_realizada','com_divergencia')
                    OR (r.status = 'em_andamento' AND r.data_prestacao IS NOT NULL))
               AND r.valor_entregue < r.valor_esperado"
        ) as $l) {
            $limite = $l['status'] === 'em_andamento' && $l['data_prevista_2']
                ? $l['data_prevista_2']
                : date('Y-m-d', strtotime(($l['data_prestacao'] ?: $l['data_prevista'] ?: $hoje) . " +$tolerancia days"));
            $l['limite_pagamento'] = $limite;
            $l['atrasado'] = $limite < $hoje;
            $pagamentos[] = $l;
        }
        $divergencias = Database::all(
            "SELECT d.*, r.codigo, t.nome AS turma_nome FROM rifas_devolucoes d
             JOIN lotes_rifas r ON r.id = d.lote_id JOIN turmas t ON t.id = r.turma_id
             WHERE d.divergencia = 1 ORDER BY d.id DESC LIMIT 20"
        );
        $naoDevolvidas = Database::all(
            "SELECT r.id, r.codigo, t.nome AS turma_nome, r.quantidade, r.qtd_devolvida, r.qtd_vendida, r.qtd_perdida, r.status, r.data_prevista
             FROM lotes_rifas r JOIN turmas t ON t.id = r.turma_id
             WHERE r.status NOT IN ('cancelado','disponivel','finalizado')
               AND (r.quantidade - r.qtd_vendida - r.qtd_devolvida - r.qtd_perdida) > 0
             ORDER BY r.data_prevista"
        );
        $conferir = Database::all(
            "SELECT r.*, t.nome AS turma_nome FROM lotes_rifas r JOIN turmas t ON t.id = r.turma_id
             WHERE r.status IN ('prestacao_realizada','com_divergencia') AND (r.conferencia IS NULL OR r.conferencia = 'pendente')
             ORDER BY r.data_prestacao"
        );
        $historico = Database::all(
            "SELECT h.*, r.codigo, t.nome AS turma_nome, u.nome AS usuario_nome FROM rifas_historico h
             JOIN lotes_rifas r ON r.id = h.lote_id JOIN turmas t ON t.id = r.turma_id
             LEFT JOIN usuarios u ON u.id = h.usuario_id
             WHERE h.status_novo IN ('em_atraso','com_divergencia','finalizado') OR h.acao LIKE 'Pagamento%'
             ORDER BY h.id DESC LIMIT 30"
        );
        return compact('prestacao', 'pagamentos', 'divergencias', 'naoDevolvidas', 'conferir', 'historico');
    }

    public static function totais(?int $turmaId = null): array
    {
        $w = "status NOT IN ('cancelado','disponivel')";
        $p = [];
        if ($turmaId) { $w .= ' AND turma_id = :t'; $p[':t'] = $turmaId; }
        $r = Database::one(
            "SELECT COUNT(*) AS lotes, COALESCE(SUM(quantidade),0) AS entregues, COALESCE(SUM(qtd_vendida),0) AS vendidas,
                    COALESCE(SUM(qtd_devolvida),0) AS devolvidas, COALESCE(SUM(qtd_perdida),0) AS perdidas,
                    COALESCE(SUM(CASE WHEN status IN ('aguardando_prestacao','em_atraso') THEN 1 ELSE 0 END),0) AS aguardando,
                    COALESCE(SUM(CASE WHEN status = 'em_atraso' THEN 1 ELSE 0 END),0) AS atrasados,
                    COALESCE(SUM(CASE WHEN status = 'com_divergencia' THEN 1 ELSE 0 END),0) AS divergentes
             FROM lotes_rifas WHERE $w",
            $p
        );
        $esperadoCents = $arrecadadoCents = 0;
        $perdoadoCents = 0;
        foreach (Database::all("SELECT valor_esperado, valor_entregue, resolucao_divergencia FROM lotes_rifas WHERE $w", $p) as $lote) {
            $esperadoCents += Financeiro::toCents($lote['valor_esperado']);
            $arrecadadoCents += Financeiro::toCents($lote['valor_entregue']);
            if ($lote['resolucao_divergencia'] === 'perdoada') {
                $perdoadoCents += max(0, Financeiro::toCents($lote['valor_esperado']) - Financeiro::toCents($lote['valor_entregue']));
            }
        }
        $r['esperado'] = Financeiro::fromCents($esperadoCents);
        $r['arrecadado'] = Financeiro::fromCents($arrecadadoCents);
        $r['pendente'] = Financeiro::fromCents(max(0, $esperadoCents - $arrecadadoCents - $perdoadoCents));
        $r['percentual'] = $r['entregues'] > 0 ? round($r['vendidas'] / $r['entregues'] * 100, 1) : 0;
        $r['disponiveis'] = (int) Database::value("SELECT COUNT(*) FROM lotes_rifas WHERE status = 'disponivel'" . ($turmaId ? ' AND turma_id = :t' : ''), $p);
        return $r;
    }
}
