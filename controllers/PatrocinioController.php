<?php
/**
 * Patrocínio — cadastro de patrocinadores e registro das contribuições
 * (dinheiro, cestas, produtos ou outros). Contribuições em dinheiro entram automaticamente no Financeiro.
 */
class PatrocinioController extends Controller
{
    public const TIPOS = [
        'dinheiro' => ['Dinheiro', 'dollar', 'success'],
        'cestas'   => ['Cestas', 'gift', 'primary'],
        'produtos' => ['Produtos', 'package', 'info'],
        'outros'   => ['Outros', 'star', 'violet'],
    ];

    public function index(): void
    {
        Auth::require('patrocinio');
        $pats = Database::all(
            "SELECT p.*, COUNT(c.id) AS contribuicoes,
                    COALESCE(SUM(CASE WHEN c.tipo = 'dinheiro' THEN c.valor ELSE 0 END),0) AS total_dinheiro,
                    COALESCE(SUM(CASE WHEN c.tipo <> 'dinheiro' THEN c.quantidade ELSE 0 END),0) AS total_itens,
                    MAX(c.data) AS ultima
             FROM patrocinadores p LEFT JOIN patrocinios c ON c.patrocinador_id = p.id
             GROUP BY p.id, p.nome, p.documento, p.contato_nome, p.telefone, p.email, p.observacoes, p.ativo, p.criado_em
             ORDER BY total_dinheiro DESC, p.nome"
        );
        $porTipo = [];
        foreach (Database::all('SELECT tipo, COUNT(*) n, COALESCE(SUM(valor),0) v, COALESCE(SUM(quantidade),0) q FROM patrocinios GROUP BY tipo') as $r) $porTipo[$r['tipo']] = $r;
        $recentes = Database::all('SELECT c.*, p.nome FROM patrocinios c JOIN patrocinadores p ON p.id = c.patrocinador_id ORDER BY c.data DESC, c.id DESC LIMIT 8');
        $this->view('patrocinio/index', ['title' => 'Patrocínio', 'pats' => $pats, 'porTipo' => $porTipo, 'recentes' => $recentes]);
    }

    public function ver(): void
    {
        Auth::require('patrocinio');
        $p = Database::one('SELECT * FROM patrocinadores WHERE id = :id', [':id' => input_int('id')]);
        if (!$p) redirect('patrocinio');
        $contrib = Database::all('SELECT c.*, u.nome AS usuario_nome FROM patrocinios c LEFT JOIN usuarios u ON u.id = c.usuario_id WHERE c.patrocinador_id = :p ORDER BY c.data DESC, c.id DESC', [':p' => $p['id']]);
        $this->view('patrocinio/ver', ['title' => $p['nome'], 'p' => $p, 'contrib' => $contrib]);
    }

    public function salvar(): void
    {
        Auth::require('patrocinio', 'editar');
        $this->post();
        $errors = $this->required(['nome' => 'Nome do patrocinador']);
        if (input('email') && !filter_var(input('email'), FILTER_VALIDATE_EMAIL)) $errors[] = 'E-mail inválido.';
        if ($errors) $this->fail($errors, 'patrocinio');
        $id = input_int('id');
        $data = [
            'nome' => input('nome'), 'documento' => input('documento'), 'contato_nome' => input('contato_nome'),
            'telefone' => input('telefone'), 'email' => input('email'), 'observacoes' => input('observacoes'),
            'ativo' => isset($_POST['ativo']) ? 1 : 0,
        ];
        if ($id) {
            Database::update('patrocinadores', $id, $data);
            Audit::log('patrocinio', 'editou_patrocinador', $id, $data['nome']);
            flash('success', 'Patrocinador atualizado.');
        } else {
            $data['criado_em'] = now();
            $id = Database::insert('patrocinadores', $data);
            Audit::log('patrocinio', 'novo_patrocinador', $id, $data['nome']);
            flash('success', 'Patrocinador cadastrado. Registre agora a contribuição.');
        }
        redirect('patrocinio/ver', ['id' => $id]);
    }

    public function excluir(): void
    {
        Auth::require('patrocinio', 'editar');
        $this->post();
        $id = input_int('id');
        if (Database::value('SELECT COUNT(*) FROM patrocinios WHERE patrocinador_id = :p', [':p' => $id])) {
            flash('error', 'Este patrocinador possui contribuições registradas. Desative-o em vez de excluir.');
            redirect('patrocinio/ver', ['id' => $id]);
        }
        Database::run('DELETE FROM patrocinadores WHERE id = :id', [':id' => $id]);
        Audit::log('patrocinio', 'excluiu_patrocinador', $id);
        flash('success', 'Patrocinador excluído.');
        redirect('patrocinio');
    }

    public function contribuicao(): void
    {
        Auth::require('patrocinio', 'editar');
        $this->post();
        $pid = input_int('patrocinador_id');
        $p = Database::one('SELECT * FROM patrocinadores WHERE id = :id', [':id' => $pid]);
        $tipo = (string) input('tipo');
        $valorRaw = (string) input('valor', '');
        $valorCents = $valorRaw === '' ? 0 : parse_money_cents($valorRaw);
        $dataRaw = (string) input('data', '');
        $data = $dataRaw === '' ? today() : input_date('data');
        $qtd = input_int('quantidade');
        $errors = [];
        if (!$p) $errors[] = 'Patrocinador não encontrado.';
        if (!isset(self::TIPOS[$tipo])) $errors[] = 'Selecione o tipo de patrocínio.';
        if ($data === null) $errors[] = 'Informe uma data válida.';
        if ($valorCents === null || abs($valorCents) > 999999999999) $errors[] = 'Informe um valor válido de até R$ 9.999.999.999,99.';
        elseif ($valorCents < 0) $errors[] = 'O valor não pode ser negativo.';
        if ($tipo === 'dinheiro' && $valorCents <= 0) $errors[] = 'Informe o valor em dinheiro.';
        if ($tipo !== 'dinheiro' && $qtd <= 0 && $valorCents <= 0) $errors[] = 'Informe a quantidade ou o valor estimado.';
        if ($errors) $this->fail($errors, 'patrocinio/ver', ['id' => $pid]);
        $valor = money_from_cents($valorCents);
        Database::transaction(function () use ($p, $tipo, $valor, $qtd, $data) {
            $cid = Database::insert('patrocinios', [
                'patrocinador_id' => $p['id'], 'tipo' => $tipo, 'valor' => $valor, 'quantidade' => $qtd,
                'descricao' => input('descricao'), 'data' => $data, 'usuario_id' => Auth::id(), 'criado_em' => now(),
            ]);
            if ($tipo === 'dinheiro') {
                Database::insert('financeiro', [
                    'tipo' => 'entrada', 'categoria' => 'patrocinio', 'descricao' => 'Patrocínio — ' . $p['nome'], 'valor' => $valor,
                    'data' => $data, 'patrocinio_id' => $cid, 'observacoes' => input('descricao'),
                    'usuario_id' => Auth::id(), 'criado_em' => now(),
                ]);
            }
            Audit::log('patrocinio', 'registrou_contribuicao', $cid, $p['nome'] . ' · ' . $tipo . ' · ' . ($tipo === 'dinheiro' ? money($valor) : $qtd . ' un.'));
        });
        flash('success', $tipo === 'dinheiro' ? 'Contribuição registrada e lançada no Financeiro.' : 'Contribuição registrada.');
        redirect('patrocinio/ver', ['id' => $pid]);
    }

    public function excluirContribuicao(): void
    {
        Auth::require('patrocinio', 'editar');
        $this->post();
        $c = Database::one('SELECT * FROM patrocinios WHERE id = :id', [':id' => input_int('id')]);
        if ($c) {
            Database::run('DELETE FROM financeiro WHERE patrocinio_id = :c', [':c' => $c['id']]);
            Database::run('DELETE FROM patrocinios WHERE id = :c', [':c' => $c['id']]);
            Audit::log('patrocinio', 'excluiu_contribuicao', (int) $c['id'], $c['tipo'] . ' ' . money($c['valor']));
            flash('success', 'Contribuição removida (e o lançamento financeiro correspondente).');
            redirect('patrocinio/ver', ['id' => $c['patrocinador_id']]);
        }
        redirect('patrocinio');
    }
}
