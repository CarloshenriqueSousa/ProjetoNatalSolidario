<?php
/**
 * Dashboard — o administrador vê o evento inteiro; perfis de turma veem apenas a própria turma.
 * O dashboard não cadastra nada: apenas apresenta os dados que os módulos já registraram.
 */
class DashboardController extends Controller
{
    public function index(): void
    {
        Auth::require('dashboard');
        Rifa::sincronizarStatus();

        if (Auth::isScoped()) {
            $this->turma();
            return;
        }

        $data = ['title' => 'Dashboard'];
        $data['produtos'] = Produto::totais();
        $data['categorias'] = Produto::totaisPorCategoria();
        $data['evolucao'] = Produto::evolucao(14);
        $data['porTurma'] = Produto::porTurma();
        $data['turmasAtivas'] = (int) Database::value('SELECT COUNT(*) FROM turmas WHERE ativo = 1');
        $data['proximos'] = Produto::list(['validade' => 'proximo', 'em_estoque' => 1]);


        if (Auth::can('rifas')) {
            $data['rifas'] = Rifa::totais();
            $data['pend'] = Rifa::pendencias();
        }
        if (Auth::can('financeiro')) {
            $data['fin'] = Financeiro::resumo();
            $data['fluxo'] = Financeiro::fluxo(14);
        }
        if (Auth::can('pontuacao')) {
            $data['ranking'] = array_slice(Pontuacao::ranking(), 0, 6);
            $data['evoPontos'] = Pontuacao::evolucao(14);
        }
        if (Auth::can('familias')) {
            $data['familias'] = Database::one("SELECT COUNT(*) AS total, COALESCE(SUM(CASE WHEN status='entregue' THEN 1 ELSE 0 END),0) AS entregues, COALESCE(SUM(CASE WHEN status='cesta_separada' THEN 1 ELSE 0 END),0) AS separadas FROM familias");
            $data['cestasDestinadas'] = (int) Database::value('SELECT COALESCE(SUM(cestas_destinadas),0) FROM escolas');
        }
        if (Auth::isAdmin()) {
            $data['atividade'] = Database::all('SELECT a.*, u.nome AS usuario_nome FROM auditoria a LEFT JOIN usuarios u ON u.id = a.usuario_id ORDER BY a.id DESC LIMIT 7');
        }
        $this->view('dashboard/index', $data);
    }

    private function turma(): void
    {
        $tid = Auth::scopeTurma();
        $turma = Database::one('SELECT * FROM turmas WHERE id = :id', [':id' => $tid]);
        $this->view('dashboard/turma', [
            'title'      => 'Painel da turma',
            'turma'      => $turma,
            'produtos'   => Produto::totais($tid),
            'categorias' => Produto::totaisPorCategoria($tid),
            'evolucao'   => Produto::evolucao(14, $tid),
            'recentes'   => array_slice(Produto::list(['turma_id' => $tid]), 0, 8),
            'cestaStatus'=> Produto::cestaStatus($tid),
            'rifas'      => Auth::can('rifas') ? Rifa::totais($tid) : null,
            'lotesRifa'  => Auth::can('rifas') ? Rifa::list(['turma_id' => $tid]) : [],
        ]);
    }
}
