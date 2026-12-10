<?php
/** Testes das correções de segurança (link de redefinição de senha). Uso: php tests/seguranca.php */
if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDERR, "pdo_sqlite is required to run these tests.\n");
    exit(2);
}

$testDirectory = sys_get_temp_dir() . '/natsol-seguranca-' . bin2hex(random_bytes(8));
mkdir($testDirectory, 0700);
$databasePath = $testDirectory . '/seguranca.sqlite';
putenv('NS_DB_DRIVER=sqlite');
putenv('NS_DB_SQLITE=' . $databasePath);
register_shutdown_function(static function () use ($testDirectory, $databasePath): void {
    (new ReflectionProperty(Database::class, 'pdo'))->setValue(null, null);
    foreach ([$databasePath, $databasePath . '-wal', $databasePath . '-shm'] as $file) {
        if (is_file($file)) unlink($file);
    }
    if (is_dir($testDirectory)) rmdir($testDirectory);
});

require_once __DIR__ . '/../core/bootstrap.php';
require_once ROOT_PATH . '/database/Installer.php';

Installer::createSchema();
Installer::seedDefaults();

$passed = 0;
$failed = 0;
$assert = static function (bool $condition, string $message) use (&$passed, &$failed): void {
    if ($condition) { $passed++; echo "PASS: $message\n"; }
    else { $failed++; fwrite(STDERR, "FAIL: $message\n"); }
};

/* ---- Link de redefinição de senha não usa o Host enviado pelo navegador ---- */
$uid = Installer::createAdmin('Diretor', 'diretor@teste.local', 'segredo123');
$_SERVER['HTTP_HOST'] = 'site-do-atacante.example';
$_SERVER['SERVER_NAME'] = 'natal.escola.local';
$_SERVER['SERVER_PORT'] = '80';
$_SERVER['SCRIPT_NAME'] = '/public/index.php';
$link = AuthController::criarToken($uid);
$assert(str_starts_with($link, 'http://natal.escola.local/public/index.php?') && !str_contains($link, 'atacante'), 'link de senha usa o nome do servidor, não o Host da requisição');

printf("\n%d passed, %d failed\n", $passed, $failed);
exit($failed === 0 ? 0 : 1);
