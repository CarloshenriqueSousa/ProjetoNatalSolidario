<?php
/**
 * Financeiro: entradas, saídas, divisão percentual turma/escola e saldo.
 */
class Financeiro
{
    public const CATEGORIAS = [
        'entrada' => [
            'rifas'      => 'Rifas',
            'patrocinio' => 'Patrocínio',
            'doacao'     => 'Doação em dinheiro',
            'evento'     => 'Evento / Bazar',
            'outros_in'  => 'Outras entradas',
        ],
        'saida' => [
            'compras'    => 'Compras para cestas',
            'transporte' => 'Transporte / logística',
            'material'   => 'Material e impressão',
            'evento_out' => 'Estrutura do evento',
            'repasse'    => 'Repasse às turmas',
            'premio'     => 'Prêmio às turmas',
            'outros_out' => 'Gastos adicionais',
        ],
    ];

    /** Categorias lançadas automaticamente pelo sistema: não podem ser removidas pelo diretor. */
    public const SISTEMA = ['entrada' => ['rifas', 'patrocinio'], 'saida' => ['repasse', 'premio']];

    /** Prêmio: uma única turma recebe tudo, ou o valor é dividido igualmente entre as salas escolhidas. */
    public const PREMIO_MODOS = ['unica' => 'Uma única turma', 'compartilhado' => 'Compartilhado entre salas'];

    /**
     * Divide o prêmio em centavos inteiros, em partes iguais; os centavos que sobram
     * vão um a um para as primeiras turmas. Retorna [turma_id => centavos].
     */
    public static function dividirPremio(int $totalCents, array $turmaIds): array
    {
        $n = count($turmaIds);
        if ($n === 0) throw new InvalidArgumentException('Escolha ao menos uma turma.');
        $base = intdiv($totalCents, $n);
        $sobra = $totalCents - $base * $n;
        $out = [];
        foreach (array_values($turmaIds) as $i => $id) $out[(int) $id] = $base + ($i < $sobra ? 1 : 0);
        return $out;
    }

    /** Prêmios distribuídos, um por distribuição, com as turmas e o valor de cada uma. */
    public static function premios(): array
    {
        $grupos = [];
        foreach (Database::all(
            "SELECT f.*, t.nome AS turma_nome FROM financeiro f LEFT JOIN turmas t ON t.id = f.turma_id
             WHERE f.categoria = 'premio' AND f.premio_grupo IS NOT NULL ORDER BY f.data DESC, f.id"
        ) as $m) {
            $g = &$grupos[$m['premio_grupo']];
            $g ??= ['grupo' => $m['premio_grupo'], 'descricao' => $m['descricao'], 'observacoes' => $m['observacoes'], 'data' => $m['data'], 'total' => 0, 'turmas' => []];
            $g['total'] += self::toCents($m['valor']);
            $g['turmas'][] = ['nome' => $m['turma_nome'] ?? '—', 'valor' => $m['valor']];
            unset($g);
        }
        foreach ($grupos as &$g) {
            $g['modo'] = count($g['turmas']) > 1 ? 'compartilhado' : 'unica';
            $g['total'] = self::fromCents($g['total']);
        }
        unset($g);
        return array_values($grupos);
    }

    /** Categorias em uso: as definidas pelo diretor nas Configurações ou, sem personalização, as padrão. */
    public static function categorias(): array
    {
        $cfg = Settings::json('fin_categorias');
        $out = [];
        foreach (self::CATEGORIAS as $tipo => $padrao) {
            $lista = isset($cfg[$tipo]) && is_array($cfg[$tipo]) ? array_filter($cfg[$tipo], 'is_string') : $padrao;
            foreach (self::SISTEMA[$tipo] as $k) $lista[$k] = $padrao[$k];
            $out[$tipo] = $lista;
        }
        return $out;
    }

    public static function catLabel(string $c): string
    {
        $cats = self::categorias();
        return $cats['entrada'][$c] ?? $cats['saida'][$c] ?? self::CATEGORIAS['entrada'][$c] ?? self::CATEGORIAS['saida'][$c] ?? $c;
    }

    /** Categorias de entrada sobre as quais se aplica a divisão turma/escola (escolhidas pelo diretor). */
    public static function categoriasDivisao(): array
    {
        return array_values(array_intersect(Settings::json('divisao_categorias'), array_keys(self::categorias()['entrada'])));
    }

    /** Condição SQL "categoria IN (...)" com as categorias da divisão (nunca vazia). */
    private static function divisaoSql(array &$params): string
    {
        $cats = self::categoriasDivisao();
        if (!$cats) return '1=0';
        $ph = [];
        foreach ($cats as $i => $c) { $ph[] = ":dc$i"; $params[":dc$i"] = $c; }
        return 'categoria IN (' . implode(', ', $ph) . ')';
    }

    public static function list(array $f = []): array
    {
        $w = ['1=1'];
        $p = [];
        if (!empty($f['tipo']))      { $w[] = 'f.tipo = :tp'; $p[':tp'] = $f['tipo']; }
        if (!empty($f['categoria'])) { $w[] = 'f.categoria = :c'; $p[':c'] = $f['categoria']; }
        if (!empty($f['de']))        { $w[] = 'f.data >= :de'; $p[':de'] = $f['de']; }
        if (!empty($f['ate']))       { $w[] = 'f.data <= :ate'; $p[':ate'] = $f['ate']; }
        if (!empty($f['q']))         { $w[] = 'f.descricao LIKE :q'; $p[':q'] = '%' . $f['q'] . '%'; }
        return Database::all(
            'SELECT f.*, t.nome AS turma_nome, u.nome AS usuario_nome, r.codigo AS lote_codigo
             FROM financeiro f LEFT JOIN turmas t ON t.id = f.turma_id
             LEFT JOIN usuarios u ON u.id = f.usuario_id LEFT JOIN lotes_rifas r ON r.id = f.lote_rifa_id
             WHERE ' . implode(' AND ', $w) . ' ORDER BY f.data DESC, f.id DESC',
            $p
        );
    }

    public static function resumo(array $f = []): array
    {
        $where = [];
        $params = [];
        if (!empty($f['de'])) {
            $where[] = 'data >= :de';
            $params[':de'] = $f['de'];
        }
        if (!empty($f['ate'])) {
            $where[] = 'data <= :ate';
            $params[':ate'] = $f['ate'];
        }
        $movs = Database::all(
            'SELECT tipo, categoria, valor, turma_id FROM financeiro' . ($where ? ' WHERE ' . implode(' AND ', $where) : ''),
            $params
        );
        $entradasCents = $saidasCents = $rifasCents = $divididoCents = $repassesCents = 0;
        $divisao = self::categoriasDivisao();
        $divididoPorTurma = [];
        foreach ($movs as $mov) {
            $cents = self::toCents($mov['valor']);
            if ($mov['tipo'] === 'entrada') {
                $entradasCents += $cents;
                if ($mov['categoria'] === 'rifas') $rifasCents += $cents;
                if (in_array($mov['categoria'], $divisao, true)) {
                    $divididoCents += $cents;
                    $chaveTurma = $mov['turma_id'] === null ? 'sem_turma' : (string) $mov['turma_id'];
                    $divididoPorTurma[$chaveTurma] = ($divididoPorTurma[$chaveTurma] ?? 0) + $cents;
                }
            } elseif ($mov['tipo'] === 'saida') {
                $saidasCents += $cents;
                if ($mov['categoria'] === 'repasse') $repassesCents += $cents;
            }
        }
        $partesCents = ['turma' => 0, 'escola' => 0];
        foreach ($divididoPorTurma as $valorTurmaCents) {
            $partesTurma = self::dividirCents($valorTurmaCents);
            $partesCents['turma'] += $partesTurma['turma'];
            $partesCents['escola'] += $partesTurma['escola'];
        }
        $outrasCents = $entradasCents - $divididoCents;
        $gastosEscolaCents = $saidasCents - $repassesCents;
        $saldoCents = $entradasCents - $saidasCents;
        $saldoEscolaCents = $partesCents['escola'] + $outrasCents - $gastosEscolaCents;

        return [
            'entradas'     => self::fromCents($entradasCents),
            'saidas'       => self::fromCents($saidasCents),
            'saldo'        => self::fromCents($saldoCents),
            'rifas'        => self::fromCents($rifasCents),
            'dividido'     => self::fromCents($divididoCents),
            'outras'       => self::fromCents($outrasCents),
            'perc_turma'   => Settings::float('perc_turma'),
            'perc_escola'  => Settings::float('perc_escola'),
            'parte_turmas' => self::fromCents($partesCents['turma']),
            'parte_escola' => self::fromCents($partesCents['escola'] + $outrasCents),
            'repasses'     => self::fromCents($repassesCents),
            'repasse_pendente' => self::fromCents(max(0, $partesCents['turma'] - $repassesCents)),
            'gastos_escola'=> self::fromCents($gastosEscolaCents),
            'saldo_escola' => self::fromCents($saldoEscolaCents),
        ];
    }

    /** Divisão por turma: arrecadado nas categorias da divisão × percentual da turma. */
    public static function divisaoPorTurma(array $f = []): array
    {
        $totais = [];
        $params = [];
        $where = ["turma_id IS NOT NULL AND ((tipo = 'entrada' AND " . self::divisaoSql($params) . ") OR (tipo = 'saida' AND categoria = 'repasse'))"];
        if (!empty($f['de'])) {
            $where[] = 'data >= :de';
            $params[':de'] = $f['de'];
        }
        if (!empty($f['ate'])) {
            $where[] = 'data <= :ate';
            $params[':ate'] = $f['ate'];
        }
        foreach (Database::all('SELECT turma_id, tipo, categoria, valor FROM financeiro WHERE ' . implode(' AND ', $where), $params) as $mov) {
            $id = (int) $mov['turma_id'];
            $totais[$id] ??= ['arrecadado' => 0, 'repassado' => 0];
            $key = $mov['tipo'] === 'entrada' ? 'arrecadado' : 'repassado';
            $totais[$id][$key] += self::toCents($mov['valor']);
        }
        // Turmas ativas + inativas que ainda têm valores, para a divisão bater com o resumo geral.
        $rows = array_values(array_filter(
            Database::all('SELECT id, nome, ativo FROM turmas ORDER BY nome'),
            fn($t) => (int) $t['ativo'] === 1 || isset($totais[(int) $t['id']])
        ));
        foreach ($rows as &$r) {
            $totaisDaTurma = $totais[(int) $r['id']] ?? ['arrecadado' => 0, 'repassado' => 0];
            $divisao = self::dividirCents($totaisDaTurma['arrecadado']);
            $r['arrecadado'] = self::fromCents($totaisDaTurma['arrecadado']);
            $r['repassado'] = self::fromCents($totaisDaTurma['repassado']);
            $r['parte_turma'] = self::fromCents($divisao['turma']);
            $r['parte_escola'] = self::fromCents($divisao['escola']);
            $r['a_repassar'] = self::fromCents(max(0, $divisao['turma'] - $totaisDaTurma['repassado']));
        }
        unset($r);
        usort($rows, fn($a, $b) => self::toCents($b['arrecadado']) <=> self::toCents($a['arrecadado']));
        return $rows;
    }

    public static function porCategoria(string $tipo): array
    {
        $totais = [];
        foreach (Database::all('SELECT categoria, valor FROM financeiro WHERE tipo = :t', [':t' => $tipo]) as $mov) {
            $totais[$mov['categoria']] = ($totais[$mov['categoria']] ?? 0) + self::toCents($mov['valor']);
        }
        $rows = [];
        foreach ($totais as $categoria => $cents) $rows[] = ['categoria' => $categoria, 'total' => self::fromCents($cents)];
        usort($rows, fn($a, $b) => self::toCents($b['total']) <=> self::toCents($a['total']));
        return $rows;
    }

    /** Fluxo acumulado por dia (últimos N dias). */
    public static function fluxo(int $dias = 30): array
    {
        if ($dias < 1) throw new InvalidArgumentException('O período do fluxo deve ter ao menos um dia.');
        $inicio = date('Y-m-d', strtotime('-' . ($dias - 1) . ' days'));
        $rows = Database::all(
            'SELECT data, tipo, valor FROM financeiro WHERE data >= :i',
            [':i' => $inicio]
        );
        $map = [];
        foreach ($rows as $r) {
            $map[$r['data']][$r['tipo']] = ($map[$r['data']][$r['tipo']] ?? 0) + self::toCents($r['valor']);
        }
        $out = [];
        for ($i = 0; $i < $dias; $i++) {
            $d = date('Y-m-d', strtotime("$inicio +$i days"));
            $out[] = [
                'label'   => date('d/m', strtotime($d)),
                'entrada' => self::fromCents($map[$d]['entrada'] ?? 0),
                'saida'   => self::fromCents($map[$d]['saida'] ?? 0),
            ];
        }
        return $out;
    }

    public static function repassePendenteTurmaCents(int $turmaId): int
    {
        $params = [':id' => $turmaId];
        $totais = Database::all(
            "SELECT tipo, categoria, valor FROM financeiro
             WHERE turma_id = :id AND ((tipo = 'entrada' AND " . self::divisaoSql($params) . ") OR (tipo = 'saida' AND categoria = 'repasse'))",
            $params
        );
        $arrecadado = $repassado = 0;
        foreach ($totais as $mov) {
            if ($mov['tipo'] === 'entrada') $arrecadado += self::toCents($mov['valor']);
            else $repassado += self::toCents($mov['valor']);
        }
        $parteTurma = self::dividirCents($arrecadado)['turma'];
        return max(0, $parteTurma - $repassado);
    }

    /** Split the share in integer cents and assign any rounding cent to the school. */
    public static function dividirCents(int $totalCents): array
    {
        $percentualCent = (int) round(Settings::float('perc_turma') * 100, 0, PHP_ROUND_HALF_UP);
        $turmaCents = intdiv($totalCents * $percentualCent + 5000, 10000);
        return ['turma' => $turmaCents, 'escola' => $totalCents - $turmaCents];
    }

    public static function toCents($amount): int
    {
        $cents = parse_money_cents((string) $amount);
        if ($cents === null) throw new UnexpectedValueException('O banco retornou um valor monetário inválido.');
        return $cents;
    }

    public static function fromCents(int $cents): string
    {
        return money_from_cents($cents);
    }
}
