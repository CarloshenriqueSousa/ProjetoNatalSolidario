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

    /** Status em que o acerto de contas pode ser feito (ou refeito, em "pendente", com a segunda prestação ligada). */
    public const ABERTOS = ['com_turma', 'atrasado', 'pendente'];

    /** O acerto pode ser feito agora? O refazer de um lote com pendência depende da segunda prestação de contas. */
    public static function podeAcertar(array $l): bool
    {
        if ($l['status'] === 'pendente') return Settings::get('rifa_segunda_prestacao', '0') === '1';
        return in_array($l['status'], self::ABERTOS, true);
    }

    /** Divide um valor recebido entre a turma (percentual configurado, padrão 70%) e a escola. Retorna [turma, escola] em centavos. */
    public static function divisao(int $cents): array
    {
        $turma = intdiv($cents * max(0, min(100, Settings::int('rifa_percentual_turma'))), 100);
        return [$turma, $cents - $turma]; // o centavo do arredondamento fica com a escola
    }

    public static function percentualTurma(): int
    {
        return max(0, min(100, Settings::int('rifa_percentual_turma')));
    }

    /** Valor que a turma ainda deve do lote, em centavos (0 quando perdoado, cancelado ou sem acerto). */
    public static function faltaCents(array $l): int
    {
        return Financeiro::toCents(self::valorPendente($l));
    }

    /**
     * Situação depois de um acerto ou pagamento. Falta de dinheiro nunca é perdoada sozinha: o lote fica
     * "Com pendência" até a organização registrar o pagamento (ou o diretor encerrar). Outras diferenças
     * (rifas sem destino, sobra) só deixam pendência com a segunda prestação de contas ligada.
     * Retorna [status, resolucao_divergencia].
     */
    public static function situacao(array $calc): array
    {
        if (Financeiro::toCents($calc['diferenca']) < 0) return ['pendente', null];
        if ($calc['divergente'] && Settings::get('rifa_segunda_prestacao', '0') === '1') return ['pendente', null];
        return ['encerrado', $calc['divergente'] ? 'ressalvada' : null];
    }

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

    /** O lote já tem dinheiro lançado no financeiro? Excluí-lo apaga esses lançamentos. */
    public static function temFinanceiro(int $id): bool
    {
        return (bool) Database::value('SELECT COUNT(*) FROM financeiro WHERE lote_rifa_id = :l', [':l' => $id]);
    }

    /** Excluir apaga também os lançamentos financeiros: com dinheiro lançado, precisa poder entregar e receber. */
    public static function podeExcluir(int $id): bool
    {
        return Auth::canHandleRifas('entregar') && (!self::temFinanceiro($id) || Auth::canHandleRifas('receber'));
    }

    public static function excluir(int $id): void
    {
        Database::run('DELETE FROM financeiro WHERE lote_rifa_id = :l', [':l' => $id]);
        Database::run('DELETE FROM rifas_devolucoes WHERE lote_id = :l', [':l' => $id]);
        Database::run('DELETE FROM rifas_historico WHERE lote_id = :l', [':l' => $id]);
        Database::run('DELETE FROM lotes_rifas WHERE id = :l', [':l' => $id]);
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

    /**
     * Total recebido do lote depois deste acerto, em centavos (null se o valor for inválido).
     * Na segunda prestação a tela envia "valor_agora" (o que a turma trouxe agora, pode ser 0), que é somado
     * ao já recebido; sem ele vale "valor_entregue" (o total).
     */
    public static function totalRecebidoCents(array $l, array $d): ?int
    {
        if (array_key_exists('valor_agora', $d)) {
            $agora = trim((string) $d['valor_agora']);
            $cents = $agora === '' ? 0 : parse_money_cents($agora);
            return $cents === null || $cents < 0 ? null : Financeiro::toCents($l['valor_entregue'] ?? '0') + $cents;
        }
        return parse_money_cents((string) ($d['valor_entregue'] ?? ''));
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
        $segunda = !empty($l['data_prestacao']);
        $entCents = self::totalRecebidoCents($l, $d);
        if ($entCents === null && array_key_exists('valor_agora', $d)) $errors[] = 'Informe quanto a turma trouxe agora (use 0 se não trouxe dinheiro).';
        elseif ($entCents === null || abs($entCents) > 999999999999) $errors[] = 'Informe um valor válido de até R$ 9.999.999.999,99.';
        elseif ($entCents < 0) $errors[] = 'Os valores não podem ser negativos.';
        // Segunda prestação: o dinheiro já recebido não pode "sumir" (ex.: digitar só o valor novo no campo do total).
        elseif ($segunda && $entCents < Financeiro::toCents($l['valor_entregue'])) {
            $errors[] = 'O total não pode ser menor que o já recebido (' . money($l['valor_entregue']) . '). Na segunda prestação, informe só o valor trazido agora.';
        }
        if ($v + $dv + $p > (int) $l['quantidade']) $errors[] = 'Vendidas + devolvidas + perdidas ultrapassam as ' . $l['quantidade'] . ' rifas do lote.';
        if (trim((string) ($d['prestacao_responsavel'] ?? '')) === '') $errors[] = 'Informe quem da turma está acertando as contas.';
        $pagoCents = self::pagamentosCents((int) $l['id']);
        if ($entCents !== null && $entCents < $pagoCents) $errors[] = 'O total recebido não pode ser menor que os pagamentos de pendência já registrados (' . money(money_from_cents($pagoCents)) . ').';
        $minimoCents = Financeiro::toCents(Settings::get('rifa_valor_minimo', '0'));
        if ($entCents !== null && $entCents > 0 && $entCents < $minimoCents) $errors[] = 'Valor abaixo do mínimo configurado (' . money(Settings::get('rifa_valor_minimo', '0')) . ').';
        return $errors;
    }

    /**
     * Grava um acerto já validado. Deve ser chamado dentro de Database::transaction().
     * Retorna [status novo, resumo, valor faltante em centavos].
     */
    public static function registrarAcerto(array $l, array $d): array
    {
        $v = (int) ($d['qtd_vendida'] ?? 0);
        $dv = (int) ($d['qtd_devolvida'] ?? 0);
        $p = (int) ($d['qtd_perdida'] ?? 0);
        $segunda = !empty($l['data_prestacao']);
        $entCents = (int) self::totalRecebidoCents($l, $d);
        $agoraCents = $segunda ? max(0, $entCents - Financeiro::toCents($l['valor_entregue'])) : 0;
        $ent = money_from_cents($entCents);
        $resp = trim((string) $d['prestacao_responsavel']);
        $obs = trim((string) ($d['observacoes'] ?? ''));
        $calc = self::calcular($l, $v, $dv, $p, $ent);
        [$novo, $resolucao] = self::situacao($calc);
        $resumo = self::resumoAcerto($calc);
        $faltaCents = -min(0, Financeiro::toCents($calc['diferenca']));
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
        // O dinheiro trazido na segunda prestação entra no financeiro com a data de hoje, sem mexer no lançamento da primeira.
        if ($agoraCents > 0) {
            Database::insert('financeiro', [
                'tipo' => 'entrada', 'categoria' => 'rifas', 'rifa_pagamento' => 1, 'descricao' => 'Segunda prestação de contas — lote ' . $l['codigo'],
                'valor' => money_from_cents($agoraCents), 'data' => today(), 'turma_id' => $l['turma_id'], 'lote_rifa_id' => $l['id'],
                'observacoes' => $obs !== '' ? mb_substr($obs, 0, 255) : null, 'usuario_id' => Auth::id(), 'criado_em' => now(),
            ]);
        }
        [$parteTurma] = self::divisao(Financeiro::toCents($ent));
        self::historico((int) $l['id'], $segunda ? 'Segunda prestação de contas' : 'Acerto de contas', $l['status'], $novo, sprintf(
            '%s · vendidas %d, devolvidas %d, perdidas %d · esperado %s, %srecebido %s (sala %s) · por %s%s',
            $resumo, $v, $dv, $p, money($calc['esperado']), $segunda ? 'trouxe agora ' . money(money_from_cents($agoraCents)) . ', total ' : '',
            money($ent), money(money_from_cents($parteTurma)), $resp, $obs !== '' ? ' · ' . $obs : ''
        ));
        self::sincronizarFinanceiro(Database::one('SELECT * FROM lotes_rifas WHERE id = :id', [':id' => $l['id']]));
        Audit::log('rifas', 'acerto_contas', (int) $l['id'], $l['codigo'] . ' · ' . money($ent) . ' · ' . $resumo);
        return [$novo, $resumo, $faltaCents];
    }

    /**
     * Registra o pagamento (total ou parcial) do valor que a turma ficou devendo. Soma ao recebido do lote,
     * lança a entrada no financeiro com a data do pagamento e encerra o lote quando não falta mais nada.
     * Retorna o novo status.
     */
    public static function registrarPagamento(int $loteId, int $valorCents, string $data, string $obs = ''): string
    {
        return Database::transaction(function () use ($loteId, $valorCents, $data, $obs) {
            $lock = Database::driver() === 'mysql' ? ' FOR UPDATE' : '';
            $l = Database::one('SELECT * FROM lotes_rifas WHERE id = :id' . $lock, [':id' => $loteId]);
            if (!$l || $l['status'] !== 'pendente') throw new DomainException('Este lote não tem pendência a pagar.');
            $falta = self::faltaCents($l);
            if ($falta <= 0) throw new DomainException('Este lote não tem valor faltante.');
            if ($valorCents <= 0 || $valorCents > $falta) throw new DomainException('Informe um valor entre R$ 0,01 e ' . money(money_from_cents($falta)) . '.');
            $ent = money_from_cents(Financeiro::toCents($l['valor_entregue']) + $valorCents);
            $calc = self::calcular($l, (int) $l['qtd_vendida'], (int) $l['qtd_devolvida'], (int) $l['qtd_perdida'], $ent);
            [$novo, $resolucao] = self::situacao($calc);
            Database::update('lotes_rifas', $loteId, [
                'valor_entregue' => $ent, 'diferenca' => $calc['diferenca'], 'status' => $novo, 'resolucao_divergencia' => $resolucao,
                'conferido_por' => $novo === 'encerrado' ? Auth::id() : null, 'conferido_em' => $novo === 'encerrado' ? now() : null, 'atualizado_em' => now(),
            ]);
            Database::insert('financeiro', [
                'tipo' => 'entrada', 'categoria' => 'rifas', 'rifa_pagamento' => 1, 'descricao' => 'Pagamento de pendência — lote ' . $l['codigo'],
                'valor' => money_from_cents($valorCents), 'data' => $data, 'turma_id' => $l['turma_id'], 'lote_rifa_id' => $loteId,
                'observacoes' => $obs !== '' ? $obs : null, 'usuario_id' => Auth::id(), 'criado_em' => now(),
            ]);
            $l['valor_entregue'] = $ent;
            $l['status'] = $novo;
            self::sincronizarFinanceiro($l);
            $resta = $falta - $valorCents;
            self::historico($loteId, 'Pagamento de pendência', 'pendente', $novo, 'Pago ' . money(money_from_cents($valorCents))
                . ($resta > 0 ? ' · ainda faltam ' . money(money_from_cents($resta)) : ' · pendência quitada') . ($obs !== '' ? ' · ' . $obs : ''));
            Audit::log('rifas', 'pagamento_pendencia', $loteId, $l['codigo'] . ' · ' . money(money_from_cents($valorCents)));
            return $novo;
        });
    }

    /** Entradas de dinheiro do lote (acerto, segunda prestação, pagamentos de pendência), na ordem em que aconteceram. */
    public static function recebimentos(int $loteId): array
    {
        return Database::all(
            "SELECT f.data, f.descricao, f.valor, f.observacoes, f.rifa_pagamento, u.nome AS usuario_nome FROM financeiro f
             LEFT JOIN usuarios u ON u.id = f.usuario_id WHERE f.lote_rifa_id = :l AND f.categoria = 'rifas' AND f.tipo = 'entrada'
             ORDER BY f.data, f.rifa_pagamento, f.id",
            [':l' => $loteId]
        );
    }

    /** Soma dos pagamentos de pendência (e do dinheiro trazido na segunda prestação) já lançados para o lote, em centavos. */
    public static function pagamentosCents(int $loteId): int
    {
        $total = 0;
        foreach (Database::all("SELECT valor FROM financeiro WHERE lote_rifa_id = :l AND categoria = 'rifas' AND rifa_pagamento = 1", [':l' => $loteId]) as $m) {
            $total += Financeiro::toCents($m['valor']);
        }
        return $total;
    }

    /** Lotes com valor faltante (o que cada turma deve), das turmas que o usuário pode ver. */
    public static function devedores(): array
    {
        $out = [];
        foreach (Database::all("SELECT r.*, t.nome AS turma_nome FROM lotes_rifas r JOIN turmas t ON t.id = r.turma_id WHERE r.status = 'pendente' ORDER BY t.nome, r.codigo") as $l) {
            $falta = self::faltaCents($l);
            if ($falta > 0 && Auth::podeVerTurma((int) $l['turma_id'])) $out[] = $l + ['falta' => money_from_cents($falta)];
        }
        return $out;
    }

    /** Turmas com valor faltante: [turma_id => [turma_nome, falta, perdidas, lotes]]. Base dos avisos do painel e das notificações. */
    public static function turmasComDiferenca(): array
    {
        $out = [];
        foreach (self::devedores() as $l) {
            $t = &$out[(int) $l['turma_id']];
            $t ??= ['turma_id' => (int) $l['turma_id'], 'turma_nome' => $l['turma_nome'], 'falta' => 0, 'perdidas' => 0, 'lotes' => 0];
            $t['falta'] += Financeiro::toCents($l['falta']);
            $t['perdidas'] += (int) $l['qtd_perdida'];
            $t['lotes']++;
            unset($t);
        }
        foreach ($out as &$t) $t['falta'] = money_from_cents($t['falta']);
        unset($t);
        return $out;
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
            'pendente' => match (true) {
                self::faltaCents($l) > 0 && self::podePagar() => ['Registrar pagamento', 'rifas/ver', 'dollar'],
                self::podeAcertar($l) && Auth::canHandleRifas('receber') => ['Segunda prestação', 'rifas/acerto', 'receipt'],
                default => null,
            },
            default => null,
        };
    }

    /** Quem registra o pagamento do valor faltante: quem recebe rifas ou quem edita o financeiro (nunca as turmas). */
    public static function podePagar(): bool
    {
        return !Auth::isScoped() && (Auth::canHandleRifas('receber') || Auth::can('financeiro', 'editar'));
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
            elseif ($l['data_prestacao']) $novo = self::situacao(self::calcularLote($l))[0];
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

    /**
     * Lançamento financeiro do acerto do lote (cria ou atualiza). Os pagamentos de pendência têm lançamentos
     * próprios (com a data do pagamento); o do acerto fica com o restante do valor recebido.
     */
    public static function sincronizarFinanceiro(array $lote): void
    {
        if ($lote['status'] === 'cancelado') {
            Database::run("DELETE FROM financeiro WHERE lote_rifa_id = :l AND categoria = 'rifas'", [':l' => $lote['id']]);
            return;
        }
        $valorCents = Financeiro::toCents($lote['valor_entregue']) - self::pagamentosCents((int) $lote['id']);
        $existing = Database::one("SELECT id FROM financeiro WHERE lote_rifa_id = :l AND categoria = 'rifas' AND rifa_pagamento = 0", [':l' => $lote['id']]);
        if ($valorCents <= 0) {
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
        foreach (Database::all("SELECT * FROM lotes_rifas WHERE status NOT IN ('cancelado','disponivel')") as $lote) {
            $valoresPorTurma[(int) $lote['turma_id']][] = $lote;
        }
        foreach ($rows as &$r) {
            $r['percentual'] = $r['entregues'] > 0 ? round($r['vendidas'] / $r['entregues'] * 100, 1) : 0;
            $r += self::valores($valoresPorTurma[(int) $r['turma_id']] ?? []);
            $r['pendente_valor'] = $r['pendente'];
            $r['em_aberto'] = (int) $r['entregues'] - (int) $r['vendidas'] - (int) $r['devolvidas'] - (int) $r['perdidas'];
        }
        unset($r);
        return $rows;
    }

    /**
     * Valores de um conjunto de lotes: esperado, recebido, o que falta (somado lote a lote, sem que a sobra
     * de um lote esconda a falta de outro), a parte da turma e da escola sobre o recebido e o saldo da turma
     * (a parte dela menos o que ela ainda deve — a falta sai da parte da sala até ser paga).
     */
    public static function valores(array $lotes): array
    {
        $esp = $rec = $falta = 0;
        foreach ($lotes as $l) {
            $esp += Financeiro::toCents($l['valor_esperado']);
            $rec += Financeiro::toCents($l['valor_entregue']);
            $falta += self::faltaCents($l);
        }
        [$turma, $escola] = self::divisao($rec);
        return [
            'esperado' => money_from_cents($esp), 'arrecadado' => money_from_cents($rec), 'pendente' => money_from_cents($falta),
            'parte_turma' => money_from_cents($turma), 'parte_escola' => money_from_cents($escola), 'saldo_turma' => money_from_cents($turma - $falta),
        ];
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
        $r = self::valores(Database::all("SELECT * FROM lotes_rifas WHERE $w", $p)) + $r;
        $r['percentual'] = $r['entregues'] > 0 ? round($r['vendidas'] / $r['entregues'] * 100, 1) : 0;
        $r['disponiveis'] = (int) Database::value("SELECT COUNT(*) FROM lotes_rifas WHERE status = 'disponivel'" . ($turmaId ? ' AND turma_id = :t' : ''), $p);
        return $r;
    }
}
