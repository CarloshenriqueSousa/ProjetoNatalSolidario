<?php
/**
 * Turmas — estrutura base da qual os demais módulos dependem.
 */
class TurmasController extends Controller
{
    /** Turma de 3º ano: pela série ou, sem série, pelo nome ("3º Ano A"). */
    /** Cores automáticas das ilhas (1, 2, 3…), usadas quando ninguém escolheu a cor em Turmas. Bem diferentes entre si e boas de imprimir. */
    public const CORES_ILHAS = ['#d62828', '#1d4ed8', '#ea580c', '#7c3aed', '#0f766e', '#db2777', '#a16207', '#4338ca', '#15803d', '#0e7490'];

    /** Cor da ilha: a escolhida em Turmas; sem ela, a automática do número da ilha; sem número, null. */
    public static function corIlha($numero, $cor): ?string
    {
        if ($c = valid_hex_color((string) $cor)) return $c;
        $n = (int) $numero;
        return $n > 0 ? self::CORES_ILHAS[($n - 1) % count(self::CORES_ILHAS)] : null;
    }

    public static function terceiroAno(array $t): bool
    {
        return ($t['serie'] ?? '') !== '' ? $t['serie'] === '3º ano' : (bool) preg_match('/^\s*3/u', (string) $t['nome']);
    }

    /** Turmas de 3º ano com ilha definida, para escolher a ilha da família: [id => "Ilha 1 · 3º Ano A"]. */
    public static function ilhas(): array
    {
        $out = [];
        foreach (Database::all('SELECT id, nome, ilha FROM turmas WHERE ilha IS NOT NULL ORDER BY ilha') as $t) $out[(int) $t['id']] = 'Ilha ' . $t['ilha'] . ' · ' . $t['nome'];
        return $out;
    }

    /** Turmas vinculadas a um 3º ano, com o que cada uma arrecadou (itens) e vendeu (rifas), e o total. */
    public static function vinculadas(int $id): array
    {
        $linhas = Database::all(
            "SELECT t.id, t.nome, t.serie,
               (SELECT COALESCE(SUM(quantidade_inicial),0) FROM produtos p WHERE p.turma_id = t.id) AS itens,
               (SELECT COALESCE(SUM(qtd_vendida),0) FROM lotes_rifas r WHERE r.turma_id = t.id AND r.status <> 'cancelado') AS rifas_vendidas
             FROM turmas t WHERE t.vinculada_a = :id ORDER BY t.nome",
            [':id' => $id]
        );
        foreach ($linhas as &$l) $l['recebido'] = Rifa::totais((int) $l['id'])['arrecadado'];
        unset($l);
        return ['turmas' => $linhas, 'itens' => array_sum(array_column($linhas, 'itens')), 'rifas_vendidas' => array_sum(array_column($linhas, 'rifas_vendidas')),
                'recebido' => money_from_cents(array_sum(array_map(fn($l) => Financeiro::toCents($l['recebido']), $linhas)))];
    }

    public function index(): void
    {
        Auth::require('turmas');
        $turmas = Database::all(
            "SELECT t.*,
               (SELECT COALESCE(SUM(quantidade_inicial),0) FROM produtos p WHERE p.turma_id = t.id) AS doado,
               (SELECT COALESCE(SUM(quantidade),0) FROM lotes_estoque l WHERE l.turma_id = t.id AND l.status = 'na_escola') AS estoque,
               (SELECT COUNT(*) FROM lotes_estoque l WHERE l.turma_id = t.id) AS lotes,
               (SELECT COUNT(*) FROM usuarios u WHERE u.turma_id = t.id AND u.perfil = 'coleta' AND u.ativo = 1) AS responsaveis,
               (SELECT COALESCE(SUM(qtd_vendida),0) FROM lotes_rifas r WHERE r.turma_id = t.id AND r.status <> 'cancelado') AS rifas_vendidas,
               (SELECT COALESCE(SUM(quantidade),0) FROM lotes_rifas r WHERE r.turma_id = t.id AND r.status NOT IN ('cancelado','disponivel')) AS rifas_entregues
             FROM turmas t ORDER BY t.ativo DESC, t.nome"
        );
        $max = max(1, ...array_map(fn($t) => (int) $t['doado'], $turmas ?: [['doado' => 1]]));
        $vinc = [];
        foreach ($turmas as $t) if (self::terceiroAno($t)) $vinc[(int) $t['id']] = self::vinculadas((int) $t['id']);
        $this->view('turmas/index', ['title' => 'Turmas', 'turmas' => $turmas, 'max' => $max, 'vinc' => $vinc]);
    }

    public function ver(): void
    {
        Auth::require('turmas');
        $id = input_int('id');
        $turma = Database::one('SELECT * FROM turmas WHERE id = :id', [':id' => $id]);
        if (!$turma) redirect('turmas');
        $this->view('turmas/ver', [
            'title'       => $turma['nome'],
            'turma'       => $turma,
            'produtos'    => Produto::totais($id),
            'categorias'  => Produto::totaisPorCategoria($id),
            'evolucao'    => Produto::evolucao(14, $id),
            'lotes'       => Lote::list(['turma_id' => $id]),
            'lotesTotais' => Lote::totais($id),
            'usuarios'    => Database::all("SELECT * FROM usuarios WHERE turma_id = :t ORDER BY perfil, nome", [':t' => $id]),
            'rifas'       => Rifa::totais($id),
            'lotesRifa'   => Rifa::list(['turma_id' => $id]),
            'vinculadas'  => self::terceiroAno($turma) ? self::vinculadas($id) : null,
            'ilhaDe'      => $turma['vinculada_a'] ? Database::one('SELECT id, nome, ilha FROM turmas WHERE id = :id', [':id' => $turma['vinculada_a']]) : null,
            'pontuacao'   => Auth::can('pontuacao') ? (array_values(array_filter(Pontuacao::ranking(), fn($r) => (int) $r['turma_id'] === $id))[0] ?? null) : null,
        ]);
    }

    public function salvar(): void
    {
        Auth::require('turmas', 'editar');
        $this->post();
        $errors = $this->required(['nome' => 'Nome da turma']);
        if ($errors) $this->fail($errors, 'turmas');
        $id = input_int('id');
        $data = [
            'nome' => input('nome'), 'serie' => input('serie'), 'curso' => input('curso'), 'turno' => input('turno'),
            'lider_nome' => input('lider_nome'), 'lider_contato' => input('lider_contato'),
        ];
        $dup = Database::value('SELECT COUNT(*) FROM turmas WHERE LOWER(nome) = LOWER(:n) AND id <> :id', [':n' => $data['nome'], ':id' => $id]);
        if ($dup) $this->fail(['Já existe uma turma com esse nome.'], 'turmas');
        // 3º ano: número da ilha (único) e as turmas de 1º/2º ano vinculadas a ele.
        $terceiro = self::terceiroAno($data);
        $ilhaRaw = trim((string) input('ilha', ''));
        $data['ilha'] = $terceiro && $ilhaRaw !== '' ? (int) $ilhaRaw : null;
        // Cor da ilha (turma de 3º ano): só admin/sub-admin alteram; os demais mantêm a cor atual.
        // É gravada mesmo sem o número da ilha; só some se a turma deixar de ser 3º ano.
        if (!$terceiro) {
            $data['ilha_cor'] = null;
        } elseif (Auth::canManageIslandColor()) {
            // A janela sempre envia uma cor; só grava se foi mudada. Sem mudar, fica a atual (ou a automática do número da ilha).
            $cor = valid_hex_color((string) input('ilha_cor', ''));
            if ($cor !== null && strcasecmp($cor, (string) input('ilha_cor_original', '')) !== 0) $data['ilha_cor'] = $cor;
        }
        if ($data['ilha'] !== null && ($data['ilha'] < 1 || !ctype_digit($ilhaRaw))) $this->fail(['O número da ilha deve ser um número inteiro maior que zero.'], 'turmas');
        if ($data['ilha'] !== null && Database::value('SELECT COUNT(*) FROM turmas WHERE ilha = :i AND id <> :id', [':i' => $data['ilha'], ':id' => $id])) {
            $this->fail(["A ilha {$data['ilha']} já pertence a outra turma de 3º ano."], 'turmas');
        }
        // 1º/2º ano: a ilha (3º ano) de que a turma é integrante. Campo ausente (série em branco) mantém o vínculo atual.
        $ilhaDe = null;
        if (!$terceiro && array_key_exists('ilha_de', $_POST)) {
            $ilhaDe = input_int('ilha_de') ?: null;
            $alvo = $ilhaDe ? Database::one('SELECT * FROM turmas WHERE id = :id', [':id' => $ilhaDe]) : null;
            if ($ilhaDe && (!$alvo || !self::terceiroAno($alvo) || $ilhaDe === $id)) $this->fail(['Escolha uma ilha (turma de 3º ano) válida.'], 'turmas');
            $data['vinculada_a'] = $ilhaDe;
        } elseif ($terceiro) {
            $data['vinculada_a'] = null;
        }
        $vinculadas = [];
        if ($terceiro) {
            foreach (Database::all('SELECT * FROM turmas WHERE id <> :id', [':id' => $id]) as $t) {
                if (in_array((string) $t['id'], array_map('strval', (array) ($_POST['vinculadas'] ?? [])), true) && !self::terceiroAno($t)) $vinculadas[] = (int) $t['id'];
            }
        }
        Database::transaction(function () use (&$id, $data, $terceiro, $vinculadas) {
            if ($id) {
                Database::update('turmas', $id, $data);
            } else {
                $id = Database::insert('turmas', $data + ['ativo' => 1, 'criado_em' => now()]);
            }
            if ($terceiro) {
                Database::run('UPDATE turmas SET vinculada_a = NULL WHERE vinculada_a = :id', [':id' => $id]);
                foreach ($vinculadas as $v) Database::update('turmas', $v, ['vinculada_a' => $id]);
            }
        });
        Audit::log('turmas', input_int('id') ? 'editou_turma' : 'criou_turma', $id, $data['nome'] . ($vinculadas ? ' · ' . count($vinculadas) . ' turma(s) vinculada(s)' : '') . ($data['ilha'] ? ' · ilha ' . $data['ilha'] : '') . ($ilhaDe ? ' · integrante da turma ' . $ilhaDe : ''));
        flash('success', input_int('id') ? 'Turma atualizada.' : 'Turma cadastrada. Agora vincule um Responsável de Coleta em Usuários.');
        if ($terceiro && !$data['ilha']) {
            flash('warning', "{$data['nome']} ainda não tem número da ilha. Sem ele, as famílias não podem ser ligadas a esta ilha e a cor não aparece nas pulseiras e fichas.");
        }
        back();
    }

    public function salvarCor(): void
    {
        Auth::require('turmas');
        if (!Auth::canManageIslandColor()) Auth::deny('Somente o administrador e o sub-administrador podem alterar a cor das ilhas.');
        $this->post();
        $id = input_int('id');
        $turma = Database::one('SELECT id, nome, serie, ilha FROM turmas WHERE id = :id', [':id' => $id]);
        if (!$turma || !self::terceiroAno($turma)) {
            flash('error', 'Ilha não encontrada.');
            redirect('turmas');
        }
        $cor = valid_hex_color((string) input('ilha_cor', ''));
        if ($cor === null) $this->fail(['Escolha uma cor válida para a ilha.'], 'turmas');
        Database::update('turmas', $id, ['ilha_cor' => $cor]);
        Audit::log('turmas', 'alterou_cor_ilha', $id, ($turma['ilha'] ? 'Ilha ' . $turma['ilha'] . ' · ' : '') . $turma['nome'] . ' · ' . $cor);
        flash('success', 'Cor da ilha atualizada.');
        redirect('turmas');
    }

    public function status(): void
    {
        Auth::require('turmas', 'editar');
        $this->post();
        $id = input_int('id');
        $t = Database::one('SELECT * FROM turmas WHERE id = :id', [':id' => $id]);
        if ($t) {
            Database::update('turmas', $id, ['ativo' => $t['ativo'] ? 0 : 1]);
            Audit::log('turmas', $t['ativo'] ? 'desativou_turma' : 'ativou_turma', $id, $t['nome']);
            flash('success', $t['ativo'] ? 'Turma desativada (os dados foram mantidos).' : 'Turma reativada.');
        }
        back();
    }
}
