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

    public static function resumo(): array
    {
        $entradas = (float) Database::value("SELECT COALESCE(SUM(valor),0) FROM financeiro WHERE tipo = 'entrada'");
        $saidas   = (float) Database::value("SELECT COALESCE(SUM(valor),0) FROM financeiro WHERE tipo = 'saida'");
        $rifas    = (float) Database::value("SELECT COALESCE(SUM(valor),0) FROM financeiro WHERE tipo = 'entrada' AND categoria = 'rifas'");
        $repasses = (float) Database::value("SELECT COALESCE(SUM(valor),0) FROM financeiro WHERE tipo = 'saida' AND categoria = 'repasse'");
        $percTurma = Settings::float('perc_turma');
        $percEscola = Settings::float('perc_escola');

        $parteTurmas = round($rifas * $percTurma / 100, 2);
        $parteEscola = round($rifas * $percEscola / 100, 2) + ($entradas - $rifas);

        return [
            'entradas'     => $entradas,
            'saidas'       => $saidas,
            'saldo'        => round($entradas - $saidas, 2),
            'rifas'        => $rifas,
            'outras'       => $entradas - $rifas,
            'perc_turma'   => $percTurma,
            'perc_escola'  => $percEscola,
            'parte_turmas' => $parteTurmas,
            'parte_escola' => $parteEscola,
            'repasses'     => $repasses,
            'repasse_pendente' => max(0, $parteTurmas - $repasses),
            'gastos_escola'=> $saidas - $repasses,
            'saldo_escola' => round($parteEscola - ($saidas - $repasses), 2),
        ];
    }

    /** Divisão por turma: arrecadado em rifas × percentual da turma. */
    public static function divisaoPorTurma(): array
    {
        $perc = Settings::float('perc_turma');
        $rows = Database::all(
            "SELECT t.id, t.nome,
                    COALESCE(SUM(CASE WHEN f.tipo='entrada' AND f.categoria='rifas' THEN f.valor ELSE 0 END),0) AS arrecadado,
                    COALESCE(SUM(CASE WHEN f.tipo='saida' AND f.categoria='repasse' THEN f.valor ELSE 0 END),0) AS repassado
             FROM turmas t LEFT JOIN financeiro f ON f.turma_id = t.id
             WHERE t.ativo = 1 GROUP BY t.id, t.nome ORDER BY arrecadado DESC"
        );
        foreach ($rows as &$r) {
            $r['parte_turma'] = round($r['arrecadado'] * $perc / 100, 2);
            $r['parte_escola'] = round($r['arrecadado'] - $r['parte_turma'], 2);
            $r['a_repassar'] = max(0, $r['parte_turma'] - $r['repassado']);
        }
        return $rows;
    }

    public static function porCategoria(string $tipo): array
    {
        return Database::all(
            'SELECT categoria, COALESCE(SUM(valor),0) AS total FROM financeiro WHERE tipo = :t GROUP BY categoria ORDER BY total DESC',
            [':t' => $tipo]
        );
    }

    /** Fluxo acumulado por dia (últimos N dias). */
    public static function fluxo(int $dias = 30): array
    {
        $inicio = date('Y-m-d', strtotime('-' . ($dias - 1) . ' days'));
        $rows = Database::all(
            "SELECT data, tipo, COALESCE(SUM(valor),0) AS total FROM financeiro WHERE data >= :i GROUP BY data, tipo",
            [':i' => $inicio]
        );
        $map = [];
        foreach ($rows as $r) {
            $map[$r['data']][$r['tipo']] = (float) $r['total'];
        }
        $out = [];
        for ($i = 0; $i < $dias; $i++) {
            $d = date('Y-m-d', strtotime("$inicio +$i days"));
            $out[] = [
                'label'   => date('d/m', strtotime($d)),
                'entrada' => $map[$d]['entrada'] ?? 0,
                'saida'   => $map[$d]['saida'] ?? 0,
            ];
        }
        return $out;
    }
}
