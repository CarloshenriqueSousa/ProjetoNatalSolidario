<?php
/** Testes de Kits e Cestas + cestas por escola. Uso: php tests/estoque_familias.php */
if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDERR, "pdo_sqlite is required to run these tests.\n");
    exit(2);
}

$testDirectory = sys_get_temp_dir() . '/natsol-estoque-' . bin2hex(random_bytes(8));
mkdir($testDirectory, 0700);
$databasePath = $testDirectory . '/estoque.sqlite';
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
    try { $fn(); return null; } catch (RuntimeException $e) { return $e->getMessage(); }
};
$saldo = static fn(int $id): int => (int) Database::value('SELECT quantidade FROM produtos WHERE id = :id', [':id' => $id]);
$day = static fn(int $offset): string => date('Y-m-d', strtotime("$offset days"));

$turma = Database::insert('turmas', ['nome' => 'Turma A', 'ativo' => 1, 'criado_em' => now()]);
$lote = Database::insert('lotes_produtos', ['codigo' => 'LT-CES-0001', 'turma_id' => $turma, 'categoria' => 'cesta', 'criado_em' => now()]);
$cesta = static function (int $qtd, ?string $validade) use ($lote, $turma): int {
    return Database::insert('produtos', [
        'lote_id' => $lote, 'turma_id' => $turma, 'categoria' => 'cesta', 'descricao' => 'Cesta básica',
        'quantidade_inicial' => $qtd, 'quantidade' => $qtd, 'validade' => $validade, 'criado_em' => now(),
    ]);
};

/* ---- Schema: colunas usadas pelo cadastro de roupas/brinquedos existem ---- */
$roupa = Database::insert('produtos', [
    'lote_id' => $lote, 'turma_id' => $turma, 'categoria' => 'roupa', 'descricao' => Produto::descricaoRoupa('feminina', 'crianca', 'nova'),
    'genero' => 'feminina', 'faixa_etaria' => 'crianca', 'estado' => 'nova', 'quantidade_inicial' => 2, 'quantidade' => 2, 'criado_em' => now(),
]);
$assert($roupa > 0, 'grava roupa com gênero, faixa etária e estado');
$assert(Produto::detalhe(Produto::find($roupa)) === 'Feminina · Criança · Nova', 'detalhe da roupa usa os rótulos');

/* ---- Validação do formulário: erros viram mensagens, não exceções (antes: HTTP 500) ---- */
$item = new ReflectionMethod(EstoqueController::class, 'item');
$ctl = new EstoqueController();
$validar = static function (array $it, string $cat, bool $aceitar = false) use ($item, $ctl): array {
    $errors = [];
    $row = $item->invokeArgs($ctl, [$it, $cat, 1, $aceitar, &$errors]);
    return [$row, $errors];
};
[$row, $err] = $validar(['quantidade' => '', 'descricao' => ''], 'cesta');
$assert($row === null && $err === [], 'ignora linha de cesta em branco');
[, $err] = $validar(['quantidade' => 3, 'genero' => 'x', 'faixa_etaria' => 'y', 'estado' => 'z'], 'roupa');
$assert(count($err) === 3, 'roupa com opções inválidas gera 3 mensagens de erro');
[, $err] = $validar(['quantidade' => 3, 'validade' => '2026-02-30'], 'cesta');
$assert($err === ['Item 1: informe a data de validade da cesta.'], 'rejeita validade impossível da cesta');
[, $err] = $validar(['quantidade' => 3, 'validade' => $day(-1)], 'cesta');
$assert(count($err) === 1 && str_contains($err[0], 'vencida'), 'rejeita cesta vencida');
Settings::set('validade_minima_dias', '30');
[, $err] = $validar(['quantidade' => 3, 'validade' => $day(5)], 'cesta');
$assert(count($err) === 1 && str_contains($err[0], '30 dias'), 'validade mínima vem das Configurações');
[$row, $err] = $validar(['quantidade' => 3, 'validade' => $day(5)], 'cesta', true);
$assert($err === [] && $row['descricao'] === 'Cesta básica', 'aceita validade curta quando confirmado e preenche descrição padrão');
[, $err] = $validar(['quantidade' => -2, 'descricao' => 'Bola', 'genero' => 'masculino', 'faixa_etaria' => '5+', 'estado' => 'novo'], 'brinquedo');
$assert($err === ['Item 1: a quantidade deve ser maior que zero.'], 'rejeita quantidade negativa');

/* ---- Destinação de cestas às escolas ---- */
$vencida = $cesta(10, $day(-1));
$tarde = $cesta(5, $day(60));
$cedo = $cesta(4, $day(20));
$assert(Produto::cestasDisponiveis() === 9, 'conta só cestas dentro da validade como disponíveis');

$escola = Database::insert('escolas', ['nome' => 'Escola X', 'cestas_destinadas' => 6, 'criado_em' => now()]);
Database::transaction(fn() => Produto::destinarCestas($escola, 'Escola X', 6));
$assert($saldo($cedo) === 0 && $saldo($tarde) === 3 && $saldo($vencida) === 10, 'baixa primeiro a validade mais próxima e nunca a vencida');

$msg = $throws(fn() => Database::transaction(fn() => Produto::destinarCestas($escola, 'Escola X', 4)));
$assert($msg !== null && str_contains($msg, 'Estoque insuficiente'), 'recusa destinar mais cestas do que há em estoque');
$assert($saldo($tarde) === 3, 'falha não altera o estoque');

Database::transaction(fn() => Produto::destinarCestas($escola, 'Escola X', -4));
$assert($saldo($tarde) === 5 && $saldo($cedo) === 2, 'reduzir a escola devolve primeiro as últimas baixas');
$liquido = (int) Database::value("SELECT SUM(CASE WHEN tipo = 'saida' THEN quantidade ELSE -quantidade END) FROM movimentacoes_estoque WHERE escola_id = :e", [':e' => $escola]);
$assert($liquido === 2, 'movimentações da escola somam as cestas ainda destinadas');

/* ---- Migração de instalações antigas ---- */
Database::pdo()->exec('DROP TABLE familias');
Database::pdo()->exec("CREATE TABLE familias (id INTEGER PRIMARY KEY AUTOINCREMENT, escola_id INT, responsavel_nome VARCHAR(160) NOT NULL,
    responsavel_documento VARCHAR(40), telefone VARCHAR(40), endereco VARCHAR(255), status VARCHAR(20) NOT NULL DEFAULT 'cadastrada',
    observacoes TEXT, usuario_id INT, criado_em DATETIME NOT NULL, atualizado_em DATETIME)");
Database::insert('familias', ['escola_id' => $escola, 'responsavel_nome' => 'Antiga entregue', 'status' => 'entregue', 'criado_em' => now(), 'atualizado_em' => '2026-12-01 10:00:00']);
Database::insert('familias', ['escola_id' => $escola, 'responsavel_nome' => 'Antiga pendente', 'status' => 'cesta_separada', 'criado_em' => now()]);
Settings::set('schema_version', '1'); // instalação antiga: versão do banco anterior à atual
Installer::migrate();
$rows = Database::all('SELECT responsavel_nome, entregue, compareceu, entregue_em FROM familias ORDER BY id');
$assert((int) $rows[0]['entregue'] === 1 && $rows[0]['entregue_em'] === '2026-12-01 10:00:00', 'migração marca como entregue quem já tinha recebido');
$assert((int) $rows[1]['entregue'] === 0, 'migração mantém pendentes como não entregues');
Installer::migrate();
$assert((int) Database::value('SELECT SUM(entregue) FROM familias') === 1, 'migração é idempotente');

$assert(valid_date('2028-02-29') && !valid_date('2027-02-29') && !valid_date('29/02/2028'), 'valid_date confere calendário e formato');

/* ---- Kits de higiene: descrição opcional, como a cesta ---- */
$errosKit = [];
$rowKit = $item->invokeArgs($ctl, [['quantidade' => '4', 'descricao' => ''], 'kit', 1, false, &$errosKit]);
$assert(!$errosKit && $rowKit['descricao'] === 'Kit de higiene', 'kit sem descrição é registrado como "Kit de higiene"');

/* ---- Contabilização direta: quantidade escolhida, peso opcional, o resto fica fora do lote ---- */
$kitLote = Database::insert('lotes_produtos', ['codigo' => 'LT-KIT-0001', 'turma_id' => $turma, 'categoria' => 'kit', 'criado_em' => now()]);
Database::insert('produtos', ['lote_id' => $kitLote, 'turma_id' => $turma, 'categoria' => 'kit', 'descricao' => 'Kit de higiene', 'quantidade_inicial' => 10, 'quantidade' => 10, 'criado_em' => now()]);
$codigoKit = Lote::contabilizarUm($turma, 'kit', 7, '3.50');
$lk = Database::one('SELECT * FROM lotes_estoque WHERE codigo = :c', [':c' => $codigoKit]);
$foraKit = array_values(array_filter(Lote::pendentes($turma), fn($p) => $p['categoria'] === 'kit'));
$assert((int) $lk['quantidade'] === 7 && (float) $lk['peso_kg'] === 3.5, 'gera o lote com a quantidade e o peso em kg informados');
$assert(count($foraKit) === 1 && $foraKit[0]['a_contabilizar'] === 3, 'as unidades que não entraram no lote ficam fora dele');
$erroKit = null;
try { Lote::contabilizarUm($turma, 'kit', 4, null); } catch (RuntimeException $e) { $erroKit = $e->getMessage(); }
$assert($erroKit !== null, 'recusa lote maior que o saldo fora de lote');

printf("\n%d passed, %d failed\n", $passed, $failed);
exit($failed === 0 ? 0 : 1);
