<?php
/**
 * Famílias — cestas por escola.
 * Fluxo: cestas cadastradas no Estoque → escola cadastrada com N cestas (baixa no estoque) →
 * famílias cadastradas por escola → no dia da entrega, checkbox "veio" e "entregue".
 * Cesta não entregue fica com a escola responsável, que entrega depois.
 */
class FamiliasController extends Controller
{
    /** Uma família pode receber mais de uma cesta (padrão 1). */
    public const CESTAS_MAX = 20;
    /** Cestas efetivamente entregues (soma das cestas das famílias com a entrega marcada). Alias da tabela: f. */
    private const SQL_CESTAS_ENTREGUES = 'COALESCE(SUM(CASE WHEN f.entregue = 1 THEN f.cestas ELSE 0 END),0)';

    /** Filhos são marcados como menino/menina; os demais integrantes como masculino/feminino. */
    public static function ehFilho(?string $parentesco): bool
    {
        return (bool) preg_match('/^(filh|entead)/iu', trim((string) $parentesco));
    }

    public static function sexoLabel(?string $parentesco, ?string $sexo): string
    {
        if (!in_array($sexo, ['M', 'F'], true)) return '—';
        return self::ehFilho($parentesco) ? ($sexo === 'M' ? 'Menino' : 'Menina') : ($sexo === 'M' ? 'Masculino' : 'Feminino');
    }

    public static function comunidades(): array
    {
        return Database::all(
            'SELECT c.*, COUNT(DISTINCT e.id) AS escolas, COUNT(f.id) AS familias
             FROM comunidades c LEFT JOIN escolas e ON e.comunidade_id = c.id LEFT JOIN familias f ON f.escola_id = e.id
             GROUP BY c.id, c.nome, c.observacoes, c.ativo, c.criado_em ORDER BY c.nome'
        );
    }

    /** Identificação da família na ilha: "i1-001" (ilha 1, família 1). Null sem ilha. Precisa de f.ilha_seq e t.ilha (coluna ilha_numero). */
    public static function codigo(array $f): ?string
    {
        return !empty($f['ilha_numero']) && !empty($f['ilha_seq']) ? 'i' . (int) $f['ilha_numero'] . '-' . str_pad((string) (int) $f['ilha_seq'], 3, '0', STR_PAD_LEFT) : null;
    }

    /** "Nome Sobrenome": primeiro e último nome (o que cabe na ficha ou na pulseira). */
    public static function nomeCurto(string $nome): string
    {
        $p = preg_split('/\s+/u', trim($nome)) ?: [];
        return count($p) > 1 ? $p[0] . ' ' . end($p) : ($p[0] ?? '');
    }

    /** Fichas/pulseiras de identificação da família: uma por integrante, com nome, sobrenome e o código da ilha. */
    public function fichas(): void
    {
        Auth::require('familias');
        $fam = Database::one('SELECT f.*, t.ilha AS ilha_numero, t.nome AS ilha_turma, t.ilha_cor FROM familias f LEFT JOIN turmas t ON t.id = f.ilha_turma_id WHERE f.id = :id', [':id' => input_int('id')]);
        if (!$fam) redirect('familias');
        $integrantes = Database::all('SELECT * FROM familia_integrantes WHERE familia_id = :f ORDER BY dependente, id', [':f' => $fam['id']]) ?: [['nome' => $fam['responsavel_nome'], 'parentesco' => 'Responsável']];
        $opc = [
            'formato'  => in_array(input('formato'), ['pulseira', 'ficha'], true) ? input('formato') : 'pulseira',
            'quais'    => input('quais') === 'familia' ? 'familia' : 'integrantes',
            'parentesco' => (string) input('parentesco', '1') === '1',
        ];
        if ($opc['quais'] === 'familia') $integrantes = [['nome' => $fam['responsavel_nome'], 'parentesco' => 'Família']];
        View::render('familias/fichas', ['fam' => $fam, 'codigo' => self::codigo($fam), 'integrantes' => $integrantes, 'opc' => $opc,
            'auto' => (bool) input('auto'), 'novo' => (bool) input('novo')], '');
    }

    public function fichasTodas(): void
    {
        Auth::require('familias');
        $familias = Database::all(
            'SELECT f.*, e.nome AS escola_nome, t.ilha AS ilha_numero, t.ilha_cor
             FROM familias f LEFT JOIN escolas e ON e.id = f.escola_id LEFT JOIN turmas t ON t.id = f.ilha_turma_id
             WHERE f.ativo = 1
             ORDER BY t.ilha IS NULL, t.ilha, e.nome, f.responsavel_nome'
        );
        $porFolha = input_int('por_folha', 7);
        if ($porFolha < 1 || $porFolha > 7) $porFolha = 7;
        View::render('familias/fichas-todas', ['familias' => $familias, 'porFolha' => $porFolha], '');
    }

    /** Situação exibida para a família: [rótulo, tom]. */
    public static function situacao(array $f): array
    {
        return (int) $f['entregue'] ? ['Entregue', 'success'] : ['Com a escola', 'warning'];
    }

    public function index(): void
    {
        Auth::require('familias');
        $f = ['comunidade_id' => input_int('comunidade_id'), 'escola_id' => input_int('escola_id'), 'situacao' => input('situacao', ''), 'q' => input('q', '')];
        $w = ['1=1'];
        $p = [];
        if ($f['comunidade_id'])             { $w[] = 'e.comunidade_id = :c'; $p[':c'] = $f['comunidade_id']; }
        if ($f['escola_id'])                 { $w[] = 'f.escola_id = :e'; $p[':e'] = $f['escola_id']; }
        if ($f['situacao'] === 'entregue')   { $w[] = 'f.entregue = 1'; }
        if ($f['situacao'] === 'pendente')   { $w[] = 'f.entregue = 0'; }
        if ($f['situacao'] === 'ativas')     { $w[] = 'f.ativo = 1'; }
        if ($f['situacao'] === 'desativadas') { $w[] = 'f.ativo = 0'; }
        if ($f['q'])                         { $w[] = '(f.responsavel_nome LIKE :q OR f.responsavel_documento LIKE :q)'; $p[':q'] = '%' . $f['q'] . '%'; }
        $familias = Database::all(
            'SELECT f.*, e.nome AS escola_nome, c.nome AS comunidade_nome, t.ilha AS ilha_numero,
                    (SELECT COUNT(*) FROM familia_integrantes i WHERE i.familia_id = f.id) AS integrantes,
                    (SELECT COUNT(*) FROM familia_integrantes i WHERE i.familia_id = f.id AND i.dependente = 1) AS dependentes
             FROM familias f LEFT JOIN escolas e ON e.id = f.escola_id LEFT JOIN comunidades c ON c.id = e.comunidade_id LEFT JOIN turmas t ON t.id = f.ilha_turma_id
             WHERE ' . implode(' AND ', $w) . ' ORDER BY c.nome IS NULL, c.nome, e.nome, f.responsavel_nome',
            $p
        );
        $f += self::filtroPessoas();
        $listaPessoas = $f['mostrar'] !== 'familias' ? self::listaPessoas($f) : [];
        $this->view('familias/index', [
            'title' => 'Famílias', 'f' => $f, 'familias' => $familias, 'listaPessoas' => $listaPessoas, 'escolas' => self::escolasResumo(), 'comunidades' => self::comunidades(),
            'tot' => self::totais(),
            'pessoas' => (int) Database::value('SELECT COUNT(*) FROM familia_integrantes'),
        ]);
    }

    /**
     * Filtros por pessoa: mostrar (familias|pessoas|responsaveis|criancas), sexo (M|F) e faixa de idade.
     * Escolher sexo ou idade com "Famílias" passa a listar as pessoas. Idades fora de 0–120 são ignoradas; de/até invertidos são trocados.
     */
    public static function filtroPessoas(): array
    {
        $idade = static function (string $k): ?int {
            $v = input($k, '');
            return is_numeric($v) && (int) $v >= 0 && (int) $v <= 120 ? (int) $v : null;
        };
        $f = [
            'mostrar'    => in_array(input('mostrar'), ['pessoas', 'responsaveis', 'criancas'], true) ? input('mostrar') : 'familias',
            'sexo'       => in_array(input('sexo'), ['M', 'F'], true) ? input('sexo') : '',
            'idade_min'  => $idade('idade_min'),
            'idade_max'  => $idade('idade_max'),
        ];
        if ($f['idade_min'] !== null && $f['idade_max'] !== null && $f['idade_min'] > $f['idade_max']) {
            [$f['idade_min'], $f['idade_max']] = [$f['idade_max'], $f['idade_min']];
        }
        if ($f['mostrar'] === 'familias' && ($f['sexo'] !== '' || $f['idade_min'] !== null || $f['idade_max'] !== null)) $f['mostrar'] = 'pessoas';
        return $f;
    }

    /**
     * Pessoas (integrantes) das famílias, com os filtros da família (comunidade, escola, situação, busca) e os de pessoa.
     * Responsável = parentesco "Responsável"; crianças = filhos e enteados (os mesmos marcados como menino/menina).
     */
    public static function listaPessoas(array $f): array
    {
        $w = ['1=1'];
        $p = [];
        if (!empty($f['comunidade_id']))          { $w[] = 'e.comunidade_id = :c'; $p[':c'] = $f['comunidade_id']; }
        if (!empty($f['escola_id']))              { $w[] = 'fa.escola_id = :e'; $p[':e'] = $f['escola_id']; }
        if (($f['situacao'] ?? '') === 'entregue')    { $w[] = 'fa.entregue = 1'; }
        if (($f['situacao'] ?? '') === 'pendente')    { $w[] = 'fa.entregue = 0'; }
        if (($f['situacao'] ?? '') === 'ativas')      { $w[] = 'fa.ativo = 1'; }
        if (($f['situacao'] ?? '') === 'desativadas') { $w[] = 'fa.ativo = 0'; }
        if (!empty($f['q'])) { $w[] = '(i.nome LIKE :q OR fa.responsavel_nome LIKE :q OR fa.responsavel_documento LIKE :q)'; $p[':q'] = '%' . $f['q'] . '%'; }
        if ($f['mostrar'] === 'responsaveis') $w[] = "LOWER(TRIM(i.parentesco)) LIKE 'respons%'";
        if ($f['mostrar'] === 'criancas')     $w[] = "(LOWER(TRIM(i.parentesco)) LIKE 'filh%' OR LOWER(TRIM(i.parentesco)) LIKE 'entead%')";
        if ($f['sexo'] !== '')       { $w[] = 'i.sexo = :sx'; $p[':sx'] = $f['sexo']; }
        if ($f['idade_min'] !== null) { $w[] = 'i.idade >= :imin'; $p[':imin'] = $f['idade_min']; }
        if ($f['idade_max'] !== null) { $w[] = 'i.idade <= :imax'; $p[':imax'] = $f['idade_max']; }
        return Database::all(
            'SELECT i.*, fa.responsavel_nome, fa.ativo AS familia_ativa, fa.ilha_seq, e.nome AS escola_nome, c.nome AS comunidade_nome, t.ilha AS ilha_numero
             FROM familia_integrantes i JOIN familias fa ON fa.id = i.familia_id
             LEFT JOIN escolas e ON e.id = fa.escola_id LEFT JOIN comunidades c ON c.id = e.comunidade_id LEFT JOIN turmas t ON t.id = fa.ilha_turma_id
             WHERE ' . implode(' AND ', $w) . ' ORDER BY c.nome IS NULL, c.nome, e.nome, fa.responsavel_nome, i.dependente, i.id',
            $p
        );
    }

    public static function totais(): array
    {
        // entregues = famílias atendidas; cestas_entregues = cestas que saíram (uma família pode levar mais de uma).
        return Database::one('SELECT COUNT(*) AS total, COALESCE(SUM(f.entregue),0) AS entregues, COALESCE(SUM(f.compareceu),0) AS compareceram,
                                     ' . self::SQL_CESTAS_ENTREGUES . ' AS cestas_entregues FROM familias f')
            + ['destinadas' => (int) Database::value('SELECT COALESCE(SUM(cestas_destinadas),0) FROM escolas')];
    }

    private static function escolasResumo(): array
    {
        return Database::all(
            'SELECT e.*, c.nome AS comunidade_nome, COUNT(f.id) AS cadastradas, COALESCE(SUM(f.cestas),0) AS cestas_cadastradas, ' . self::SQL_CESTAS_ENTREGUES . ' AS entregues, COALESCE(SUM(f.compareceu),0) AS compareceram
             FROM escolas e LEFT JOIN comunidades c ON c.id = e.comunidade_id LEFT JOIN familias f ON f.escola_id = e.id
             GROUP BY e.id, e.comunidade_id, e.nome, e.endereco, e.contato_nome, e.telefone, e.cestas_destinadas, e.observacoes, e.ativo, e.criado_em, c.nome
             ORDER BY c.nome IS NULL, c.nome, e.nome'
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
            'ilhas' => TurmasController::ilhas(),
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
        // Escola desativada não recebe famílias novas; quem já está nela pode continuar.
        if ($escola && !(int) $escola['ativo'] && (int) Database::value('SELECT escola_id FROM familias WHERE id = :id', [':id' => $id]) !== (int) $escola['id']) $errors[] = 'Esta escola está desativada.';
        $telefone = input_phone($errors);
        $integrantes = [];
        foreach (array_values((array) ($_POST['integrantes'] ?? [])) as $it) {
            if (!is_array($it) || trim((string) ($it['nome'] ?? '')) === '') continue;
            $integrantes[] = [
                'nome' => mb_substr(trim($it['nome']), 0, 160), 'parentesco' => mb_substr(trim((string) ($it['parentesco'] ?? '')), 0, 40),
                'sexo' => in_array($it['sexo'] ?? '', ['M', 'F'], true) ? $it['sexo'] : null,
                'idade' => is_numeric($it['idade'] ?? null) ? max(0, min(120, (int) $it['idade'])) : null,
                'dependente' => !empty($it['dependente']) ? 1 : 0, 'observacoes' => mb_substr(trim((string) ($it['observacoes'] ?? '')), 0, 255),
            ];
        }
        // O responsável é sempre um integrante da família, marcado como "Responsável" (sem duplicar quem já está na lista).
        $resp = mb_substr(trim((string) input('responsavel_nome', '')), 0, 160);
        if ($resp !== '') {
            $i = array_search('responsável', array_map(fn($it) => mb_strtolower($it['parentesco']), $integrantes), true);
            if ($i === false) $i = array_search(mb_strtolower($resp), array_map(fn($it) => mb_strtolower($it['nome']), $integrantes), true);
            if ($i === false) array_unshift($integrantes, ['nome' => $resp, 'parentesco' => 'Responsável', 'sexo' => null, 'idade' => null, 'dependente' => 0, 'observacoes' => '']);
            else $integrantes[$i] = ['nome' => $resp, 'parentesco' => 'Responsável', 'dependente' => 0] + $integrantes[$i];
        }
        $doc = preg_replace('/\D/', '', (string) input('responsavel_documento'));
        if ($doc !== '' && Database::value("SELECT COUNT(*) FROM familias WHERE REPLACE(REPLACE(REPLACE(responsavel_documento,'.',''),'-',''),'/','') = :d AND id <> :id", [':d' => $doc, ':id' => $id])) {
            $errors[] = 'Já existe uma família cadastrada com esse documento.';
        }
        $ilhaId = input_int('ilha_turma_id') ?: null;
        if ($ilhaId && !isset(TurmasController::ilhas()[$ilhaId])) $errors[] = 'Ilha não encontrada.';
        $cestas = input_int('cestas', 1);
        if ($cestas < 1 || $cestas > self::CESTAS_MAX) $errors[] = 'A família recebe de 1 a ' . self::CESTAS_MAX . ' cestas.';
        if ($errors) $this->fail($errors, 'familias/form', $id ? ['id' => $id] : []);

        $data = [
            'escola_id' => (int) $escola['id'], 'responsavel_nome' => input('responsavel_nome'), 'responsavel_documento' => input('responsavel_documento'),
            'telefone' => $telefone, 'endereco' => input('endereco'), 'observacoes' => input('observacoes'), 'ativo' => input('ativo') ? 1 : 0, 'atualizado_em' => now(),
            'cestas' => $cestas,
        ];
        try {
            Database::transaction(function () use (&$id, &$data, $integrantes, $ilhaId) {
                // Número da família na ilha: o próximo da ilha; quem continua na mesma ilha mantém o seu.
                $atual = $id ? Database::one('SELECT ilha_turma_id, ilha_seq FROM familias WHERE id = :id', [':id' => $id]) : null;
                $data['ilha_turma_id'] = $ilhaId;
                $data['ilha_seq'] = !$ilhaId ? null : ((int) ($atual['ilha_turma_id'] ?? 0) === $ilhaId ? $atual['ilha_seq']
                    : (int) Database::value('SELECT COALESCE(MAX(ilha_seq),0) FROM familias WHERE ilha_turma_id = :i', [':i' => $ilhaId]) + 1);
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
                // Família já atendida: mudar a quantidade de cestas (ou a escola) ajusta o estoque.
                if ((int) Database::value('SELECT entregue FROM familias WHERE id = :id', [':id' => $id])) self::sincronizarEntregas();
            });
        } catch (RuntimeException $e) {
            $this->fail([$e->getMessage()], 'familias/form', input_int('id') ? ['id' => input_int('id')] : []);
        }
        Audit::log('familias', input_int('id') ? 'editou_familia' : 'cadastrou_familia', $id, $data['responsavel_nome']);
        $cad = (int) Database::value('SELECT COALESCE(SUM(cestas),0) FROM familias WHERE escola_id = :e', [':e' => $escola['id']]);
        if ($cad > (int) $escola['cestas_destinadas']) {
            flash('warning', "Atenção: as famílias de {$escola['nome']} somam $cad cestas para {$escola['cestas_destinadas']} cestas destinadas.");
        }
        flash('success', 'Família salva com ' . count($integrantes) . ' integrante(s).');
        // Família nova: abre as fichas/pulseiras e a janela de impressão logo em seguida.
        if (!input_int('id')) redirect('familias/fichas', ['id' => $id, 'auto' => 1, 'novo' => input('novo') ? 1 : 0]);
        redirect('familias/ver', ['id' => $id]);
    }

    public function ver(): void
    {
        Auth::require('familias');
        $fam = Database::one('SELECT f.*, e.nome AS escola_nome, c.nome AS comunidade_nome, u.nome AS usuario_nome, t.ilha AS ilha_numero, t.nome AS ilha_turma, t.ilha_cor FROM familias f LEFT JOIN escolas e ON e.id = f.escola_id LEFT JOIN comunidades c ON c.id = e.comunidade_id LEFT JOIN usuarios u ON u.id = f.usuario_id LEFT JOIN turmas t ON t.id = f.ilha_turma_id WHERE f.id = :id', [':id' => input_int('id')]);
        if (!$fam) redirect('familias');
        $this->view('familias/ver', [
            'title' => $fam['responsavel_nome'], 'fam' => $fam,
            'integrantes' => Database::all('SELECT * FROM familia_integrantes WHERE familia_id = :f ORDER BY dependente, id', [':f' => $fam['id']]),
        ]);
    }

    /**
     * As cestas saem do estoque quando a entrega é marcada (todas as cestas da família) e voltam se for desmarcada.
     * Nenhuma escola pode entregar mais cestas do que tem destinadas. Deve ser chamado dentro de Database::transaction().
     */
    public static function sincronizarEntregas(): void
    {
        $porEscola = Database::all(
            'SELECT e.id, e.nome, e.cestas_destinadas, ' . self::SQL_CESTAS_ENTREGUES . ' AS entregues
             FROM escolas e LEFT JOIN familias f ON f.escola_id = e.id GROUP BY e.id, e.nome, e.cestas_destinadas'
        );
        foreach ($porEscola as $es) {
            if ((int) $es['entregues'] > (int) $es['cestas_destinadas']) {
                throw new RuntimeException("{$es['nome']} tem {$es['cestas_destinadas']} cesta(s) destinada(s), mas {$es['entregues']} cesta(s) marcada(s) como entregue(s). Aumente as cestas da escola antes.");
            }
            Produto::sincronizarCestasEscola((int) $es['id'], $es['nome'], (int) $es['entregues']);
        }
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
                    $fam = Database::one('SELECT id, entregue, compareceu, ativo FROM familias WHERE id = :id', [':id' => $id]);
                    if (!$fam || !(int) $fam['ativo']) continue;
                    $e = !empty($ent[$id]) ? 1 : 0;
                    $c = !empty($veio[$id]) ? 1 : 0;
                    if ($e === (int) $fam['entregue'] && $c === (int) $fam['compareceu']) continue;
                    $data = ['compareceu' => $c, 'entregue' => $e, 'atualizado_em' => now()];
                    if ($e !== (int) $fam['entregue']) $data['entregue_em'] = $e ? now() : null;
                    Database::update('familias', $id, $data);
                    $n++;
                }
                self::sincronizarEntregas();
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

    public function apagarTodas(): void
    {
        Auth::requireAdmin();
        $this->post();
        if (strtoupper(trim((string) input('confirmacao'))) !== 'APAGAR') {
            flash('error', 'Confirmação inválida. Digite APAGAR para excluir os cadastros.');
            redirect('configuracoes');
        }

        try {
            [$familias, $integrantes] = Database::transaction(static function (): array {
                $entregues = (int) Database::value('SELECT COUNT(*) FROM familias WHERE entregue = 1');
                if ($entregues) {
                    throw new RuntimeException("A exclusão foi cancelada: há $entregues família(s) com cesta entregue. Mantenha esses registros para preservar a sincronização do estoque.");
                }
                $familias = (int) Database::value('SELECT COUNT(*) FROM familias');
                $integrantes = (int) Database::value('SELECT COUNT(*) FROM familia_integrantes');
                Database::run('DELETE FROM familia_integrantes');
                Database::run('DELETE FROM familias');
                return [$familias, $integrantes];
            });
        } catch (RuntimeException $e) {
            flash('error', $e->getMessage());
            redirect('configuracoes');
        }

        if ($familias) {
            Audit::log('familias', 'excluiu_todas_as_familias', null, "$familias família(s) e $integrantes integrante(s) removidos.");
            flash('success', "$familias família(s) e $integrantes integrante(s) excluídos.");
        } else {
            flash('info', 'Não havia famílias cadastradas para excluir.');
        }
        redirect('configuracoes');
    }

    public function escolas(): void
    {
        Auth::require('familias');
        $this->view('familias/escolas', ['title' => 'Comunidades e escolas', 'escolas' => self::escolasResumo(), 'comunidades' => self::comunidades(), 'disponiveis' => Produto::cestasDisponiveis()]);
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
            Produto::sincronizarCestasEscola((int) $es['id'], $es['nome'], 0);
            Database::run('DELETE FROM escolas WHERE id = :id', [':id' => $es['id']]);
        });
        Audit::log('familias', 'excluiu_escola', (int) $es['id'], $es['nome']);
        flash('success', 'Escola excluída.');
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
        $entregues = $id ? (int) Database::value('SELECT ' . self::SQL_CESTAS_ENTREGUES . ' FROM familias f WHERE f.escola_id = :e', [':e' => $id]) : 0;
        if ($cestas < $entregues) $errors[] = "Esta escola já entregou $entregues cesta(s); o total não pode ser menor que isso.";
        $telefone = input_phone($errors);
        $comunidadeId = input_int('comunidade_id') ?: null;
        if ($comunidadeId && !Database::value('SELECT COUNT(*) FROM comunidades WHERE id = :id', [':id' => $comunidadeId])) $errors[] = 'Comunidade não encontrada.';
        if ($errors) $this->fail($errors, 'familias/escolas');

        $data = [
            'comunidade_id' => $comunidadeId, 'nome' => input('nome'), 'endereco' => input('endereco'), 'contato_nome' => input('contato_nome'),
            'telefone' => $telefone, 'cestas_destinadas' => $cestas, 'observacoes' => input('observacoes'), 'ativo' => input('ativo') ? 1 : 0,
        ];
        // As cestas da escola são só a meta (separação); o estoque sai na entrega a cada família.
        if ($id) {
            Database::update('escolas', $id, $data);
        } else {
            $id = Database::insert('escolas', $data + ['criado_em' => now()]);
        }
        Audit::log('familias', 'salvou_escola', $id, $data['nome'] . ' · ' . $cestas . ' cestas separadas');
        flash('success', 'Escola salva.');
        redirect('familias/escolas');
    }

    public function salvarComunidade(): void
    {
        Auth::require('familias', 'editar');
        $this->post();
        $id = input_int('id');
        $errors = $this->required(['nome' => 'Nome da comunidade']);
        if ($id && !Database::value('SELECT COUNT(*) FROM comunidades WHERE id = :id', [':id' => $id])) $errors[] = 'Comunidade não encontrada.';
        if ($errors) $this->fail($errors, 'familias/escolas');
        $data = ['nome' => mb_substr((string) input('nome'), 0, 160), 'observacoes' => input('observacoes'), 'ativo' => input('ativo') ? 1 : 0];
        if ($id) {
            Database::update('comunidades', $id, $data);
        } else {
            $id = Database::insert('comunidades', $data + ['criado_em' => now()]);
        }
        Audit::log('familias', 'salvou_comunidade', $id, $data['nome']);
        flash('success', 'Comunidade salva. Vincule a ela as escolas que atendem suas famílias.');
        redirect('familias/escolas');
    }

    public function excluirComunidade(): void
    {
        Auth::require('familias', 'editar');
        $this->post();
        $c = Database::one('SELECT * FROM comunidades WHERE id = :id', [':id' => input_int('id')]);
        if ($c) {
            if (Database::value('SELECT COUNT(*) FROM escolas WHERE comunidade_id = :c', [':c' => $c['id']])) {
                flash('error', 'Esta comunidade possui escolas vinculadas. Mova as escolas para outra comunidade antes.');
                redirect('familias/escolas');
            }
            Database::run('DELETE FROM comunidades WHERE id = :id', [':id' => $c['id']]);
            Audit::log('familias', 'excluiu_comunidade', (int) $c['id'], $c['nome']);
            flash('success', 'Comunidade excluída.');
        }
        redirect('familias/escolas');
    }
}
