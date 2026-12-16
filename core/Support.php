<?php
/**
 * Classes de suporte: View, Settings (configurações editáveis pelo diretor) e Audit (histórico).
 */

class View
{
    /** Renderiza uma view dentro do layout principal. */
    public static function render(string $view, array $data = [], string $layout = 'layouts/app'): void
    {
        $data['__view'] = $view;
        extract($data, EXTR_SKIP);
        ob_start();
        require ROOT_PATH . '/views/' . $view . '.php';
        $content = ob_get_clean();
        if ($layout) {
            require ROOT_PATH . '/views/' . $layout . '.php';
        } else {
            echo $content;
        }
        clear_old();
    }

    /** Renderiza uma view parcial e retorna como string. */
    public static function partial(string $view, array $data = []): string
    {
        extract($data, EXTR_SKIP);
        ob_start();
        require ROOT_PATH . '/views/' . $view . '.php';
        return ob_get_clean();
    }

    public static function json($data, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }
}

class Settings
{
    /** Valores padrão de todas as regras configuráveis. */
    public const DEFAULTS = [
        'evento_nome'               => 'Natal Solidário',
        // Ano e escola reais são gravados pelo instalador (date('Y') e NS_ESCOLA_NOME).
        'evento_ano'                => '',
        'escola_nome'               => 'Escola',
        // Rifas
        'rifa_valor'                => '5.00',
        'rifa_qtd_padrao'           => '100',
        'rifa_prazo_dias'           => '15',
        'rifa_valor_minimo'         => '0',
        'rifa_usar_numeracao'       => '0',
        'rifa_perdida_cobrar'       => '1',
        // Segunda prestação de contas: desligada, o primeiro acerto encerra o lote (a diferença fica registrada).
        'rifa_segunda_prestacao'    => '0',
        // Divisão do valor recebido das rifas: parte da turma (%); o restante fica com a escola.
        'rifa_percentual_turma'     => '70',
        // Categorias do financeiro editadas pelo diretor (JSON; vazio = padrão do sistema)
        'fin_categorias'            => '',
        // Estoque
        'validade_alerta_dias'      => '60',
        'validade_minima_dias'      => '30',
        'kits_habilitado'           => '0',
        'cestas_maximo'             => '100000',
        // Tamanho de cada lote na contabilização (0 = um único lote por turma e categoria)
        'lote_tamanho_cesta'        => '0',
        'lote_tamanho_roupa'        => '0',
        'lote_tamanho_brinquedo'    => '0',
        'lote_tamanho_kit'          => '0',
        // Contas de 3º ano que acompanham as turmas sob sua organização (opcional)
        'organizador_habilitado'    => '0',
        // Aparência: logo da escola e cor principal (tema claro e escuro)
        'escola_logo'               => '',
        'tema_cor'                  => '#35874a',
    ];

    /** Lista JSON salva nas configurações (ex.: fin_categorias). */
    public static function json(string $key): array
    {
        $v = json_decode((string) self::get($key, ''), true);
        return is_array($v) ? $v : [];
    }

    private static ?array $cache = null;

    public static function all(): array
    {
        if (self::$cache === null) {
            self::$cache = self::DEFAULTS;
            try {
                foreach (Database::all('SELECT chave, valor FROM configuracoes') as $r) {
                    self::$cache[$r['chave']] = $r['valor'];
                }
            } catch (Throwable $e) {
                // banco ainda não instalado
            }
            if (self::$cache['evento_ano'] === '') self::$cache['evento_ano'] = date('Y');
        }
        return self::$cache;
    }

    public static function get(string $key, $default = null)
    {
        return self::all()[$key] ?? $default;
    }

    public static function float(string $key): float
    {
        return (float) self::get($key, 0);
    }

    public static function int(string $key): int
    {
        return (int) self::get($key, 0);
    }

    public static function set(string $key, $value): void
    {
        $value = (string) $value;
        if (Database::value('SELECT COUNT(*) FROM configuracoes WHERE chave = :k', [':k' => $key])) {
            Database::run('UPDATE configuracoes SET valor = :v WHERE chave = :k', [':v' => $value, ':k' => $key]);
        } else {
            Database::run('INSERT INTO configuracoes (chave, valor) VALUES (:k, :v)', [':k' => $key, ':v' => $value]);
        }
        self::$cache = null;
    }
}

class Audit
{
    public static function log(string $modulo, string $acao, ?int $entidadeId = null, string $detalhes = ''): void
    {
        try {
            Database::insert('auditoria', [
                'usuario_id' => $_SESSION['uid'] ?? null,
                'modulo'     => $modulo,
                'acao'       => $acao,
                'entidade_id'=> $entidadeId,
                'detalhes'   => mb_substr($detalhes, 0, 1000),
                'ip'         => $_SERVER['REMOTE_ADDR'] ?? 'cli',
                'criado_em'  => now(),
            ]);
        } catch (Throwable $e) {
            // auditoria nunca deve interromper o fluxo principal
        }
    }
}

/** Controller base. */
abstract class Controller
{
    protected function view(string $view, array $data = []): void
    {
        View::render($view, $data);
    }

    /** Valida CSRF em toda requisição POST. */
    protected function post(): void
    {
        if (!is_post()) {
            http_response_code(405);
            exit('Método não permitido');
        }
        csrf_verify();
    }

    /** Retorna mensagens de erro de validação simples. */
    protected function required(array $fields): array
    {
        $errors = [];
        foreach ($fields as $key => $label) {
            $v = input($key);
            if ($v === null || $v === '') {
                $errors[] = "O campo \"$label\" é obrigatório.";
            }
        }
        return $errors;
    }

    protected function fail(array $errors, string $route, array $params = []): void
    {
        remember_input();
        foreach ($errors as $err) {
            flash('error', $err);
        }
        redirect($route, $params);
    }
}
