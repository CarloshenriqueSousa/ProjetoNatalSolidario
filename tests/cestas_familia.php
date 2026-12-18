<?php
/** Famílias com mais de uma cesta: estoque, limite da escola e totais contam as cestas, não as famílias.
 *  Uso: php tests/cestas_familia.php */
if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDERR, "pdo_sqlite is required to run these tests.\n");
    exit(2);
}

$testDirectory = sys_get_temp_dir() . '/natsol-cestas-' . bin2hex(random_bytes(8));
mkdir($testDirectory, 0700);
$databasePath = $testDirectory . '/cestas.sqlite';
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
$throws = static function (callable $fn): ?string {
    try { Database::transaction($fn); return null; } catch (RuntimeException $e) { return $e->getMessage(); }
};

$turma = Database::insert('turmas', ['nome' => 'Turma A', 'ativo' => 1, 'criado_em' => now()]);
$lote = Database::insert('lotes_produtos', ['codigo' => 'LT-CES-0001', 'turma_id' => $turma, 'categoria' => 'cesta', 'criado_em' => now()]);
Database::insert('produtos', [
    'lote_id' => $lote, 'turma_id' => $turma, 'categoria' => 'cesta', 'descricao' => 'Cesta básica',
    'quantidade_inicial' => 10, 'quantidade' => 10, 'validade' => date('Y-m-d', strtotime('+30 days')), 'criado_em' => now(),
]);
$escola = Database::insert('escolas', ['nome' => 'Escola X', 'cestas_destinadas' => 5, 'ativo' => 1, 'criado_em' => now()]);
$familia = static fn(string $nome, ?int $cestas = null): int => Database::insert('familias',
    ['escola_id' => $escola, 'responsavel_nome' => $nome, 'ativo' => 1, 'criado_em' => now()] + ($cestas ? ['cestas' => $cestas] : []));
$entregar = static fn(int $id, int $sim = 1) => Database::update('familias', $id, ['entregue' => $sim, 'entregue_em' => $sim ? now() : null]);
$dispo = static fn(): int => Produto::cestasDisponiveis();

$a = $familia('Família com padrão');
$b = $familia('Família com três', 3);
$assert((int) Database::value('SELECT cestas FROM familias WHERE id = :id', [':id' => $a]) === 1, 'família nova recebe 1 cesta por padrão');

Database::transaction(function () use ($entregar, $b) { $entregar($b); FamiliasController::sincronizarEntregas(); });
$assert($dispo() === 7, 'entregar a família de 3 cestas tira 3 do estoque');
$t = FamiliasController::totais();
$assert((int) $t['entregues'] === 1 && (int) $t['cestas_entregues'] === 3, 'totais: 1 família atendida, 3 cestas entregues');

Database::transaction(function () use ($entregar, $a) { $entregar($a); FamiliasController::sincronizarEntregas(); });
$assert($dispo() === 6, 'família de 1 cesta tira só 1');

Database::transaction(function () use ($b) { Database::update('familias', $b, ['cestas' => 4]); FamiliasController::sincronizarEntregas(); });
$assert($dispo() === 5, 'aumentar as cestas de uma família já atendida tira a diferença do estoque');

$msg = $throws(function () use ($b) { Database::update('familias', $b, ['cestas' => 5]); FamiliasController::sincronizarEntregas(); });
$assert($msg !== null && str_contains($msg, '6 cesta(s) marcada(s)'), 'não deixa a escola entregar mais cestas do que tem destinadas');
$assert($dispo() === 5 && (int) Database::value('SELECT cestas FROM familias WHERE id = :id', [':id' => $b]) === 4, 'a recusa desfaz tudo (estoque e cadastro)');

Database::transaction(function () use ($entregar, $b) { $entregar($b, 0); FamiliasController::sincronizarEntregas(); });
$assert($dispo() === 9, 'desmarcar a entrega devolve todas as cestas da família');

$c = $familia('Outra grande', 4);
$msg = $throws(function () use ($entregar, $c) { $entregar($c); FamiliasController::sincronizarEntregas(); });
$assert($msg === null && $dispo() === 5, 'família de 4 cestas entregue dentro do limite da escola (1 + 4 = 5)');

echo "\n$passed passed, $failed failed\n";
exit($failed ? 1 : 0);
