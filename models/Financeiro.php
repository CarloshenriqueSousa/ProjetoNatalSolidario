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
            'outros_out' => 'Gastos adicionais',
        ],
    ];

    public static function catLabel(string $c): string
    {
        return self::CATEGORIAS['entrada'][$c] ?? self::CATEGORIAS['saida'][$c] ?? $c;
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
        $entradasCents = $saidasCents = $rifasCents = $repassesCents = 0;
        $rifasPorTurma = [];
        foreach ($movs as $mov) {
            $cents = self::toCents($mov['valor']);
            if ($mov['tipo'] === 'entrada') {
                $entradasCents += $cents;
                if ($mov['categoria'] === 'rifas') {
                    $rifasCents += $cents;
                    $chaveTurma = $mov['turma_id'] === null ? 'sem_turma' : (string) $mov['turma_id'];
                    $rifasPorTurma[$chaveTurma] = ($rifasPorTurma[$chaveTurma] ?? 0) + $cents;
                }
            } elseif ($mov['tipo'] === 'saida') {
                $saidasCents += $cents;
                if ($mov['categoria'] === 'repasse') $repassesCents += $cents;
            }
        }
        $partesCents = ['turma' => 0, 'escola' => 0];
        foreach ($rifasPorTurma as $valorTurmaCents) {
            $partesTurma = self::dividirCents($valorTurmaCents);
            $partesCents['turma'] += $partesTurma['turma'];
            $partesCents['escola'] += $partesTurma['escola'];
        }
        $outrasCents = $entradasCents - $rifasCents;
        $gastosEscolaCents = $saidasCents - $repassesCents;
        $saldoCents = $entradasCents - $saidasCents;
        $saldoEscolaCents = $partesCents['escola'] + $outrasCents - $gastosEscolaCents;

        return [
            'entradas'     => self::fromCents($entradasCents),
            'saidas'       => self::fromCents($saidasCents),
            'saldo'        => self::fromCents($saldoCents),
            'rifas'        => self::fromCents($rifasCents),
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

    /** Divisão por turma: arrecadado em rifas × percentual da turma. */
    public static function divisaoPorTurma(array $f = []): array
    {
        $rows = Database::all('SELECT id, nome FROM turmas WHERE ativo = 1 ORDER BY nome');
        $totais = [];
        $where = ["turma_id IS NOT NULL AND ((tipo = 'entrada' AND categoria = 'rifas') OR (tipo = 'saida' AND categoria = 'repasse'))"];
        $params = [];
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
        $totais = Database::all(
            "SELECT tipo, categoria, valor FROM financeiro
             WHERE turma_id = :id AND ((tipo = 'entrada' AND categoria = 'rifas') OR (tipo = 'saida' AND categoria = 'repasse'))",
            [':id' => $turmaId]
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
