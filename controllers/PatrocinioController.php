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
            "SELECT p.*, COALESCE(c.n,0) AS contribuicoes, COALESCE(c.dinheiro,0) AS total_dinheiro, COALESCE(c.itens,0) AS total_itens, c.ultima
             FROM patrocinadores p LEFT JOIN (
                SELECT patrocinador_id, COUNT(*) AS n,
                       SUM(CASE WHEN tipo = 'dinheiro' THEN valor ELSE 0 END) AS dinheiro,
                       SUM(CASE WHEN tipo <> 'dinheiro' THEN quantidade ELSE 0 END) AS itens,
                       MAX(data) AS ultima
                FROM patrocinios GROUP BY patrocinador_id
             ) c ON c.patrocinador_id = p.id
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
        $logo = $errors ? null : $this->logoEnviada($errors);
        if ($errors) $this->fail($errors, ...$volta);
        $data = [
            'nome' => input('nome'), 'cpf' => $cpf ?: null, 'cnpj' => $cnpj ?: null, 'contato_nome' => input('contato_nome'),
            'telefone' => $telefone, 'email' => input('email'), 'observacoes' => input('observacoes'),
            'localizacao' => mb_substr((string) input('localizacao', ''), 0, 255) ?: null, 'video_url' => mb_substr($video, 0, 255) ?: null,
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

    private const LOGO_TIPOS = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp', 'image/gif' => 'gif'];
    private const LOGO_MAX_BYTES = 2 * 1024 * 1024;
    private const LOGO_DIR = 'uploads/patrocinadores';

    /** Valida e salva a logo enviada. Retorna o caminho público, ou null quando nenhuma foi enviada. */
    private function logoEnviada(array &$errors): ?string
    {
        $f = $_FILES['logo'] ?? null;
        if (!is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
        if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) { $errors[] = 'Não foi possível receber a logo. Tente novamente.'; return null; }
        if ($f['size'] > self::LOGO_MAX_BYTES) { $errors[] = 'A logo deve ter no máximo 2 MB.'; return null; }
        // O tipo vem do conteúdo do arquivo, nunca do nome enviado; a extensão salva é a do tipo detectado.
        $ext = self::LOGO_TIPOS[(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name'])] ?? null;
        if (!$ext || !getimagesize($f['tmp_name'])) { $errors[] = 'A logo deve ser uma imagem PNG, JPG, WEBP ou GIF.'; return null; }
        $dir = ROOT_PATH . '/public/' . self::LOGO_DIR;
        if (!is_dir($dir) && !mkdir($dir, 0775, true)) { $errors[] = 'Não foi possível salvar a logo.'; return null; }
        $nome = bin2hex(random_bytes(16)) . '.' . $ext;
        if (!move_uploaded_file($f['tmp_name'], "$dir/$nome")) { $errors[] = 'Não foi possível salvar a logo.'; return null; }
        return self::LOGO_DIR . '/' . $nome;
    }

    private static function apagarLogo(string $logo): void
    {
        // Só apaga arquivos dentro da pasta de logos.
        if (preg_match('#^' . self::LOGO_DIR . '/[a-f0-9]{32}\.(png|jpg|webp|gif)$#', $logo) && is_file(ROOT_PATH . '/public/' . $logo)) {
            unlink(ROOT_PATH . '/public/' . $logo);
        }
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
