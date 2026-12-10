<?php
/** Testes das correções de estoque, relatório de rifas e divisão financeira. Uso: php tests/correcoes.php */
if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDERR, "pdo_sqlite is required to run these tests.\n");
    exit(2);
}

$testDirectory = sys_get_temp_dir() . '/natsol-correcoes-' . bin2hex(random_bytes(8));
mkdir($testDirectory, 0700);
$databasePath = $testDirectory . '/correcoes.sqlite';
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

/* ---- Estoque: entradas e saídas ---- */
$turmaA = Database::insert('turmas', ['nome' => 'Turma A', 'ativo' => 1, 'criado_em' => now()]);
$turmaB = Database::insert('turmas', ['nome' => 'Turma B', 'ativo' => 1, 'criado_em' => now()]);
$lote = Database::insert('lotes_produtos', ['codigo' => 'LT-BRI-0001', 'turma_id' => $turmaA, 'categoria' => 'brinquedo', 'criado_em' => now()]);
$pid = Database::insert('produtos', [
    'lote_id' => $lote, 'turma_id' => $turmaA, 'categoria' => 'brinquedo', 'descricao' => 'Bola',
    'quantidade_inicial' => 10, 'quantidade' => 10, 'criado_em' => now(),
]);

Produto::movimentar($pid, 'entrada', 5, 'Doação extra');
$p = $produto($pid);
$assert((int) $p['quantidade'] === 15 && (int) $p['quantidade_inicial'] === 15, 'entrada manual soma ao saldo e ao total recebido');

Produto::movimentar($pid, 'saida', 4, 'Kit');
$p = $produto($pid);
$assert((int) $p['quantidade'] === 11 && (int) $p['quantidade_inicial'] === 15, 'saída reduz só o saldo');

$erro = null;
try { Produto::movimentar($pid, 'saida', 12, 'Excesso'); } catch (RuntimeException $e) { $erro = $e->getMessage(); }
$assert($erro === 'Saldo insuficiente. Disponível: 11.' && (int) $produto($pid)['quantidade'] === 11, 'saída maior que o saldo é recusada sem alterar o estoque');

$escola = Database::insert('escolas', ['nome' => 'Escola X', 'cestas_destinadas' => 0, 'criado_em' => now()]);
Produto::movimentar($pid, 'saida', 3, 'Para escola', $escola);
Produto::movimentar($pid, 'entrada', 3, 'Devolvida pela escola', $escola);
$p = $produto($pid);
$assert((int) $p['quantidade'] === 11 && (int) $p['quantidade_inicial'] === 15, 'devolução de escola repõe o saldo sem contar como nova doação');

/* ---- Relatório de rifas filtrado por turma ---- */
$lotesRifa = [[$turmaA, 100, 80, '400.00'], [$turmaB, 50, 50, '250.00']];
foreach ($lotesRifa as $i => [$turma, $qtd, $vendidas, $valor]) {
    Database::insert('lotes_rifas', [
        'codigo' => 'RF-T-' . $i, 'turma_id' => $turma, 'quantidade' => $qtd, 'valor_unitario' => '5.00', 'status' => 'finalizado',
        'qtd_vendida' => $vendidas, 'valor_esperado' => $valor, 'valor_entregue' => $valor, 'data_prestacao' => today(),
        'data_prevista' => today(), 'criado_em' => now(),
    ]);
}
$r = Relatorio::build('rifas', ['turma_id' => $turmaA]);
$assert($r['resumo'][0][1] === '100', 'resumo do relatório de rifas usa só a turma filtrada');
$assert(count($r['secoes'][0]['linhas']) === 1 && $r['secoes'][0]['linhas'][0][0] === 'Turma A', 'resumo por turma mostra só a turma filtrada');
$assert(count($r['secoes'][1]['linhas']) === 1, 'lista de lotes mostra só a turma filtrada');
$geral = Relatorio::build('rifas', []);
$assert($geral['resumo'][0][1] === '150' && count($geral['secoes'][0]['linhas']) === 2, 'relatório sem filtro continua com todas as turmas');

/* ---- Financeiro: divisão inclui turma inativa que tem valores ---- */
Database::insert('financeiro', ['tipo' => 'entrada', 'categoria' => 'rifas', 'descricao' => 'Rifas B', 'valor' => '100.00', 'data' => today(), 'turma_id' => $turmaB, 'criado_em' => now()]);
Database::update('turmas', $turmaB, ['ativo' => 0]);
Database::insert('turmas', ['nome' => 'Turma C inativa sem valores', 'ativo' => 0, 'criado_em' => now()]);
$divisao = array_column(Financeiro::divisaoPorTurma(), 'arrecadado', 'nome');
$assert(($divisao['Turma B'] ?? null) === '100.00', 'divisão por turma mostra turma inativa que ainda tem valores');
$assert(!isset($divisao['Turma C inativa sem valores']), 'divisão por turma esconde turma inativa sem valores');
$assert(Financeiro::repassePendenteTurmaCents($turmaB) > 0, 'turma inativa continua com saldo a receber de repasse');

printf("\n%d passed, %d failed\n", $passed, $failed);
exit($failed === 0 ? 0 : 1);
