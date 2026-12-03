<?php
/**
 * Construtor de relatórios: gera uma estrutura única que é renderizada em tela, PDF, Excel ou CSV.
 *
 * Estrutura: ['titulo', 'subtitulo', 'resumo' => [[rótulo, valor formatado]], 'secoes' => [[
 *     'titulo', 'colunas' => [[nome, tipo]], 'linhas' => [[...]], 'total' => [...] ]]]
 * Tipos de coluna: text | int | money | pct | date
 */
class Relatorio
{
    /** Tipos disponíveis: chave => [título, descrição, ícone, módulo exigido] */
    public const TIPOS = [
        'estoque'    => ['Estoque', 'Saldo atual por produto, lote e turma', 'box', 'estoque'],
        'doacoes'    => ['Doações', 'Arrecadação por turma e categoria', 'gift', 'estoque'],
        'produtos'   => ['Produtos por lote', 'Todos os lotes e itens registrados', 'layers', 'estoque'],
        'validade'   => ['Validade', 'Produtos vencidos e próximos do vencimento', 'calendar', 'estoque'],
        'turma'      => ['Por turma', 'Relatório completo de uma turma', 'school', 'turmas'],
        'rifas'      => ['Rifas e prestação de contas', 'Lotes, vendas, devoluções e valores', 'ticket', 'rifas'],
        'pontuacao'  => ['Pontuação e ranking', 'Classificação das turmas', 'trophy', 'pontuacao'],
        'financeiro' => ['Financeiro', 'Entradas, saídas, divisão e saldo', 'wallet', 'financeiro'],
        'familias'   => ['Famílias e entregas', 'Lista de famílias para o dia do evento', 'home', 'familias'],
    ];

    public static function fmt($v, string $tipo): string
    {
        if ($v === null || $v === '') return '—';
        return match ($tipo) {
            'int'   => num($v),
            'money' => money($v),
            'pct'   => pct($v),
            'date'  => br_date((string) $v),
            default => (string) $v,
        };
    }

    public static function build(string $tipo, array $p = []): array
    {
        $turmaId = $p['turma_id'] ?? null;
        $turmaNome = $turmaId ? Database::value('SELECT nome FROM turmas WHERE id = :id', [':id' => $turmaId]) : null;
        $escopo = $turmaNome ? "Turma: $turmaNome" : 'Escola toda';

        switch ($tipo) {
            case 'estoque':
                $rows = Produto::list(['turma_id' => $turmaId, 'categoria' => $p['categoria'] ?? null]);
                $t = Produto::totais($turmaId);
                return [
                    'titulo' => 'Relatório de Estoque', 'subtitulo' => $escopo,
                    'resumo' => [['Itens arrecadados', num($t['doado'])], ['Em estoque', num($t['estoque'])], ['Lotes', num($t['lotes'])], ['Vencidos em estoque', num($t['vencidos'])]],
                    'secoes' => [[
                        'titulo' => 'Produtos',
                        'colunas' => [['Produto', 'text'], ['Categoria', 'text'], ['Detalhes', 'text'], ['Lote', 'text'], ['Turma', 'text'], ['Qualidade', 'text'], ['Validade', 'date'], ['Recebido', 'int'], ['Saldo', 'int']],
                        'linhas' => array_map(fn($r) => [$r['descricao'], Produto::catLabel($r['categoria']), Produto::detalhe($r), $r['lote_codigo'], $r['turma_nome'], Produto::QUALIDADE[$r['qualidade']] ?? '', $r['validade'], $r['quantidade_inicial'], $r['quantidade']], $rows),
                        'total' => ['Total', '', '', '', '', '', '', array_sum(array_column($rows, 'quantidade_inicial')), array_sum(array_column($rows, 'quantidade'))],
                    ]],
                ];

            case 'doacoes':
                $pt = Produto::porTurma();
                $cats = Produto::categorias();
                $cols = [['Turma', 'text']];
                foreach ($cats as $c) $cols[] = [$c[0], 'int'];
                $cols[] = ['Total', 'int'];
                $cols[] = ['Em estoque', 'int'];
                $linhas = [];
                $tot = array_fill(0, count($cols), 0);
                $tot[0] = 'Total';
                foreach ($pt as $r) {
                    $l = [$r['nome']];
                    foreach (array_keys($cats) as $i => $k) { $l[] = $r['cats'][$k]; $tot[$i + 1] += $r['cats'][$k]; }
                    $l[] = $r['total']; $l[] = $r['estoque'];
                    $tot[count($cats) + 1] += $r['total']; $tot[count($cats) + 2] += $r['estoque'];
                    $linhas[] = $l;
                }
                $evo = Produto::evolucao(30);
                return [
                    'titulo' => 'Relatório de Doações', 'subtitulo' => 'Arrecadação por turma e categoria',
                    'resumo' => array_map(fn($c) => [$c['label'], num($c['doado'])], array_values(array_intersect_key(Produto::totaisPorCategoria(), $cats))),
                    'secoes' => [
                        ['titulo' => 'Doações por turma', 'colunas' => $cols, 'linhas' => $linhas, 'total' => $tot],
                        ['titulo' => 'Evolução diária (30 dias)', 'colunas' => [['Dia', 'text'], ['Itens', 'int']], 'linhas' => array_map(fn($e) => [$e['label'], $e['value']], array_filter($evo, fn($e) => $e['value'] > 0))],
                    ],
                ];

            case 'produtos':
                $lotes = Produto::lotes($turmaId);
                return [
                    'titulo' => 'Relatório de Produtos por Lote', 'subtitulo' => $escopo,
                    'resumo' => [['Lotes', num(count($lotes))], ['Unidades recebidas', num(array_sum(array_column($lotes, 'total_inicial')))]],
                    'secoes' => [[
                        'titulo' => 'Lotes',
                        'colunas' => [['Código', 'text'], ['Categoria', 'text'], ['Turma', 'text'], ['Produtos', 'int'], ['Recebido', 'int'], ['Saldo', 'int'], ['Registrado por', 'text'], ['Data', 'date']],
                        'linhas' => array_map(fn($l) => [$l['codigo'], Produto::catLabel($l['categoria']), $l['turma_nome'], $l['itens'], $l['total_inicial'], $l['total_atual'], $l['usuario_nome'], $l['criado_em']], $lotes),
                    ]],
                ];

            case 'validade':
                $venc = Produto::list(['turma_id' => $turmaId, 'validade' => 'vencido', 'em_estoque' => 1]);
                $prox = Produto::list(['turma_id' => $turmaId, 'validade' => 'proximo', 'em_estoque' => 1]);
                usort($prox, fn($a, $b) => strcmp($a['validade'], $b['validade']));
                $cols = [['Produto', 'text'], ['Lote', 'text'], ['Turma', 'text'], ['Validade', 'date'], ['Dias', 'int'], ['Saldo', 'int']];
                $map = fn($r) => [$r['descricao'], $r['lote_codigo'], $r['turma_nome'], $r['validade'], days_between(today(), $r['validade']), $r['quantidade']];
                return [
                    'titulo' => 'Relatório de Validade', 'subtitulo' => $escopo . ' · alerta de ' . Settings::int('validade_alerta_dias') . ' dias',
                    'resumo' => [['Vencidos em estoque', num(count($venc))], ['Próximos do vencimento', num(count($prox))]],
                    'secoes' => [
                        ['titulo' => 'Vencidos', 'colunas' => $cols, 'linhas' => array_map($map, $venc)],
                        ['titulo' => 'Próximos do vencimento', 'colunas' => $cols, 'linhas' => array_map($map, $prox)],
                    ],
                ];

            case 'turma':
                if (!$turmaId) {
                    $rows = Database::all("SELECT t.nome, t.lider_nome,
                        (SELECT COALESCE(SUM(quantidade_inicial),0) FROM produtos p WHERE p.turma_id = t.id) doado,
                        (SELECT COALESCE(SUM(quantidade),0) FROM produtos p WHERE p.turma_id = t.id) estoque,
                        (SELECT COUNT(*) FROM lotes_produtos l WHERE l.turma_id = t.id) lotes
                        FROM turmas t WHERE t.ativo = 1 ORDER BY t.nome");
                    $rf = [];
                    foreach (Rifa::resumoPorTurma() as $r) $rf[$r['turma_nome']] = $r;
                    return [
                        'titulo' => 'Relatório por Turma', 'subtitulo' => 'Comparação entre turmas',
                        'resumo' => [['Turmas ativas', num(count($rows))]],
                        'secoes' => [[
                            'titulo' => 'Turmas',
                            'colunas' => [['Turma', 'text'], ['Líder', 'text'], ['Lotes', 'int'], ['Itens doados', 'int'], ['Em estoque', 'int'], ['Rifas vendidas', 'int'], ['% vendas', 'pct'], ['Arrecadado', 'money']],
                            'linhas' => array_map(fn($r) => [$r['nome'], $r['lider_nome'], $r['lotes'], $r['doado'], $r['estoque'], $rf[$r['nome']]['vendidas'] ?? 0, $rf[$r['nome']]['percentual'] ?? 0, $rf[$r['nome']]['arrecadado'] ?? 0], $rows),
                        ]],
                    ];
                }
                $cats = Produto::totaisPorCategoria($turmaId);
                $rt = Rifa::totais($turmaId);
                return [
                    'titulo' => 'Relatório da Turma', 'subtitulo' => $turmaNome,
                    'resumo' => [['Itens doados', num(Produto::totais($turmaId)['doado'])], ['Rifas vendidas', num($rt['vendidas'])], ['Arrecadado (rifas)', money($rt['arrecadado'])], ['Pendente', money($rt['pendente'])]],
                    'secoes' => [
                        ['titulo' => 'Doações por categoria', 'colunas' => [['Categoria', 'text'], ['Registros', 'int'], ['Doado', 'int'], ['Em estoque', 'int']],
                         'linhas' => array_map(fn($c) => [$c['label'], $c['itens'], $c['doado'], $c['estoque']], array_values(array_intersect_key($cats, Produto::categorias())))],
                        ['titulo' => 'Lotes de rifas', 'colunas' => [['Lote', 'text'], ['Status', 'text'], ['Entregues', 'int'], ['Vendidas', 'int'], ['Devolvidas', 'int'], ['Esperado', 'money'], ['Recebido', 'money'], ['Prazo', 'date'], ['Regularização', 'date']],
                         'linhas' => array_map(fn($l) => [$l['codigo'], Rifa::STATUS[$l['status']][0], $l['quantidade'], $l['qtd_vendida'], $l['qtd_devolvida'], $l['valor_esperado'], $l['valor_entregue'], $l['data_prevista'], $l['data_prevista_2']], Rifa::list(['turma_id' => $turmaId]))],
                        ['titulo' => 'Produtos', 'colunas' => [['Produto', 'text'], ['Categoria', 'text'], ['Lote', 'text'], ['Validade', 'date'], ['Recebido', 'int'], ['Saldo', 'int']],
                         'linhas' => array_map(fn($r) => [$r['descricao'], Produto::catLabel($r['categoria']), $r['lote_codigo'], $r['validade'], $r['quantidade_inicial'], $r['quantidade']], Produto::list(['turma_id' => $turmaId]))],
                    ],
                ];

            case 'rifas':
                $t = Rifa::totais();
                $res = Rifa::resumoPorTurma();
                $lotes = Rifa::list(['turma_id' => $turmaId]);
                return [
                    'titulo' => 'Relatório de Rifas e Prestação de Contas', 'subtitulo' => $escopo . ' · valor unitário padrão ' . money(Settings::float('rifa_valor')),
                    'resumo' => [['Entregues', num($t['entregues'])], ['Vendidas', num($t['vendidas']) . ' (' . pct($t['percentual']) . ')'], ['Recebido', money($t['arrecadado'])], ['Pendente', money($t['pendente'])]],
                    'secoes' => [
                        ['titulo' => 'Resumo por turma', 'colunas' => [['Turma', 'text'], ['Lotes', 'int'], ['Entregues', 'int'], ['Vendidas', 'int'], ['Devolvidas', 'int'], ['Perdidas', 'int'], ['% vendas', 'pct'], ['Esperado', 'money'], ['Recebido', 'money'], ['Pendente', 'money']],
                         'linhas' => array_map(fn($r) => [$r['turma_nome'], $r['lotes'], $r['entregues'], $r['vendidas'], $r['devolvidas'], $r['perdidas'], $r['percentual'], $r['esperado'], $r['arrecadado'], $r['pendente_valor']], $res),
                         'total' => ['Total', array_sum(array_column($res, 'lotes')), $t['entregues'], $t['vendidas'], $t['devolvidas'], $t['perdidas'], $t['percentual'], $t['esperado'], $t['arrecadado'], $t['pendente']]],
                        ['titulo' => 'Lotes', 'colunas' => [['Lote', 'text'], ['Turma', 'text'], ['Líder', 'text'], ['Status', 'text'], ['Entregues', 'int'], ['Vendidas', 'int'], ['Devolvidas', 'int'], ['Perdidas', 'int'], ['Esperado', 'money'], ['Entregue', 'money'], ['Diferença', 'money'], ['Entrega', 'date'], ['Prazo', 'date'], ['Regularização', 'date'], ['Prestação', 'date']],
                         'linhas' => array_map(fn($l) => [$l['codigo'], $l['turma_nome'], $l['lider_nome'], Rifa::STATUS[$l['status']][0], $l['quantidade'], $l['qtd_vendida'], $l['qtd_devolvida'], $l['qtd_perdida'], $l['valor_esperado'], $l['valor_entregue'], $l['diferenca'], $l['data_entrega'], $l['data_prevista'], $l['data_prevista_2'], $l['data_prestacao']], $lotes)],
                    ],
                ];

            case 'pontuacao':
                $rk = Pontuacao::ranking($p['ordem'] ?? 'pontos');
                return [
                    'titulo' => 'Relatório de Pontuação e Ranking', 'subtitulo' => 'Documento restrito à direção',
                    'resumo' => array_map(fn($r) => [$r['posicao'] . 'º ' . $r['turma_nome'], num($r['pontos']) . ' pts'], array_slice($rk, 0, 3)),
                    'secoes' => [
                        ['titulo' => 'Classificação', 'colunas' => [['Posição', 'int'], ['Turma', 'text'], ['Pontos', 'int'], ['Itens doados', 'int'], ['Rifas vendidas', 'int'], ['% vendas', 'pct'], ['Arrecadado', 'money'], ['No prazo', 'int'], ['Atrasos', 'int'], ['Metas', 'text']],
                         'linhas' => array_map(fn($r) => [$r['posicao'], $r['turma_nome'], $r['pontos'], $r['itens'], $r['vendidas'], $r['percentual'], $r['arrecadado'], $r['no_prazo'], $r['atrasados'], implode(', ', $r['metas'])], $rk)],
                        ['titulo' => 'Regras ativas', 'colunas' => [['Regra', 'text'], ['Critério', 'text'], ['Pontos', 'text']],
                         'linhas' => array_map(fn($r) => [$r['nome'], Pontuacao::TIPOS[$r['tipo']][0] ?? $r['tipo'], num($r['pontos'], 1)], Pontuacao::regras(true))],
                    ],
                ];

            case 'financeiro':
                $periodo = ['de' => $p['de'] ?? null, 'ate' => $p['ate'] ?? null];
                $r = Financeiro::resumo($periodo);
                $movs = Financeiro::list($periodo);
                return [
                    'titulo' => 'Relatório Financeiro', 'subtitulo' => 'Divisão: ' . pct($r['perc_turma'], 0) . ' turmas / ' . pct($r['perc_escola'], 0) . ' escola',
                    'resumo' => [['Entradas', money($r['entradas'])], ['Saídas', money($r['saidas'])], ['Saldo final', money($r['saldo'])], ['A repassar às turmas', money($r['repasse_pendente'])]],
                    'secoes' => [
                        ['titulo' => 'Lançamentos', 'colunas' => [['Data', 'date'], ['Tipo', 'text'], ['Categoria', 'text'], ['Descrição', 'text'], ['Turma', 'text'], ['Valor', 'money']],
                         'linhas' => array_map(fn($m) => [$m['data'], $m['tipo'] === 'entrada' ? 'Entrada' : 'Saída', Financeiro::catLabel($m['categoria']), $m['descricao'], $m['turma_nome'], $m['tipo'] === 'entrada' ? $m['valor'] : -$m['valor']], $movs),
                         'total' => ['Saldo', '', '', '', '', Financeiro::fromCents(array_sum(array_map(fn($m) => ($m['tipo'] === 'entrada' ? 1 : -1) * Financeiro::toCents($m['valor']), $movs)))]],
                        ['titulo' => 'Divisão por turma', 'colunas' => [['Turma', 'text'], ['Arrecadado', 'money'], ['Parte da turma', 'money'], ['Parte da escola', 'money'], ['Repassado', 'money'], ['A repassar', 'money']],
                         'linhas' => array_map(fn($d) => [$d['nome'], $d['arrecadado'], $d['parte_turma'], $d['parte_escola'], $d['repassado'], $d['a_repassar']], Financeiro::divisaoPorTurma($periodo))],
                    ],
                ];

            case 'familias':
                $rows = Database::all(
                    "SELECT f.*, e.nome AS escola_nome, (SELECT COUNT(*) FROM familia_integrantes i WHERE i.familia_id = f.id) AS integrantes,
                            (SELECT MAX(criado_em) FROM familia_entregas en WHERE en.familia_id = f.id AND en.estornada = 0) AS entregue_em,
                            (SELECT recebido_por FROM familia_entregas en WHERE en.familia_id = f.id AND en.estornada = 0 ORDER BY en.id DESC LIMIT 1) AS recebido_por
                     FROM familias f LEFT JOIN escolas e ON e.id = f.escola_id ORDER BY e.nome, f.responsavel_nome"
                );
                $ent = count(array_filter($rows, fn($r) => $r['status'] === 'entregue'));
                return [
                    'titulo' => 'Relatório de Famílias e Entregas', 'subtitulo' => 'Lista para conferência no dia do evento',
                    'resumo' => [['Famílias', num(count($rows))], ['Cestas entregues', num($ent)], ['Pendentes', num(count($rows) - $ent)]],
                    'secoes' => [[
                        'titulo' => 'Famílias',
                        'colunas' => [['Cesta', 'text'], ['Responsável', 'text'], ['Documento', 'text'], ['Escola', 'text'], ['Integrantes', 'int'], ['Coleta', 'text'], ['Status', 'text'], ['Recebido por', 'text'], ['Entregue em', 'text']],
                        'linhas' => array_map(fn($r) => [$r['cesta_codigo'], $r['responsavel_nome'], $r['responsavel_documento'], $r['escola_nome'], $r['integrantes'], $r['coleta_nome'], FamiliasController::STATUS[$r['status']][0], $r['recebido_por'], $r['entregue_em'] ? br_datetime($r['entregue_em']) : ''], $rows),
                    ]],
                ];

            case 'lote_rifa':
                $l = Rifa::find((int) ($p['id'] ?? 0));
                if (!$l) return ['titulo' => 'Lote não encontrado', 'subtitulo' => '', 'resumo' => [], 'secoes' => []];
                return [
                    'titulo' => 'Comprovante de Prestação de Contas', 'subtitulo' => 'Lote ' . $l['codigo'] . ' · ' . $l['turma_nome'],
                    'resumo' => [['Status', Rifa::STATUS[$l['status']][0]], ['Valor esperado', money($l['valor_esperado'])], ['Valor entregue', money($l['valor_entregue'])], ['Diferença', money($l['diferenca'])]],
                    'secoes' => [
                        ['titulo' => 'Dados do lote', 'colunas' => [['Campo', 'text'], ['Valor', 'text']], 'linhas' => [
                            ['Turma responsável', $l['turma_nome']], ['Líder responsável', $l['lider_nome']], ['Recebido na turma por', $l['recebedor_turma']],
                            ['Quantidade de rifas entregues', num($l['quantidade'])], ['Valor unitário', money($l['valor_unitario'])],
                            ['Data de entrega', br_date($l['data_entrega'])], ['Data prevista para prestação', br_date($l['data_prevista'])],
                            ['Prazo para regularização', br_date($l['data_prevista_2'])],
                            ['Rifas vendidas', num($l['qtd_vendida'])], ['Rifas devolvidas', num($l['qtd_devolvida'])], ['Rifas perdidas', num($l['qtd_perdida'])],
                            ['Valor que deveria ser entregue', money($l['valor_esperado'])], ['Valor efetivamente entregue', money($l['valor_entregue'])],
                            ['Diferença', money($l['diferenca'])], ['Data da prestação de contas', br_date($l['data_prestacao'])],
                            ['Prestado por', $l['prestacao_responsavel']], ['Recebido por', $l['recebedor_nome']], ['Observações', $l['observacoes']],
                        ]],
                        ['titulo' => 'Histórico', 'colunas' => [['Data', 'text'], ['Ação', 'text'], ['Usuário', 'text'], ['Detalhes', 'text']],
                         'linhas' => array_map(fn($h) => [br_datetime($h['criado_em']), $h['acao'], $h['usuario_nome'] ?? 'Sistema', $h['detalhes']], Rifa::historicoLote((int) $l['id']))],
                    ],
                ];
        }
        return ['titulo' => 'Relatório', 'subtitulo' => '', 'resumo' => [], 'secoes' => []];
    }
}
