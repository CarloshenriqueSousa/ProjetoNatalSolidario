<?php
/**
 * Metas do evento (dinheiro, doações, patrocinadores…). Ao ser alcançada, a meta gera uma notificação
 * para quem pode vê-la. A direção define o público: todos, alguns perfis e/ou algumas turmas.
 * Diferente das metas de pontuação (tabela "metas"), que dão bônus no ranking.
 */
class Meta
{
    /** tipo => [rótulo, formato do valor, aceita turma?] */
    public const TIPOS = [
        'dinheiro'        => ['Dinheiro arrecadado (entradas no financeiro)', 'money', false],
        'doacoes'         => ['Doações arrecadadas (itens)', 'num', true],
        'patrocinadores'  => ['Patrocinadores cadastrados', 'num', false],
        'patrocinio_valor'=> ['Patrocínio em dinheiro', 'money', false],
        'rifas_vendidas'  => ['Rifas vendidas', 'num', true],
        'familias'        => ['Famílias atendidas (cestas entregues)', 'num', false],
        'manual'          => ['Personalizada (progresso informado à mão)', 'num', false],
    ];

    public const PUBLICOS = ['todos' => 'Todos os usuários', 'restrito' => 'Somente perfis ou turmas escolhidos'];

    /** Perfis que podem ser escolhidos como público (a direção sempre vê). */
    public const PERFIS_PUBLICO = ['subadmin' => 'Sub-administradores', 'coleta' => 'Responsáveis de Coleta', 'turma' => 'Turmas', 'organizador' => 'Turmas do 3º ano'];

    public static function find(int $id): ?array
    {
        return Database::one('SELECT m.*, t.nome AS turma_nome FROM metas_evento m LEFT JOIN turmas t ON t.id = m.turma_id WHERE m.id = :id', [':id' => $id]);
    }

    public static function todas(): array
    {
        return Database::all('SELECT m.*, t.nome AS turma_nome FROM metas_evento m LEFT JOIN turmas t ON t.id = m.turma_id ORDER BY m.ativo DESC, m.atingida_em IS NOT NULL, m.id DESC');
    }

    /** Valor atual da meta, calculado a partir dos módulos. */
    public static function atual(array $m): float
    {
        $turma = (int) ($m['turma_id'] ?? 0) ?: null;
        return (float) match ($m['tipo']) {
            'dinheiro'         => Database::value("SELECT COALESCE(SUM(valor),0) FROM financeiro WHERE tipo = 'entrada'"),
            'doacoes'          => $m['categoria']
                ? Database::value('SELECT COALESCE(SUM(quantidade_inicial),0) FROM produtos WHERE categoria = :c' . ($turma ? ' AND turma_id = :t' : ''), [':c' => $m['categoria']] + ($turma ? [':t' => $turma] : []))
                : Produto::totais($turma)['doado'],
            'patrocinadores'   => Database::value('SELECT COUNT(*) FROM patrocinadores WHERE ativo = 1'),
            'patrocinio_valor' => Database::value("SELECT COALESCE(SUM(valor),0) FROM patrocinios WHERE tipo = 'dinheiro'"),
            'rifas_vendidas'   => Rifa::totais($turma)['vendidas'],
            'familias'         => Database::value('SELECT COALESCE(SUM(entregue),0) FROM familias'),
            default            => $m['valor_manual'],
        };
    }

    public static function progresso(array $m): array
    {
        $atual = self::atual($m);
        $alvo = (float) $m['alvo'];
        return ['atual' => $atual, 'alvo' => $alvo, 'percentual' => $alvo > 0 ? min(100, round($atual / $alvo * 100, 1)) : 0, 'atingida' => $alvo > 0 && $atual >= $alvo];
    }

    public static function formatar(array $m, float $v): string
    {
        return (self::TIPOS[$m['tipo']][1] ?? 'num') === 'money' ? money(number_format($v, 2, '.', '')) : num($v);
    }

    /** A direção e quem gerencia metas vê todas; os demais, só as do seu público. */
    public static function visivel(array $m): bool
    {
        if (Auth::isAdmin() || Auth::can('metas', 'editar') || $m['publico'] === 'todos') return true;
        $perfis = json_decode((string) $m['publico_perfis'], true) ?: [];
        $turmas = array_map('intval', json_decode((string) $m['publico_turmas'], true) ?: []);
        return in_array(Auth::role(), $perfis, true) || array_intersect($turmas, Auth::turmas() ?? []);
    }

    /** Metas ativas visíveis para quem está logado, com o progresso. */
    public static function visiveis(): array
    {
        $out = [];
        foreach (Database::all('SELECT m.*, t.nome AS turma_nome FROM metas_evento m LEFT JOIN turmas t ON t.id = m.turma_id WHERE m.ativo = 1 ORDER BY m.atingida_em IS NOT NULL, m.id DESC') as $m) {
            if (self::visivel($m)) $out[] = $m + self::progresso($m);
        }
        return $out;
    }

    /** Marca as metas recém-alcançadas e cria a notificação delas (uma única vez por meta). */
    public static function verificar(): void
    {
        foreach (Database::all('SELECT * FROM metas_evento WHERE ativo = 1 AND atingida_em IS NULL AND alvo > 0') as $m) {
            $p = self::progresso($m);
            if (!$p['atingida']) continue;
            // Atualização condicional: duas requisições simultâneas não geram notificação em dobro.
            $ok = Database::run('UPDATE metas_evento SET atingida_em = :n WHERE id = :id AND atingida_em IS NULL', [':n' => now(), ':id' => $m['id']])->rowCount();
            if (!$ok) continue;
            Database::insert('notificacoes', [
                'meta_id' => $m['id'], 'titulo' => 'Meta alcançada: ' . $m['nome'],
                'mensagem' => self::formatar($m, $p['atual']) . ' de ' . self::formatar($m, $p['alvo']), 'criado_em' => now(),
            ]);
            Audit::log('metas', 'meta_alcancada', (int) $m['id'], $m['nome']);
        }
    }

    /** Notificações que o usuário logado pode ver (as de metas seguem o público da meta). */
    public static function notificacoes(int $limite = 15): array
    {
        $rows = Database::all(
            'SELECT n.*, m.publico, m.publico_perfis, m.publico_turmas, m.ativo AS meta_ativa,
                    (SELECT COUNT(*) FROM notificacoes_lidas l WHERE l.notificacao_id = n.id AND l.usuario_id = :u) AS lida
             FROM notificacoes n LEFT JOIN metas_evento m ON m.id = n.meta_id ORDER BY n.id DESC LIMIT 100',
            [':u' => Auth::id()]
        );
        $out = array_filter($rows, fn($n) => $n['meta_id'] === null || ((int) $n['meta_ativa'] && self::visivel($n)));
        return array_slice(array_values($out), 0, $limite);
    }

    public static function marcarLidas(): void
    {
        foreach (self::notificacoes(100) as $n) {
            if (!(int) $n['lida']) Database::insert('notificacoes_lidas', ['notificacao_id' => $n['id'], 'usuario_id' => Auth::id()]);
        }
    }
}
