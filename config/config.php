<?php
/**
 * Natal Solidário — Configuração global
 *
 * Cada chave abaixo pode ser trocada por NS_<CHAVE> (ex.: NS_DB_PASS) no arquivo .env
 * da raiz do projeto (fora de public/, nunca vai para o Git; veja .env.example)
 * ou numa variável de ambiente real, que tem prioridade sobre o .env.
 * Desenvolvimento local precisa de NS_APP_ENV=development no .env.
 */

/**
 * NS_* da variável de ambiente real ou, se não houver, de ROOT_PATH/.env (CHAVE=valor, aspas opcionais).
 * Sem putenv: em hospedagem compartilhada ele costuma estar em disable_functions (erro fatal no PHP 8).
 */
function ns_env(string $k): ?string
{
    static $file = null;
    if ($file === null) {
        $file = [];
        $envFile = dirname(__DIR__) . '/.env';
        foreach (is_readable($envFile) ? file($envFile, FILE_IGNORE_NEW_LINES) : [] as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) continue;
            [$key, $v] = array_map('trim', explode('=', $line, 2));
            if (strlen($v) > 1 && ($v[0] === '"' || $v[0] === "'") && $v[-1] === $v[0]) $v = substr($v, 1, -1);
            if ($key !== '') $file[$key] = $v;
        }
    }
    $real = getenv($k);
    return $real !== false ? $real : ($file[$k] ?? null);
}

$defaults = [
    // 'mysql' (produção / XAMPP) ou 'sqlite' (desenvolvimento rápido, sem servidor)
    'DB_DRIVER'   => 'mysql',
    'DB_HOST'     => '127.0.0.1',
    'DB_PORT'     => '3306',
    'DB_NAME'     => 'natal_solidario',
    // Credenciais reais ficam no .env (NS_DB_USER / NS_DB_PASS), fora do Git.
    'DB_USER'     => 'root',
    'DB_PASS'     => '',
    'DB_SQLITE'   => __DIR__ . '/../storage/natal_solidario.sqlite',

    'APP_NAME'    => 'Natal Solidário',
    'APP_TIMEZONE'=> 'America/Sao_Paulo',
    'APP_DEBUG'   => false,
    // 'production' bloqueia o assistente web de instalação e os dados de demonstração.
    'APP_ENV'     => 'production',
    // Endereço público do sistema, usado nos links de redefinição de senha (ex.: https://natal.escola.com.br/public).
    // Se ficar vazio, usa o nome do servidor configurado no Apache/PHP — nunca o Host enviado pelo navegador.
    'APP_URL'     => '',

    // Tempo máximo de inatividade da sessão (segundos)
    'SESSION_TIMEOUT' => 60 * 60 * 2,
];

foreach ($defaults as $k => $v) {
    if (!defined($k)) {
        $v = ns_env('NS_' . $k) ?? $v;
        // Variáveis de ambiente chegam como texto: "false" seria verdadeiro.
        define($k, $k === 'APP_DEBUG' ? filter_var($v, FILTER_VALIDATE_BOOLEAN) : $v);
    }
}

define('ROOT_PATH', dirname(__DIR__));
date_default_timezone_set(APP_TIMEZONE);

ini_set('display_errors', APP_DEBUG ? '1' : '0');
error_reporting(E_ALL);
