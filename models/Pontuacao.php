<?php
/**
 * Motor de pontuação totalmente configurável (exclusivo do administrador).
 * O diretor cria/edita/ativa/desativa regras e metas sem alterar código.
 */
class Pontuacao
{
    /** Tipos de regra disponíveis: chave => [rótulo, descrição da unidade, aceita parâmetro de categoria] */
    public const TIPOS = [
        'doacao_item'        => ['Doações (por item)', 'pontos por item doado', true],
        'doacao_kg'          => ['Alimentos avulsos (por kg)', 'pontos por kg doado', false],
        'rifa_vendida'       => ['Rifas vendidas', 'pontos por rifa vendida', false],
        'percentual_vendas'  => ['Percentual de vendas', 'pontos por 1% vendido', false],
        'valor_arrecadado'   => ['Valor arrecadado', 'pontos por R$ 1,00 arrecadado', false],
        'prestacao_no_prazo' => ['Prestação/devolução no prazo', 'pontos por lote prestado no prazo', false],
        'prestacao_atraso'   => ['Atraso na prestação', 'pontos por lote atrasado (use valor negativo)', false],
        'pagamento_integral' => ['Pagamento integral', 'pontos por lote pago integralmente', false],
        'pagamento_pendente' => ['Pagamento pendente', 'pontos por lote com valor pendente (use valor negativo)', false],
    ];

    public const META_TIPOS = [
        'itens_total'       => 'Total de itens doados',
        'itens_categoria'   => 'Itens doados de uma categoria',
        'rifas_vendidas'    => 'Rifas vendidas',
        'valor_arrecadado'  => 'Valor arrecadado (R$)',
        'percentual_vendas' => 'Percentual de vendas (%)',
    ];

    public static function regras(bool $somenteAtivas = false): array
    {
        return Database::all('SELECT * FROM pontuacao_regras' . ($somenteAtivas ? ' WHERE ativo = 1' : '') . ' ORDER BY id');
    }

    public static function metas(bool $somenteAtivas = false): array
    {
        return Database::all('SELECT * FROM metas' . ($somenteAtivas ? ' WHERE ativo = 1' : '') . ' ORDER BY id');
    }

    /** Coleta as métricas brutas por turma. */
    public static function metricas(): array
    {
        $turmas = Database::all('SELECT id, nome FROM turmas WHERE ativo = 1 ORDER BY nome');
        $doacoes = [];
        foreach (Database::all('SELECT turma_id, categoria, COALESCE(SUM(quantidade_inicial),0) AS q FROM produtos GROUP BY turma_id, categoria') as $r) {
            $doacoes[$r['turma_id']][$r['categoria']] = (int) $r['q'];
        }
        $kg = [];
        foreach (Database::all("SELECT turma_id, COALESCE(SUM(peso_kg),0) AS kg FROM produtos WHERE categoria IN ('" . implode("','", Produto::POR_KG) . "') GROUP BY turma_id") as $r) {
            $kg[$r['turma_id']] = (float) $r['kg'];
        }
        $rifas = [];
        foreach (Rifa::resumoPorTurma() as $r) {
            $rifas[$r['turma_id']] = $r;
        }
        $lotes = [];
        foreach (Database::all("SELECT turma_id, valor_esperado, valor_entregue, status, data_prestacao, resolucao_divergencia FROM lotes_rifas WHERE status NOT IN ('cancelado','disponivel')") as $l) {
            $t = $l['turma_id'];
            $lotes[$t] = $lotes[$t] ?? ['integral' => 0, 'pendente' => 0];
            if ($l['data_prestacao']) {
                if (Financeiro::toCents($l['valor_entregue']) >= Financeiro::toCents($l['valor_esperado'])) $lotes[$t]['integral']++;
                elseif ($l['resolucao_divergencia'] !== 'perdoada') $lotes[$t]['pendente']++;
            }
        }
        $ajustes = [];
        foreach (Database::all('SELECT turma_id, COALESCE(SUM(pontos),0) AS p FROM pontuacao_ajustes GROUP BY turma_id') as $a) {
            $ajustes[$a['turma_id']] = (float) $a['p'];
        }
        $out = [];
        foreach ($turmas as $t) {
            $id = $t['id'];
            $r = $rifas[$id] ?? [];
            $atrasados = (int) ($r['atrasados'] ?? 0) + (int) ($r['fora_prazo'] ?? 0);
            $out[$id] = [
                'turma_id'    => $id,
                'turma_nome'  => $t['nome'],
                'doacoes'     => $doacoes[$id] ?? [],
                // Alimentos avulsos ficam fora do total de itens: só pontuam pela regra por kg (ou por categoria), se o diretor ativar.
                'itens'       => array_sum(array_diff_key($doacoes[$id] ?? [], array_flip(Produto::POR_KG))),
                'kg'          => $kg[$id] ?? 0.0,
                'entregues'   => (int) ($r['entregues'] ?? 0),
                'vendidas'    => (int) ($r['vendidas'] ?? 0),
                'percentual'  => (float) ($r['percentual'] ?? 0),
                'arrecadado'  => (float) ($r['arrecadado'] ?? 0),
                'no_prazo'    => (int) ($r['no_prazo'] ?? 0),
                'atrasados'   => $atrasados,
                'integral'    => $lotes[$id]['integral'] ?? 0,
                'pag_pendente'=> $lotes[$id]['pendente'] ?? 0,
                'ajustes'     => $ajustes[$id] ?? 0,
            ];
        }
        return $out;
    }

    /** Calcula a pontuação de todas as turmas com detalhamento por regra. */
    public static function ranking(string $ordem = 'pontos'): array
    {
        $regras = self::regras(true);
        $metas = self::metas(true);
        $rows = [];
        foreach (self::metricas() as $m) {
            $det = [];
            $total = 0.0;
            foreach ($regras as $rg) {
                $pts = (float) $rg['pontos'];
                $base = 0;
                switch ($rg['tipo']) {
                    case 'doacao_item':
                        $base = (!$rg['parametro'] || $rg['parametro'] === 'todas') ? $m['itens'] : ($m['doacoes'][$rg['parametro']] ?? 0);
                        break;
                    case 'doacao_kg':          $base = $m['kg']; break;
                    case 'rifa_vendida':       $base = $m['vendidas']; break;
                    case 'percentual_vendas':  $base = $m['percentual']; break;
                    case 'valor_arrecadado':   $base = $m['arrecadado']; break;
                    case 'prestacao_no_prazo': $base = $m['no_prazo']; break;
                    case 'prestacao_atraso':   $base = $m['atrasados']; break;
                    case 'pagamento_integral': $base = $m['integral']; break;
                    case 'pagamento_pendente': $base = $m['pag_pendente']; break;
                }
                $v = round($base * $pts, 2);
                if ($v != 0) {
                    $det[] = ['nome' => $rg['nome'], 'base' => $base, 'pontos' => $v];
                }
                $total += $v;
            }
            $metasAtingidas = [];
            foreach ($metas as $mt) {
                $valor = match ($mt['tipo']) {
                    'itens_total'       => $m['itens'],
                    'itens_categoria'   => $m['doacoes'][$mt['categoria']] ?? 0,
                    'rifas_vendidas'    => $m['vendidas'],
                    'valor_arrecadado'  => $m['arrecadado'],
                    'percentual_vendas' => $m['percentual'],
                    default             => 0,
                };
                // Metas só somam pontos: não alcançar não tira pontos.
                if ($valor >= (float) $mt['alvo'] && (float) $mt['alvo'] > 0) {
                    $metasAtingidas[] = $mt['nome'];
                    $det[] = ['nome' => 'Meta: ' . $mt['nome'], 'base' => $valor, 'pontos' => (float) $mt['pontos']];
                    $total += (float) $mt['pontos'];
                }
            }
            if ($m['ajustes'] != 0) {
                $det[] = ['nome' => 'Ajustes manuais', 'base' => null, 'pontos' => $m['ajustes']];
                $total += $m['ajustes'];
            }
            $rows[] = $m + ['pontos' => round($total, 2), 'detalhes' => $det, 'metas' => $metasAtingidas];
        }

        $key = $ordem === 'vendidas' ? 'vendidas' : 'pontos';
        usort($rows, function ($a, $b) use ($key) {
            $c = $b[$key] <=> $a[$key];
            return $c !== 0 ? $c : $b['pontos'] <=> $a['pontos'];
        });
        foreach ($rows as $i => &$r) {
            $r['posicao'] = $i + 1;
        }
        unset($r);
        self::registrarDia($rows);
        return $rows;
    }

    /** Guarda a pontuação do dia de cada turma (base do gráfico de evolução). */
    private static function registrarDia(array $rows): void
    {
        static $feito = false;
        if ($feito) return;
        $feito = true;
        try {
            Database::transaction(function () use ($rows) {
                Database::run('DELETE FROM pontuacao_historico WHERE data = :d', [':d' => today()]);
                foreach ($rows as $r) {
                    Database::insert('pontuacao_historico', ['turma_id' => $r['turma_id'], 'data' => today(), 'pontos' => $r['pontos']]);
                }
            });
        } catch (Throwable $e) {
            // tabela ainda não criada (instalação antiga): rode php database/install.php
        }
    }

    /** Evolução da pontuação das turmas nos últimos N dias (dias sem registro repetem o último valor). */
    public static function evolucao(int $dias = 14, int $maxTurmas = 5): array
    {
        $inicio = date('Y-m-d', strtotime('-' . ($dias - 1) . ' days'));
        try {
            $rows = Database::all(
                'SELECT h.turma_id, t.nome, h.data, h.pontos FROM pontuacao_historico h JOIN turmas t ON t.id = h.turma_id
                 WHERE h.data >= :i ORDER BY h.data',
                [':i' => $inicio]
            );
        } catch (Throwable $e) {
            return ['labels' => [], 'series' => []];
        }
        $map = [];
        $nomes = [];
        foreach ($rows as $r) {
            $map[$r['turma_id']][$r['data']] = (float) $r['pontos'];
            $nomes[$r['turma_id']] = $r['nome'];
        }
        // turmas com mais pontos hoje
        uasort($map, fn($a, $b) => end($b) <=> end($a));
        $labels = [];
        $series = [];
        $cores = ['#c99712', '#7457e0', '#2f6fe4', '#0f9d6b', '#d42a42'];
        for ($i = 0; $i < $dias; $i++) $labels[] = date('d/m', strtotime("$inicio +$i days"));
        foreach (array_slice($map, 0, $maxTurmas, true) as $tid => $dados) {
            $vals = [];
            $ult = 0;
            for ($i = 0; $i < $dias; $i++) {
                $d = date('Y-m-d', strtotime("$inicio +$i days"));
                $ult = $dados[$d] ?? $ult;
                $vals[] = $ult;
            }
            $series[] = ['name' => $nomes[$tid], 'color' => $cores[count($series) % 5], 'values' => $vals];
        }
        return ['labels' => $labels, 'series' => $series];
    }
}
