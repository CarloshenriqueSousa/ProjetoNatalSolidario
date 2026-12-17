<?php
/** Responsável de Coleta registra doações do próprio 3º ano e das turmas vinculadas; os pontos vão para a sala que doou.
 *  Uso: php tests/coleta_turmas.php */
if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDERR, "pdo_sqlite is required to run these tests.\n");
    exit(2);
}

$testDirectory = sys_get_temp_dir() . '/natsol-coleta-' . bin2hex(random_bytes(8));
mkdir($testDirectory, 0700);
$databasePath = $testDirectory . '/coleta.sqlite';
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
$t3a = Database::insert('turmas', ['nome' => '3º Ano Infor', 'serie' => '3º ano', 'ativo' => 1, 'criado_em' => now()]);
$t1a = Database::insert('turmas', ['nome' => '1º Ano Infor', 'serie' => '1º ano', 'vinculada_a' => $t3a, 'ativo' => 1, 'criado_em' => now()]);
$t2a = Database::insert('turmas', ['nome' => '2º Ano Infor', 'serie' => '2º ano', 'vinculada_a' => $t3a, 'ativo' => 1, 'criado_em' => now()]);
$t3b = Database::insert('turmas', ['nome' => '3º Ano Adm', 'serie' => '3º ano', 'ativo' => 1, 'criado_em' => now()]);
$t1b = Database::insert('turmas', ['nome' => '1º Ano Adm', 'serie' => '1º ano', 'vinculada_a' => $t3b, 'ativo' => 1, 'criado_em' => now()]);
$usuario = static fn(string $email, string $perfil, int $turma) => Database::insert('usuarios', [
    'nome' => $email, 'email' => $email, 'senha_hash' => password_hash('segredo123', PASSWORD_DEFAULT), 'perfil' => $perfil,
    'turma_id' => $turma, 'ativo' => 1, 'criado_em' => now(),
]);
$coleta = $usuario('coleta.infor@teste.local', 'coleta', $t3a);
$coletaSo = $usuario('coleta.semvinc@teste.local', 'coleta', Database::insert('turmas', ['nome' => '3º Ano Sem', 'serie' => '3º ano', 'ativo' => 1, 'criado_em' => now()]));
$leitura = $usuario('turma.1a@teste.local', 'turma', $t1a);

$login($coleta);
$minhas = Auth::turmas();
sort($minhas);
$esperadas = [$t3a, $t1a, $t2a];
sort($esperadas);
$assert($minhas === $esperadas, 'coleta do 3º Infor vê o próprio 3º ano e as turmas vinculadas a ele');
$assert(!Auth::podeVerTurma($t3b) && !Auth::podeVerTurma($t1b), 'coleta não vê o 3º Adm nem as turmas vinculadas a ele');
$assert(Auth::variasTurmas(), 'coleta com turmas vinculadas escolhe a turma ao registrar');

$login($coletaSo);
$assert(!Auth::variasTurmas() && count(Auth::turmas()) === 1, 'coleta sem turmas vinculadas continua com a turma fixa');

$login($leitura);
$assert(Auth::turmas() === [$t1a] && !Auth::variasTurmas(), 'perfil Turma (leitura) continua só com a própria sala');

/* Pontos: a doação registrada pela coleta do 3º ano para o 1º ano conta para o 1º ano */
$login($coleta);
$lote = Database::insert('lotes_produtos', ['codigo' => 'LT-BRI-0001', 'turma_id' => $t1a, 'categoria' => 'brinquedo', 'usuario_id' => $coleta, 'criado_em' => now()]);
Database::insert('produtos', ['lote_id' => $lote, 'turma_id' => $t1a, 'categoria' => 'brinquedo', 'descricao' => 'Bola', 'quantidade' => 4, 'quantidade_inicial' => 4, 'usuario_id' => $coleta, 'criado_em' => now(), 'atualizado_em' => now()]);
$login($admin);
$pontos = array_column(Pontuacao::ranking(), 'pontos', 'turma_id');
$assert(($pontos[$t1a] ?? 0) > 0 && ($pontos[$t3a] ?? 0) == 0, 'os pontos da doação vão para o 1º ano que doou, não para o 3º ano de quem registrou');

echo "\n$passed passed, $failed failed\n";
exit($failed ? 1 : 0);
