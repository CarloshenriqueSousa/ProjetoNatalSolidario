<?php
/**
 * Estoque: registros de doação por turma, entradas/saídas, validade e destinação às escolas.
 */
class Produto
{
    /** Estoque do evento: cestas montadas, roupas e brinquedos. [rótulo, ícone, cor] */
    public const CATEGORIAS = [
        'cesta'     => ['Cestas básicas', 'package', '#16a34a'],
        'roupa'     => ['Roupas', 'shirt', '#2563eb'],
        'brinquedo' => ['Brinquedos', 'gift', '#d97706'],
        'alimento'  => ['Alimentos avulsos', 'box', '#b45309'],
    ];
    /** Categorias registradas em pacotes + peso total (kg). */
    public const POR_KG = ['alimento'];

    /** Peso (kg) ainda em estoque de um produto por kg: o peso registrado, proporcional ao saldo. Null se não for por kg. */
    public static function kgSaldo(array $p): ?float
    {
        if (($p['peso_kg'] ?? null) === null || (int) ($p['quantidade_inicial'] ?? 0) <= 0) return null;
        return round((float) $p['peso_kg'] * (int) $p['quantidade'] / (int) $p['quantidade_inicial'], 2);
    }

    /** Kg médio por unidade no saldo de uma turma/categoria (para estimar o peso de um lote). */
    public static function kgPorUnidade(int $turmaId, string $categoria): ?float
    {
        if (!in_array($categoria, self::POR_KG, true)) return null;
        $r = Database::one(
            'SELECT COALESCE(SUM(peso_kg * quantidade / quantidade_inicial),0) AS kg, COALESCE(SUM(quantidade),0) AS q
             FROM produtos WHERE turma_id = :t AND categoria = :c AND quantidade > 0 AND quantidade_inicial > 0 AND peso_kg IS NOT NULL',
            [':t' => $turmaId, ':c' => $categoria]
        );
        return (int) $r['q'] > 0 ? (float) $r['kg'] / (int) $r['q'] : null;
    }

    public static function kgFmt(?float $kg): string
    {
        return $kg === null ? '' : number_format($kg, 2, ',', '.') . ' kg';
    }
    /** Kits de higiene são opcionais: ficam desligados até o diretor habilitá-los nas Configurações. Validade só vale para cestas básicas. */
    public const KIT = ['kit' => ['Kits de higiene', 'layers', '#7457e0']];

    /** Categorias em uso; $todas inclui kits desligados (para exibir registros antigos). */
    public static function categorias(bool $todas = false): array
    {
        return $todas || Settings::get('kits_habilitado') === '1' ? self::CATEGORIAS + self::KIT : self::CATEGORIAS;
    }

    public const ROUPA_FAIXAS = ['crianca' => 'Criança', 'adolescente' => 'Adolescente', 'adulto' => 'Adulto'];
    public const ROUPA_GENEROS = ['masculina' => 'Masculina', 'feminina' => 'Feminina'];
    public const ROUPA_ESTADOS = ['nova' => 'Nova', 'usada' => 'Usada'];

    public const BRINQUEDO_FAIXAS = ['0-4' => '0–4 anos', '5+' => '5+ anos'];
    public const BRINQUEDO_GENEROS = ['masculino' => 'Masculino', 'feminino' => 'Feminino'];
    public const BRINQUEDO_ESTADOS = ['novo' => 'Novo', 'usado' => 'Usado'];

    /** [gêneros, faixas, estados] aceitos pela categoria. */
    public static function opcoes(string $cat): array
    {
        return match ($cat) {
            'roupa'     => [self::ROUPA_GENEROS, self::ROUPA_FAIXAS, self::ROUPA_ESTADOS],
            'brinquedo' => [self::BRINQUEDO_GENEROS, self::BRINQUEDO_FAIXAS, self::BRINQUEDO_ESTADOS],
            default     => [[], [], []],
        };
    }

    public static function catLabel(?string $c): string
    {
        return self::categorias(true)[$c][0] ?? (string) $c;
    }

    public static function detalhe(array $p): string
    {
        [$generos, $faixas, $estados] = self::opcoes((string) $p['categoria']);
        $parts = [];
        if (!empty($p['genero']))       $parts[] = $generos[$p['genero']] ?? $p['genero'];
        if (!empty($p['faixa_etaria'])) $parts[] = $faixas[$p['faixa_etaria']] ?? $p['faixa_etaria'];
        if (!empty($p['estado']))       $parts[] = $estados[$p['estado']] ?? $p['estado'];
        return implode(' · ', $parts);
    }

    public static function descricaoRoupa(string $genero, string $faixa, string $estado): string
    {
        return 'Roupa ' . mb_strtolower(self::ROUPA_GENEROS[$genero]) . ' · ' . self::ROUPA_FAIXAS[$faixa] . ' · ' . mb_strtolower(self::ROUPA_ESTADOS[$estado]);
    }

    /** Situação de validade: ok | proximo | vencido | null */
    public static function situacaoValidade(?string $validade): ?string
    {
        if (!$validade) return null;
        if ($validade < today()) return 'vencido';
        $limite = date('Y-m-d', strtotime('+' . Settings::int('validade_alerta_dias') . ' days'));
        return $validade <= $limite ? 'proximo' : 'ok';
    }

    public static function validadeBadge(?string $validade): string
    {
        $s = self::situacaoValidade($validade);
        if ($s === null) return '<span class="muted">—</span>';
        $txt = br_date($validade);
        if ($s === 'vencido') return badge('Vencida · ' . $txt, 'danger');
        if ($s === 'proximo') return badge($txt . ' · ' . days_between(today(), $validade) . 'd', 'warning');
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
        if (!empty($f['genero']))    { $w[] = 'p.genero = :g'; $p[':g'] = $f['genero']; }
        if (!empty($f['estado']))    { $w[] = 'p.estado = :e'; $p[':e'] = $f['estado']; }
        if (!empty($f['q'])) {
            $w[] = '(p.descricao LIKE :q OR l.codigo LIKE :q)';
            $p[':q'] = '%' . $f['q'] . '%';
        }
        if (!empty($f['validade'])) {
            $limite = date('Y-m-d', strtotime('+' . Settings::int('validade_alerta_dias') . ' days'));
            if ($f['validade'] === 'vencido') { $w[] = "p.categoria = 'cesta' AND p.validade < :h"; $p[':h'] = today(); }
            if ($f['validade'] === 'proximo') { $w[] = "p.categoria = 'cesta' AND p.validade >= :h AND p.validade <= :lim"; $p[':h'] = today(); $p[':lim'] = $limite; }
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
    public static function movimentar(int $produtoId, string $tipo, int $qtd, string $motivo = '', ?int $escolaId = null): void
    {
        $p = Database::one('SELECT * FROM produtos WHERE id = :id', [':id' => $produtoId]);
        if (!$p) throw new RuntimeException('Item não encontrado.');
        if ($qtd <= 0) throw new RuntimeException('Informe uma quantidade maior que zero.');
        if ($tipo === 'saida') {
            // Atualização condicional: duas saídas simultâneas não deixam o saldo negativo.
            $ok = Database::run(
                'UPDATE produtos SET quantidade = quantidade - :q, atualizado_em = :n WHERE id = :id AND quantidade >= :min',
                [':q' => $qtd, ':min' => $qtd, ':n' => now(), ':id' => $produtoId]
            )->rowCount();
            if (!$ok) {
                $saldo = (int) Database::value('SELECT quantidade FROM produtos WHERE id = :id', [':id' => $produtoId]);
                throw new RuntimeException("Saldo insuficiente. Disponível: $saldo.");
            }
        } else {
            // Entrada manual é mercadoria nova recebida: soma também ao total recebido.
            // Devolução de escola ($escolaId) só repõe o saldo do que já tinha sido recebido.
            $recebido = $escolaId === null ? ', quantidade_inicial = quantidade_inicial + :q2' : '';
            $params = [':q' => $qtd, ':n' => now(), ':id' => $produtoId];
            if ($escolaId === null) $params[':q2'] = $qtd;
            Database::run("UPDATE produtos SET quantidade = quantidade + :q$recebido, atualizado_em = :n WHERE id = :id", $params);
        }
        Database::insert('movimentacoes_estoque', [
            'produto_id' => $produtoId, 'tipo' => $tipo, 'quantidade' => $qtd, 'escola_id' => $escolaId,
            'motivo' => $motivo, 'usuario_id' => Auth::id(), 'criado_em' => now(),
        ]);
    }

    /** Cestas dentro da validade disponíveis para destinar às escolas. */
    public static function cestasDisponiveis(): int
    {
        return (int) Database::value(
            "SELECT COALESCE(SUM(quantidade),0) FROM produtos WHERE categoria = 'cesta' AND quantidade > 0 AND (validade IS NULL OR validade >= :h)",
            [':h' => today()]
        );
    }

    /**
     * Deixa no estoque, como saída para a escola, exatamente $alvo cestas (as entregues às suas famílias):
     * baixa o que falta ou devolve o que sobra. A escola em si só separa (meta); o estoque sai na entrega.
     * Deve ser chamado dentro de Database::transaction().
     */
    public static function sincronizarCestasEscola(int $escolaId, string $escolaNome, int $alvo): void
    {
        $liquido = (int) Database::value(
            "SELECT COALESCE(SUM(CASE WHEN tipo = 'saida' THEN quantidade ELSE -quantidade END),0) FROM movimentacoes_estoque WHERE escola_id = :e",
            [':e' => $escolaId]
        );
        if ($alvo !== $liquido) self::destinarCestas($escolaId, $escolaNome, $alvo - $liquido);
    }

    /**
     * Ajusta as cestas destinadas a uma escola: delta > 0 dá baixa no estoque
     * (validade mais próxima primeiro); delta < 0 devolve as últimas baixas daquela escola.
     * Deve ser chamado dentro de Database::transaction().
     */
    public static function destinarCestas(int $escolaId, string $escolaNome, int $delta): void
    {
        if ($delta > 0) {
            $disp = self::cestasDisponiveis();
            if ($delta > $disp) throw new RuntimeException("Estoque insuficiente: há $disp cesta(s) dentro da validade para destinar.");
            $rows = Database::all(
                "SELECT id, quantidade FROM produtos WHERE categoria = 'cesta' AND quantidade > 0 AND (validade IS NULL OR validade >= :h)
                 ORDER BY validade IS NULL, validade, id",
                [':h' => today()]
            );
            foreach ($rows as $r) {
                if ($delta <= 0) break;
                $q = min($delta, (int) $r['quantidade']);
                self::movimentar((int) $r['id'], 'saida', $q, "Destinada à escola $escolaNome", $escolaId);
                $delta -= $q;
            }
            return;
        }
        $devolver = -$delta;
        $rows = Database::all(
            "SELECT produto_id, SUM(CASE WHEN tipo = 'saida' THEN quantidade ELSE -quantidade END) AS liquido, MAX(id) AS ultimo
             FROM movimentacoes_estoque WHERE escola_id = :e GROUP BY produto_id ORDER BY ultimo DESC",
            [':e' => $escolaId]
        );
        foreach ($rows as $r) {
            if ($devolver <= 0) break;
            $q = min($devolver, (int) $r['liquido']);
            if ($q <= 0) continue;
            self::movimentar((int) $r['produto_id'], 'entrada', $q, "Devolvida pela escola $escolaNome", $escolaId);
            $devolver -= $q;
        }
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
        foreach (self::categorias() as $k => $c) {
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
            'proximos' => (int) Database::value("SELECT COALESCE(SUM(quantidade),0) FROM produtos WHERE categoria = 'cesta' AND quantidade > 0 AND validade >= :h AND validade <= :l$w", $p + [':h' => today(), ':l' => $limite]),
            'vencidos' => (int) Database::value("SELECT COALESCE(SUM(quantidade),0) FROM produtos WHERE categoria = 'cesta' AND quantidade > 0 AND validade < :h$w", $p + [':h' => today()]),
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
                $out[$id] = ['id' => $id, 'nome' => $r['nome'], 'total' => 0, 'estoque' => 0, 'cats' => array_fill_keys(array_keys(self::categorias()), 0)];
            }
            if (isset($out[$id]['cats'][$r['categoria']])) {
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
