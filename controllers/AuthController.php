<?php
/**
 * Login, logout, recuperação de senha e assistente de instalação.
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
            // Limite simples de tentativas por sessão (anti força bruta)
            $_SESSION['_tries'] = $_SESSION['_tries'] ?? [];
            $_SESSION['_tries'] = array_filter($_SESSION['_tries'], fn($t) => $t > time() - 300);
            if (count($_SESSION['_tries']) >= 8) {
                flash('error', 'Muitas tentativas. Aguarde alguns minutos e tente novamente.');
                redirect('login');
            }
            if (Auth::attempt($email, $senha)) {
                unset($_SESSION['_tries']);
                redirect('dashboard');
            }
            $_SESSION['_tries'][] = time();
            remember_input();
            flash('error', 'E-mail ou senha incorretos, ou conta desativada.');
            redirect('login');
        }
        $demo = APP_ENV !== 'production' && Database::value("SELECT COUNT(*) FROM usuarios WHERE email = 'admin@natal.local'");
        View::render('auth/login', ['title' => 'Entrar', 'demo' => $demo], 'layouts/auth');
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
                if (function_exists('mail') && ini_get('sendmail_path')) {
                    $sent = @mail($u['email'], 'Redefinição de senha — ' . Settings::get('evento_nome'),
                        "Olá, {$u['nome']}.\n\nPara criar uma nova senha acesse:\n$link\n\nO link expira em 1 hora.",
                        "Content-Type: text/plain; charset=utf-8");
                }
                Audit::log('auth', 'solicitou_reset', (int) $u['id'], $sent ? 'E-mail enviado' : 'Aguardando a direção enviar o link');
            }
            // Mensagem neutra: não revela se o e-mail existe
            flash('success', 'Se o e-mail estiver cadastrado, a solicitação foi registrada. Verifique sua caixa de entrada ou peça à direção o link de redefinição.');
            redirect('login');
        }
        View::render('auth/esqueci', ['title' => 'Recuperar senha'], 'layouts/auth');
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
            if (strlen($s) < 6 || $s !== ($_POST['senha_confirmacao'] ?? '')) {
                flash('error', 'A senha deve ter ao menos 6 caracteres e as duas senhas devem ser iguais.');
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
            } elseif (strlen($nova) < 6 || $nova !== ($_POST['senha_confirmacao'] ?? '')) {
                flash('error', 'A nova senha deve ter ao menos 6 caracteres e ser confirmada corretamente.');
            } else {
                Database::update('usuarios', Auth::id(), ['senha_hash' => password_hash($nova, PASSWORD_DEFAULT), 'atualizado_em' => now()]);
                Audit::log('auth', 'alterou_senha', Auth::id());
                flash('success', 'Senha alterada com sucesso.');
            }
            redirect('perfil');
        }
        View::render('auth/perfil', ['title' => 'Minha conta']);
    }

    /** Assistente de instalação (primeiro acesso). */
    public function instalar(): void
    {
        require_once ROOT_PATH . '/database/Installer.php';
        $erro = null;
        try {
            Database::pdo();
        } catch (Throwable $e) {
            $erro = $e->getMessage();
        }
        if (!$erro && Database::isInstalled() && Database::value("SELECT COUNT(*) FROM usuarios WHERE perfil = 'admin'")) {
            redirect('login');
        }
        // Em produção o diretor é criado pela CLI: o primeiro visitante não pode virar diretor.
        if (APP_ENV === 'production') {
            http_response_code(503);
            View::render('errors/nao-instalado', [], '');
            return;
        }
        if (!$erro && is_post()) {
            csrf_verify();
            $nome = (string) input('nome');
            $email = (string) input('email');
            $senha = (string) ($_POST['senha'] ?? '');
            if ($nome === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($senha) < 6) {
                flash('error', 'Preencha nome, um e-mail válido e uma senha com pelo menos 6 caracteres.');
                remember_input();
                redirect('instalar');
            }
            Installer::createSchema();
            Installer::seedDefaults();
            if (input('demo') === '1') {
                Installer::seedDemo();
            }
            if (!Database::value('SELECT COUNT(*) FROM usuarios WHERE LOWER(email) = LOWER(:e)', [':e' => $email])) {
                Installer::createAdmin($nome, $email, $senha);
            }
            if (input('escola')) Settings::set('escola_nome', input('escola'));
            flash('success', 'Instalação concluída! Entre com a conta do diretor.');
            redirect('login');
        }
        View::render('auth/instalar', ['title' => 'Instalação', 'erro' => $erro], 'layouts/auth');
    }
}
