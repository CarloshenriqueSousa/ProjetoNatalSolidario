<?php
/**
 * Famílias — cestas por escola.
 * Fluxo: cestas cadastradas no Estoque → escola cadastrada com N cestas (baixa no estoque) →
 * famílias cadastradas por escola → no dia da entrega, checkbox "veio" e "entregue".
 * Cesta não entregue fica com a escola responsável, que entrega depois.
 */
class FamiliasController extends Controller
{
    /** Situação exibida para a família: [rótulo, tom]. */
    public static function situacao(array $f): array
    {
        return (int) $f['entregue'] ? ['Entregue', 'success'] : ['Com a escola', 'warning'];
    }

    public function index(): void
    {
        Auth::require('familias');
        $f = ['escola_id' => input_int('escola_id'), 'situacao' => input('situacao', ''), 'q' => input('q', '')];
        $w = ['1=1'];
        $p = [];
        if ($f['escola_id'])                 { $w[] = 'f.escola_id = :e'; $p[':e'] = $f['escola_id']; }
        if ($f['situacao'] === 'entregue')   { $w[] = 'f.entregue = 1'; }
        if ($f['situacao'] === 'pendente')   { $w[] = 'f.entregue = 0'; }
        if ($f['q'])                         { $w[] = '(f.responsavel_nome LIKE :q OR f.responsavel_documento LIKE :q)'; $p[':q'] = '%' . $f['q'] . '%'; }
        $familias = Database::all(
            'SELECT f.*, e.nome AS escola_nome,
                    (SELECT COUNT(*) FROM familia_integrantes i WHERE i.familia_id = f.id) AS integrantes,
                    (SELECT COUNT(*) FROM familia_integrantes i WHERE i.familia_id = f.id AND i.dependente = 1) AS dependentes
             FROM familias f LEFT JOIN escolas e ON e.id = f.escola_id WHERE ' . implode(' AND ', $w) . ' ORDER BY e.nome, f.responsavel_nome',
            $p
        );
        $this->view('familias/index', [
            'title' => 'Famílias', 'f' => $f, 'familias' => $familias, 'escolas' => self::escolasResumo(),
            'tot' => self::totais(),
            'pessoas' => (int) Database::value('SELECT COUNT(*) FROM familia_integrantes'),
        ]);
    }

    public static function totais(): array
    {
        return Database::one('SELECT COUNT(*) AS total, COALESCE(SUM(entregue),0) AS entregues, COALESCE(SUM(compareceu),0) AS compareceram FROM familias')
            + ['destinadas' => (int) Database::value('SELECT COALESCE(SUM(cestas_destinadas),0) FROM escolas')];
    }

    private static function escolasResumo(): array
    {
        return Database::all(
            'SELECT e.*, COUNT(f.id) AS cadastradas, COALESCE(SUM(f.entregue),0) AS entregues, COALESCE(SUM(f.compareceu),0) AS compareceram
             FROM escolas e LEFT JOIN familias f ON f.escola_id = e.id
             GROUP BY e.id, e.nome, e.endereco, e.contato_nome, e.telefone, e.cestas_destinadas, e.observacoes, e.criado_em
             ORDER BY e.nome'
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
            'escolas' => self::escolasResumo(),
        ]);
    }

    public function salvar(): void
    {
        Auth::require('familias', 'editar');
        $this->post();
        $id = input_int('id');
        $errors = $this->required(['responsavel_nome' => 'Nome do responsável', 'escola_id' => 'Escola']);
        $escola = Database::one('SELECT * FROM escolas WHERE id = :id', [':id' => input_int('escola_id')]);
        if (input_int('escola_id') && !$escola) $errors[] = 'Escola não encontrada.';
        $telefone = input_phone($errors);
        $integrantes = [];
        foreach (array_values((array) ($_POST['integrantes'] ?? [])) as $it) {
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

        $data = [
            'escola_id' => (int) $escola['id'], 'responsavel_nome' => input('responsavel_nome'), 'responsavel_documento' => input('responsavel_documento'),
            'telefone' => $telefone, 'endereco' => input('endereco'), 'observacoes' => input('observacoes'), 'atualizado_em' => now(),
        ];
        Database::transaction(function () use (&$id, $data, $integrantes) {
            if ($id) {
                Database::update('familias', $id, $data);
                Database::run('DELETE FROM familia_integrantes WHERE familia_id = :f', [':f' => $id]);
            } else {
                $data += ['usuario_id' => Auth::id(), 'criado_em' => now()];
                $id = Database::insert('familias', $data);
            }
            foreach ($integrantes as $it) {
                Database::insert('familia_integrantes', $it + ['familia_id' => $id]);
            }
        });
        Audit::log('familias', input_int('id') ? 'editou_familia' : 'cadastrou_familia', $id, $data['responsavel_nome']);
        $cad = (int) Database::value('SELECT COUNT(*) FROM familias WHERE escola_id = :e', [':e' => $escola['id']]);
        if ($cad > (int) $escola['cestas_destinadas']) {
            flash('warning', "Atenção: {$escola['nome']} tem $cad famílias para {$escola['cestas_destinadas']} cestas destinadas.");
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
        ]);
    }

    /** Dia da entrega: grava os checkboxes "veio" e "entregue" das famílias listadas. */
    public function entrega(): void
    {
        Auth::require('familias', 'editar');
        $this->post();
        $ids = array_values(array_filter(array_map('intval', (array) ($_POST['ids'] ?? []))));
        $veio = (array) ($_POST['compareceu'] ?? []);
        $ent = (array) ($_POST['entregue'] ?? []);
        try {
            $n = Database::transaction(function () use ($ids, $veio, $ent) {
                $n = 0;
                foreach ($ids as $id) {
                    $fam = Database::one('SELECT id, entregue, compareceu FROM familias WHERE id = :id', [':id' => $id]);
                    if (!$fam) continue;
                    $e = !empty($ent[$id]) ? 1 : 0;
                    $c = !empty($veio[$id]) ? 1 : 0;
                    if ($e === (int) $fam['entregue'] && $c === (int) $fam['compareceu']) continue;
                    $data = ['compareceu' => $c, 'entregue' => $e, 'atualizado_em' => now()];
                    if ($e !== (int) $fam['entregue']) $data['entregue_em'] = $e ? now() : null;
                    Database::update('familias', $id, $data);
                    $n++;
                }
                $excesso = Database::one(
                    'SELECT e.nome, e.cestas_destinadas, SUM(f.entregue) AS entregues FROM escolas e JOIN familias f ON f.escola_id = e.id
                     GROUP BY e.id, e.nome, e.cestas_destinadas HAVING SUM(f.entregue) > e.cestas_destinadas'
                );
                if ($excesso) {
                    throw new RuntimeException("{$excesso['nome']} tem {$excesso['cestas_destinadas']} cesta(s) destinada(s), mas {$excesso['entregues']} entrega(s) marcada(s). Aumente as cestas da escola antes.");
                }
                return $n;
            });
        } catch (RuntimeException $e) {
            flash('error', $e->getMessage());
            back();
        }
        Audit::log('familias', 'registrou_entregas', null, "$n família(s) atualizada(s)");
        flash('success', $n ? "Entrega salva: $n família(s) atualizada(s)." : 'Nenhuma alteração.');
        back();
    }

    public function excluir(): void
    {
        Auth::require('familias', 'editar');
        $this->post();
        $fam = Database::one('SELECT * FROM familias WHERE id = :id', [':id' => input_int('id')]);
        if ($fam) {
            if ((int) $fam['entregue']) {
                flash('error', 'Famílias que já receberam a cesta não podem ser excluídas.');
                back();
            }
            Database::transaction(function () use ($fam) {
                // Remoção explícita: bancos MySQL antigos não têm ON DELETE CASCADE ativo.
                Database::run('DELETE FROM familia_integrantes WHERE familia_id = :id', [':id' => $fam['id']]);
                Database::run('DELETE FROM familias WHERE id = :id', [':id' => $fam['id']]);
            });
            Audit::log('familias', 'excluiu_familia', (int) $fam['id'], $fam['responsavel_nome']);
            flash('success', 'Cadastro excluído.');
        }
        redirect('familias');
    }

    public function escolas(): void
    {
        Auth::require('familias');
        $this->view('familias/escolas', ['title' => 'Escolas e cestas', 'escolas' => self::escolasResumo(), 'disponiveis' => Produto::cestasDisponiveis()]);
    }

    public function excluirEscola(): void
    {
        Auth::require('familias', 'editar');
        $this->post();
        $es = Database::one('SELECT * FROM escolas WHERE id = :id', [':id' => input_int('id')]);
        if (!$es) redirect('familias/escolas');
        if (Database::value('SELECT COUNT(*) FROM familias WHERE escola_id = :e', [':e' => $es['id']])) {
            flash('error', 'Esta escola possui famílias cadastradas. Mova ou exclua as famílias antes.');
            redirect('familias/escolas');
        }
        Database::transaction(function () use ($es) {
            if ((int) $es['cestas_destinadas'] > 0) Produto::destinarCestas((int) $es['id'], $es['nome'], -(int) $es['cestas_destinadas']);
            Database::run('DELETE FROM escolas WHERE id = :id', [':id' => $es['id']]);
        });
        Audit::log('familias', 'excluiu_escola', (int) $es['id'], $es['nome'] . ' · ' . $es['cestas_destinadas'] . ' cesta(s) devolvida(s) ao estoque');
        flash('success', 'Escola excluída e cestas devolvidas ao estoque.');
        redirect('familias/escolas');
    }

    public function salvarEscola(): void
    {
        Auth::require('familias', 'editar');
        $this->post();
        $errors = $this->required(['nome' => 'Nome da escola']);
        $id = input_int('id');
        $atual = $id ? Database::one('SELECT * FROM escolas WHERE id = :id', [':id' => $id]) : null;
        if ($id && !$atual) $errors[] = 'Escola não encontrada.';
        $cestas = input_int('cestas_destinadas');
        if ($cestas < 0) $errors[] = 'A quantidade de cestas não pode ser negativa.';
        $entregues = $id ? (int) Database::value('SELECT COALESCE(SUM(entregue),0) FROM familias WHERE escola_id = :e', [':e' => $id]) : 0;
        if ($cestas < $entregues) $errors[] = "Esta escola já entregou $entregues cesta(s); o total não pode ser menor que isso.";
        $telefone = input_phone($errors);
        if ($errors) $this->fail($errors, 'familias/escolas');

        $data = [
            'nome' => input('nome'), 'endereco' => input('endereco'), 'contato_nome' => input('contato_nome'),
            'telefone' => $telefone, 'cestas_destinadas' => $cestas, 'observacoes' => input('observacoes'),
        ];
        $delta = $cestas - (int) ($atual['cestas_destinadas'] ?? 0);
        try {
            $id = Database::transaction(function () use ($id, $data, $delta) {
                if ($id) {
                    Database::update('escolas', $id, $data);
                } else {
                    $id = Database::insert('escolas', $data + ['criado_em' => now()]);
                }
                if ($delta !== 0) Produto::destinarCestas($id, $data['nome'], $delta);
                return $id;
            });
        } catch (RuntimeException $e) {
            $this->fail([$e->getMessage()], 'familias/escolas');
        }
        Audit::log('familias', 'salvou_escola', $id, $data['nome'] . ' · ' . $cestas . ' cestas' . ($delta ? sprintf(' (%+d no estoque)', -$delta) : ''));
        flash('success', $delta > 0 ? "Escola salva: $delta cesta(s) baixada(s) do estoque." : ($delta < 0 ? 'Escola salva: ' . -$delta . ' cesta(s) devolvida(s) ao estoque.' : 'Escola salva.'));
        redirect('familias/escolas');
    }
}
