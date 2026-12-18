<?php
/** Famílias: filtro por pessoa (só responsáveis ou só crianças), por sexo e por faixa de idade.
 *  Uso: php tests/filtro_pessoas.php */
if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDERR, "pdo_sqlite is required to run these tests.\n");
    exit(2);
}

$testDirectory = sys_get_temp_dir() . '/natsol-pessoas-' . bin2hex(random_bytes(8));
mkdir($testDirectory, 0700);
$databasePath = $testDirectory . '/pessoas.sqlite';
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
/** Lê os filtros como se viessem da URL. */
$filtro = static function (array $get): array {
    $_GET = $get;
    return ['comunidade_id' => 0, 'escola_id' => 0, 'situacao' => '', 'q' => ''] + FamiliasController::filtroPessoas();
};
$nomes = static fn(array $f): array => array_column(FamiliasController::listaPessoas($f), 'nome');

$escola = Database::insert('escolas', ['nome' => 'EM Teste', 'cestas_destinadas' => 2, 'ativo' => 1, 'criado_em' => now()]);
$familia = static function (string $resp, array $membros) use ($escola): int {
    $id = Database::insert('familias', ['escola_id' => $escola, 'responsavel_nome' => $resp, 'ativo' => 1, 'criado_em' => now()]);
    foreach ($membros as [$nome, $par, $sexo, $idade, $dep]) {
        Database::insert('familia_integrantes', ['familia_id' => $id, 'nome' => $nome, 'parentesco' => $par, 'sexo' => $sexo, 'idade' => $idade, 'dependente' => $dep]);
    }
    return $id;
};
$familia('Maria Silva', [['Maria Silva', 'Responsável', 'F', 38, 0], ['Pedro Silva', 'Filho', 'M', 7, 1], ['Lia Silva', 'Filha', 'F', 3, 1], ['Rosa Silva', 'Avó', 'F', 70, 1]]);
$familia('João Souza', [['João Souza', 'Responsável', 'M', 45, 0], ['Caio Souza', 'Enteado', 'M', 15, 1], ['Ana Souza', 'Filha', 'F', null, 1]]);

$f = $filtro([]);
$assert($f['mostrar'] === 'familias', 'sem filtro de pessoa a lista continua sendo de famílias');
$assert(count($nomes($filtro(['mostrar' => 'pessoas']))) === 7, 'todas as pessoas: 7 integrantes');
$assert($nomes($filtro(['mostrar' => 'responsaveis'])) === ['João Souza', 'Maria Silva'], 'só responsáveis');
$assert(count($nomes($filtro(['mostrar' => 'criancas']))) === 4 && !in_array('Rosa Silva', $nomes($filtro(['mostrar' => 'criancas'])), true), 'só crianças: filhos e enteados, sem a avó');
$assert($nomes($filtro(['mostrar' => 'criancas', 'sexo' => 'F'])) === ['Ana Souza', 'Lia Silva'], 'crianças do sexo feminino');
$assert($nomes($filtro(['mostrar' => 'criancas', 'idade_min' => '5', 'idade_max' => '12'])) === ['Pedro Silva'], 'crianças de 5 a 12 anos');
$assert($nomes($filtro(['mostrar' => 'pessoas', 'idade_min' => '60'])) === ['Rosa Silva'], 'só idade mínima: a partir de 60');
$assert($nomes($filtro(['mostrar' => 'pessoas', 'idade_max' => '3'])) === ['Lia Silva'], 'só idade máxima: até 3 anos');
$inv = $filtro(['mostrar' => 'pessoas', 'idade_min' => '12', 'idade_max' => '5']);
$assert($inv['idade_min'] === 5 && $inv['idade_max'] === 12 && $nomes($inv) === ['Pedro Silva'], 'idades invertidas são trocadas');
$assert($filtro(['sexo' => 'M'])['mostrar'] === 'pessoas', 'escolher sexo com "famílias" passa a listar pessoas');
$assert($filtro(['mostrar' => 'x', 'sexo' => 'Z', 'idade_min' => '-1', 'idade_max' => 'abc'])['mostrar'] === 'familias', 'valores inválidos são ignorados');
$assert($nomes($filtro(['mostrar' => 'responsaveis', 'sexo' => 'M', 'idade_min' => '40', 'idade_max' => '50'])) === ['João Souza'], 'filtros combinados');

/* ---- Peças de identificação (pulseiras/fichas): responsável e filhos ---- */
$fams = Database::all('SELECT f.*, e.nome AS escola_nome, NULL AS ilha_numero, NULL AS ilha_cor FROM familias f LEFT JOIN escolas e ON e.id = f.escola_id ORDER BY f.id');
$pecas = FamiliasController::pecas($fams, 'resp_filhos', '#35874a');
$assert(array_column($pecas, 'nome') === ['Maria Silva', 'Pedro Silva', 'Lia Silva', 'João Souza', 'Caio Souza', 'Ana Souza'], 'padrão: responsável primeiro e depois os filhos/enteados, sem a avó');
$assert($pecas[1]['papel'] === 'Filho' && $pecas[1]['idade'] === 7 && $pecas[1]['familia'] === 'Maria Silva' && $pecas[1]['escola'] === 'EM Teste', 'peça do filho traz papel, idade, família e escola');
$assert(count(FamiliasController::pecas($fams, 'responsaveis', '#35874a')) === 2 && count(FamiliasController::pecas($fams, 'todos', '#35874a')) === 7, 'só responsáveis (2) ou todos os integrantes (7)');
$assert(FamiliasController::papel('Filho(a)', 'F') === 'Filha' && FamiliasController::papel('Enteado(a)', 'M') === 'Enteado' && FamiliasController::papel('', null) === 'Integrante', '"Filho(a)" vira Filho ou Filha conforme o sexo');
$semInt = Database::insert('familias', ['escola_id' => $escola, 'responsavel_nome' => 'Sem Integrantes', 'ativo' => 1, 'criado_em' => now()]);
$p = FamiliasController::pecas([Database::one('SELECT f.*, NULL AS ilha_numero FROM familias f WHERE id = :id', [':id' => $semInt])], 'resp_filhos', '#123456');
$assert(count($p) === 1 && $p[0]['nome'] === 'Sem Integrantes' && $p[0]['papel'] === 'Responsável' && $p[0]['cor'] === '#123456', 'família sem integrantes ainda ganha a peça do responsável');

/* ---- Cor da pulseira pela ilha ---- */
$assert(TurmasController::corIlha(1, null) === '#d62828' && TurmasController::corIlha(2, '') === '#1d4ed8' && TurmasController::corIlha(11, null) === '#d62828', 'sem cor escolhida, cada número de ilha tem uma cor automática (e elas se repetem depois da 10ª)');
$assert(TurmasController::corIlha(1, '#00ff00') === '#00ff00' && TurmasController::corIlha(null, '#123abc') === '#123abc', 'a cor escolhida em Turmas vale por cima da automática');
$assert(TurmasController::corIlha(null, null) === null && TurmasController::corIlha(0, 'xyz') === null, 'sem ilha e sem cor: nenhuma cor (a peça usa a do site)');
$fam3 = Database::one('SELECT f.*, NULL AS escola_nome, 3 AS ilha_numero, 7 AS ilha_seq, NULL AS ilha_cor FROM familias f ORDER BY f.id LIMIT 1');
$assert(FamiliasController::pecas([$fam3], 'responsaveis', '#35874a')[0]['cor'] === '#ea580c', 'pulseira de família da Ilha 3 sem cor escolhida sai laranja (cor automática)');

echo "\n$passed passed, $failed failed\n";
exit($failed ? 1 : 0);
