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

    /** Para quem o patrocinador apoia: uma sala (turma), a escola ou o evento. */
    public const DESTINOS = ['turma' => 'Sala (turma)', 'escola' => 'Escola', 'evento' => 'Evento'];

    public static function destinoLabel(array $p): string
    {
        if (($p['destino'] ?? 'evento') === 'turma') return 'Sala ' . ($p['turma_nome'] ?? '—');
        return self::DESTINOS[$p['destino'] ?? 'evento'] ?? 'Evento';
    }

    private static function turmasAtivas(): array
    {
        return Database::all('SELECT id, nome FROM turmas WHERE ativo = 1 ORDER BY nome');
    }

    public function index(): void
    {
        Auth::require('patrocinio');
        $destino = isset(self::DESTINOS[(string) input('destino')]) ? input('destino') : '';
        $pats = Database::all(
            "SELECT p.*, t.nome AS turma_nome, COALESCE(c.n,0) AS contribuicoes, COALESCE(c.dinheiro,0) AS total_dinheiro, COALESCE(c.itens,0) AS total_itens, c.ultima
             FROM patrocinadores p LEFT JOIN (
                SELECT patrocinador_id, COUNT(*) AS n,
                       SUM(CASE WHEN tipo = 'dinheiro' THEN valor ELSE 0 END) AS dinheiro,
                       SUM(CASE WHEN tipo <> 'dinheiro' THEN quantidade ELSE 0 END) AS itens,
                       MAX(data) AS ultima
                FROM patrocinios GROUP BY patrocinador_id
             ) c ON c.patrocinador_id = p.id
             LEFT JOIN turmas t ON t.id = p.turma_id
             WHERE (:d = '' OR p.destino = :d2)
             ORDER BY total_dinheiro DESC, p.nome",
            [':d' => $destino, ':d2' => $destino]
        );
        $porTipo = [];
        foreach (Database::all('SELECT tipo, COUNT(*) n, COALESCE(SUM(valor),0) v, COALESCE(SUM(quantidade),0) q FROM patrocinios GROUP BY tipo') as $r) $porTipo[$r['tipo']] = $r;
        $recentes = Database::all('SELECT c.*, p.nome FROM patrocinios c JOIN patrocinadores p ON p.id = c.patrocinador_id ORDER BY c.data DESC, c.id DESC LIMIT 8');
        $porDestino = array_column(Database::all('SELECT destino, COUNT(*) n FROM patrocinadores GROUP BY destino'), 'n', 'destino');
        $this->view('patrocinio/index', ['title' => 'Patrocínio', 'pats' => $pats, 'porTipo' => $porTipo, 'recentes' => $recentes, 'destino' => $destino, 'porDestino' => $porDestino, 'turmas' => self::turmasAtivas()]);
    }

    public function ver(): void
    {
        Auth::require('patrocinio');
        $p = Database::one('SELECT p.*, t.nome AS turma_nome FROM patrocinadores p LEFT JOIN turmas t ON t.id = p.turma_id WHERE p.id = :id', [':id' => input_int('id')]);
        if (!$p) redirect('patrocinio');
        $contrib = Database::all('SELECT c.*, u.nome AS usuario_nome FROM patrocinios c LEFT JOIN usuarios u ON u.id = c.usuario_id WHERE c.patrocinador_id = :p ORDER BY c.data DESC, c.id DESC', [':p' => $p['id']]);
        $this->view('patrocinio/ver', ['title' => $p['nome'], 'p' => $p, 'contrib' => $contrib, 'turmas' => self::turmasAtivas()]);
    }

    public function salvar(): void
    {
        Auth::require('patrocinio', 'editar');
        $this->post();
        $id = input_int('id');
        $atual = $id ? Database::one('SELECT * FROM patrocinadores WHERE id = :id', [':id' => $id]) : null;
        $volta = $atual ? ['patrocinio/ver', ['id' => $id]] : ['patrocinio', []];
        $errors = $this->required(['nome' => 'Nome do patrocinador']);
        if ($id && !$atual) $errors[] = 'Patrocinador não encontrado.';
        if (input('email') && !filter_var(input('email'), FILTER_VALIDATE_EMAIL)) $errors[] = 'E-mail inválido.';
        $cpf = normalize_document((string) input('cpf', ''), 'cpf');
        $cnpj = normalize_document((string) input('cnpj', ''), 'cnpj');
        $telefone = input_phone($errors);
        if ($cpf === null) $errors[] = 'CPF inválido: informe os 11 dígitos (000.000.000-00).';
        if ($cnpj === null) $errors[] = 'CNPJ inválido: informe os 14 dígitos (00.000.000/0000-00).';
        $video = (string) input('video_url', '');
        if ($video !== '' && (!filter_var($video, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $video))) $errors[] = 'Informe um link de vídeo válido (começando com http:// ou https://).';
        $destino = (string) input('destino', 'evento');
        if (!isset(self::DESTINOS[$destino])) $errors[] = 'Escolha para quem é o patrocínio: sala, escola ou evento.';
        $turmaId = $destino === 'turma' ? input_int('turma_id') : 0;
        if ($destino === 'turma' && !Database::value('SELECT COUNT(*) FROM turmas WHERE id = :id', [':id' => $turmaId])) $errors[] = 'Selecione a sala (turma) patrocinada.';
        $logo = $errors ? null : $this->logoEnviada($errors);
        if ($errors) $this->fail($errors, ...$volta);
        $data = [
            'nome' => input('nome'), 'cpf' => $cpf ?: null, 'cnpj' => $cnpj ?: null, 'contato_nome' => input('contato_nome'),
            'telefone' => $telefone, 'email' => input('email'), 'observacoes' => input('observacoes'),
            'localizacao' => mb_substr((string) input('localizacao', ''), 0, 255) ?: null, 'video_url' => mb_substr($video, 0, 255) ?: null,
            'destino' => $destino, 'turma_id' => $turmaId ?: null,
        ];
        if ($logo !== null || input('remover_logo')) {
            if (!empty($atual['logo'])) self::apagarLogo($atual['logo']);
            $data['logo'] = $logo;
        }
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

    private const LOGO_DIR = 'uploads/patrocinadores';

    private function logoEnviada(array &$errors): ?string
    {
        return upload_image('logo', self::LOGO_DIR, $errors);
    }

    private static function apagarLogo(string $logo): void
    {
        delete_upload($logo, self::LOGO_DIR);
    }

    public function excluir(): void
    {
        Auth::require('patrocinio', 'editar');
        $this->post();
        $id = input_int('id');
        if (Database::value('SELECT COUNT(*) FROM patrocinios WHERE patrocinador_id = :p', [':p' => $id])) {
            flash('error', 'Este patrocinador possui contribuições registradas. Remova as contribuições antes de excluir.');
            redirect('patrocinio/ver', ['id' => $id]);
        }
        $logo = Database::value('SELECT logo FROM patrocinadores WHERE id = :id', [':id' => $id]);
        if ($logo) self::apagarLogo($logo);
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
            Database::transaction(function () use ($c) {
                Database::run('DELETE FROM financeiro WHERE patrocinio_id = :c', [':c' => $c['id']]);
                Database::run('DELETE FROM patrocinios WHERE id = :c', [':c' => $c['id']]);
            });
            Audit::log('patrocinio', 'excluiu_contribuicao', (int) $c['id'], $c['tipo'] . ' ' . money($c['valor']));
            flash('success', 'Contribuição removida (e o lançamento financeiro correspondente).');
            redirect('patrocinio/ver', ['id' => $c['patrocinador_id']]);
        }
        redirect('patrocinio');
    }
}
