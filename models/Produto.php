<?php
/**
 * Produtos, lotes de produtos e movimentações de estoque.
 */
class Produto
{
    public const CATEGORIAS = [
        'alimento'  => ['Alimentos', 'apple', '#16a34a'],
        'roupa'     => ['Roupas', 'shirt', '#2563eb'],
        'brinquedo' => ['Brinquedos', 'gift', '#d97706'],
        'higiene'   => ['Higiene', 'droplet', '#0891b2'],
    ];

    public const QUALIDADE = ['boa' => 'Boa', 'ruim' => 'Ruim'];

    /** Faixas etárias e tamanhos de roupa definidos no planejamento. */
    public const ROUPA_FAIXAS = [
        'bebe'        => ['Bebê', ['RN', 'PP', 'MM', 'GG']],
        'crianca'     => ['Criança', ['PP', 'MM', 'GG']],
        'adolescente' => ['Adolescente', ['P', 'M', 'G']],
        'adulto'      => ['Adulto', ['P', 'M', 'G']],
    ];

    public const BRINQUEDO_FAIXAS = ['0-4' => '0–4 anos', '5+' => '5+ anos'];

    public const ALIMENTO_TIPOS = [
        'nao_perecivel' => 'Não perecível',
        'perecivel'     => 'Perecível',
        'bebida'        => 'Bebidas',
        'outros'        => 'Outros',
    ];

    public static function categorias(): array
    {
        $c = self::CATEGORIAS;
        if (Settings::get('modulo_higiene', '1') !== '1') unset($c['higiene']);
        return $c;
    }

    public static function catLabel(?string $c): string
    {
        return self::CATEGORIAS[$c][0] ?? (string) $c;
    }

    public static function detalhe(array $p): string
    {
        $parts = [];
        if ($p['categoria'] === 'roupa') {
            if ($p['faixa_etaria']) $parts[] = self::ROUPA_FAIXAS[$p['faixa_etaria']][0] ?? $p['faixa_etaria'];
            if ($p['tamanho']) $parts[] = 'Tam. ' . $p['tamanho'];
        } elseif ($p['categoria'] === 'brinquedo') {
            if ($p['faixa_etaria']) $parts[] = self::BRINQUEDO_FAIXAS[$p['faixa_etaria']] ?? $p['faixa_etaria'];
        } elseif ($p['categoria'] === 'alimento') {
            if ($p['subcategoria']) $parts[] = self::ALIMENTO_TIPOS[$p['subcategoria']] ?? $p['subcategoria'];
        }
        return implode(' · ', $parts);
    }

    /** Situação de validade: ok | proximo | vencido | null */
    public static function situacaoValidade(?string $validade): ?string
    {
        if (!$validade) return null;
        $hoje = today();
        if ($validade < $hoje) return 'vencido';
        $limite = date('Y-m-d', strtotime('+' . Settings::int('validade_alerta_dias') . ' days'));
        return $validade <= $limite ? 'proximo' : 'ok';
    }

    public static function validadeBadge(?string $validade): string
    {
        $s = self::situacaoValidade($validade);
        if ($s === null) return '<span class="muted">—</span>';
        $txt = br_date($validade);
        if ($s === 'vencido') return badge('Vencido · ' . $txt, 'danger');
        if ($s === 'proximo') {
            $d = days_between(today(), $validade);
            return badge($txt . ' · ' . $d . 'd', 'warning');
        }
        return '<span>' . e($txt) . '</span>';
    }

    public static function nextLoteCodigo(string $categoria): string
    {
        $prefix = strtoupper(substr($categoria, 0, 3));
        $n = (int) Database::value('SELECT COUNT(*) FROM lotes_produtos') + 1;
        do {
            $code = 'LT-' . $prefix . '-' . str_pad((string) $n, 4, '0', STR_PAD_LEFT);
            $n++;
        } while (Database::value('SELECT COUNT(*) FROM lotes_produtos WHERE codigo = :c', [':c' => $code]));
        return $code;
    }

    public static function find(int $id): ?array
    {
        return Database::one(
            'SELECT p.*, l.codigo AS lote_codigo, t.nome AS turma_nome, u.nome AS usuario_nome
             FROM produtos p JOIN lotes_produtos l ON l.id = p.lote_id JOIN turmas t ON t.id = p.turma_id
             LEFT JOIN usuarios u ON u.id = p.usuario_id WHERE p.id = :id',
            [':id' => $id]
        );
    }

    public static function list(array $f = []): array
    {
        $w = ['1=1'];
        $p = [];
        if (!empty($f['turma_id']))  { $w[] = 'p.turma_id = :t'; $p[':t'] = $f['turma_id']; }
        if (!empty($f['categoria'])) { $w[] = 'p.categoria = :c'; $p[':c'] = $f['categoria']; }
        if (!empty($f['lote_id']))   { $w[] = 'p.lote_id = :l'; $p[':l'] = $f['lote_id']; }
        if (!empty($f['q'])) {
            $w[] = '(p.descricao LIKE :q OR l.codigo LIKE :q)';
            $p[':q'] = '%' . $f['q'] . '%';
        }
        if (!empty($f['validade'])) {
            $limite = date('Y-m-d', strtotime('+' . Settings::int('validade_alerta_dias') . ' days'));
            if ($f['validade'] === 'vencido') { $w[] = 'p.validade < :h'; $p[':h'] = today(); }
            if ($f['validade'] === 'proximo') { $w[] = 'p.validade >= :h AND p.validade <= :lim'; $p[':h'] = today(); $p[':lim'] = $limite; }
        }
        if (!empty($f['em_estoque'])) $w[] = 'p.quantidade > 0';
        return Database::all(
            'SELECT p.*, l.codigo AS lote_codigo, t.nome AS turma_nome
             FROM produtos p JOIN lotes_produtos l ON l.id = p.lote_id JOIN turmas t ON t.id = p.turma_id
             WHERE ' . implode(' AND ', $w) . ' ORDER BY p.id DESC',
            $p
        );
    }

    public static function lotes(?int $turmaId = null): array
    {
        $w = $turmaId ? 'WHERE l.turma_id = :t' : '';
        return Database::all(
            "SELECT l.*, t.nome AS turma_nome, u.nome AS usuario_nome,
                    COUNT(p.id) AS itens, COALESCE(SUM(p.quantidade_inicial),0) AS total_inicial, COALESCE(SUM(p.quantidade),0) AS total_atual
             FROM lotes_produtos l JOIN turmas t ON t.id = l.turma_id
             LEFT JOIN usuarios u ON u.id = l.usuario_id
             LEFT JOIN produtos p ON p.lote_id = l.id
             $w GROUP BY l.id, l.codigo, l.turma_id, l.categoria, l.observacoes, l.usuario_id, l.criado_em, t.nome, u.nome
             ORDER BY l.id DESC",
            $turmaId ? [':t' => $turmaId] : []
        );
    }

    /** Registra uma movimentação e atualiza o saldo do produto. */
    public static function movimentar(int $produtoId, string $tipo, int $qtd, string $motivo = ''): void
    {
        $p = Database::one('SELECT * FROM produtos WHERE id = :id', [':id' => $produtoId]);
        if (!$p) throw new RuntimeException('Produto não encontrado.');
        if ($qtd <= 0) throw new RuntimeException('Informe uma quantidade maior que zero.');
        $saldo = (int) $p['quantidade'];
        $novo = $tipo === 'saida' ? $saldo - $qtd : $saldo + $qtd;
        if ($novo < 0) throw new RuntimeException("Saldo insuficiente. Disponível: $saldo.");
        Database::update('produtos', $produtoId, ['quantidade' => $novo, 'atualizado_em' => now()]);
        Database::insert('movimentacoes_estoque', [
            'produto_id' => $produtoId, 'tipo' => $tipo, 'quantidade' => $qtd,
            'motivo' => $motivo, 'usuario_id' => Auth::id(), 'criado_em' => now(),
        ]);
    }

    public static function movimentacoes(array $f = [], int $limit = 300): array
    {
        $w = ['1=1'];
        $p = [];
        if (!empty($f['turma_id']))   { $w[] = 'pr.turma_id = :t'; $p[':t'] = $f['turma_id']; }
        if (!empty($f['produto_id'])) { $w[] = 'm.produto_id = :p'; $p[':p'] = $f['produto_id']; }
        if (!empty($f['tipo']))       { $w[] = 'm.tipo = :tp'; $p[':tp'] = $f['tipo']; }
        return Database::all(
            'SELECT m.*, pr.descricao, pr.categoria, t.nome AS turma_nome, u.nome AS usuario_nome, l.codigo AS lote_codigo
             FROM movimentacoes_estoque m
             JOIN produtos pr ON pr.id = m.produto_id
             JOIN lotes_produtos l ON l.id = pr.lote_id
             JOIN turmas t ON t.id = pr.turma_id
             LEFT JOIN usuarios u ON u.id = m.usuario_id
             WHERE ' . implode(' AND ', $w) . ' ORDER BY m.id DESC LIMIT ' . (int) $limit,
            $p
        );
    }

    /** Totais por categoria (doado = quantidade inicial; estoque = saldo atual). */
    public static function totaisPorCategoria(?int $turmaId = null): array
    {
        $w = $turmaId ? 'WHERE turma_id = :t' : '';
        $rows = Database::all(
            "SELECT categoria, COUNT(*) AS itens, COALESCE(SUM(quantidade_inicial),0) AS doado, COALESCE(SUM(quantidade),0) AS estoque
             FROM produtos $w GROUP BY categoria",
            $turmaId ? [':t' => $turmaId] : []
        );
        $out = [];
        foreach (self::CATEGORIAS as $k => $c) {
            $out[$k] = ['label' => $c[0], 'color' => $c[2], 'itens' => 0, 'doado' => 0, 'estoque' => 0];
        }
        foreach ($rows as $r) {
            if (isset($out[$r['categoria']])) {
                $out[$r['categoria']] = array_merge($out[$r['categoria']], [
                    'itens' => (int) $r['itens'], 'doado' => (int) $r['doado'], 'estoque' => (int) $r['estoque'],
                ]);
            }
        }
        return $out;
    }

    public static function totais(?int $turmaId = null): array
    {
        $p = $turmaId ? [':t' => $turmaId] : [];
        $w = $turmaId ? ' AND turma_id = :t' : '';
        $limite = date('Y-m-d', strtotime('+' . Settings::int('validade_alerta_dias') . ' days'));
        return [
            'doado'    => (int) Database::value("SELECT COALESCE(SUM(quantidade_inicial),0) FROM produtos WHERE 1=1$w", $p),
            'estoque'  => (int) Database::value("SELECT COALESCE(SUM(quantidade),0) FROM produtos WHERE 1=1$w", $p),
            'lotes'    => (int) Database::value('SELECT COUNT(*) FROM lotes_produtos WHERE 1=1' . $w, $p),
            'itens'    => (int) Database::value("SELECT COUNT(*) FROM produtos WHERE 1=1$w", $p),
            'proximos' => (int) Database::value("SELECT COUNT(*) FROM produtos WHERE quantidade > 0 AND validade >= :h AND validade <= :l$w", $p + [':h' => today(), ':l' => $limite]),
            'vencidos' => (int) Database::value("SELECT COUNT(*) FROM produtos WHERE quantidade > 0 AND validade < :h$w", $p + [':h' => today()]),
            'ruins'    => (int) Database::value("SELECT COALESCE(SUM(quantidade),0) FROM produtos WHERE qualidade = 'ruim'$w", $p),
        ];
    }

    /** Arrecadação (quantidade doada) por turma e categoria. */
    public static function porTurma(): array
    {
        $rows = Database::all(
            "SELECT t.id, t.nome, p.categoria, COALESCE(SUM(p.quantidade_inicial),0) AS doado, COALESCE(SUM(p.quantidade),0) AS estoque
             FROM turmas t LEFT JOIN produtos p ON p.turma_id = t.id
             WHERE t.ativo = 1 GROUP BY t.id, t.nome, p.categoria ORDER BY t.nome"
        );
        $out = [];
        foreach ($rows as $r) {
            $id = $r['id'];
            if (!isset($out[$id])) {
                $out[$id] = ['id' => $id, 'nome' => $r['nome'], 'total' => 0, 'estoque' => 0, 'cats' => array_fill_keys(array_keys(self::CATEGORIAS), 0)];
            }
            if ($r['categoria']) {
                $out[$id]['cats'][$r['categoria']] = (int) $r['doado'];
                $out[$id]['total'] += (int) $r['doado'];
                $out[$id]['estoque'] += (int) $r['estoque'];
            }
        }
        return array_values($out);
    }

    /** Evolução diária das doações (últimos N dias). */
    public static function evolucao(int $dias = 14, ?int $turmaId = null): array
    {
        $inicio = date('Y-m-d', strtotime('-' . ($dias - 1) . ' days'));
        $p = [':i' => $inicio . ' 00:00:00'];
        $w = '';
        if ($turmaId) { $w = ' AND turma_id = :t'; $p[':t'] = $turmaId; }
        $rows = Database::all(
            "SELECT SUBSTR(criado_em,1,10) AS dia, COALESCE(SUM(quantidade_inicial),0) AS total
             FROM produtos WHERE criado_em >= :i$w GROUP BY SUBSTR(criado_em,1,10)",
            $p
        );
        $map = array_column($rows, 'total', 'dia');
        $out = [];
        for ($i = 0; $i < $dias; $i++) {
            $d = date('Y-m-d', strtotime("$inicio +$i days"));
            $out[] = ['label' => date('d/m', strtotime($d)), 'value' => (int) ($map[$d] ?? 0)];
        }
        return $out;
    }
}
