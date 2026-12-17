<?php
/** Alimentos avulsos: pacotes + kg, peso estimado dos lotes e pontuação opcional por kg.
 *  Uso: php tests/alimentos_kg.php */
if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDERR, "pdo_sqlite is required to run these tests.\n");
    exit(2);
}

$testDirectory = sys_get_temp_dir() . '/natsol-alimentos-' . bin2hex(random_bytes(8));
mkdir($testDirectory, 0700);
$databasePath = $testDirectory . '/alimentos.sqlite';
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
/** Troca o usuário logado (limpa o cache estático do Auth). */
$login = static function (?int $id): void {
    foreach (['user', 'perms', 'turmas'] as $prop) (new ReflectionProperty(Auth::class, $prop))->setValue(null, null);
    if ($id) $_SESSION['uid'] = $id; else unset($_SESSION['uid']);
};

$admin = Installer::createAdmin('Diretor', 'dir@teste.local', 'segredo123');
$login($admin);
$turma = Database::insert('turmas', ['nome' => '1º Ano A', 'serie' => '1º ano', 'ativo' => 1, 'criado_em' => now()]);
$assert(isset(Produto::categorias()['alimento']), 'categoria Alimentos avulsos disponível');
$regra = Database::one("SELECT * FROM pontuacao_regras WHERE tipo = 'doacao_kg'");
$assert($regra && (int) $regra['ativo'] === 0, 'regra de pontos por kg existe e vem desligada');

$lote = Database::insert('lotes_produtos', ['codigo' => 'LT-ALI-0001', 'turma_id' => $turma, 'categoria' => 'alimento', 'criado_em' => now()]);
$arroz = Database::insert('produtos', ['lote_id' => $lote, 'turma_id' => $turma, 'categoria' => 'alimento', 'descricao' => 'Arroz', 'quantidade' => 10, 'quantidade_inicial' => 10, 'peso_kg' => '10.00', 'criado_em' => now(), 'atualizado_em' => now()]);
Database::insert('produtos', ['lote_id' => $lote, 'turma_id' => $turma, 'categoria' => 'alimento', 'descricao' => 'Feijão', 'quantidade' => 5, 'quantidade_inicial' => 5, 'peso_kg' => '5.00', 'criado_em' => now(), 'atualizado_em' => now()]);
$assert(Produto::kgSaldo(Produto::find($arroz)) === 10.0, 'saldo do arroz: 10 kg');
Database::run('UPDATE produtos SET quantidade = 4 WHERE id = :id', [':id' => $arroz]);
$assert(Produto::kgSaldo(Produto::find($arroz)) === 4.0, 'após sair 6 pacotes, o saldo é 4 kg (proporcional)');

$pend = array_values(array_filter(Lote::pendentes($turma), fn($p) => $p['categoria'] === 'alimento'))[0] ?? null;
$assert($pend && $pend['a_contabilizar'] === 9 && abs($pend['kg_estimado'] - 9.0) < 0.01, 'lote pendente: 9 pacotes com 9 kg estimados');
Lote::contabilizar($turma);
$kgLote = (float) Database::value("SELECT SUM(peso_kg) FROM lotes_estoque WHERE categoria = 'alimento'");
$assert(abs($kgLote - 9.0) < 0.01, 'gerar todos os lotes preenche o peso (9 kg)');

/* Pontuação: desligada não conta; os pacotes não entram no total de itens */
$pts = fn() => array_column(Pontuacao::ranking(), null, 'turma_id')[$turma];
$r = $pts();
$assert($r['pontos'] == 0 && $r['itens'] === 0, 'regra desligada: alimentos não dão pontos nem contam como itens');
Database::run("UPDATE pontuacao_regras SET ativo = 1, pontos = 2 WHERE tipo = 'doacao_kg'");
$assert($pts()['pontos'] == 30.0, 'regra ligada (2 pontos/kg): 15 kg doados = 30 pontos');

/* Instalação antiga: a migração cria a regra uma vez só, desligada */
Database::run("DELETE FROM pontuacao_regras WHERE tipo = 'doacao_kg'");
Settings::set('schema_version', '10');
Installer::migrate();
Installer::migrate(true);
$assert((int) Database::value("SELECT COUNT(*) FROM pontuacao_regras WHERE tipo = 'doacao_kg' AND ativo = 0") === 1, 'migração cria a regra por kg uma única vez, desligada');

echo "\n$passed passed, $failed failed\n";
exit($failed ? 1 : 0);
