<?php
/**
 * Dashboard — o administrador vê o evento inteiro; perfis de turma veem apenas a própria turma.
 * O dashboard não cadastra nada: apenas apresenta os dados que os módulos já registraram.
 */
class DashboardController extends Controller
{
    /** Blocos do painel principal: chave => [rótulo, módulo exigido ou null]. */
    public const WIDGETS = [
        'kpis'       => ['Indicadores principais', null],
        'alertas'    => ['Alertas (rifas e validade)', null],
        'metas'      => ['Metas do evento', 'metas'],
        'evolucao'   => ['Evolução das doações', null],
        'categorias' => ['Produtos por categoria', null],
        'porturma'   => ['Arrecadação por turma', null],
        'ranking'    => ['Ranking das turmas', 'pontuacao'],
        'estoque'    => ['Estoque por categoria', null],
        'pontos'     => ['Evolução da pontuação', 'pontuacao'],
        'fluxo'      => ['Fluxo financeiro', 'financeiro'],
        'vencimento' => ['Cestas básicas a vencer', null],
        'rifas'      => ['Resumo das rifas', 'rifas'],
        'atividade'  => ['Atividade recente', 'auditoria'],
    ];

    /** Blocos que o usuário pode ver e quais ele escondeu. */
    public static function widgets(): array
    {
        $ocultos = json_decode((string) (Auth::user()['dashboard_widgets'] ?? ''), true);
        $ocultos = is_array($ocultos) ? $ocultos : [];
        $out = [];
        foreach (self::WIDGETS as $k => [$label, $mod]) {
            if ($mod && !Auth::can($mod)) continue;
            $out[$k] = ['label' => $label, 'visivel' => !in_array($k, $ocultos, true)];
        }
        return $out;
    }

    /** Salva quais blocos aparecem no painel de quem está logado. */
    public function personalizar(): void
    {
        Auth::require('dashboard');
        $this->post();
        $marcados = array_filter((array) ($_POST['widgets'] ?? []), 'is_string');
        $ocultos = array_values(array_diff(array_keys(self::WIDGETS), $marcados));
        if (input('restaurar')) $ocultos = [];
        Database::update('usuarios', (int) Auth::id(), ['dashboard_widgets' => json_encode($ocultos)]);
        flash('success', 'Painel personalizado.');
        redirect('dashboard');
    }

    public function index(): void
    {
        Auth::require('dashboard');
        Rifa::sincronizarStatus();

        if (Auth::role() === 'organizador' || Auth::variasTurmas()) {
            $this->organizador();
            return;
        }
        if (Auth::isScoped()) {
            $this->turma();
            return;
        }

        $data = ['title' => 'Dashboard', 'widgets' => self::widgets()];
        $data['produtos'] = Produto::totais();
        $data['categorias'] = Produto::totaisPorCategoria();
        $data['evolucao'] = Produto::evolucao(14);
        $data['porTurma'] = Produto::porTurma();
        $data['turmasAtivas'] = (int) Database::value('SELECT COUNT(*) FROM turmas WHERE ativo = 1');
        $data['proximos'] = Produto::list(['validade' => 'proximo', 'em_estoque' => 1, 'categoria' => 'cesta']);
        if (Auth::can('metas')) $data['metas'] = Meta::visiveis();


        if (Auth::can('rifas')) {
            $data['rifas'] = Rifa::totais();
            $data['atencao'] = Rifa::atencao();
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
            $data['familias'] = FamiliasController::totais();
        }
        if (Auth::can('auditoria')) {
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
            'rifas'      => Auth::can('rifas') ? Rifa::totais($tid) : null,
            'lotesRifa'  => Auth::can('rifas') ? Rifa::list(['turma_id' => $tid]) : [],
            'metas'      => Auth::can('metas') ? Meta::visiveis() : [],
        ]);
    }

    /** Conta de 3º ano: um resumo por sala sob a sua organização. */
    private function organizador(): void
    {
        $salas = [];
        foreach (Auth::turmas() as $tid) {
            $t = Database::one('SELECT * FROM turmas WHERE id = :id', [':id' => $tid]);
            if (!$t) continue;
            $salas[] = ['turma' => $t, 'produtos' => Produto::totais($tid), 'categorias' => Produto::totaisPorCategoria($tid), 'rifas' => Rifa::totais($tid)];
        }
        if (!$salas) Auth::deny('Sua conta ainda não tem salas vinculadas. Procure a direção.');
        $this->view('dashboard/organizador', ['title' => 'Salas sob sua organização', 'salas' => $salas, 'metas' => Meta::visiveis()]);
    }
}
