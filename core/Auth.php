<?php
/**
 * Autenticação, sessão e controle de acesso (RBAC).
 *
 * Perfis:
 *  - admin     : diretor. Conta única, acesso total, cria sub-admins e define permissões.
 *  - subadmin  : acesso apenas aos módulos liberados pelo diretor (nível "ver" ou "editar").
 *  - coleta    : Responsável de Coleta (aluno do 3º ano) — registra produtos somente da sua turma.
 *  - turma     : líder/turma — somente leitura dos produtos e rifas da própria turma.
 *  - organizador: conta de 3º ano (opcional nas Configurações) — leitura das turmas sob sua organização.
 */
class Auth
{
    /** Tamanho mínimo de senha em todo o sistema (redefinição, perfil, usuários e instalador). */
    public const SENHA_MIN = 10;

    /** Módulos do sistema: chave => [rótulo, ícone] */
    public const MODULES = [
        'dashboard'     => ['Dashboard', 'grid'],
        'turmas'        => ['Turmas', 'school'],
        'usuarios'      => ['Usuários', 'users'],
        'estoque'       => ['Estoque', 'box'],
        'rifas'         => ['Rifas', 'ticket'],
        'financeiro'    => ['Financeiro', 'wallet'],
        'patrocinio'    => ['Patrocínio', 'handshake'],
        'familias'      => ['Famílias', 'home'],
        'metas'         => ['Metas', 'target'],
        'pontuacao'     => ['Pontuação & Ranking', 'trophy'],
        'relatorios'    => ['Relatórios', 'file'],
        'configuracoes' => ['Configurações', 'settings'],
        'auditoria'     => ['Histórico', 'history'],
    ];

    public const ROLES = [
        'admin'    => 'Administrador (Diretor)',
        'subadmin' => 'Sub-Administrador',
        'coleta'   => 'Responsável de Coleta',
        'turma'    => 'Turma (somente leitura)',
        'organizador' => 'Turma do 3º ano (organização)',
    ];

    /** Módulos que cada perfil restrito pode acessar e o nível. */
    private const RESTRICTED = [
        'coleta' => ['dashboard' => 'ver', 'estoque' => 'editar', 'metas' => 'ver'],
        'turma'  => ['dashboard' => 'ver', 'estoque' => 'ver', 'rifas' => 'ver', 'metas' => 'ver'],
        'organizador' => ['dashboard' => 'ver', 'estoque' => 'ver', 'rifas' => 'ver', 'metas' => 'ver'],
    ];

    private static ?array $user = null;
    private static ?array $perms = null;
    private static ?array $turmas = null;

    public static function attempt(string $email, string $senha): bool
    {
        $u = Database::one('SELECT * FROM usuarios WHERE LOWER(email) = LOWER(:e) LIMIT 1', [':e' => $email]);
        if (!$u || !(int) $u['ativo'] || !password_verify($senha, $u['senha_hash']) || !self::perfilHabilitado($u['perfil'])) {
            return false;
        }
        if (password_needs_rehash($u['senha_hash'], PASSWORD_DEFAULT)) {
            Database::update('usuarios', (int) $u['id'], ['senha_hash' => password_hash($senha, PASSWORD_DEFAULT)]);
        }
        session_regenerate_id(true);
        $_SESSION['uid'] = (int) $u['id'];
        $_SESSION['ua'] = hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? '');
        $_SESSION['last'] = time();
        Database::update('usuarios', (int) $u['id'], ['ultimo_login' => now()]);
        Audit::log('auth', 'login', (int) $u['id'], 'Login realizado');
        return true;
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        session_destroy();
    }

    public static function user(): ?array
    {
        if (self::$user !== null) {
            return self::$user;
        }
        if (empty($_SESSION['uid'])) {
            return null;
        }
        // Proteção básica contra sequestro de sessão e expiração por inatividade
        if (PHP_SAPI !== 'cli' && (($_SESSION['ua'] ?? '') !== hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? '')
            || (time() - ($_SESSION['last'] ?? 0)) > SESSION_TIMEOUT)) {
            self::logout();
            return null;
        }
        $_SESSION['last'] = time();
        $u = Database::one(
            'SELECT u.*, t.nome AS turma_nome FROM usuarios u LEFT JOIN turmas t ON t.id = u.turma_id WHERE u.id = :id',
            [':id' => $_SESSION['uid']]
        );
        if (!$u || !(int) $u['ativo'] || !self::perfilHabilitado($u['perfil'])) {
            self::logout();
            return null;
        }
        unset($u['senha_hash']);
        return self::$user = $u;
    }

    public static function id(): ?int
    {
        return self::user()['id'] ?? null;
    }

    public static function role(): ?string
    {
        return self::user()['perfil'] ?? null;
    }

    public static function isAdmin(): bool
    {
        return self::role() === 'admin';
    }

    public static function canManageIslandColor(): bool
    {
        return in_array(self::role(), ['admin', 'subadmin'], true);
    }

    /** O perfil organizador (contas de 3º ano) só existe quando o diretor o habilita. */
    public static function perfilHabilitado(string $perfil): bool
    {
        return $perfil !== 'organizador' || Settings::get('organizador_habilitado') === '1';
    }

    /** Perfis presos a uma ou mais turmas (coleta/turma/organizador). */
    public static function isScoped(): bool
    {
        return in_array(self::role(), ['coleta', 'turma', 'organizador'], true);
    }

    /** Turmas que um perfil restrito pode ver; null = todas. */
    public static function turmas(): ?array
    {
        if (!self::isScoped()) return null;
        if (self::$turmas === null) {
            // Conta de 3º ano: a própria turma, as salas escolhidas na conta e as turmas vinculadas ao 3º ano (em Turmas).
            // Responsável de Coleta: o próprio 3º ano e as turmas de 1º/2º ano vinculadas a ele (em Turmas).
            $propria = (int) (self::user()['turma_id'] ?? 0);
            $vinculadas = fn() => array_map('intval', array_column(Database::all('SELECT id FROM turmas WHERE vinculada_a = :t ORDER BY nome', [':t' => $propria]), 'id'));
            self::$turmas = match (self::role()) {
                'organizador' => array_values(array_unique(array_merge(
                    array_filter([$propria]),
                    array_map('intval', array_column(Database::all('SELECT turma_id FROM usuario_turmas WHERE usuario_id = :u ORDER BY turma_id', [':u' => self::id()]), 'turma_id')),
                    $propria ? $vinculadas() : []
                ))),
                'coleta' => $propria ? array_values(array_unique(array_merge([$propria], $vinculadas()))) : [],
                default => array_filter([$propria]),
            };
        }
        return self::$turmas;
    }

    /** Perfil restrito que trabalha com mais de uma turma (escolhe a turma nos filtros e no registro). */
    public static function variasTurmas(): bool
    {
        return in_array(self::role(), ['organizador', 'coleta'], true) && count(self::turmas() ?? []) > 1;
    }

    public static function podeVerTurma(int $turmaId): bool
    {
        $t = self::turmas();
        return $t === null || in_array($turmaId, $t, true);
    }

    public static function turmaId(): ?int
    {
        return self::turmas()[0] ?? null;
    }

    /** Nível de acesso do usuário ao módulo: null | 'ver' | 'editar' */
    public static function level(string $module): ?string
    {
        $role = self::role();
        if ($role === null) return null;
        if ($role === 'admin') return 'editar';
        if (isset(self::RESTRICTED[$role])) {
            return self::RESTRICTED[$role][$module] ?? null;
        }
        // subadmin: permissões definidas pelo diretor
        if (self::$perms === null) {
            self::$perms = [];
            foreach (Database::all('SELECT modulo, nivel FROM permissoes WHERE usuario_id = :u', [':u' => self::id()]) as $p) {
                self::$perms[$p['modulo']] = $p['nivel'];
            }
            self::$perms['dashboard'] = self::$perms['dashboard'] ?? 'ver';
            self::$perms['metas'] = self::$perms['metas'] ?? 'ver'; // metas são para todos; o público de cada uma é definido nela
        }
        // Configurações e usuários nunca são editáveis por sub-admin além do que o diretor liberou
        return self::$perms[$module] ?? null;
    }

    public static function can(string $module, string $need = 'ver'): bool
    {
        $lvl = self::level($module);
        if ($lvl === null) return false;
        return $need === 'ver' || $lvl === 'editar';
    }

    /** Usuário pode entregar/receber rifas? (diretor habilita quem faz isso) */
    public static function canHandleRifas(string $what = 'entregar'): bool
    {
        if (self::isAdmin()) return true;
        $u = self::user();
        if (!$u || !self::can('rifas', 'editar')) return false;
        return $what === 'entregar' ? (bool) $u['pode_entregar_rifas'] : (bool) $u['pode_receber_rifas'];
    }

    public static function requireLogin(): void
    {
        if (!self::user()) {
            if (!empty($_SERVER['HTTP_X_REQUESTED_WITH'])) {
                http_response_code(401);
                exit;
            }
            redirect('login');
        }
    }

    public static function require(string $module, string $need = 'ver'): void
    {
        self::requireLogin();
        if (!self::can($module, $need)) {
            self::deny();
        }
    }

    public static function requireAdmin(): void
    {
        self::requireLogin();
        if (!self::isAdmin()) {
            self::deny();
        }
    }

    public static function deny(string $msg = 'Seu perfil não tem permissão para acessar este recurso.'): void
    {
        http_response_code(403);
        View::render('errors/403', ['title' => 'Acesso negado', 'message' => $msg]);
        exit;
    }

    /**
     * Para perfis restritos, força o filtro na própria turma.
     * Para os demais, retorna o filtro solicitado (ou null = todas).
     */
    public static function scopeTurma(?int $requested = null): ?int
    {
        if (self::isScoped()) {
            $t = self::turmaId();
            if (!$t) self::deny('Sua conta ainda não está vinculada a uma turma. Procure a direção.');
            // Organizador escolhe entre as turmas que acompanha.
            return $requested && self::podeVerTurma($requested) ? $requested : $t;
        }
        return $requested ?: null;
    }
}
