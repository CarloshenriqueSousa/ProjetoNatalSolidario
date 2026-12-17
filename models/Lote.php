<?php
/**
 * Lotes contabilizados no fim do período de coleta.
 * O saldo de cada turma por categoria vira lote(s) do tamanho definido pelo diretor
 * (0 = um único lote com tudo). O lote fica "na escola" até ser entregue a um destino.
 */
class Lote
{
    public const STATUS = [
        'na_escola' => ['Na escola', 'info'],
        'entregue'  => ['Entregue', 'success'],
    ];

    public const TAMANHO_MAXIMO = 100000;

    public static function tamanho(string $categoria): int
    {
        return max(0, min(self::TAMANHO_MAXIMO, Settings::int('lote_tamanho_' . $categoria)));
    }

    /** Saldo ainda não contabilizado por turma e categoria (cestas vencidas não entram em lote). */
    public static function pendentes(?int $turmaId = null): array
    {
        $p = [':h' => today()];
        $w = '';
        if ($turmaId) { $w = ' AND p.turma_id = :t'; $p[':t'] = $turmaId; }
        $saldos = Database::all(
            "SELECT p.turma_id, t.nome AS turma_nome, p.categoria, COALESCE(SUM(p.quantidade),0) AS saldo
             FROM produtos p JOIN turmas t ON t.id = p.turma_id
             WHERE p.quantidade > 0 AND (p.validade IS NULL OR p.validade >= :h)$w
             GROUP BY p.turma_id, t.nome, p.categoria ORDER BY t.nome, p.categoria",
            $p
        );
        $emLotes = [];
        foreach (Database::all("SELECT turma_id, categoria, SUM(quantidade) AS q FROM lotes_estoque WHERE status = 'na_escola' GROUP BY turma_id, categoria") as $r) {
            $emLotes[$r['turma_id'] . '|' . $r['categoria']] = (int) $r['q'];
        }
        $out = [];
        foreach ($saldos as $s) {
            $lotado = $emLotes[$s['turma_id'] . '|' . $s['categoria']] ?? 0;
            $falta = (int) $s['saldo'] - $lotado;
            if ($falta <= 0) continue;
            $tam = self::tamanho($s['categoria']);
            $kgUn = Produto::kgPorUnidade((int) $s['turma_id'], $s['categoria']);
            $out[] = $s + ['em_lotes' => $lotado, 'a_contabilizar' => $falta, 'lotes' => $tam > 0 ? (int) ceil($falta / $tam) : 1,
                'kg_unidade' => $kgUn, 'kg_estimado' => $kgUn === null ? null : round($kgUn * $falta, 2)];
        }
        return $out;
    }

    /** Gera os lotes do saldo pendente. Retorna [lotes criados, unidades]. */
    public static function contabilizar(?int $turmaId = null): array
    {
        return Database::transaction(function () use ($turmaId) {
            $n = (int) Database::value('SELECT COALESCE(MAX(id),0) FROM lotes_estoque');
            $lotes = $unidades = 0;
            foreach (self::pendentes($turmaId) as $pend) {
                $tam = self::tamanho($pend['categoria']);
                $resto = $pend['a_contabilizar'];
                while ($resto > 0) {
                    $q = $tam > 0 ? min($tam, $resto) : $resto;
                    do {
                        $codigo = 'LOTE-' . strtoupper(substr($pend['categoria'], 0, 3)) . '-' . str_pad((string) ++$n, 4, '0', STR_PAD_LEFT);
                    } while (Database::value('SELECT COUNT(*) FROM lotes_estoque WHERE codigo = :c', [':c' => $codigo]));
                    Database::insert('lotes_estoque', [
                        'codigo' => $codigo, 'turma_id' => $pend['turma_id'], 'categoria' => $pend['categoria'], 'quantidade' => $q,
                        'peso_kg' => $pend['kg_unidade'] === null ? null : round($pend['kg_unidade'] * $q, 2),
                        'status' => 'na_escola', 'usuario_id' => Auth::id(), 'criado_em' => now(),
                    ]);
                    $resto -= $q;
                    $lotes++;
                    $unidades += $q;
                }
            }
            return [$lotes, $unidades];
        });
    }

    /**
     * Contabilização direta de uma turma e categoria: um lote com a quantidade escolhida e o peso (kg), se informado.
     * O que não entra no lote fica fora dele, no saldo a contabilizar.
     */
    public static function contabilizarUm(int $turmaId, string $categoria, int $quantidade, ?string $pesoKg): string
    {
        return Database::transaction(function () use ($turmaId, $categoria, $quantidade, $pesoKg) {
            $pend = null;
            foreach (self::pendentes($turmaId) as $p) if ($p['categoria'] === $categoria) $pend = $p;
            if (!$pend) throw new RuntimeException('Não há saldo a contabilizar desta turma nesta categoria.');
            if ($quantidade < 1 || $quantidade > $pend['a_contabilizar']) throw new RuntimeException('Informe de 1 a ' . num($pend['a_contabilizar']) . ' unidade(s) para o lote.');
            $n = (int) Database::value('SELECT COALESCE(MAX(id),0) FROM lotes_estoque');
            do {
                $codigo = 'LOTE-' . strtoupper(substr($categoria, 0, 3)) . '-' . str_pad((string) ++$n, 4, '0', STR_PAD_LEFT);
            } while (Database::value('SELECT COUNT(*) FROM lotes_estoque WHERE codigo = :c', [':c' => $codigo]));
            Database::insert('lotes_estoque', [
                'codigo' => $codigo, 'turma_id' => $turmaId, 'categoria' => $categoria, 'quantidade' => $quantidade, 'peso_kg' => $pesoKg,
                'status' => 'na_escola', 'usuario_id' => Auth::id(), 'criado_em' => now(),
            ]);
            return $codigo;
        });
    }

    public static function find(int $id): ?array
    {
        return Database::one('SELECT * FROM lotes_estoque WHERE id = :id', [':id' => $id]);
    }

    /** Entrega o lote: baixa o saldo da turma (validade mais próxima primeiro) e registra o destino. */
    public static function entregar(int $id, ?int $escolaId, string $destino, string $observacoes = ''): void
    {
        Database::transaction(function () use ($id, $escolaId, $destino, $observacoes) {
            $l = self::find($id);
            if (!$l || $l['status'] !== 'na_escola') throw new RuntimeException('Este lote não está disponível para entrega.');
            $escola = $escolaId ? Database::one('SELECT nome FROM escolas WHERE id = :id', [':id' => $escolaId]) : null;
            if ($escolaId && !$escola) throw new RuntimeException('Escola de destino não encontrada.');
            if (!$escola && $destino === '') throw new RuntimeException('Informe para onde o lote foi entregue.');
            $para = trim(($escola['nome'] ?? '') . ($escola && $destino !== '' ? ' — ' : '') . $destino);
            $falta = (int) $l['quantidade'];
            $rows = Database::all(
                'SELECT id, quantidade FROM produtos WHERE turma_id = :t AND categoria = :c AND quantidade > 0 AND (validade IS NULL OR validade >= :h)
                 ORDER BY validade IS NULL, validade, id',
                [':t' => $l['turma_id'], ':c' => $l['categoria'], ':h' => today()]
            );
            foreach ($rows as $r) {
                if ($falta <= 0) break;
                $q = min($falta, (int) $r['quantidade']);
                // Sem escola_id: as cotas de cestas por escola (Famílias) não devem contar a entrega de lotes.
                Produto::movimentar((int) $r['id'], 'saida', $q, "Lote {$l['codigo']} entregue a $para");
                $falta -= $q;
            }
            if ($falta > 0) throw new RuntimeException("Saldo insuficiente da turma para entregar o lote {$l['codigo']}. Faltam $falta unidade(s).");
            Database::update('lotes_estoque', $id, [
                'status' => 'entregue', 'escola_id' => $escolaId, 'destino' => mb_substr($destino, 0, 255),
                'entregue_em' => now(), 'entregue_por' => Auth::id(), 'observacoes' => $observacoes !== '' ? $observacoes : null,
            ]);
        });
    }

    /** Remove um lote ainda na escola (o saldo volta a ficar pendente de contabilização). */
    public static function desfazer(int $id): void
    {
        $l = self::find($id);
        if (!$l || $l['status'] !== 'na_escola') throw new RuntimeException('Somente lotes que ainda estão na escola podem ser desfeitos.');
        Database::run('DELETE FROM lotes_estoque WHERE id = :id', [':id' => $id]);
    }

    public static function list(array $f = []): array
    {
        $w = ['1=1'];
        $p = [];
        if (!empty($f['turma_id']))  { $w[] = 'l.turma_id = :t'; $p[':t'] = $f['turma_id']; }
        if (!empty($f['categoria'])) { $w[] = 'l.categoria = :c'; $p[':c'] = $f['categoria']; }
        if (!empty($f['status']))    { $w[] = 'l.status = :s'; $p[':s'] = $f['status']; }
        return Database::all(
            'SELECT l.*, t.nome AS turma_nome, e.nome AS escola_nome, u.nome AS entregue_por_nome, c.nome AS usuario_nome
             FROM lotes_estoque l JOIN turmas t ON t.id = l.turma_id
             LEFT JOIN escolas e ON e.id = l.escola_id
             LEFT JOIN usuarios u ON u.id = l.entregue_por
             LEFT JOIN usuarios c ON c.id = l.usuario_id
             WHERE ' . implode(' AND ', $w) . ' ORDER BY l.id DESC',
            $p
        );
    }

    /** Totais por status: ['na_escola' => [lotes, unidades], 'entregue' => [...]] */
    public static function totais(?int $turmaId = null): array
    {
        $out = ['na_escola' => ['lotes' => 0, 'unidades' => 0], 'entregue' => ['lotes' => 0, 'unidades' => 0]];
        $rows = Database::all(
            'SELECT status, COUNT(*) AS n, COALESCE(SUM(quantidade),0) AS q FROM lotes_estoque' . ($turmaId ? ' WHERE turma_id = :t' : '') . ' GROUP BY status',
            $turmaId ? [':t' => $turmaId] : []
        );
        foreach ($rows as $r) {
            if (isset($out[$r['status']])) $out[$r['status']] = ['lotes' => (int) $r['n'], 'unidades' => (int) $r['q']];
        }
        return $out;
    }

    /** Lotes na escola por categoria: [categoria => [lotes, unidades]] */
    public static function porCategoria(?int $turmaId = null): array
    {
        $out = [];
        foreach (Produto::categorias() as $k => $c) $out[$k] = ['label' => $c[0], 'color' => $c[2], 'lotes' => 0, 'unidades' => 0];
        $rows = Database::all(
            "SELECT categoria, COUNT(*) AS n, COALESCE(SUM(quantidade),0) AS q FROM lotes_estoque WHERE status = 'na_escola'"
            . ($turmaId ? ' AND turma_id = :t' : '') . ' GROUP BY categoria',
            $turmaId ? [':t' => $turmaId] : []
        );
        foreach ($rows as $r) {
            $c = Produto::categorias(true)[$r['categoria']] ?? [$r['categoria'], 'box', '#64748b'];
            $out[$r['categoria']] = ['label' => $c[0], 'color' => $c[2], 'lotes' => (int) $r['n'], 'unidades' => (int) $r['q']];
        }
        return $out;
    }

    public static function statusBadge(string $s): string
    {
        [$l, $tone] = self::STATUS[$s] ?? [$s, 'neutral'];
        return badge($l, $tone);
    }
}
