<?php
/** Rifas: segunda prestação de contas soma o "valor trazido agora" ao já recebido e nunca deixa o dinheiro sumir.
 *  Uso: php tests/rifas_prestacao.php */
if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDERR, "pdo_sqlite is required to run these tests.\n");
    exit(2);
}

$testDirectory = sys_get_temp_dir() . '/natsol-rifas2-' . bin2hex(random_bytes(8));
mkdir($testDirectory, 0700);
$databasePath = $testDirectory . '/rifas.sqlite';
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
$_SESSION['uid'] = Installer::createAdmin('Diretor', 'dir@teste.local', 'segredo123');
Settings::set('rifa_segunda_prestacao', '1');

$turma = Database::insert('turmas', ['nome' => '3º A', 'ativo' => 1, 'criado_em' => now()]);
$novoLote = static fn() => Rifa::find(Database::insert('lotes_rifas', [
    'codigo' => Rifa::nextCodigo(), 'turma_id' => $turma, 'quantidade' => 10, 'valor_unitario' => '5.00',
    'data_entrega' => date('Y-m-d', strtotime('-10 days')), 'data_prevista' => today(), 'status' => 'com_turma', 'criado_em' => now(),
]));
$primeira = static fn(int $v, string $valor, int $dev = 0) => ['qtd_vendida' => (string) $v, 'qtd_devolvida' => (string) $dev, 'qtd_perdida' => '0', 'valor_entregue' => $valor, 'prestacao_responsavel' => 'Líder'];
$segunda = static fn(int $v, string $agora, int $dev = 0) => ['qtd_vendida' => (string) $v, 'qtd_devolvida' => (string) $dev, 'qtd_perdida' => '0', 'valor_agora' => $agora, 'prestacao_responsavel' => 'Líder'];
$noFinanceiro = static fn(int $id): int => Financeiro::toCents((string) Database::value('SELECT COALESCE(SUM(valor),0) FROM financeiro WHERE lote_rifa_id = :l', [':l' => $id]));

/* ---- O caso que fazia o dinheiro sumir ---- */
$l = $novoLote();
Database::transaction(fn() => Rifa::registrarAcerto($l, $primeira(10, '40,00')));
Database::run('UPDATE lotes_rifas SET data_prestacao = :d WHERE id = :id', [':d' => date('Y-m-d', strtotime('-3 days')), ':id' => $l['id']]);
Database::run('UPDATE financeiro SET data = :d WHERE lote_rifa_id = :id', [':d' => date('Y-m-d', strtotime('-3 days')), ':id' => $l['id']]);
$l = Rifa::find((int) $l['id']);
$assert($l['status'] === 'pendente' && Rifa::faltaCents($l) === 1000, 'primeira prestação: R$ 40 de R$ 50, faltam R$ 10');
$assert(Rifa::validarAcerto($l, $segunda(10, '10,00')) === [], 'segunda prestação aceita "trouxe agora R$ 10"');
[$st] = Database::transaction(fn() => Rifa::registrarAcerto($l, $segunda(10, '10,00')));
$l = Rifa::find((int) $l['id']);
$assert($st === 'encerrado' && Financeiro::toCents($l['valor_entregue']) === 5000, 'o valor trazido agora é somado: total R$ 50 e lote encerrado');
$assert($noFinanceiro((int) $l['id']) === 5000, 'financeiro do lote soma R$ 50 (nada sumiu)');
$rec = Rifa::recebimentos((int) $l['id']);
$assert(count($rec) === 2 && Financeiro::toCents($rec[0]['valor']) === 4000 && $rec[0]['data'] === date('Y-m-d', strtotime('-3 days'))
    && Financeiro::toCents($rec[1]['valor']) === 1000 && $rec[1]['data'] === today() && str_contains($rec[1]['descricao'], 'Segunda prestação'),
    'recebimentos: R$ 40 na data da 1ª prestação e R$ 10 com a data de hoje, em lançamentos separados');
$assert($l['data_prestacao'] === date('Y-m-d', strtotime('-3 days')), 'a data da primeira prestação (usada no prazo/pontuação) não muda');

/* ---- Proteções ---- */
$l = $novoLote();
Database::transaction(fn() => Rifa::registrarAcerto($l, $primeira(10, '40,00')));
$l = Rifa::find((int) $l['id']);
$erros = Rifa::validarAcerto($l, $primeira(10, '10,00'));
$assert($erros && str_contains($erros[0], 'menor que o já recebido'), 'pelo total: recusa um total menor que o já recebido');
$assert(Rifa::validarAcerto($l, $segunda(10, '-5')) !== [] && Rifa::validarAcerto($l, $segunda(10, 'abc')) !== [], 'recusa valor trazido negativo ou inválido');
$assert(Rifa::validarAcerto($l, $segunda(10, '')) === [] && Rifa::totalRecebidoCents($l, $segunda(10, '')) === 4000, 'valor trazido em branco vale 0 (só corrige quantidades)');

/* ---- Segunda prestação só com quantidades + pagamento depois ---- */
$l = $novoLote();
Database::transaction(fn() => Rifa::registrarAcerto($l, $primeira(6, '30,00')));          // 4 sem destino, dinheiro certo
$l = Rifa::find((int) $l['id']);
$assert($l['status'] === 'pendente' && Rifa::faltaCents($l) === 0, 'rifas sem destino deixam pendência (segunda prestação ligada), sem dinheiro faltando');
[$st] = Database::transaction(fn() => Rifa::registrarAcerto($l, $segunda(8, '0', 2)));   // depois: vendeu mais 2, devolveu 2
$l = Rifa::find((int) $l['id']);
$assert($st === 'pendente' && Rifa::faltaCents($l) === 1000 && Financeiro::toCents($l['valor_entregue']) === 3000, 'vendeu mais 2 sem trazer o dinheiro: faltam R$ 10 e o recebido continua R$ 30');
$assert(Rifa::registrarPagamento((int) $l['id'], 1000, today()) === 'encerrado' && $noFinanceiro((int) $l['id']) === 4000, 'o pagamento da pendência quita e o financeiro fecha em R$ 40');

echo "\n$passed passed, $failed failed\n";
exit($failed ? 1 : 0);
