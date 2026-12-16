<?php
/**
 * Confere se a instalação está pronta para produção (cron do hPanel ou linha de comando), sem argumentos:
 *
 *   php database/verificar.php
 *
 * Uma linha OK/AVISO/ERRO por item, também em storage/logs/verificar.log. Sai com 1 se houver algum ERRO.
 */
require_once __DIR__ . '/cli.php';

$log = ns_logger('verificar');
$erros = 0;
$item = static function (bool $ok, string $msg, string $status = 'ERRO') use ($log, &$erros): void {
    if (!$ok && $status === 'ERRO') $erros++;
    $log($ok ? 'OK' : $status, $msg);
};

// Antes de carregar o vendor/: com PHP antigo ele encerraria o script sem dizer qual PHP o cron está usando.
$item(PHP_VERSION_ID >= 80300, 'PHP ' . PHP_VERSION . ' (precisa de 8.3 ou mais) em ' . PHP_BINARY);
if (PHP_VERSION_ID < 80300) exit(1);
require_once ROOT_PATH . '/core/bootstrap.php';
require_once ROOT_PATH . '/database/Installer.php';

foreach (['pdo_mysql', 'gd', 'zip', 'intl', 'mbstring', 'fileinfo', 'zlib'] as $ext) {
    $item(extension_loaded($ext), "extensão $ext");
}

$env = ROOT_PATH . '/.env';
if (!is_file($env)) {
    $item(false, '.env não existe na raiz do projeto');
} elseif (PHP_OS_FAMILY === 'Windows') {
    $item(false, '.env existe (permissão não verificável no Windows)', 'AVISO');
} else {
    $perm = fileperms($env) & 0777;
    $item(($perm & 0004) === 0, sprintf('.env com permissão %o (use 600 ou 640: outros usuários não podem ler)', $perm));
}

$contem = static fn (string $arquivo, string $texto): bool => is_file($arquivo) && str_contains((string) file_get_contents($arquivo), $texto);
$item($contem(ROOT_PATH . '/.htaccess', 'RewriteRule ^(.*)$ public/$1 [L]') && $contem(ROOT_PATH . '/.htaccess', 'storage|vendor'), '.htaccess da raiz protege o código e leva para public/');
$item($contem(ROOT_PATH . '/public/.htaccess', 'Require all granted'), 'public/.htaccess libera a pasta pública (Require all granted)');

$diretor = false;
try {
    Database::pdo();
    $item(true, 'conexão com o banco (' . Database::driver() . ')');
    $versao = (string) Database::value("SELECT valor FROM configuracoes WHERE chave = 'schema_version'");
    $item($versao === Installer::SCHEMA_VERSION, "schema_version $versao (esperada " . Installer::SCHEMA_VERSION . '; rode database/install.php)');
    $diretor = (bool) Database::value("SELECT COUNT(*) FROM usuarios WHERE perfil = 'admin' AND ativo = 1");
    $item($diretor, 'existe um diretor ativo');
} catch (Throwable $e) {
    $item(false, 'conexão com o banco: ' . $e->getMessage());
}

foreach (['storage/sessions', 'storage/logs', 'public/uploads'] as $dir) {
    $item(is_dir(ROOT_PATH . "/$dir") && is_writable(ROOT_PATH . "/$dir"), "pasta $dir gravável");
}
$backups = ns_backup_dir();
$item(is_dir($backups) && is_writable($backups), "pasta de backups $backups gravável");

$item(str_starts_with(APP_URL, 'https://'), 'APP_URL começa com https:// (' . APP_URL . ')');
$item(APP_ENV === 'production', 'APP_ENV=production (' . APP_ENV . ')');
$item(!APP_DEBUG, 'APP_DEBUG=false');
$senhaOk = !$diretor || (string) ns_env('NS_ADMIN_SENHA') === '';
$item($senhaOk, !$diretor ? 'NS_ADMIN_SENHA: diretor ainda não criado' : ($senhaOk ? 'NS_ADMIN_SENHA vazia no .env' : 'apague a senha inicial do .env (deixe NS_ADMIN_SENHA=)'));

$ultimo = max(array_map('filemtime', glob("$backups/db_*.sql.gz") ?: []) ?: [0]);
if ($ultimo === 0) {
    $item(false, 'nenhum backup do banco ainda (rode database/backup.php)', 'AVISO');
} else {
    $item(time() - $ultimo < 2 * 86400, 'último backup do banco em ' . date('Y-m-d H:i', $ultimo) . ' (precisa ter menos de 2 dias)');
}

$log($erros ? 'ERRO' : 'OK', $erros ? "$erros item(ns) com ERRO" : 'tudo certo');
exit($erros ? 1 : 0);
