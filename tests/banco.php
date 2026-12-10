<?php
/** Testes da estrutura do banco (chaves estrangeiras no MySQL, versão da migração). Uso: php tests/banco.php */
if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDERR, "pdo_sqlite is required to run these tests.\n");
    exit(2);
}

$testDirectory = sys_get_temp_dir() . '/natsol-banco-' . bin2hex(random_bytes(8));
mkdir($testDirectory, 0700);
$databasePath = $testDirectory . '/banco.sqlite';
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

/* ---- Migração só roda quando a versão do banco muda ---- */
$assert(Settings::get('schema_version') === Installer::SCHEMA_VERSION, 'instalação grava a versão do banco');

/* ---- MySQL: chaves estrangeiras viram FOREIGN KEY de tabela ---- */
$mysql = implode("\n", schema_statements('mysql'));
$assert(!preg_match('/\w\s+REFERENCES/', preg_replace('/FOREIGN KEY \(\w+\) REFERENCES/', '', $mysql)), 'DDL do MySQL não deixa REFERENCES na coluna');
$assert(str_contains($mysql, 'FOREIGN KEY (familia_id) REFERENCES familias(id) ON DELETE CASCADE'), 'DDL do MySQL mantém o ON DELETE CASCADE');
$assert(!str_contains(implode("\n", schema_statements('sqlite')), 'FOREIGN KEY'), 'DDL do SQLite não muda');

printf("\n%d passed, %d failed\n", $passed, $failed);
exit($failed === 0 ? 0 : 1);
