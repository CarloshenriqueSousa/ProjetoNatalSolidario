<?php
/**
 * Usuários e permissões.
 * - Administrador (diretor): conta única com acesso total.
 * - Sub-administradores: criados pelo diretor, com permissões por módulo.
 * - Responsáveis de Coleta e Turmas: vinculados a uma turma.
 */
class UsuariosController extends Controller
{
    /** Módulos que podem ser liberados para sub-administradores. */
    public const MODULOS_SUBADMIN = ['turmas', 'usuarios', 'estoque', 'rifas', 'financeiro', 'patrocinio', 'familias', 'metas', 'pontuacao', 'relatorios', 'configuracoes', 'auditoria'];

    public function index(): void
    {
        Auth::require('usuarios');
        $f = ['perfil' => input('perfil', ''), 'turma_id' => input_int('turma_id')];
        $w = ['1=1'];
        $p = [];
        if ($f['perfil']) { $w[] = 'u.perfil = :p'; $p[':p'] = $f['perfil']; }
        if ($f['turma_id']) { $w[] = 'u.turma_id = :t'; $p[':t'] = $f['turma_id']; }
        $usuarios = Database::all(
            'SELECT u.*, t.nome AS turma_nome FROM usuarios u LEFT JOIN turmas t ON t.id = u.turma_id WHERE ' . implode(' AND ', $w) . "
             ORDER BY CASE u.perfil WHEN 'admin' THEN 0 WHEN 'subadmin' THEN 1 WHEN 'coleta' THEN 2 ELSE 3 END, u.nome",
            $p
        );
        $resets = Auth::isAdmin() ? Database::all(
            'SELECT r.*, u.nome, u.email FROM senha_resets r JOIN usuarios u ON u.id = r.usuario_id
             WHERE r.usado_em IS NULL AND r.expira_em > :n ORDER BY r.id DESC',
            [':n' => now()]
        ) : [];
        $counts = [];
        foreach (Database::all('SELECT perfil, COUNT(*) c FROM usuarios WHERE ativo = 1 GROUP BY perfil') as $r) $counts[$r['perfil']] = $r['c'];
        $link = $_SESSION['_reset_link'] ?? null;
        unset($_SESSION['_reset_link']);
        $this->view('usuarios/index', [
            'title' => 'Usuários', 'usuarios' => $usuarios, 'f' => $f, 'resets' => $resets, 'counts' => $counts,
            'turmas' => Database::all('SELECT id, nome FROM turmas ORDER BY nome'), 'link' => $link,
        ]);
    }

    public function form(): void
    {
        Auth::require('usuarios', 'editar');
        $id = input_int('id');
        $u = $id ? Database::one('SELECT * FROM usuarios WHERE id = :id', [':id' => $id]) : null;
        if ($id && !$u) redirect('usuarios');
        if ($u && $u['perfil'] === 'admin' && !Auth::isAdmin()) Auth::deny();
        if ($u && $u['perfil'] === 'subadmin' && !Auth::isAdmin()) Auth::deny('Somente o diretor pode editar sub-administradores.');
        $perms = [];
        $acompanha = $u ? array_map('intval', array_column(Database::all('SELECT turma_id FROM usuario_turmas WHERE usuario_id = :u', [':u' => $id]), 'turma_id')) : [];
        if ($u) foreach (Database::all('SELECT modulo, nivel FROM permissoes WHERE usuario_id = :u', [':u' => $id]) as $r) $perms[$r['modulo']] = $r['nivel'];
        $this->view('usuarios/form', [
            'title'  => $u ? 'Editar usuário' : 'Novo usuário',
            'u'      => $u,
            'perms'  => $perms,
            'turmas' => Database::all('SELECT id, nome, serie FROM turmas WHERE ativo = 1 ORDER BY nome'),
            'turmaPre' => input_int('turma_id'),
            'acompanha' => $acompanha,
        ]);
    }

    public function salvar(): void
    {
        Auth::require('usuarios', 'editar');
        $this->post();
        $id = input_int('id');
        $atual = $id ? Database::one('SELECT * FROM usuarios WHERE id = :id', [':id' => $id]) : null;
        if ($atual && in_array($atual['perfil'], ['admin', 'subadmin'], true) && !Auth::isAdmin()) {
            Auth::deny('Somente o diretor pode alterar contas de administração.');
        }
        $perfil = $atual && $atual['perfil'] === 'admin' ? 'admin' : (string) input('perfil');
        $back = ['id' => $id ?: null];

        $errors = $this->required(['nome' => 'Nome', 'email' => 'E-mail']);
        if (!filter_var(input('email'), FILTER_VALIDATE_EMAIL)) $errors[] = 'Informe um e-mail válido.';
        if (!in_array($perfil, ['admin', 'subadmin', 'coleta', 'turma', 'organizador'], true)) $errors[] = 'Perfil inválido.';
        if ($perfil === 'organizador' && !Auth::perfilHabilitado('organizador') && ($atual['perfil'] ?? '') !== 'organizador') $errors[] = 'As contas de 3º ano estão desligadas nas Configurações.';
        $turmasValidas = array_map('intval', array_column(Database::all('SELECT id FROM turmas'), 'id'));
        $acompanha = array_values(array_unique(array_intersect(array_map('intval', (array) ($_POST['acompanha'] ?? [])), $turmasValidas)));
        if ($perfil === 'organizador' && !input_int('turma_id')) $errors[] = 'Informe a turma de 3º ano desta conta.';
        // Coleta e conta de 3º ano ficam com turmas de 3º ano; o perfil Turma (leitura) é só de 1º e 2º ano.
        $turmaSel = input_int('turma_id') ? Database::one('SELECT * FROM turmas WHERE id = :id', [':id' => input_int('turma_id')]) : null;
        if ($turmaSel && in_array($perfil, ['coleta', 'organizador'], true) && !TurmasController::terceiroAno($turmaSel)) $errors[] = 'Responsáveis de coleta e contas de 3º ano são vinculados a uma turma de 3º ano.';
        if ($turmaSel && $perfil === 'turma' && TurmasController::terceiroAno($turmaSel)) $errors[] = 'O perfil Turma (leitura) é para turmas de 1º e 2º ano.';
        if ($perfil === 'admin' && (!$atual || $atual['perfil'] !== 'admin')) $errors[] = 'O sistema possui apenas uma conta de Administrador (diretor).';
        if ($perfil === 'subadmin' && !Auth::isAdmin()) $errors[] = 'Somente o diretor pode criar sub-administradores.';
        if (in_array($perfil, ['coleta', 'turma'], true) && !input_int('turma_id')) $errors[] = 'Vincule o usuário a uma turma.';
        $senha = (string) ($_POST['senha'] ?? '');
        if (!$id && strlen($senha) < Auth::SENHA_MIN) $errors[] = 'Defina uma senha inicial com pelo menos ' . Auth::SENHA_MIN . ' caracteres.';
        elseif ($senha !== '' && strlen($senha) < Auth::SENHA_MIN) $errors[] = 'A senha deve ter pelo menos ' . Auth::SENHA_MIN . ' caracteres.';
        $telefone = input_phone($errors);
        if (Database::value('SELECT COUNT(*) FROM usuarios WHERE LOWER(email) = LOWER(:e) AND id <> :id', [':e' => input('email'), ':id' => $id])) {
            $errors[] = 'Já existe um usuário com esse e-mail.';
        }
        if ($errors) $this->fail($errors, 'usuarios/form', $back);

        $data = [
            'nome'     => input('nome'),
            'email'    => strtolower((string) input('email')),
            'telefone' => $telefone,
            'perfil'   => $perfil,
            'turma_id' => in_array($perfil, ['coleta', 'turma', 'organizador'], true) ? input_int('turma_id') : null,
            'atualizado_em' => now(),
        ];
        if (Auth::isAdmin() && $perfil !== 'admin') {
            $data['pode_entregar_rifas'] = input('pode_entregar_rifas') ? 1 : 0;
            $data['pode_receber_rifas'] = input('pode_receber_rifas') ? 1 : 0;
        }
        if ($senha !== '') $data['senha_hash'] = password_hash($senha, PASSWORD_DEFAULT);

        Database::transaction(function () use (&$id, $data, $perfil, $acompanha) {
            if ($id) {
                Database::update('usuarios', $id, $data);
            } else {
                $data['ativo'] = 1;
                $data['criado_em'] = now();
                $id = Database::insert('usuarios', $data);
            }
            Database::run('DELETE FROM usuario_turmas WHERE usuario_id = :u', [':u' => $id]);
            if ($perfil === 'organizador') {
                // A própria turma do 3º ano também fica visível.
                foreach (array_unique(array_merge([(int) $data['turma_id']], $acompanha)) as $t) {
                    Database::insert('usuario_turmas', ['usuario_id' => $id, 'turma_id' => $t]);
                }
            }
            if (Auth::isAdmin()) {
                Database::run('DELETE FROM permissoes WHERE usuario_id = :u', [':u' => $id]);
                if ($perfil === 'subadmin') {
                    foreach (self::MODULOS_SUBADMIN as $m) {
                        $nivel = $_POST['perm'][$m] ?? '';
                        if (in_array($nivel, ['ver', 'editar'], true)) {
                            Database::insert('permissoes', ['usuario_id' => $id, 'modulo' => $m, 'nivel' => $nivel]);
                        }
                    }
                }
            }
        });
        Audit::log('usuarios', input_int('id') ? 'editou_usuario' : 'criou_usuario', $id, $data['email'] . ' (' . $perfil . ')');
        flash('success', input_int('id') ? 'Usuário atualizado.' : 'Usuário criado. Envie o e-mail e a senha inicial para a pessoa.');
        redirect('usuarios');
    }

    public function status(): void
    {
        Auth::require('usuarios', 'editar');
        $this->post();
        $id = input_int('id');
        $u = Database::one('SELECT * FROM usuarios WHERE id = :id', [':id' => $id]);
        if (!$u || $u['perfil'] === 'admin' || $id === Auth::id()) {
            flash('error', 'Esta conta não pode ser desativada.');
            back();
        }
        if ($u['perfil'] === 'subadmin' && !Auth::isAdmin()) Auth::deny();
        Database::update('usuarios', $id, ['ativo' => $u['ativo'] ? 0 : 1, 'atualizado_em' => now()]);
        Audit::log('usuarios', $u['ativo'] ? 'desativou_usuario' : 'ativou_usuario', $id, $u['email']);
        flash('success', $u['ativo'] ? 'Usuário desativado. Ele não consegue mais entrar no sistema.' : 'Usuário reativado.');
        back();
    }

    /** Colunas que guardam quem fez o registro: ao excluir a conta, o registro fica e perde só o autor. */
    private const AUTORIA = [
        'lotes_produtos' => ['usuario_id'], 'produtos' => ['usuario_id'], 'movimentacoes_estoque' => ['usuario_id'],
        'lotes_rifas' => ['conferido_por', 'usuario_entrega_id', 'usuario_recebimento_id'], 'rifas_devolucoes' => ['usuario_id'],
        'rifas_historico' => ['usuario_id'], 'patrocinios' => ['usuario_id'], 'financeiro' => ['usuario_id'], 'familias' => ['usuario_id'],
        'lotes_estoque' => ['entregue_por', 'usuario_id'], 'metas_evento' => ['usuario_id'], 'pontuacao_ajustes' => ['usuario_id'],
        'auditoria' => ['usuario_id'],
    ];

    /** Exclui a conta de vez (acesso, permissões e vínculos). Doações, rifas e lançamentos feitos por ela continuam no sistema. */
    public function excluir(): void
    {
        Auth::require('usuarios', 'editar');
        $this->post();
        $id = input_int('id');
        $u = Database::one('SELECT * FROM usuarios WHERE id = :id', [':id' => $id]);
        if (!$u || $u['perfil'] === 'admin' || $id === Auth::id()) {
            flash('error', 'Esta conta não pode ser excluída.');
            redirect('usuarios');
        }
        if ($u['perfil'] === 'subadmin' && !Auth::isAdmin()) Auth::deny();
        Database::transaction(function () use ($id) {
            foreach (self::AUTORIA as $tabela => $colunas) {
                foreach ($colunas as $c) Database::run("UPDATE $tabela SET $c = NULL WHERE $c = :u", [':u' => $id]);
            }
            foreach (['permissoes', 'usuario_turmas', 'senha_resets', 'notificacoes_lidas'] as $tabela) {
                Database::run("DELETE FROM $tabela WHERE usuario_id = :u", [':u' => $id]);
            }
            Database::run('DELETE FROM usuarios WHERE id = :id', [':id' => $id]);
        });
        Audit::log('usuarios', 'excluiu_usuario', $id, $u['nome'] . ' · ' . $u['email'] . ' · ' . $u['perfil']);
        flash('success', 'Conta de ' . $u['nome'] . ' excluída. Os registros feitos por ela continuam no sistema.');
        redirect('usuarios');
    }

    /** Diretor gera um link de redefinição de senha para enviar ao usuário. */
    public function linkSenha(): void
    {
        Auth::requireAdmin();
        $this->post();
        $id = input_int('id');
        $u = Database::one('SELECT * FROM usuarios WHERE id = :id', [':id' => $id]);
        if ($u) {
            $_SESSION['_reset_link'] = ['nome' => $u['nome'], 'email' => $u['email'], 'url' => AuthController::criarToken($id)];
            Audit::log('usuarios', 'gerou_link_senha', $id, $u['email']);
        }
        redirect('usuarios');
    }
}
