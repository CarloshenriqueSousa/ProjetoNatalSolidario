<?php
/**
 * Pontuação e Ranking — exclusivo da direção. Turmas e Responsáveis de Coleta não têm acesso.
 * Regras e metas são totalmente configuráveis, sem alterar o sistema.
 */
class PontuacaoController extends Controller
{
    public const ORDENS = [
        'pontos'     => 'Maior pontuação',
        'vendidas'   => 'Maior quantidade vendida',
        'arrecadado' => 'Maior valor arrecadado',
        'percentual' => 'Maior percentual de vendas',
        'prazos'     => 'Melhor cumprimento dos prazos',
        'itens'      => 'Mais itens doados',
    ];

    public function index(): void
    {
        Auth::require('pontuacao');
        Rifa::sincronizarStatus();
        $ordem = isset(self::ORDENS[(string) input('ordem', '')]) ? input('ordem') : 'pontos';
        $this->view('pontuacao/index', [
            'title' => 'Pontuação & Ranking', 'ordem' => $ordem, 'ranking' => Pontuacao::ranking($ordem), 'evo' => Pontuacao::evolucao(30),
            'ajustes' => Database::all('SELECT a.*, t.nome AS turma_nome, u.nome AS usuario_nome FROM pontuacao_ajustes a JOIN turmas t ON t.id = a.turma_id LEFT JOIN usuarios u ON u.id = a.usuario_id ORDER BY a.id DESC'),
            'turmas' => Database::all('SELECT id, nome FROM turmas WHERE ativo = 1 ORDER BY nome'),
        ]);
    }

    public function regras(): void
    {
        Auth::require('pontuacao');
        $this->view('pontuacao/regras', ['title' => 'Regras de pontuação', 'regras' => Pontuacao::regras(), 'metas' => Pontuacao::metas()]);
    }

    public function salvarRegra(): void
    {
        Auth::require('pontuacao', 'editar');
        $this->post();
        $tipo = (string) input('tipo');
        $errors = $this->required(['nome' => 'Nome da regra']);
        if (!isset(Pontuacao::TIPOS[$tipo])) $errors[] = 'Selecione o critério da regra.';
        if (!is_numeric(str_replace(',', '.', (string) input('pontos')))) $errors[] = 'Informe os pontos (use valor negativo para penalidades).';
        if ($errors) $this->fail($errors, 'pontuacao/regras');
        $param = Pontuacao::TIPOS[$tipo][2] ? (string) input('parametro', 'todas') : null;
        $data = [
            'nome' => input('nome'), 'tipo' => $tipo, 'parametro' => $param ?: null,
            'pontos' => (float) str_replace(',', '.', (string) input('pontos')), 'descricao' => input('descricao'),
            'ativo' => isset($_POST['ativo']) ? 1 : 0,
        ];
        $id = input_int('id');
        if ($id) {
            Database::update('pontuacao_regras', $id, $data);
        } else {
            $data['criado_em'] = now();
            $id = Database::insert('pontuacao_regras', $data);
        }
        Audit::log('pontuacao', 'salvou_regra', $id, $data['nome'] . ' = ' . $data['pontos'] . ($data['ativo'] ? '' : ' (inativa)'));
        flash('success', 'Regra salva. O ranking foi recalculado automaticamente.');
        redirect('pontuacao/regras');
    }

    public function excluirRegra(): void
    {
        Auth::require('pontuacao', 'editar');
        $this->post();
        Database::run('DELETE FROM pontuacao_regras WHERE id = :id', [':id' => input_int('id')]);
        Audit::log('pontuacao', 'excluiu_regra', input_int('id'));
        flash('success', 'Regra excluída.');
        redirect('pontuacao/regras');
    }

    public function salvarMeta(): void
    {
        Auth::require('pontuacao', 'editar');
        $this->post();
        $tipo = (string) input('tipo');
        $errors = $this->required(['nome' => 'Nome da meta', 'alvo' => 'Alvo']);
        if (!isset(Pontuacao::META_TIPOS[$tipo])) $errors[] = 'Selecione o tipo de meta.';
        if ($errors) $this->fail($errors, 'pontuacao/regras');
        $data = [
            'nome' => input('nome'), 'tipo' => $tipo, 'categoria' => $tipo === 'itens_categoria' ? input('categoria') : null,
            'alvo' => parse_money((string) input('alvo')), 'pontos' => abs((float) str_replace(',', '.', (string) input('pontos'))),
            'ativo' => isset($_POST['ativo']) ? 1 : 0,
        ];
        $id = input_int('id');
        if ($id) {
            Database::update('metas', $id, $data);
        } else {
            $data['criado_em'] = now();
            $id = Database::insert('metas', $data);
        }
        Audit::log('pontuacao', 'salvou_meta', $id, $data['nome']);
        flash('success', 'Meta salva.');
        redirect('pontuacao/regras', ['_' => 'metas']);
    }

    public function excluirMeta(): void
    {
        Auth::require('pontuacao', 'editar');
        $this->post();
        Database::run('DELETE FROM metas WHERE id = :id', [':id' => input_int('id')]);
        Audit::log('pontuacao', 'excluiu_meta', input_int('id'));
        flash('success', 'Meta excluída.');
        redirect('pontuacao/regras');
    }

    /** Bônus ou penalidade manual (regra personalizada pontual). */
    public function ajuste(): void
    {
        Auth::require('pontuacao', 'editar');
        $this->post();
        $pts = (float) str_replace(',', '.', (string) input('pontos'));
        if (!input_int('turma_id') || $pts == 0 || !input('motivo')) {
            flash('error', 'Informe turma, pontos (diferente de zero) e motivo.');
            redirect('pontuacao');
        }
        $id = Database::insert('pontuacao_ajustes', ['turma_id' => input_int('turma_id'), 'pontos' => $pts, 'motivo' => input('motivo'), 'usuario_id' => Auth::id(), 'criado_em' => now()]);
        Audit::log('pontuacao', 'ajuste_manual', $id, $pts . ' pts · ' . input('motivo'));
        flash('success', 'Ajuste de ' . num($pts, 1) . ' ponto(s) registrado.');
        redirect('pontuacao');
    }

    public function excluirAjuste(): void
    {
        Auth::require('pontuacao', 'editar');
        $this->post();
        Database::run('DELETE FROM pontuacao_ajustes WHERE id = :id', [':id' => input_int('id')]);
        Audit::log('pontuacao', 'excluiu_ajuste', input_int('id'));
        flash('success', 'Ajuste removido.');
        redirect('pontuacao');
    }
}
