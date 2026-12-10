<?php
/**
 * Turmas — estrutura base da qual os demais módulos dependem.
 */
class TurmasController extends Controller
{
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
        $this->view('turmas/index', ['title' => 'Turmas', 'turmas' => $turmas, 'max' => $max]);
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
        if ($id) {
            Database::update('turmas', $id, $data);
            Audit::log('turmas', 'editou_turma', $id, $data['nome']);
            flash('success', 'Turma atualizada.');
        } else {
            $data['ativo'] = 1;
            $data['criado_em'] = now();
            $id = Database::insert('turmas', $data);
            Audit::log('turmas', 'criou_turma', $id, $data['nome']);
            flash('success', 'Turma cadastrada. Agora vincule um Responsável de Coleta em Usuários.');
        }
        back();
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
