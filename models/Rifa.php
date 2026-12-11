<?php
/**
 * Rifas — controle consolidado por LOTE entregue à turma.
 * Não existe controle individual por número de rifa ou por aluno.
 */
class Rifa
{
    /** Fluxo: Entregar → Acertar contas → Encerrado. Atraso e pendência são alertas desse fluxo. */
    public const STATUS = [
        'disponivel' => ['Não entregue', 'neutral', 'Lote cadastrado, ainda não entregue à turma.'],
        'com_turma'  => ['Com a turma', 'info', 'A turma está vendendo e o prazo ainda não venceu.'],
        'atrasado'   => ['Atrasado', 'danger', 'O prazo venceu e a turma ainda não acertou as contas.'],
        'pendente'   => ['Com pendência', 'warning', 'A turma acertou, mas falta dinheiro ou faltam rifas.'],
        'encerrado'  => ['Encerrado', 'success', 'Contas acertadas. Nada mais a fazer.'],
        'cancelado'  => ['Cancelado', 'muted', 'Lote cancelado pelo responsável.'],
    ];

    /** Status em que o acerto de contas pode ser feito (ou refeito). */
    public const ABERTOS = ['com_turma', 'atrasado', 'pendente'];

    /** Status do fluxo antigo (9 etapas), convertidos automaticamente por migrarStatusAntigos(). */
    private const ANTIGOS = ['entregue', 'em_andamento', 'aguardando_prestacao', 'em_atraso', 'prestacao_realizada', 'com_divergencia', 'finalizado'];

    public static function statusBadge(string $s): string
    {
        [$label, $tone] = self::STATUS[$s] ?? [ucfirst(str_replace('_', ' ', $s)), 'neutral']; // status antigos no histórico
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

    /** Valida os dados de um acerto de contas (tela individual ou geral). Retorna as mensagens de erro. */
    public static function validarAcerto(array $l, array $d): array
    {
        $errors = [];
        foreach (['qtd_vendida' => 'Vendidas', 'qtd_devolvida' => 'Devolvidas', 'qtd_perdida' => 'Perdidas'] as $k => $rotulo) {
            $v = (string) ($d[$k] ?? '');
            if ($v !== '' && !ctype_digit($v)) $errors[] = "\"$rotulo\" deve ser um número inteiro e não negativo.";
        }
        $v = (int) ($d['qtd_vendida'] ?? 0);
        $dv = (int) ($d['qtd_devolvida'] ?? 0);
        $p = (int) ($d['qtd_perdida'] ?? 0);
        $entCents = parse_money_cents((string) ($d['valor_entregue'] ?? ''));
        if ($entCents === null || abs($entCents) > 999999999999) $errors[] = 'Informe um valor válido de até R$ 9.999.999.999,99.';
        elseif ($entCents < 0) $errors[] = 'Os valores não podem ser negativos.';
        if ($v + $dv + $p > (int) $l['quantidade']) $errors[] = 'Vendidas + devolvidas + perdidas ultrapassam as ' . $l['quantidade'] . ' rifas do lote.';
        if (trim((string) ($d['prestacao_responsavel'] ?? '')) === '') $errors[] = 'Informe quem da turma está acertando as contas.';
        $minimoCents = Financeiro::toCents(Settings::get('rifa_valor_minimo', '0'));
        if ($entCents !== null && $entCents > 0 && $entCents < $minimoCents) $errors[] = 'Valor abaixo do mínimo configurado (' . money(Settings::get('rifa_valor_minimo', '0')) . ').';
        return $errors;
    }

    /**
     * Grava um acerto já validado. Deve ser chamado dentro de Database::transaction().
     * Sem a segunda prestação de contas (Configurações), o lote divergente encerra na hora com a diferença registrada.
     * Retorna [status novo, resumo, encerrado sem segunda prestação?].
     */
    public static function registrarAcerto(array $l, array $d): array
    {
        $v = (int) ($d['qtd_vendida'] ?? 0);
        $dv = (int) ($d['qtd_devolvida'] ?? 0);
        $p = (int) ($d['qtd_perdida'] ?? 0);
        $ent = money_from_cents((int) parse_money_cents((string) $d['valor_entregue']));
        $resp = trim((string) $d['prestacao_responsavel']);
        $obs = trim((string) ($d['observacoes'] ?? ''));
        $calc = self::calcular($l, $v, $dv, $p, $ent);
        $novo = self::statusAcerto($calc);
        $resumo = self::resumoAcerto($calc);
        $fechado = $novo === 'pendente' && Settings::get('rifa_segunda_prestacao', '0') !== '1';
        $resolucao = null;
        if ($fechado) {
            $novo = 'encerrado';
            $resolucao = Financeiro::toCents($calc['diferenca']) < 0 ? 'perdoada' : 'ressalvada';
        }
        Database::update('lotes_rifas', (int) $l['id'], [
            'qtd_vendida' => $v, 'qtd_devolvida' => $dv, 'qtd_perdida' => $p,
            'valor_esperado' => $calc['esperado'], 'valor_entregue' => $ent, 'diferenca' => $calc['diferenca'],
            'data_prestacao' => $l['data_prestacao'] ?: today(), // a primeira data conta para a pontuação de prazo
            'prestacao_responsavel' => $resp, 'usuario_recebimento_id' => Auth::id(),
            'status' => $novo, 'resolucao_divergencia' => $resolucao,
            'conferido_por' => $novo === 'encerrado' ? Auth::id() : null, 'conferido_em' => $novo === 'encerrado' ? now() : null,
            'observacoes' => trim(($l['observacoes'] ? $l['observacoes'] . "\n" : '') . $obs) ?: null,
            'atualizado_em' => now(),
        ]);
        self::historico((int) $l['id'], $fechado ? 'Acerto de contas (sem segunda prestação)' : 'Acerto de contas', $l['status'], $novo, sprintf(
            '%s · vendidas %d, devolvidas %d, perdidas %d · esperado %s, recebido %s · por %s%s',
            $resumo, $v, $dv, $p, money($calc['esperado']), money($ent), $resp, $obs !== '' ? ' · ' . $obs : ''
        ));
        self::sincronizarFinanceiro(Database::one('SELECT * FROM lotes_rifas WHERE id = :id', [':id' => $l['id']]));
        Audit::log('rifas', 'acerto_contas', (int) $l['id'], $l['codigo'] . ' · ' . money($ent) . ' · ' . $resumo);
        return [$novo, $resumo, $fechado];
    }

    /** Depois do acerto: tudo bate → encerrado; senão fica com pendência. */
    public static function statusAcerto(array $calculo): string
    {
        return $calculo['divergente'] ? 'pendente' : 'encerrado';
    }

    /** Frase curta do acerto: "Tudo certo" ou "Faltam R$ 40,00 · 8 rifa(s) sem destino". */
    public static function resumoAcerto(array $calculo): string
    {
        $dif = Financeiro::toCents($calculo['diferenca']);
        $partes = [];
        if ($dif < 0) $partes[] = 'Faltam ' . money(money_from_cents(-$dif));
        if ($dif > 0) $partes[] = 'Sobram ' . money(money_from_cents($dif));
        if ($calculo['pendentes'] > 0) $partes[] = $calculo['pendentes'] . ' rifa(s) sem destino';
        if ($calculo['pendentes'] < 0) $partes[] = 'quantidades acima do lote';
        return $partes ? implode(' · ', $partes) : 'Tudo certo';
    }

    public static function calcularLote(array $l): array
    {
        return self::calcular($l, (int) $l['qtd_vendida'], (int) $l['qtd_devolvida'], (int) $l['qtd_perdida'], $l['valor_entregue']);
    }

    /** Próxima ação de quem está logado: [rótulo, rota, ícone] ou null. */
    public static function proximoPasso(array $l): ?array
    {
        if (Auth::isScoped()) return null;
        return match ($l['status']) {
            'disponivel' => Auth::canHandleRifas('entregar') ? ['Entregar à turma', 'rifas/ver', 'truck'] : null,
            'com_turma', 'atrasado' => Auth::canHandleRifas('receber') ? ['Acertar contas', 'rifas/acerto', 'receipt'] : null,
            'pendente' => Auth::canHandleRifas('receber') ? ['Lançar o que falta', 'rifas/acerto', 'dollar'] : null, // só existe com a segunda prestação ligada
            default => null,
        };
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

    /** Prazo vencido sem acerto → Atrasado; prazo prorrogado → volta para Com a turma. */
    public static function sincronizarStatus(): void
    {
        $hoje = today();
        $mudancas = [
            ['com_turma', 'atrasado', 'data_prevista < :h', 'Prazo vencido sem acerto de contas.'],
            ['atrasado', 'com_turma', 'data_prevista >= :h', 'Prazo prorrogado.'],
        ];
        foreach ($mudancas as [$de, $para, $cond, $detalhe]) {
            foreach (Database::all("SELECT id FROM lotes_rifas WHERE status = :s AND data_prevista IS NOT NULL AND $cond", [':s' => $de, ':h' => $hoje]) as $l) {
                Database::update('lotes_rifas', (int) $l['id'], ['status' => $para, 'atualizado_em' => now()]);
                Database::insert('rifas_historico', [
                    'lote_id' => $l['id'], 'usuario_id' => null, 'acao' => 'Atualização automática',
                    'status_anterior' => $de, 'status_novo' => $para, 'detalhes' => $detalhe, 'criado_em' => now(),
                ]);
            }
        }
    }

    /** Converte lotes do fluxo antigo de 9 status para o fluxo simplificado, sem perder dados. */
    public static function migrarStatusAntigos(): void
    {
        $ph = implode(',', array_map(fn($s) => "'$s'", self::ANTIGOS));
        foreach (Database::all("SELECT * FROM lotes_rifas WHERE status IN ($ph)") as $l) {
            if ($l['status'] === 'finalizado') $novo = 'encerrado';
            elseif ($l['data_prestacao']) $novo = self::statusAcerto(self::calcularLote($l));
            else $novo = $l['data_prevista'] && $l['data_prevista'] < today() ? 'atrasado' : 'com_turma';
            Database::update('lotes_rifas', (int) $l['id'], ['status' => $novo]);
            Database::insert('rifas_historico', [
                'lote_id' => $l['id'], 'usuario_id' => null, 'acao' => 'Fluxo de rifas simplificado',
                'status_anterior' => $l['status'], 'status_novo' => $novo, 'detalhes' => 'Situação convertida para o novo fluxo.', 'criado_em' => now(),
            ]);
        }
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
        if (empty($l['data_prestacao'])) return '0.00'; // sem acerto ainda não há vendas informadas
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
                    COALESCE(SUM(CASE WHEN r.status = 'atrasado' THEN 1 ELSE 0 END),0) AS atrasados,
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

    /** Lotes que precisam de alguma ação: atrasados primeiro, depois os com pendência. */
    public static function atencao(?int $turmaId = null): array
    {
        $p = $turmaId ? [':t' => $turmaId] : [];
        return Database::all(
            "SELECT r.*, t.nome AS turma_nome FROM lotes_rifas r JOIN turmas t ON t.id = r.turma_id
             WHERE r.status IN ('atrasado','pendente')" . ($turmaId ? ' AND r.turma_id = :t' : '') . "
             ORDER BY CASE r.status WHEN 'atrasado' THEN 0 ELSE 1 END, r.data_prevista",
            $p
        );
    }

    public static function totais(?int $turmaId = null): array
    {
        $w = "status NOT IN ('cancelado','disponivel')";
        $p = [];
        if ($turmaId) { $w .= ' AND turma_id = :t'; $p[':t'] = $turmaId; }
        $r = Database::one(
            "SELECT COUNT(*) AS lotes, COALESCE(SUM(quantidade),0) AS entregues, COALESCE(SUM(qtd_vendida),0) AS vendidas,
                    COALESCE(SUM(qtd_devolvida),0) AS devolvidas, COALESCE(SUM(qtd_perdida),0) AS perdidas,
                    COALESCE(SUM(CASE WHEN status IN ('com_turma','atrasado') THEN 1 ELSE 0 END),0) AS com_turma,
                    COALESCE(SUM(CASE WHEN status = 'atrasado' THEN 1 ELSE 0 END),0) AS atrasados,
                    COALESCE(SUM(CASE WHEN status = 'pendente' THEN 1 ELSE 0 END),0) AS pendentes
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
