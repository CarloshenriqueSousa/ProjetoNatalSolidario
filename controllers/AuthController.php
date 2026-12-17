<?php
/**
 * Login, logout, recuperação de senha e aviso de sistema não instalado.
 */
class AuthController extends Controller
{
    public function login(): void
    {
        if (Auth::user()) redirect('dashboard');

        if (is_post()) {
            csrf_verify();
            $email = (string) input('email', '');
            $senha = (string) ($_POST['senha'] ?? '');
            // Limite de tentativas no banco, por IP+e-mail e por IP: descartar o cookie não zera a contagem.
            $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
            $chave = mb_substr(mb_strtolower(trim($email)), 0, 190);
            if (self::loginBloqueado($ip, $chave)) {
                flash('error', 'Muitas tentativas. Aguarde alguns minutos e tente novamente.');
                redirect('login');
            }
            if (Auth::attempt($email, $senha)) {
                Database::run('DELETE FROM login_tentativas WHERE ip = :ip AND email = :e', [':ip' => $ip, ':e' => $chave]);
                redirect('dashboard');
            }
            Database::insert('login_tentativas', ['ip' => $ip, 'email' => $chave, 'criado_em' => now()]);
            remember_input();
            flash('error', 'E-mail ou senha incorretos, ou conta desativada.');
            redirect('login');
        }
        View::render('auth/login', ['title' => 'Entrar'], 'layouts/auth');
    }

    /** Mais de 8 erros por IP+e-mail ou 30 por IP nos últimos 15 minutos. Apaga os registros com mais de 1 dia. */
    private static function loginBloqueado(string $ip, string $email): bool
    {
        Database::run('DELETE FROM login_tentativas WHERE criado_em < :d', [':d' => date('Y-m-d H:i:s', time() - 86400)]);
        $desde = date('Y-m-d H:i:s', time() - 900);
        return Database::value('SELECT COUNT(*) FROM login_tentativas WHERE ip = :ip AND email = :e AND criado_em >= :d', [':ip' => $ip, ':e' => $email, ':d' => $desde]) >= 8
            || Database::value('SELECT COUNT(*) FROM login_tentativas WHERE ip = :ip AND criado_em >= :d', [':ip' => $ip, ':d' => $desde]) >= 30;
    }

    public function logout(): void
    {
        if (!is_post()) redirect('dashboard');
        csrf_verify();
        if (Auth::user()) Audit::log('auth', 'logout', Auth::id());
        Auth::logout();
        session_start();
        session_regenerate_id(true); // nova sessão (e novo cookie) para a mensagem de saída
        flash('success', 'Você saiu do sistema com segurança.');
        redirect('login');
    }

    /** Solicita redefinição: gera link com token (válido por 1h). */
    public function esqueci(): void
    {
        if (is_post()) {
            csrf_verify();
            // Limite simples de pedidos por sessão
            $_SESSION['_resets'] = array_filter($_SESSION['_resets'] ?? [], fn($t) => $t > time() - 900);
            if (count($_SESSION['_resets']) >= 5) {
                flash('error', 'Muitas solicitações. Aguarde alguns minutos e tente novamente.');
                redirect('esqueci-senha');
            }
            $_SESSION['_resets'][] = time();
            $email = strtolower((string) input('email'));
            $u = Database::one('SELECT * FROM usuarios WHERE LOWER(email) = :e AND ativo = 1', [':e' => $email]);
            $link = null;
            if ($u) {
                $link = self::criarToken((int) $u['id']);
                $sent = false;
                $headers = self::cabecalhosEmail();
                // Sem NS_MAIL_FROM não envia: sem remetente do domínio o e-mail cai no spam; a direção gera o link.
                if ($headers !== null && function_exists('mail') && ini_get('sendmail_path')) {
                    $sent = @mail($u['email'], 'Redefinição de senha — ' . Settings::get('evento_nome'),
                        "Olá, {$u['nome']}.\n\nPara criar uma nova senha acesse:\n$link\n\nO link expira em 1 hora.",
                        $headers);
                }
                Audit::log('auth', 'solicitou_reset', (int) $u['id'], $sent ? 'E-mail enviado' : 'Aguardando a direção enviar o link');
            }
            // Mensagem neutra: não revela se o e-mail existe
            flash('success', 'Se o e-mail estiver cadastrado, a solicitação foi registrada. Verifique sua caixa de entrada ou peça à direção o link de redefinição.');
            redirect('login');
        }
        View::render('auth/esqueci', ['title' => 'Recuperar senha'], 'layouts/auth');
    }

    /** Cabeçalhos do e-mail de redefinição, com From: NS_MAIL_FROM; null quando ele falta ou não é um e-mail válido. */
    public static function cabecalhosEmail(): ?string
    {
        $from = trim((string) ns_env('NS_MAIL_FROM'));
        if (!filter_var($from, FILTER_VALIDATE_EMAIL)) return null;
        return "From: $from\r\nContent-Type: text/plain; charset=utf-8";
    }

    public static function criarToken(int $userId): string
    {
        $token = bin2hex(random_bytes(32));
        Database::run('UPDATE senha_resets SET usado_em = :n WHERE usuario_id = :u AND usado_em IS NULL', [':n' => now(), ':u' => $userId]);
        Database::insert('senha_resets', [
            'usuario_id' => $userId, 'token_hash' => hash('sha256', $token),
            'expira_em' => date('Y-m-d H:i:s', time() + 3600), 'ip' => $_SERVER['REMOTE_ADDR'] ?? null, 'criado_em' => now(),
        ]);
        $query = '?' . http_build_query(['r' => 'redefinir-senha', 'token' => $token]);
        if (APP_URL !== '') {
            return rtrim(APP_URL, '/') . '/index.php' . $query;
        }
        // O Host enviado pelo navegador pode ser forjado (o link iria para o site do atacante): usa o do servidor.
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $port = (int) ($_SERVER['SERVER_PORT'] ?? 80);
        $host = ($_SERVER['SERVER_NAME'] ?? 'localhost') . (in_array($port, [80, 443], true) ? '' : ':' . $port);
        return $scheme . '://' . $host . url('redefinir-senha', ['token' => $token]);
    }

    public function redefinir(): void
    {
        $token = (string) input('token', '');
        $reset = Database::one(
            'SELECT r.*, u.nome, u.email FROM senha_resets r JOIN usuarios u ON u.id = r.usuario_id
             WHERE r.token_hash = :h AND r.usado_em IS NULL AND r.expira_em > :n',
            [':h' => hash('sha256', $token), ':n' => now()]
        );
        if (!$reset) {
            flash('error', 'Link inválido ou expirado. Solicite uma nova redefinição.');
            redirect('esqueci-senha');
        }
        if (is_post()) {
            csrf_verify();
            $s = (string) ($_POST['senha'] ?? '');
            if (strlen($s) < Auth::SENHA_MIN || $s !== ($_POST['senha_confirmacao'] ?? '')) {
                flash('error', 'A senha deve ter ao menos ' . Auth::SENHA_MIN . ' caracteres e as duas senhas devem ser iguais.');
                redirect('redefinir-senha', ['token' => $token]);
            }
            Database::update('usuarios', (int) $reset['usuario_id'], ['senha_hash' => password_hash($s, PASSWORD_DEFAULT), 'atualizado_em' => now()]);
            Database::run('UPDATE senha_resets SET usado_em = :n WHERE id = :id', [':n' => now(), ':id' => $reset['id']]);
            Audit::log('auth', 'redefiniu_senha', (int) $reset['usuario_id']);
            flash('success', 'Senha redefinida! Faça login com a nova senha.');
            redirect('login');
        }
        View::render('auth/redefinir', ['title' => 'Nova senha', 'reset' => $reset, 'token' => $token], 'layouts/auth');
    }

    /** Alterar a própria senha. */
    public function perfil(): void
    {
        Auth::requireLogin();
        if (is_post()) {
            csrf_verify();
            $u = Database::one('SELECT senha_hash FROM usuarios WHERE id = :id', [':id' => Auth::id()]);
            $nova = (string) ($_POST['senha'] ?? '');
            if (!password_verify((string) ($_POST['senha_atual'] ?? ''), $u['senha_hash'])) {
                flash('error', 'A senha atual está incorreta.');
            } elseif (strlen($nova) < Auth::SENHA_MIN || $nova !== ($_POST['senha_confirmacao'] ?? '')) {
                flash('error', 'A nova senha deve ter ao menos ' . Auth::SENHA_MIN . ' caracteres e ser confirmada corretamente.');
            } else {
                Database::update('usuarios', Auth::id(), ['senha_hash' => password_hash($nova, PASSWORD_DEFAULT), 'atualizado_em' => now()]);
                Audit::log('auth', 'alterou_senha', Auth::id());
                flash('success', 'Senha alterada com sucesso.');
            }
            redirect('perfil');
        }
        View::render('auth/perfil', ['title' => 'Minha conta']);
    }

    /** Chamado pelo public/index.php sem banco ou sem diretor: a instalação é só pela CLI (database/install.php), em qualquer ambiente. */
    public function instalar(string $motivo = 'tabelas'): void
    {
        http_response_code(503);
        View::render('errors/nao-instalado', ['motivo' => $motivo], '');
    }
}
