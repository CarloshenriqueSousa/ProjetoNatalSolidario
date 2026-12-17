<?php
/** Testes de produção (APP_DEBUG, cookie Secure, instalação só pela CLI, sem assistente web nem demonstração, .env). Uso: php tests/producao.php */
if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDERR, "pdo_sqlite is required to run these tests.\n");
    exit(2);
}

$testDirectory = sys_get_temp_dir() . '/natsol-producao-' . bin2hex(random_bytes(8));
mkdir($testDirectory, 0700);
$databasePath = $testDirectory . '/producao.sqlite';
putenv('NS_DB_DRIVER=sqlite');
putenv('NS_DB_SQLITE=' . $databasePath);
$removeTree = static function (string $dir) use (&$removeTree): void {
    foreach (glob($dir . '/{,.}[!.]*', GLOB_BRACE) ?: [] as $path) is_dir($path) ? $removeTree($path) : unlink($path);
    if (is_dir($dir)) rmdir($dir);
};
register_shutdown_function(static function () use ($testDirectory, $removeTree): void {
    (new ReflectionProperty(Database::class, 'pdo'))->setValue(null, null);
    $removeTree($testDirectory);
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

/**
 * Roda o PHP em outro processo (as constantes da config são fixadas por processo).
 * Com $app, roda naquela cópia do sistema e sem nenhuma variável NS_* herdada.
 */
$php = static function (array $args, array $env, string $stdin = '', ?string $app = null): array {
    $base = $app === null
        ? array_merge(getenv(), ['NS_DB_DRIVER' => 'sqlite'])
        : array_filter(getenv(), static fn ($k) => stripos($k, 'NS_') !== 0, ARRAY_FILTER_USE_KEY);
    $proc = proc_open(array_merge([PHP_BINARY], $args), [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $app ?? ROOT_PATH, array_merge($base, $env));
    fwrite($pipes[0], $stdin);
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    return [proc_close($proc), $out, $err];
};
/** Requisição ao front controller pela CLI; devolve [status HTTP, HTML]. */
$request = static function (string $method, array $get, array $post, array $env, ?string $app = null) use ($php): array {
    $code = '<?php $_SERVER["REQUEST_METHOD"] = ' . var_export($method, true) . '; $_GET = ' . var_export($get, true) . '; $_POST = ' . var_export($post, true) . ';'
        . ' register_shutdown_function(static function () { fwrite(STDERR, "STATUS:" . (int) http_response_code()); });'
        . ' require "public/index.php";';
    [, $out, $err] = $php([], $env, $code, $app);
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

/* ---- CA-A3/CA3.4: sem admin, responde 503 e não cria nada, em produção E em desenvolvimento (não há assistente web) ---- */
$cases = [
    'rota padrão (GET)' => ['GET', [], []],
    '?r=instalar (GET)' => ['GET', ['r' => 'instalar'], []],
    '?r=instalar (POST)' => ['POST', ['r' => 'instalar'], ['nome' => 'Invasor', 'email' => 'invasor@teste.local', 'senha' => 'senha-forte-123', 'demo' => '1']],
];
foreach (['production', 'development'] as $appEnv) {
    foreach ($cases as $label => [$method, $get, $post]) {
        [$status, $html] = $request($method, $get, $post, ['NS_DB_SQLITE' => $databasePath, 'NS_APP_ENV' => $appEnv]);
        $assert($status === 503 && str_contains($html, 'Sistema não instalado') && !str_contains($html, '<form'), "$appEnv sem admin: $label responde 503 sem formulário");
    }
    $assert($countIn($databasePath, 'SELECT COUNT(*) FROM usuarios') === 0, "$appEnv sem admin: tabela usuarios continua vazia");
}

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

/* ---- CA-A5: não existe demonstração: install.php --demo não cria nenhuma conta @natal.local, em nenhum ambiente ---- */
$demoDb = $testDirectory . '/demo.sqlite';
foreach (['production', 'development'] as $appEnv) {
    $php(['database/install.php', '--demo'], ['NS_DB_SQLITE' => $demoDb, 'NS_APP_ENV' => $appEnv]);
    $assert($countIn($demoDb, "SELECT COUNT(*) FROM usuarios WHERE email LIKE '%@natal.local'") === 0 && $countIn($demoDb, 'SELECT COUNT(*) FROM turmas') === 0, "$appEnv + --demo: nenhuma conta @natal.local nem turma criada");
}

/* ---- CA-A6/CA3.2: o login não tem painel de contas em nenhum ambiente ---- */
foreach (['production', 'development'] as $appEnv) {
    [, $html] = $request('GET', ['r' => 'login'], [], ['NS_DB_SQLITE' => $cli, 'NS_APP_ENV' => $appEnv]);
    $assert(str_contains($html, 'name="senha"') && !str_contains($html, 'admin123') && !str_contains($html, 'data-demo') && !str_contains($html, 'demonstra'), "$appEnv: login sem painel de contas de demonstração");
}

/* ---- CA3.3: instalação nova pela CLI começa vazia, com a escola do .env e o ano corrente ---- */
$novo = $testDirectory . '/novo.sqlite';
[$exit] = $php(['database/install.php'], ['NS_DB_SQLITE' => $novo, 'NS_ESCOLA_NOME' => 'Escola Teste Nova', 'NS_ADMIN_NOME' => 'Diretor Novo', 'NS_ADMIN_EMAIL' => 'novo@teste.local', 'NS_ADMIN_SENHA' => 'senha-forte-456']);
$assert($exit === 0, 'instalação nova: install.php sai com 0');
foreach (['turmas', 'produtos', 'lotes_rifas', 'familias', 'financeiro', 'metas'] as $tabela) {
    $assert($countIn($novo, "SELECT COUNT(*) FROM $tabela") === 0, "instalação nova: 0 registros em $tabela");
}
$assert($countIn($novo, 'SELECT COUNT(*) FROM usuarios') === 1 && $countIn($novo, "SELECT COUNT(*) FROM usuarios WHERE perfil = 'admin' AND email = 'novo@teste.local'") === 1, 'instalação nova: 1 usuário, o diretor do .env');
$assert($countIn($novo, 'SELECT COUNT(*) FROM pontuacao_regras WHERE ativo = 1') === 9 && $countIn($novo, "SELECT COUNT(*) FROM pontuacao_regras WHERE tipo = 'doacao_kg' AND ativo = 0") === 1, 'instalação nova: as 9 regras de pontuação ativas e a de alimentos por kg desligada');
$cfg = (new PDO('sqlite:' . $novo))->query("SELECT chave, valor FROM configuracoes WHERE chave IN ('escola_nome', 'evento_ano')")->fetchAll(PDO::FETCH_KEY_PAIR);
$assert(($cfg['escola_nome'] ?? null) === 'Escola Teste Nova' && ($cfg['evento_ano'] ?? null) === date('Y'), 'instalação nova: escola_nome = NS_ESCOLA_NOME e evento_ano = ano corrente');
$semEscola = $testDirectory . '/sem-escola.sqlite';
$php(['database/install.php'], ['NS_DB_SQLITE' => $semEscola, 'NS_ESCOLA_NOME' => '']);
$assert((string) (new PDO('sqlite:' . $semEscola))->query("SELECT valor FROM configuracoes WHERE chave = 'escola_nome'")->fetchColumn() === 'Escola', 'sem NS_ESCOLA_NOME: escola_nome = "Escola"');

/* ---- PR 2: configuração pelo .env, numa cópia do sistema (nunca grava .env na raiz do repositório) ---- */
$app = $testDirectory . '/app';
$copyTree = static function (string $from, string $to) use (&$copyTree): void {
    is_dir($to) || mkdir($to, 0700, true);
    foreach (scandir($from) as $item) {
        if ($item === '.' || $item === '..') continue;
        is_dir("$from/$item") ? $copyTree("$from/$item", "$to/$item") : copy("$from/$item", "$to/$item");
    }
};
foreach (['config', 'core', 'database', 'controllers', 'models', 'views'] as $dir) $copyTree(ROOT_PATH . "/$dir", "$app/$dir");
mkdir("$app/public");
copy(ROOT_PATH . '/public/index.php', "$app/public/index.php");

/* CA2.1: sem .env e sem variáveis NS_*, o padrão é produção: assistente fechado. */
foreach (['?r=instalar (GET)' => ['GET', ['r' => 'instalar'], []], 'rota padrão (GET)' => ['GET', [], []]] as $label => [$method, $get, $post]) {
    [$status, $html] = $request($method, $get, $post, [], $app);
    $assert($status === 503 && str_contains($html, 'Sistema não instalado') && !str_contains($html, '<form'), "sem .env nem env: $label responde 503 sem formulário");
}

/* CA2.2 e CA2.4: o site e o install.php leem o mesmo .env; aspas, comentários, linhas vazias e valores vazios. */
$envDb = $testDirectory . '/env.sqlite';
file_put_contents("$app/.env", implode("\n", [
    '# comentário',
    '',
    '   # comentário com espaços antes',
    'NS_APP_ENV=production',
    'NS_DB_DRIVER=sqlite',
    "NS_DB_SQLITE='$envDb'",
    'NS_APP_URL=',
    'LINHA_SEM_IGUAL',
    'NS_ADMIN_NOME="Maria da Silva"',
    'NS_ADMIN_EMAIL=maria@teste.local',
    'NS_ADMIN_SENHA="senha com espaco 123"',
    '',
]));
[$exit, , $err] = $php(['database/install.php'], [], '', $app);
$row = file_exists($envDb) ? (new PDO('sqlite:' . $envDb))->query("SELECT nome, senha_hash FROM usuarios WHERE perfil = 'admin'")->fetch(PDO::FETCH_ASSOC) : false;
$assert($exit === 0 && $err === '' && $row && $row['nome'] === 'Maria da Silva' && password_verify('senha com espaco 123', $row['senha_hash']), '.env: install.php cria o diretor com nome e senha entre aspas (com espaço)');
[$exit, $out, $err] = $php(['-r', 'require "core/bootstrap.php"; echo json_encode([DB_DRIVER, DB_SQLITE, APP_ENV, APP_URL]);'], [], '', $app);
$assert($exit === 0 && $err === '' && $out === json_encode(['sqlite', $envDb, 'production', '']), '.env: comentários, linhas vazias, linha sem = e NS_APP_URL= vazio são lidos sem erro');
[$status, $html] = $request('GET', ['r' => 'login'], [], [], $app);
$assert($status !== 503 && $status !== 500 && str_contains($html, 'name="senha"') && !str_contains($html, 'Sistema não instalado'), '.env: o site usa o mesmo banco do install.php (login aparece, diretor já existe)');

/* CA2.4: NS_ADMIN_SENHA= vazio não quebra. */
file_put_contents("$app/.env", "NS_DB_DRIVER=sqlite\nNS_DB_SQLITE=$envDb\nNS_ADMIN_SENHA=\n");
[$exit, $out, $err] = $php(['-r', 'require "core/bootstrap.php"; var_export(ns_env("NS_ADMIN_SENHA"));'], [], '', $app);
$assert($exit === 0 && $err === '' && $out === "''", '.env: NS_ADMIN_SENHA= vazio é aceito');

/* CA2.3: variável de ambiente real vence o .env (também para ns_env no install.php). */
file_put_contents("$app/.env", "NS_APP_ENV=production\nNS_ADMIN_NOME=\"Do Arquivo\"\n");
[, $out] = $php(['-r', 'require "core/bootstrap.php"; echo APP_ENV, "|", ns_env("NS_ADMIN_NOME");'], ['NS_APP_ENV' => 'development', 'NS_ADMIN_NOME' => 'Do Ambiente'], '', $app);
$assert($out === 'development|Do Ambiente', 'variável de ambiente real vence o valor do .env');

/* CA2.8/CA2.9: com putenv desabilitado (comum em hospedagem compartilhada), install.php e o site leem o .env. */
$noPutenv = $testDirectory . '/sem-putenv.sqlite';
file_put_contents("$app/.env", "NS_DB_DRIVER=sqlite\nNS_DB_SQLITE='$noPutenv'\nNS_ADMIN_NOME=\"Diretor Sem Putenv\"\nNS_ADMIN_EMAIL=sem.putenv@teste.local\nNS_ADMIN_SENHA=\"senha sem putenv 1\"\n");
[$exit, , $err] = $php(['-d', 'disable_functions=putenv', 'database/install.php'], [], '', $app);
$row = file_exists($noPutenv) ? (new PDO('sqlite:' . $noPutenv))->query("SELECT nome, senha_hash FROM usuarios WHERE perfil = 'admin'")->fetch(PDO::FETCH_ASSOC) : false;
$assert($exit === 0 && $err === '' && $row && $row['nome'] === 'Diretor Sem Putenv' && password_verify('senha sem putenv 1', $row['senha_hash']), 'putenv desabilitado: install.php cria o diretor a partir do .env');
$code = '<?php $_SERVER["REQUEST_METHOD"] = "GET"; $_GET = ["r" => "login"]; register_shutdown_function(static function () { fwrite(STDERR, "STATUS:" . (int) http_response_code()); }); require "public/index.php";';
[, $html, $err] = $php(['-d', 'disable_functions=putenv'], [], $code, $app);
$assert(!preg_match('/STATUS:5\d\d/', $err) && str_contains($html, 'name="senha"') && !str_contains($html, 'Sistema não instalado'), 'putenv desabilitado: o login abre com o banco do .env');

printf("\n%d passed, %d failed\n", $passed, $failed);
exit($failed === 0 ? 0 : 1);
