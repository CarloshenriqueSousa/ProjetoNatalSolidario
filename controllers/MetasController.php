<?php
/**
 * Metas do evento — a direção (ou quem tiver o módulo "Metas" liberado para editar) cadastra
 * nome, tipo e alvo; ao alcançar, todos que podem ver a meta recebem uma notificação.
 */
class MetasController extends Controller
{
    public function index(): void
    {
        Auth::require('metas');
        $edit = Auth::can('metas', 'editar');
        $metas = [];
        foreach ($edit ? Meta::todas() : Meta::visiveis() as $m) $metas[] = $m + Meta::progresso($m);
        $this->view('metas/index', [
            'title' => 'Metas', 'metas' => $metas,
            'turmas' => Database::all('SELECT id, nome FROM turmas WHERE ativo = 1 ORDER BY nome'),
        ]);
    }

    public function salvar(): void
    {
        Auth::require('metas', 'editar');
        $this->post();
        $id = input_int('id');
        $atual = $id ? Meta::find($id) : null;
        $tipo = (string) input('tipo');
        $errors = $this->required(['nome' => 'Nome da meta', 'alvo' => 'Alvo']);
        if ($id && !$atual) $errors[] = 'Meta não encontrada.';
        if (!isset(Meta::TIPOS[$tipo])) $errors[] = 'Selecione o tipo da meta.';
        $alvoCents = parse_money_cents((string) input('alvo', ''));
        if ($alvoCents === null || $alvoCents <= 0) $errors[] = 'O alvo deve ser um número maior que zero.';
        $manualCents = $tipo === 'manual' ? parse_money_cents((string) input('valor_manual', '0') ?: '0') : 0;
        if ($manualCents === null || $manualCents < 0) $errors[] = 'O progresso atual deve ser um número maior ou igual a zero.';
        $publico = (string) input('publico', 'todos');
        if (!isset(Meta::PUBLICOS[$publico])) $errors[] = 'Escolha quem vê a meta.';
        $perfis = array_values(array_intersect((array) ($_POST['publico_perfis'] ?? []), array_keys(Meta::PERFIS_PUBLICO)));
        $turmasValidas = array_map('intval', array_column(Database::all('SELECT id FROM turmas'), 'id'));
        $turmas = array_values(array_intersect(array_map('intval', (array) ($_POST['publico_turmas'] ?? [])), $turmasValidas));
        if ($publico === 'restrito' && !$perfis && !$turmas) $errors[] = 'Escolha ao menos um perfil ou uma turma que verá a meta.';
        $turmaId = !empty(Meta::TIPOS[$tipo][2]) ? input_int('turma_id') : 0;
        if ($turmaId && !in_array($turmaId, $turmasValidas, true)) $errors[] = 'Turma não encontrada.';
        $categoria = $tipo === 'doacoes' && isset(Produto::categorias(true)[(string) input('categoria')]) ? input('categoria') : null;
        if ($errors) $this->fail($errors, 'metas');

        $data = [
            'nome' => mb_substr((string) input('nome'), 0, 160), 'tipo' => $tipo, 'categoria' => $categoria, 'turma_id' => $turmaId ?: null,
            'alvo' => money_from_cents($alvoCents), 'valor_manual' => money_from_cents($manualCents ?? 0),
            'publico' => $publico, 'publico_perfis' => $publico === 'restrito' ? json_encode($perfis) : null,
            'publico_turmas' => $publico === 'restrito' ? json_encode($turmas) : null, 'ativo' => input('ativo') ? 1 : 0,
        ];
        // Meta editada para um alvo ainda não alcançado volta a poder notificar.
        if ($atual && $atual['atingida_em'] && !Meta::progresso($data)['atingida']) $data['atingida_em'] = null;
        if ($id) {
            Database::update('metas_evento', $id, $data);
        } else {
            $id = Database::insert('metas_evento', $data + ['usuario_id' => Auth::id(), 'criado_em' => now()]);
        }
        Audit::log('metas', $atual ? 'editou_meta' : 'criou_meta', $id, $data['nome'] . ' · alvo ' . $data['alvo'] . ' · ' . Meta::PUBLICOS[$publico]);
        Meta::verificar();
        flash('success', 'Meta salva.' . (Meta::find($id)['atingida_em'] ? ' Ela já foi alcançada e a notificação foi enviada.' : ''));
        redirect('metas');
    }

    public function excluir(): void
    {
        Auth::require('metas', 'editar');
        $this->post();
        $m = Meta::find(input_int('id'));
        if ($m) {
            Database::transaction(function () use ($m) {
                // Remoção explícita: bancos MySQL antigos podem não ter ON DELETE CASCADE ativo.
                Database::run('DELETE FROM notificacoes_lidas WHERE notificacao_id IN (SELECT id FROM notificacoes WHERE meta_id = :m)', [':m' => $m['id']]);
                Database::run('DELETE FROM notificacoes WHERE meta_id = :m', [':m' => $m['id']]);
                Database::run('DELETE FROM metas_evento WHERE id = :m', [':m' => $m['id']]);
            });
            Audit::log('metas', 'excluiu_meta', (int) $m['id'], $m['nome']);
            flash('success', 'Meta excluída.');
        }
        redirect('metas');
    }

    /** Notificações: marca todas as visíveis como lidas. */
    public function marcarLidas(): void
    {
        Auth::requireLogin();
        $this->post();
        Meta::marcarLidas();
        back();
    }
}
