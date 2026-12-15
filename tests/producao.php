<?php
/** Testes de produção (APP_DEBUG, cookie Secure, instalação pela CLI, assistente e demo bloqueados). Uso: php tests/producao.php */
if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDERR, "pdo_sqlite is required to run these tests.\n");
    exit(2);
}

$testDirectory = sys_get_temp_dir() . '/natsol-producao-' . bin2hex(random_bytes(8));
mkdir($testDirectory, 0700);
$databasePath = $testDirectory . '/producao.sqlite';
putenv('NS_DB_DRIVER=sqlite');
putenv('NS_DB_SQLITE=' . $databasePath);
register_shutdown_function(static function () use ($testDirectory): void {
    (new ReflectionProperty(Database::class, 'pdo'))->setValue(null, null);
    foreach (glob($testDirectory . '/*') as $file) unlink($file);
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

/** Roda o PHP em outro processo (as constantes da config são fixadas por processo). */
$php = static function (array $args, array $env, string $stdin = ''): array {
    $env = array_merge(getenv(), ['NS_DB_DRIVER' => 'sqlite'], $env);
    $proc = proc_open(array_merge([PHP_BINARY], $args), [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, ROOT_PATH, $env);
    fwrite($pipes[0], $stdin);
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    return [proc_close($proc), $out, $err];
};
/** Requisição ao front controller pela CLI; devolve [status HTTP, HTML]. */
$request = static function (string $method, array $get, array $post, array $env) use ($php): array {
    $code = '<?php $_SERVER["REQUEST_METHOD"] = ' . var_export($method, true) . '; $_GET = ' . var_export($get, true) . '; $_POST = ' . var_export($post, true) . ';'
        . ' register_shutdown_function(static function () { fwrite(STDERR, "STATUS:" . (int) http_response_code()); });'
        . ' require "public/index.php";';
    [, $out, $err] = $php([], $env, $code);
    preg_match('/STATUS:(\d+)/', $err, $m);
    return [(int) ($m[1] ?? 0), $out];
};
$countIn = static function (string $path, string $sql): int {
    return (int) (new PDO('sqlite:' . $path))->query($sql)->fetchColumn();
};

/* ---- CA-A1: APP_DEBUG booleano ---- */
foreach (['false' => 'false', '0' => 'false', 'true' => 'true', '1' => 'true'] as $value => $expected) {
    [, $out] = $php(['-r', 'require "core/bootstrap.php"; var_export(APP_DEBUG);'], ['NS_APP_DEBUG' => (string) $value]);
    $assert($out === $expected, "NS_APP_DEBUG=$value resulta em APP_DEBUG === $expected");
}

/* ---- CA-A2: cookie Secure por APP_URL https, sem $_SERVER['HTTPS'] ---- */
foreach (['https://x/' => '1', 'http://x/' => '0', '' => '0'] as $appUrl => $expected) {
    [, $out] = $php(['-r', 'unset($_SERVER["HTTPS"]); require "core/bootstrap.php"; echo conexao_segura() ? 1 : 0;'], ['NS_APP_URL' => $appUrl]);
    $assert($out === $expected, "APP_URL='$appUrl' sem HTTPS: cookie secure=" . ($expected === '1' ? 'true' : 'false'));
}

/* ---- CA-A3: produção sem admin responde 503 e não cria nada ---- */
$prod = ['NS_DB_SQLITE' => $databasePath, 'NS_APP_ENV' => 'production'];
$cases = [
    'rota padrão (GET)' => ['GET', [], []],
    '?r=instalar (GET)' => ['GET', ['r' => 'instalar'], []],
    '?r=instalar (POST)' => ['POST', ['r' => 'instalar'], ['nome' => 'Invasor', 'email' => 'invasor@teste.local', 'senha' => 'senha-forte-123', 'demo' => '1']],
];
foreach ($cases as $label => [$method, $get, $post]) {
    [$status, $html] = $request($method, $get, $post, $prod);
    $assert($status === 503 && str_contains($html, 'Sistema não instalado') && !str_contains($html, '<form'), "produção sem admin: $label responde 503 sem formulário");
}
$assert($countIn($databasePath, 'SELECT COUNT(*) FROM usuarios') === 0, 'produção sem admin: tabela usuarios continua vazia');

/* ---- CA-A7: desenvolvimento continua com o assistente ---- */
[$status, $html] = $request('GET', ['r' => 'instalar'], [], ['NS_DB_SQLITE' => $databasePath, 'NS_APP_ENV' => 'development']);
$assert($status !== 503 && !str_contains($html, 'name="demo"') && !str_contains($html, 'Carregar dados de demonstração') && !str_contains($html, 'Banco:'), 'desenvolvimento: assistente sem dados de demonstração ou indicador de banco');

/* ---- CA-A4: install.php cria o diretor pelas variáveis de ambiente ---- */
$cli = $testDirectory . '/cli.sqlite';
$admin = ['NS_DB_SQLITE' => $cli, 'NS_ADMIN_NOME' => 'Diretora', 'NS_ADMIN_EMAIL' => 'diretora@teste.local', 'NS_ADMIN_SENHA' => 'senha-forte-123'];
[$exit, $out] = $php(['database/install.php'], $admin);
$hash = (string) (new PDO('sqlite:' . $cli))->query("SELECT senha_hash FROM usuarios WHERE perfil = 'admin'")->fetchColumn();
$assert($exit === 0 && $countIn($cli, "SELECT COUNT(*) FROM usuarios WHERE perfil = 'admin'") === 1 && password_verify('senha-forte-123', $hash), 'install.php com as 3 variáveis cria 1 admin com essa senha');
$assert(!str_contains($out, 'senha-forte-123'), 'install.php não imprime a senha');
[$exit] = $php(['database/install.php'], ['NS_ADMIN_SENHA' => 'outra-senha-456'] + $admin);
$hash2 = (string) (new PDO('sqlite:' . $cli))->query("SELECT senha_hash FROM usuarios WHERE perfil = 'admin'")->fetchColumn();
$assert($exit === 0 && $countIn($cli, 'SELECT COUNT(*) FROM usuarios') === 1 && $hash2 === $hash, 'rodar de novo não duplica nem troca a senha');
foreach (['senha curta' => ['NS_ADMIN_SENHA' => 'curta123'], 'e-mail inválido' => ['NS_ADMIN_EMAIL' => 'nao-e-email']] as $label => $bad) {
    $path = $testDirectory . '/invalido-' . bin2hex(random_bytes(4)) . '.sqlite';
    [$exit] = $php(['database/install.php'], array_merge($admin, ['NS_DB_SQLITE' => $path], $bad));
    $assert($exit !== 0 && $countIn($path, 'SELECT COUNT(*) FROM usuarios') === 0, "install.php com $label sai com erro e não cria admin");
}

/* ---- CA-A5: --demo recusado em produção ---- */
$demoDb = $testDirectory . '/demo.sqlite';
$php(['database/install.php'], ['NS_DB_SQLITE' => $demoDb]);
[$exit] = $php(['database/install.php', '--demo'], ['NS_DB_SQLITE' => $demoDb, 'NS_APP_ENV' => 'production']);
$assert($exit === 1 && $countIn($demoDb, "SELECT COUNT(*) FROM usuarios WHERE email LIKE '%@natal.local'") === 0, 'produção + --demo: exit 1 e nenhuma conta @natal.local');

/* ---- CA-A6: painel de contas demo escondido em produção ---- */
$php(['database/install.php', '--demo'], ['NS_DB_SQLITE' => $demoDb]);
[, $html] = $request('GET', ['r' => 'login'], [], ['NS_DB_SQLITE' => $demoDb, 'NS_APP_ENV' => 'production']);
$assert(str_contains($html, 'name="senha"') && !str_contains($html, 'admin123') && !str_contains($html, 'data-demo'), 'produção: login sem admin123 nem data-demo');
[, $html] = $request('GET', ['r' => 'login'], [], ['NS_DB_SQLITE' => $demoDb, 'NS_APP_ENV' => 'development']);
$assert(str_contains($html, 'data-demo'), 'desenvolvimento: login mostra as contas de demonstração');

printf("\n%d passed, %d failed\n", $passed, $failed);
exit($failed === 0 ? 0 : 1);
