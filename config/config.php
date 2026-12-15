<?php
/**
 * Natal Solidário — Configuração global
 *
 * Para configurar sem alterar este arquivo (ex.: senha do MySQL da sua máquina),
 * crie config/config.local.php retornando um array com as chaves que deseja sobrescrever:
 *
 *   <?php return ['DB_DRIVER' => 'mysql', 'DB_PASS' => 'minhasenha'];
 */

$defaults = [
    // 'mysql' (produção / XAMPP) ou 'sqlite' (desenvolvimento rápido, sem servidor)
    'DB_DRIVER'   => 'mysql',
    'DB_HOST'     => '127.0.0.1',
    'DB_PORT'     => '3306',
    'DB_NAME'     => 'natal_solidario',
    // Credenciais reais ficam em config/config.local.php (fora do Git) ou nas variáveis NS_DB_USER / NS_DB_PASS.
    'DB_USER'     => 'root',
    'DB_PASS'     => '',
    'DB_SQLITE'   => __DIR__ . '/../storage/natal_solidario.sqlite',

    'APP_NAME'    => 'Natal Solidário',
    'APP_TIMEZONE'=> 'America/Sao_Paulo',
    'APP_DEBUG'   => false,
    // 'production' bloqueia o assistente web de instalação e os dados de demonstração.
    'APP_ENV'     => 'development',
    // Endereço público do sistema, usado nos links de redefinição de senha (ex.: https://natal.escola.com.br/public).
    // Se ficar vazio, usa o nome do servidor configurado no Apache/PHP — nunca o Host enviado pelo navegador.
    'APP_URL'     => '',

    // Tempo máximo de inatividade da sessão (segundos)
    'SESSION_TIMEOUT' => 60 * 60 * 2,
];

$local = file_exists(__DIR__ . '/config.local.php') ? (require __DIR__ . '/config.local.php') : [];
foreach (array_merge($defaults, is_array($local) ? $local : []) as $k => $v) {
    if (!defined($k)) {
        $v = getenv('NS_' . $k) !== false ? getenv('NS_' . $k) : $v;
        // Variáveis de ambiente chegam como texto: "false" seria verdadeiro.
        define($k, $k === 'APP_DEBUG' ? filter_var($v, FILTER_VALIDATE_BOOLEAN) : $v);
    }
}

define('ROOT_PATH', dirname(__DIR__));
date_default_timezone_set(APP_TIMEZONE);

ini_set('display_errors', APP_DEBUG ? '1' : '0');
error_reporting(E_ALL);
