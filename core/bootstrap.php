<?php
/**
 * Inicialização comum: configuração, sessão segura, autoload.
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Support.php';
require_once __DIR__ . '/Auth.php';

if (file_exists(ROOT_PATH . '/vendor/autoload.php')) {
    require_once ROOT_PATH . '/vendor/autoload.php';
}

spl_autoload_register(function (string $class) {
    foreach (['controllers', 'models'] as $dir) {
        $file = ROOT_PATH . "/$dir/$class.php";
        if (is_file($file)) {
            require_once $file;
            return;
        }
    }
});

if (PHP_SAPI !== 'cli') {
    // Sessões e log em storage/ do projeto: na hospedagem compartilhada o /tmp é comum a todos
    // e o coletor de lixo padrão (24 min) derrubaria a sessão antes do SESSION_TIMEOUT.
    foreach (['sessions', 'logs'] as $dir) {
        if (!is_dir(ROOT_PATH . "/storage/$dir")) @mkdir(ROOT_PATH . "/storage/$dir", 0700, true);
    }
    ini_set('error_log', ROOT_PATH . '/storage/logs/php-error.log');
}

if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    session_save_path(ROOT_PATH . '/storage/sessions');
    ini_set('session.gc_maxlifetime', (string) SESSION_TIMEOUT);
    session_name('natalsid');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => conexao_segura(),
    ]);
    session_start();
}
