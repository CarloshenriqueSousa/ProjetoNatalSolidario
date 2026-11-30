<?php
/**
 * Famílias — organização da entrega das cestas.
 * Fluxo: Liceu define a quantidade de cestas por escola → escola cadastra as famílias →
 * cestas separadas conforme o cadastro → no evento, registra-se o recebimento pelo responsável.
 */
class FamiliasController extends Controller
{
    public const STATUS = [
        'cadastrada'     => ['Cadastrada', 'neutral'],
        'cesta_separada' => ['Cesta separada', 'info'],
        'entregue'       => ['Entregue', 'success'],
    ];

    public function index(): void
    {
        Auth::require('familias');
        $f = ['escola_id' => input_int('escola_id'), 'status' => input('status', ''), 'q' => input('q', '')];
        $w = ['1=1'];
        $p = [];
        if ($f['escola_id']) { $w[] = 'f.escola_id = :e'; $p[':e'] = $f['escola_id']; }
        if ($f['status'])    { $w[] = 'f.status = :s'; $p[':s'] = $f['status']; }
        if ($f['q'])         { $w[] = '(f.responsavel_nome LIKE :q OR f.responsavel_documento LIKE :q OR f.coleta_nome LIKE :q OR f.cesta_codigo LIKE :q)'; $p[':q'] = '%' . $f['q'] . '%'; }
        $familias = Database::all(
            'SELECT f.*, e.nome AS escola_nome,
                    (SELECT COUNT(*) FROM familia_integrantes i WHERE i.familia_id = f.id) AS integrantes,
                    (SELECT COUNT(*) FROM familia_integrantes i WHERE i.familia_id = f.id AND i.dependente = 1) AS dependentes,
                    (SELECT MAX(criado_em) FROM familia_entregas en WHERE en.familia_id = f.id AND en.estornada = 0) AS entregue_em
             FROM familias f LEFT JOIN escolas e ON e.id = f.escola_id WHERE ' . implode(' AND ', $w) . ' ORDER BY f.responsavel_nome',
            $p
        );
        $this->view('familias/index', [
            'title' => 'Famílias', 'f' => $f, 'familias' => $familias, 'escolas' => $this->escolasResumo(),
            'tot' => Database::one("SELECT COUNT(*) AS total, COALESCE(SUM(CASE WHEN status='entregue' THEN 1 ELSE 0 END),0) AS entregues,
                    COALESCE(SUM(CASE WHEN status='cesta_separada' THEN 1 ELSE 0 END),0) AS separadas,
                    COALESCE(SUM(CASE WHEN status='cadastrada' THEN 1 ELSE 0 END),0) AS cadastradas FROM familias"),
            'pessoas' => (int) Database::value('SELECT COUNT(*) FROM familia_integrantes'),
        ]);
    }

    private function escolasResumo(): array
    {
        return Database::all(
            "SELECT e.*, COUNT(f.id) AS cadastradas,
                    COALESCE(SUM(CASE WHEN f.status = 'entregue' THEN 1 ELSE 0 END),0) AS entregues,
                    COALESCE(SUM(CASE WHEN f.status = 'cesta_separada' THEN 1 ELSE 0 END),0) AS separadas
             FROM escolas e LEFT JOIN familias f ON f.escola_id = e.id
             GROUP BY e.id, e.nome, e.endereco, e.contato_nome, e.telefone, e.cestas_destinadas, e.observacoes, e.criado_em
             ORDER BY e.nome"
        );
    }

    public function form(): void
    {
        Auth::require('familias', 'editar');
        $id = input_int('id');
        $fam = $id ? Database::one('SELECT * FROM familias WHERE id = :id', [':id' => $id]) : null;
        if ($id && !$fam) redirect('familias');
        $this->view('familias/form', [
            'title' => $fam ? 'Editar família' : 'Cadastrar família', 'fam' => $fam,
            'integrantes' => $fam ? Database::all('SELECT * FROM familia_integrantes WHERE familia_id = :f ORDER BY dependente, id', [':f' => $id]) : [],
            'escolas' => $this->escolasResumo(),
        ]);
    }

    public function salvar(): void
    {
        Auth::require('familias', 'editar');
        $this->post();
        $id = input_int('id');
        $errors = $this->required(['responsavel_nome' => 'Nome do responsável', 'escola_id' => 'Escola']);
        $integrantes = [];
        foreach (array_values($_POST['integrantes'] ?? []) as $i => $it) {
            if (!is_array($it) || trim((string) ($it['nome'] ?? '')) === '') continue;
            $integrantes[] = [
                'nome' => mb_substr(trim($it['nome']), 0, 160), 'parentesco' => mb_substr(trim((string) ($it['parentesco'] ?? '')), 0, 40),
                'idade' => is_numeric($it['idade'] ?? null) ? max(0, min(120, (int) $it['idade'])) : null,
                'dependente' => !empty($it['dependente']) ? 1 : 0, 'observacoes' => mb_substr(trim((string) ($it['observacoes'] ?? '')), 0, 255),
            ];
        }
        $doc = preg_replace('/\D/', '', (string) input('responsavel_documento'));
        if ($doc !== '' && Database::value("SELECT COUNT(*) FROM familias WHERE REPLACE(REPLACE(REPLACE(responsavel_documento,'.',''),'-',''),'/','') = :d AND id <> :id", [':d' => $doc, ':id' => $id])) {
            $errors[] = 'Já existe uma família cadastrada com esse documento.';
        }
        if ($errors) $this->fail($errors, 'familias/form', $id ? ['id' => $id] : []);

        $escola = Database::one('SELECT * FROM escolas WHERE id = :id', [':id' => input_int('escola_id')]);
        $data = [
            'escola_id' => input_int('escola_id'), 'responsavel_nome' => input('responsavel_nome'), 'responsavel_documento' => input('responsavel_documento'),
            'telefone' => input('telefone'), 'endereco' => input('endereco'),
            'coleta_nome' => input('coleta_nome') ?: input('responsavel_nome'), 'coleta_documento' => input('coleta_documento'),
            'observacoes' => input('observacoes'), 'atualizado_em' => now(),
        ];
        Database::transaction(function () use (&$id, $data, $integrantes) {
            if ($id) {
                Database::update('familias', $id, $data);
                Database::run('DELETE FROM familia_integrantes WHERE familia_id = :f', [':f' => $id]);
            } else {
                $data += ['status' => 'cadastrada', 'usuario_id' => Auth::id(), 'criado_em' => now()];
                $id = Database::insert('familias', $data);
            }
            foreach ($integrantes as $it) {
                Database::insert('familia_integrantes', $it + ['familia_id' => $id]);
            }
        });
        Audit::log('familias', input_int('id') ? 'editou_familia' : 'cadastrou_familia', $id, $data['responsavel_nome']);
        $cad = (int) Database::value('SELECT COUNT(*) FROM familias WHERE escola_id = :e', [':e' => $data['escola_id']]);
        if ($escola && $escola['cestas_destinadas'] > 0 && $cad > $escola['cestas_destinadas']) {
            flash('warning', "Atenção: {$escola['nome']} já tem $cad famílias para {$escola['cestas_destinadas']} cestas destinadas.");
        }
        flash('success', 'Família salva com ' . count($integrantes) . ' integrante(s).');
        if (input('novo')) redirect('familias/form');
        redirect('familias/ver', ['id' => $id]);
    }

    public function ver(): void
    {
        Auth::require('familias');
        $fam = Database::one('SELECT f.*, e.nome AS escola_nome, u.nome AS usuario_nome FROM familias f LEFT JOIN escolas e ON e.id = f.escola_id LEFT JOIN usuarios u ON u.id = f.usuario_id WHERE f.id = :id', [':id' => input_int('id')]);
        if (!$fam) redirect('familias');
        $this->view('familias/ver', [
            'title' => $fam['responsavel_nome'], 'fam' => $fam,
            'integrantes' => Database::all('SELECT * FROM familia_integrantes WHERE familia_id = :f ORDER BY dependente, id', [':f' => $fam['id']]),
            'entregas' => Database::all('SELECT en.*, u.nome AS usuario_nome FROM familia_entregas en LEFT JOIN usuarios u ON u.id = en.usuario_id WHERE en.familia_id = :f ORDER BY en.id DESC', [':f' => $fam['id']]),
        ]);
    }

    /** Separa cestas (individual ou em lote para todas as famílias cadastradas da escola). */
    public function separar(): void
    {
        Auth::require('familias', 'editar');
        $this->post();
        $ids = input_int('id') ? [input_int('id')] : array_column(Database::all(
            "SELECT id FROM familias WHERE status = 'cadastrada'" . (input_int('escola_id') ? ' AND escola_id = :e' : '') . ' ORDER BY id',
            input_int('escola_id') ? [':e' => input_int('escola_id')] : []
        ), 'id');
        $n = 0;
        foreach ($ids as $id) {
            $fam = Database::one("SELECT * FROM familias WHERE id = :id AND status = 'cadastrada'", [':id' => $id]);
            if (!$fam) continue;
            Database::update('familias', (int) $id, ['status' => 'cesta_separada', 'cesta_codigo' => $fam['cesta_codigo'] ?: 'CS-' . str_pad((string) $id, 4, '0', STR_PAD_LEFT), 'atualizado_em' => now()]);
            $n++;
        }
        Audit::log('familias', 'separou_cestas', null, "$n cesta(s)");
        flash('success', $n ? "$n cesta(s) marcada(s) como separada(s)." : 'Nenhuma família pendente de separação.');
        back();
    }

    public function entregar(): void
    {
        Auth::require('familias', 'editar');
        $this->post();
        $fam = Database::one('SELECT * FROM familias WHERE id = :id', [':id' => input_int('id')]);
        if (!$fam || $fam['status'] === 'entregue') {
            flash('error', $fam ? 'A cesta desta família já foi entregue.' : 'Família não encontrada.');
            back();
        }
        $quem = trim((string) input('recebido_por')) ?: $fam['coleta_nome'] ?: $fam['responsavel_nome'];
        Database::insert('familia_entregas', [
            'familia_id' => $fam['id'], 'recebido_por' => $quem, 'documento' => input('documento'),
            'observacoes' => input('observacoes'), 'usuario_id' => Auth::id(), 'criado_em' => now(),
        ]);
        Database::update('familias', (int) $fam['id'], ['status' => 'entregue', 'cesta_codigo' => $fam['cesta_codigo'] ?: 'CS-' . str_pad((string) $fam['id'], 4, '0', STR_PAD_LEFT), 'atualizado_em' => now()]);
        Audit::log('familias', 'entregou_cesta', (int) $fam['id'], $fam['responsavel_nome'] . ' · recebido por ' . $quem);
        flash('success', "Entrega registrada: cesta recebida por $quem.");
        back();
    }

    public function estornar(): void
    {
        Auth::require('familias', 'editar');
        $this->post();
        $fam = Database::one('SELECT * FROM familias WHERE id = :id', [':id' => input_int('id')]);
        if ($fam && $fam['status'] === 'entregue') {
            Database::run('UPDATE familia_entregas SET estornada = 1 WHERE familia_id = :f AND estornada = 0', [':f' => $fam['id']]);
            Database::update('familias', (int) $fam['id'], ['status' => 'cesta_separada', 'atualizado_em' => now()]);
            Audit::log('familias', 'estornou_entrega', (int) $fam['id'], (string) input('motivo'));
            flash('success', 'Entrega desfeita. O registro foi mantido no histórico.');
        }
        back();
    }

    public function excluir(): void
    {
        Auth::require('familias', 'editar');
        $this->post();
        $fam = Database::one('SELECT * FROM familias WHERE id = :id', [':id' => input_int('id')]);
        if ($fam) {
            if ($fam['status'] === 'entregue') {
                flash('error', 'Famílias que já receberam a cesta não podem ser excluídas.');
                back();
            }
            Database::run('DELETE FROM familias WHERE id = :id', [':id' => $fam['id']]);
            Audit::log('familias', 'excluiu_familia', (int) $fam['id'], $fam['responsavel_nome']);
            flash('success', 'Cadastro excluído.');
        }
        redirect('familias');
    }

    public function escolas(): void
    {
        Auth::require('familias');
        $this->view('familias/escolas', ['title' => 'Escolas e cestas', 'escolas' => $this->escolasResumo()]);
    }

    public function excluirEscola(): void
    {
        Auth::require('familias', 'editar');
        $this->post();
        $id = input_int('id');
        if (Database::value('SELECT COUNT(*) FROM familias WHERE escola_id = :e', [':e' => $id])) {
            flash('error', 'Esta escola possui famílias cadastradas. Mova ou exclua as famílias antes.');
        } else {
            Database::run('DELETE FROM escolas WHERE id = :id', [':id' => $id]);
            Audit::log('familias', 'excluiu_escola', $id);
            flash('success', 'Escola excluída.');
        }
        redirect('familias/escolas');
    }

    public function salvarEscola(): void
    {
        Auth::require('familias', 'editar');
        $this->post();
        $errors = $this->required(['nome' => 'Nome da escola']);
        if ($errors) $this->fail($errors, 'familias/escolas');
        $id = input_int('id');
        $data = [
            'nome' => input('nome'), 'endereco' => input('endereco'), 'contato_nome' => input('contato_nome'),
            'telefone' => input('telefone'), 'cestas_destinadas' => max(0, input_int('cestas_destinadas')), 'observacoes' => input('observacoes'),
        ];
        if ($id) {
            Database::update('escolas', $id, $data);
        } else {
            $data['criado_em'] = now();
            $id = Database::insert('escolas', $data);
        }
        Audit::log('familias', 'salvou_escola', $id, $data['nome'] . ' · ' . $data['cestas_destinadas'] . ' cestas');
        flash('success', 'Escola salva.');
        redirect('familias/escolas');
    }
}
