<?php
/** Escolas só separam cestas; o estoque sai na entrega. Uso: php tests/escolas_separacao.php */
if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDERR, "pdo_sqlite is required to run these tests.\n");
    exit(2);
}

$testDirectory = sys_get_temp_dir() . '/natsol-escolas-sep-' . bin2hex(random_bytes(8));
mkdir($testDirectory, 0700);
$databasePath = $testDirectory . '/escolas-sep.sqlite';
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
$produto = static fn(int $id): array => Database::one('SELECT quantidade, quantidade_inicial FROM produtos WHERE id = :id', [':id' => $id]);
$estoque = static fn(): int => (int) Database::value("SELECT COALESCE(SUM(quantidade),0) FROM produtos WHERE categoria = 'cesta'");
$turma = Database::insert('turmas', ['nome' => 'Turma A', 'ativo' => 1, 'criado_em' => now()]);
$lote = Database::insert('lotes_produtos', ['codigo' => 'LT-CES-0001', 'turma_id' => $turma, 'categoria' => 'cesta', 'criado_em' => now()]);
Database::insert('produtos', ['lote_id' => $lote, 'turma_id' => $turma, 'categoria' => 'cesta', 'descricao' => 'Cesta básica', 'quantidade' => 5, 'quantidade_inicial' => 5, 'validade' => date('Y-m-d', strtotime('+60 days')), 'criado_em' => now(), 'atualizado_em' => now()]);

/* Escola separa mais cestas do que há no estoque, sem mexer nele */
$escola = Database::insert('escolas', ['nome' => 'Escola Meta', 'cestas_destinadas' => 20, 'ativo' => 1, 'criado_em' => now()]);
$assert($estoque() === 5, 'escola com 20 cestas separadas não mexe no estoque de 5');

/* Entrega tira do estoque; desmarcar devolve */
Database::transaction(fn() => Produto::sincronizarCestasEscola($escola, 'Escola Meta', 2));
$assert($estoque() === 3, '2 entregas marcadas: estoque 5 → 3');
Database::transaction(fn() => Produto::sincronizarCestasEscola($escola, 'Escola Meta', 2));
$assert($estoque() === 3, 'sincronizar de novo não baixa em dobro');
Database::transaction(fn() => Produto::sincronizarCestasEscola($escola, 'Escola Meta', 1));
$assert($estoque() === 4, 'desmarcar 1 entrega devolve 1 cesta');
try {
    Database::transaction(fn() => Produto::sincronizarCestasEscola($escola, 'Escola Meta', 9));
    $assert(false, 'entregar mais do que há no estoque é recusado');
} catch (RuntimeException $e) {
    $assert($estoque() === 4 && str_contains($e->getMessage(), 'Estoque insuficiente'), 'entregar mais do que há no estoque é recusado e nada muda');
}

/* Instalação antiga: escola tinha baixado 4 cestas no cadastro e só 1 família recebeu */
$antiga = Database::insert('escolas', ['nome' => 'Escola Antiga', 'cestas_destinadas' => 4, 'ativo' => 1, 'criado_em' => now()]);
Database::transaction(fn() => Produto::destinarCestas($antiga, 'Escola Antiga', 4));
Database::insert('familias', ['escola_id' => $antiga, 'responsavel_nome' => 'Família X', 'entregue' => 1, 'compareceu' => 1, 'ativo' => 1, 'criado_em' => now(), 'atualizado_em' => now()]);
$assert($estoque() === 0, 'cenário antigo montado (estoque 0)');
Settings::set('escolas_estoque_na_entrega', '0');
Settings::set('schema_version', '9');
Installer::migrate();
$assert($estoque() === 4, 'migração devolve as cestas não entregues (fica só a 1 entregue)');
Installer::migrate(true);
$assert($estoque() === 4 && Settings::get('schema_version') === Installer::SCHEMA_VERSION, 'migração roda uma vez só');
$assert((int) Database::value('SELECT cestas_destinadas FROM escolas WHERE id = :id', [':id' => $antiga]) === 4, 'a meta da escola antiga continua 4');

echo "\n$passed passed, $failed failed\n";
exit($failed ? 1 : 0);
