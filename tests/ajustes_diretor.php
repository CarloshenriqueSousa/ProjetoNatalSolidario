<?php
/** Testes dos ajustes do diretor (AB#003): documentos, telefone, lotes, limite de cestas e financeiro configurável.
 *  Uso: php tests/ajustes_diretor.php */
if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDERR, "pdo_sqlite is required to run these tests.\n");
    exit(2);
}

$testDirectory = sys_get_temp_dir() . '/natsol-ajustes-' . bin2hex(random_bytes(8));
mkdir($testDirectory, 0700);
$databasePath = $testDirectory . '/ajustes.sqlite';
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

/* ---- CPF, CNPJ e telefone ---- */
$assert(normalize_document('529.982.247-25', 'cpf') === '529.982.247-25', 'aceita CPF válido');
$assert(normalize_document('52998224725', 'cpf') === '529.982.247-25', 'formata CPF digitado só com números');
$assert(normalize_document('529.982.247-24', 'cpf') === null, 'recusa CPF com dígito verificador errado');
$assert(normalize_document('111.111.111-11', 'cpf') === null, 'recusa CPF com dígitos repetidos');
$assert(normalize_document('11.222.333/0001-81', 'cnpj') === '11.222.333/0001-81', 'aceita CNPJ válido');
$assert(normalize_document('11222333000180', 'cnpj') === null, 'recusa CNPJ com dígito verificador errado');
$assert(normalize_document('52998224725', 'cnpj') === null, 'CPF não passa como CNPJ');
$assert(normalize_document('', 'cpf') === '', 'documento vazio é opcional');
$assert(normalize_phone('85999998888') === '(85) 99999-8888', 'formata celular com 11 dígitos');
$assert(normalize_phone('(85) 3333-4444') === '(85) 3333-4444', 'formata fixo com 10 dígitos');
$assert(normalize_phone('9999-8888') === null, 'recusa telefone sem DDD');

/* ---- Lotes contabilizados no fim da coleta ---- */
$turmaA = Database::insert('turmas', ['nome' => '1º Ano A', 'ativo' => 1, 'criado_em' => now()]);
$turmaB = Database::insert('turmas', ['nome' => '1º Ano B', 'ativo' => 1, 'criado_em' => now()]);
$produto = static function (int $turma, string $cat, int $qtd, ?string $validade = null): int {
    $lote = Database::insert('lotes_produtos', ['codigo' => 'LT-' . bin2hex(random_bytes(4)), 'turma_id' => $turma, 'categoria' => $cat, 'criado_em' => now()]);
    return Database::insert('produtos', [
        'lote_id' => $lote, 'turma_id' => $turma, 'categoria' => $cat, 'descricao' => ucfirst($cat),
        'quantidade_inicial' => $qtd, 'quantidade' => $qtd, 'validade' => $validade, 'criado_em' => now(),
    ]);
};
$produto($turmaA, 'cesta', 50, date('Y-m-d', strtotime('+90 days')));
$produto($turmaA, 'cesta', 5, date('Y-m-d', strtotime('-1 day'))); // vencida: não entra em lote
$produto($turmaA, 'roupa', 80);
$produto($turmaA, 'brinquedo', 50);
$produto($turmaB, 'roupa', 10);

[$lotes, $unidades] = Lote::contabilizar();
$assert($lotes === 4 && $unidades === 190, 'sem tamanho definido: um lote por turma e categoria (50 cestas, 80 roupas, 50 brinquedos, 10 roupas)');
[$lotes] = Lote::contabilizar();
$assert($lotes === 0, 'contabilizar de novo não duplica lotes');

$cestaA = Database::one("SELECT * FROM lotes_estoque WHERE turma_id = :t AND categoria = 'cesta'", [':t' => $turmaA]);
Lote::desfazer((int) $cestaA['id']);
Settings::set('lote_tamanho_cesta', '30');
[$lotes, $unidades] = Lote::contabilizar($turmaA);
$qtds = array_map('intval', array_column(Database::all("SELECT quantidade FROM lotes_estoque WHERE turma_id = :t AND categoria = 'cesta' ORDER BY id", [':t' => $turmaA]), 'quantidade'));
$assert($lotes === 2 && $qtds === [30, 20], 'com 30 por lote, 50 cestas viram lotes de 30 e 20');

$roupaB = Database::one("SELECT * FROM lotes_estoque WHERE turma_id = :t AND categoria = 'roupa'", [':t' => $turmaB]);
$assert($throws(fn() => Lote::entregar((int) $roupaB['id'], null, '')) !== null, 'entrega exige escola ou destino');
Lote::entregar((int) $roupaB['id'], null, 'Associação do bairro', 'Recebido pela presidente');
$entregue = Lote::find((int) $roupaB['id']);
$assert($entregue['status'] === 'entregue' && $entregue['destino'] === 'Associação do bairro', 'lote entregue guarda o destino');
$assert((int) Database::value("SELECT COALESCE(SUM(quantidade),0) FROM produtos WHERE turma_id = :t AND categoria = 'roupa'", [':t' => $turmaB]) === 0, 'entrega dá baixa no estoque da turma de origem');
$assert($throws(fn() => Lote::desfazer((int) $roupaB['id'])) !== null, 'lote entregue não pode ser desfeito');
$assert(Lote::totais($turmaB)['entregue'] === ['lotes' => 1, 'unidades' => 10], 'totais separam lotes entregues');

/* ---- Limite de cestas e kits opcionais ---- */
Settings::set('cestas_maximo', '60');
$assert(EstoqueController::excedeMaximoCestas(5) === null, 'aceita cestas dentro do limite (55 + 5 = 60)');
$assert(EstoqueController::excedeMaximoCestas(6) !== null, 'recusa cestas acima do limite definido pelo diretor');
Settings::set('cestas_maximo', '500000');
$assert(EstoqueController::excedeMaximoCestas(200000) !== null, 'limite nunca passa de 100.000 cestas');
$assert(!isset(Produto::categorias()['kit']), 'kits ficam desligados por padrão');
Settings::set('kits_habilitado', '1');
$assert(isset(Produto::categorias()['kit']), 'diretor pode habilitar kits nas configurações');

/* ---- Financeiro: categorias personalizadas e divisão configurável ---- */
$assert(isset(Financeiro::categorias()['entrada']['doacao']), 'sem personalização usa as categorias padrão');
Settings::set('fin_categorias', json_encode(['entrada' => ['cantina' => 'Cantina'], 'saida' => ['lanches' => 'Lanches']]));
$cats = Financeiro::categorias();
$assert(isset($cats['entrada']['cantina'], $cats['entrada']['rifas'], $cats['entrada']['patrocinio'], $cats['saida']['repasse']), 'categorias do diretor mantêm as do sistema');
$assert(!isset($cats['entrada']['doacao']), 'categoria removida pelo diretor some da lista');
$assert(Financeiro::catLabel('doacao') === 'Doação em dinheiro', 'lançamento antigo mantém o rótulo padrão');

$lanc = static fn(string $cat, string $valor, ?int $turma) => Database::insert('financeiro', [
    'tipo' => 'entrada', 'categoria' => $cat, 'descricao' => $cat, 'valor' => $valor, 'data' => today(), 'turma_id' => $turma, 'criado_em' => now(),
]);
Settings::set('perc_turma', '30');
Settings::set('perc_escola', '70');
$lanc('rifas', '100.00', $turmaA);
$lanc('cantina', '50.00', $turmaA);
$r = Financeiro::resumo();
$assert($r['parte_turmas'] === '30.00' && $r['parte_escola'] === '120.00', 'padrão: só rifas são divididas');
Settings::set('divisao_categorias', json_encode(['rifas', 'cantina']));
$r = Financeiro::resumo();
$assert($r['parte_turmas'] === '45.00' && $r['parte_escola'] === '105.00', 'diretor inclui a cantina na divisão');
$assert(Financeiro::repassePendenteTurmaCents($turmaA) === 4500, 'repasse pendente segue as categorias da divisão');
Settings::set('divisao_categorias', json_encode(['inexistente']));
$assert(Financeiro::resumo()['parte_turmas'] === '0.00' && Financeiro::divisaoPorTurma() !== [], 'sem categoria válida nada é dividido');

/* ---- Ranking: só pontuação e quantidade vendida ---- */
$assert(array_keys(PontuacaoController::ORDENS) === ['pontos', 'vendidas'], 'ranking ordena só por pontos ou vendas');

echo "\n$passed passed, $failed failed\n";
exit($failed ? 1 : 0);
