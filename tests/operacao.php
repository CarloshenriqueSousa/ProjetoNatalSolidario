<?php
/**
 * Scripts de operação pelo cron do hPanel (install, verificar, backup): só CLI, log em storage/logs/,
 * sem exec/mysqldump, verificar.php com OK/ERRO. Roda numa cópia do sistema com SQLite.
 * Os itens de MySQL (backup e restauração) ficam no job MySQL da CI. Uso: php tests/operacao.php
 */
if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDERR, "pdo_sqlite is required to run these tests.\n");
    exit(2);
}
$root = dirname(__DIR__);
$dir = sys_get_temp_dir() . '/natsol-operacao-' . bin2hex(random_bytes(8));
$app = "$dir/app";
$removeTree = static function (string $d) use (&$removeTree): void {
    foreach (glob($d . '/{,.}[!.]*', GLOB_BRACE) ?: [] as $p) is_dir($p) ? $removeTree($p) : unlink($p);
    if (is_dir($d)) rmdir($d);
};
$copyTree = static function (string $from, string $to) use (&$copyTree): void {
    is_dir($to) || mkdir($to, 0700, true);
    foreach (scandir($from) as $item) {
        if ($item === '.' || $item === '..') continue;
        is_dir("$from/$item") ? $copyTree("$from/$item", "$to/$item") : copy("$from/$item", "$to/$item");
    }
};
foreach (['config', 'core', 'database', 'controllers', 'models', 'views', 'public', 'storage'] as $d) $copyTree("$root/$d", "$app/$d");
copy("$root/.htaccess", "$app/.htaccess");
foreach (glob("$app/storage/logs/*.log") ?: [] as $f) unlink($f);
register_shutdown_function(static fn () => $removeTree($dir));

$passed = 0;
$failed = 0;
$assert = static function (bool $condition, string $message) use (&$passed, &$failed): void {
    if ($condition) { $passed++; echo "PASS: $message\n"; }
    else { $failed++; fwrite(STDERR, "FAIL: $message\n"); }
};
/** Roda um script da cópia, sem argumentos e sem variáveis NS_* herdadas (tudo vem do .env, como no cron). */
$run = static function (string $script) use ($app): array {
    $env = array_filter(getenv(), static fn ($k) => stripos($k, 'NS_') !== 0, ARRAY_FILTER_USE_KEY);
    $proc = proc_open([PHP_BINARY, "database/$script.php"], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $app, $env);
    $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    return [proc_close($proc), $out];
};
$log = static fn (string $script): string => (string) @file_get_contents("$app/storage/logs/$script.log");
$senha = 'Senha-Conhecida-' . bin2hex(random_bytes(4));
$envBase = [
    'NS_APP_ENV' => 'production', 'NS_APP_DEBUG' => 'false', 'NS_APP_URL' => 'https://natal.exemplo.test',
    'NS_DB_DRIVER' => 'sqlite', 'NS_DB_SQLITE' => "$dir/op.sqlite",
    'NS_ADMIN_NOME' => '"Diretor Op"', 'NS_ADMIN_EMAIL' => 'diretor@op.test', 'NS_ADMIN_SENHA' => $senha,
];
$writeEnv = static function (array $over = []) use ($app, $envBase): void {
    $vars = array_merge($envBase, $over);
    file_put_contents("$app/.env", implode("\n", array_map(static fn ($k) => "$k=$vars[$k]", array_keys($vars))) . "\n");
    chmod("$app/.env", 0600);
};
$linhas = static fn (string $out): array => array_values(array_filter(explode("\n", trim($out))));

/* ---- CA5.2: só PHP, nenhuma função de shell nem crase em database/ ---- */
$proibidas = ['exec', 'shell_exec', 'system', 'passthru', 'proc_open', 'popen'];
foreach (glob("$root/database/*.php") as $f) {
    $tokens = token_get_all(file_get_contents($f));
    $achou = [];
    foreach ($tokens as $i => $t) {
        if ($t === '`') $achou[] = 'crase';
        if (is_array($t) && $t[0] === T_STRING && in_array(strtolower($t[1]), $proibidas, true)) {
            $prev = $tokens[$i - 1] ?? null;
            $metodo = is_array($prev) && in_array($prev[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON], true);
            if (!$metodo) $achou[] = $t[1];
        }
    }
    $assert($achou === [], 'database/' . basename($f) . ' sem exec/shell_exec/system/passthru/proc_open/popen/crase' . ($achou ? ' (achou: ' . implode(', ', $achou) . ')' : ''));
}
$assert(!is_dir("$root/deploy"), 'a pasta deploy/ (servidor próprio) não existe');

/* ---- install.php: grava o log, continua idempotente e não registra a senha ---- */
$writeEnv();
[$code, $out] = $run('install');
$assert($code === 0 && str_contains($out, '✔ Conta do diretor criada.'), 'install.php instala e cria o diretor pelo .env (saída de sempre)');
[$code] = $run('install');
$usuarios = (int) (new PDO('sqlite:' . "$dir/op.sqlite"))->query('SELECT COUNT(*) FROM usuarios')->fetchColumn();
$assert($code === 0 && $usuarios === 1, 'install.php rodado de novo não falha nem duplica o diretor');
$assert((bool) preg_match('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d OK Estrutura do banco criada \(sqlite\)\.$/m', $log('install'))
    && str_contains($log('install'), 'OK Conta do diretor criada.'), 'install.php grava data, hora e OK em storage/logs/install.log');

/* ---- backup.php com SQLite: não se aplica, sai 0 e registra ---- */
[$code, $out] = $run('backup');
$assert($code === 0 && str_contains($out, 'só se aplica ao MySQL') && str_contains($log('backup'), 'AVISO O banco é SQLite'), 'backup.php com SQLite diz que não se aplica, sai 0 e grava o log');

/* ---- CA5.4: verificar.php ---- */
// Ainda com NS_ADMIN_SENHA preenchida e diretor criado: ERRO.
[$code, $out] = $run('verificar');
$assert($code === 1 && str_contains($out, 'ERRO apague a senha inicial do .env'), 'verificar.php: NS_ADMIN_SENHA preenchida com diretor existente dá ERRO e sai 1');

$writeEnv(['NS_ADMIN_SENHA' => '']);
[$code, $out] = $run('verificar');
$itens = $linhas($out);
$naoOk = array_filter($itens, static fn ($l) => !str_starts_with($l, 'OK '));
$avisosEsperados = static fn ($l) => str_starts_with($l, 'AVISO nenhum backup') || (PHP_OS_FAMILY === 'Windows' && str_starts_with($l, 'AVISO .env existe'));
$assert($code === 0 && count($itens) >= 20 && array_filter($naoOk, static fn ($l) => !$avisosEsperados($l)) === [], 'verificar.php: ambiente certo dá OK em todos os itens (só AVISO de backup ainda não feito) e sai 0' . ($naoOk ? "\n  " . implode("\n  ", $naoOk) : ''));
$assert(str_contains($out, 'OK PHP ' . PHP_VERSION) && str_contains($out, PHP_BINARY), 'verificar.php mostra a versão e o binário do PHP');
$assert(substr_count($log('verificar'), "\n") >= count($itens), 'verificar.php grava cada item em storage/logs/verificar.log');

foreach ([
    'APP_DEBUG=true' => [['NS_APP_DEBUG' => 'true'], 'ERRO APP_DEBUG=false'],
    'APP_URL http' => [['NS_APP_URL' => 'http://natal.exemplo.test'], 'ERRO APP_URL começa com https://'],
    'APP_ENV development' => [['NS_APP_ENV' => 'development'], 'ERRO APP_ENV=production'],
] as $label => [$over, $esperado]) {
    $writeEnv(['NS_ADMIN_SENHA' => ''] + $over);
    [$code, $out] = $run('verificar');
    $assert($code === 1 && str_contains($out, $esperado), "verificar.php: $label dá ERRO e sai 1");
}

if (PHP_OS_FAMILY === 'Windows') {
    echo "SKIP: .env com 644 (fileperms não reflete permissões Unix no Windows; roda na CI Linux)\n";
} else {
    $writeEnv(['NS_ADMIN_SENHA' => '']);
    chmod("$app/.env", 0644);
    [$code, $out] = $run('verificar');
    $assert($code === 1 && str_contains($out, 'ERRO .env com permissão 644'), 'verificar.php: .env com 644 dá ERRO e sai 1');
    chmod("$app/.env", 0640);
    [, $out] = $run('verificar');
    $assert(str_contains($out, 'OK .env com permissão 640'), 'verificar.php: .env com 640 é aceito');
}

/* ---- CA5.7: a senha conhecida não aparece em nenhum log ---- */
$todos = implode('', array_map('file_get_contents', glob("$app/storage/logs/*.log") ?: []));
$assert($todos !== '' && !str_contains($todos, $senha), 'nenhum log em storage/logs/ contém a senha do diretor');

/* ---- CA5.5: chamados pela web, os três respondem 404 sem rodar ---- */
$port = random_int(20000, 45000);
$nulo = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
$server = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", '-t', $app], [1 => ['file', $nulo, 'w'], 2 => ['file', $nulo, 'w']], $pipes, $app);
for ($i = 0; $i < 50 && !($sock = @fsockopen('127.0.0.1', $port)); $i++) usleep(100000);
if (!empty($sock)) fclose($sock);
$antes = $todos;
foreach (['install', 'verificar', 'backup'] as $script) {
    $body = (string) @file_get_contents("http://127.0.0.1:$port/database/$script.php", false, stream_context_create(['http' => ['ignore_errors' => true, 'header' => "Connection: close\r\n"]]));
    $headers = function_exists('http_get_last_response_headers') ? (http_get_last_response_headers() ?? []) : ($http_response_header ?? []);
    $assert(str_contains($headers[0] ?? '', ' 404') && trim($body) === '', "database/$script.php pela web responde 404 sem conteúdo");
}
proc_terminate($server);
proc_close($server);
$assert(implode('', array_map('file_get_contents', glob("$app/storage/logs/*.log") ?: [])) === $antes, 'as chamadas pela web não rodaram nada (logs inalterados)');

printf("\n%d passed, %d failed\n", $passed, $failed);
exit($failed === 0 ? 0 : 1);
