<?php
/** Testes das correções de segurança (link de senha, .htaccess, limite de login, senha mínima, CSV, e-mail, rifas). Uso: php tests/seguranca.php */
if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDERR, "pdo_sqlite is required to run these tests.\n");
    exit(2);
}

$testDirectory = sys_get_temp_dir() . '/natsol-seguranca-' . bin2hex(random_bytes(8));
mkdir($testDirectory, 0700);
$databasePath = $testDirectory . '/seguranca.sqlite';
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

/* ---- Link de redefinição de senha não usa o Host enviado pelo navegador ---- */
$uid = Installer::createAdmin('Diretor', 'diretor@teste.local', 'segredo123');
$_SERVER['HTTP_HOST'] = 'site-do-atacante.example';
$_SERVER['SERVER_NAME'] = 'natal.escola.local';
$_SERVER['SERVER_PORT'] = '80';
$_SERVER['SCRIPT_NAME'] = '/public/index.php';
$link = AuthController::criarToken($uid);
$assert(str_starts_with($link, 'http://natal.escola.local/public/index.php?') && !str_contains($link, 'atacante'), 'link de senha usa o nome do servidor, não o Host da requisição');

/* ---- CA4.1 e CA4.2: .htaccess (não há Apache na CI: confere o conteúdo) ---- */
$raiz = file_get_contents(ROOT_PATH . '/.htaccess');
$assert(!str_contains($raiz, 'granted'), '.htaccess da raiz não libera nada por conta própria');
$assert((bool) preg_match('/<IfModule !mod_rewrite\.c>\s*Require all denied\s*<\/IfModule>/', $raiz), '.htaccess da raiz nega tudo quando não há mod_rewrite');
$assert(str_contains($raiz, 'RewriteRule ^(\\.|(config|core|controllers|models|views|database|storage|vendor|tests|docs)(/|$)) - [F,L]'), '.htaccess da raiz nega arquivos com ponto (.env) e as pastas internas');
$assert(str_contains($raiz, "RewriteCond %{REQUEST_FILENAME} -f\n    RewriteRule ^[^/]+$ - [F,L]"), '.htaccess da raiz nega arquivos soltos da raiz (composer.json, .php fora de public/)');
$assert(str_contains($raiz, 'RewriteRule ^(.*)$ public/$1 [L]'), '.htaccess da raiz reescreve o resto para public/');
$assert(str_contains($raiz, 'RewriteCond %{HTTPS} !=on') && strpos($raiz, 'RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]') < strpos($raiz, 'public/$1'), '.htaccess da raiz força HTTPS antes de reescrever (URL sem /public)');
// O Apache de verdade roda no job "Apache" da CI (tests/apache.sh), nos dois apontamentos do subdomínio.
// base_path() guarda o valor na 1ª chamada: cada apontamento roda num PHP novo.
$links = static function (string $uri) {
    $code = 'define("ROOT_PATH", getcwd()); $_SERVER["SCRIPT_NAME"] = "/public/index.php"; $_SERVER["REQUEST_URI"] = $argv[1]; require "core/helpers.php"; echo url("login"), " ", strtok(asset("x.css"), "?");';
    $proc = proc_open([PHP_BINARY, '-r', $code, $uri], [1 => ['pipe', 'w']], $pipes, ROOT_PATH);
    $out = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    proc_close($proc);
    return $out;
};
$assert($links('/index.php?r=login') === '/index.php?r=login /assets/x.css', 'subdomínio na raiz (reescrito para public/): links e assets sem /public');
$assert($links('/public/index.php?r=login') === '/public/index.php?r=login /public/assets/x.css', 'acesso por /public/ (XAMPP em subpasta) mantém o /public nos links');
$assert(!is_file(ROOT_PATH . '/index.php'), 'não há index.php na raiz do projeto');
$pub = (string) @file_get_contents(ROOT_PATH . '/public/.htaccess');
$assert((bool) preg_match('/^\s*Require all granted\s*$/m', $pub), 'public/.htaccess libera a pasta pública');
$assert((bool) preg_match('/^\s*Options -Indexes\s*$/m', $pub), 'public/.htaccess desliga a listagem de pastas');
$assert((bool) preg_match('/<FilesMatch "\^\\\\\.">\s*Require all denied\s*<\/FilesMatch>/', $pub), 'public/.htaccess nega arquivos que começam com ponto');
$assert(str_contains($pub, 'RewriteCond %{HTTPS} !=on') && str_contains($pub, 'RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]'), 'public/.htaccess força HTTPS com 301');
$cabecalhos = [
    'Strict-Transport-Security' => 'max-age=31536000', 'X-Frame-Options' => 'DENY', 'X-Content-Type-Options' => 'nosniff',
    'Referrer-Policy' => 'same-origin', 'Content-Security-Policy' => "default-src 'self'",
];
foreach ($cabecalhos as $nome => $valor) {
    $assert((bool) preg_match('/^\s*Header always set ' . preg_quote($nome, '/') . ' "[^"]*' . preg_quote($valor, '/') . '/m', $pub), "public/.htaccess envia $nome");
}
preg_match('/Content-Security-Policy "([^"]+)"/', $pub, $csp);
$assert(isset($csp[1]) && str_contains($csp[1], "script-src 'self'") && !preg_match("/script-src[^;]*unsafe/", $csp[1]) && str_contains($csp[1], "frame-ancestors 'none'"), 'CSP não libera script inline e proíbe moldura');
$inline = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(ROOT_PATH . '/views')) as $f) {
    if ($f->isFile() && preg_match('/<script(?![^>]*\bsrc=)[^>]*>|\son(click|change|submit|load|input)=/i', file_get_contents($f->getPathname()))) $inline[] = $f->getFilename();
}
$assert($inline === [], 'nenhuma view tem script inline (a CSP o bloquearia)' . ($inline ? ': ' . implode(', ', $inline) : ''));

/* ---- E-mail de redefinição: From: NS_MAIL_FROM; sem ele não envia ---- */
putenv('NS_MAIL_FROM=');
$assert(AuthController::cabecalhosEmail() === null, 'sem NS_MAIL_FROM não monta e-mail (a direção gera o link)');
putenv('NS_MAIL_FROM=nao-responda@escola.test');
$assert(AuthController::cabecalhosEmail() === "From: nao-responda@escola.test\r\nContent-Type: text/plain; charset=utf-8", 'e-mail de redefinição sai com From: NS_MAIL_FROM');
putenv("NS_MAIL_FROM=x@escola.test\r\nBcc: y@escola.test");
$assert(AuthController::cabecalhosEmail() === null, 'NS_MAIL_FROM com quebra de linha é recusado');
putenv('NS_MAIL_FROM');

/* ---- Senha mínima no instalador (CLI) ---- */
$instalar = static function (string $senha) use ($testDirectory): array {
    $env = array_merge(getenv(), ['NS_DB_DRIVER' => 'sqlite', 'NS_DB_SQLITE' => $testDirectory . '/install.sqlite',
        'NS_ADMIN_NOME' => 'Diretor', 'NS_ADMIN_EMAIL' => 'diretor@install.test', 'NS_ADMIN_SENHA' => $senha]);
    $proc = proc_open([PHP_BINARY, ROOT_PATH . '/database/install.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, ROOT_PATH, $env);
    stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($proc);
    $admins = (int) (new PDO('sqlite:' . $testDirectory . '/install.sqlite'))->query("SELECT COUNT(*) FROM usuarios WHERE perfil = 'admin'")->fetchColumn();
    return [$code, $admins, $err];
};
[$code, $admins, $err] = $instalar('123456789');
$assert($code === 1 && $admins === 0 && str_contains($err, '10+'), 'install.php recusa senha de 9 caracteres');
[$code, $admins] = $instalar('1234567890');
$assert($code === 0 && $admins === 1, 'install.php aceita senha de 10 caracteres');
gc_collect_cycles();
@unlink($testDirectory . '/install.sqlite');

/* ---- Servidor embutido: cada requisição é HTTP de verdade, com ou sem cookie ---- */
$port = random_int(20000, 45000);
$nulo = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
$server = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", '-t', ROOT_PATH . '/public'], [1 => ['file', $nulo, 'w'], 2 => ['file', $nulo, 'w']], $pipes, ROOT_PATH,
    array_merge(getenv(), ['NS_DB_DRIVER' => 'sqlite', 'NS_DB_SQLITE' => $databasePath]));
for ($i = 0; $i < 50 && !($sock = @fsockopen('127.0.0.1', $port)); $i++) usleep(100000);
if (!empty($sock)) fclose($sock);
/** Devolve [status, Location, corpo] e atualiza $cookie com o Set-Cookie da sessão. */
$http = static function (string $method, array $query, array $post = [], string &$cookie = '') use ($port): array {
    $ctx = stream_context_create(['http' => [
        'method' => $method, 'ignore_errors' => true, 'follow_location' => 0,
        'header' => "Connection: close\r\n" . ($cookie !== '' ? "Cookie: $cookie\r\n" : '') . ($method === 'POST' ? "Content-Type: application/x-www-form-urlencoded\r\n" : ''),
        'content' => http_build_query($post),
    ]]);
    $body = (string) file_get_contents("http://127.0.0.1:$port/index.php?" . http_build_query($query), false, $ctx);
    $headers = function_exists('http_get_last_response_headers') ? (http_get_last_response_headers() ?? []) : ($http_response_header ?? []);
    $status = (int) (explode(' ', $headers[0] ?? '')[1] ?? 0);
    $location = '';
    foreach ($headers as $h) {
        if (preg_match('/^Location:\s*(.+)$/i', $h, $m)) $location = trim($m[1]);
        if (preg_match('/^Set-Cookie:\s*(natalsid=[^;]+)/i', $h, $m)) $cookie = $m[1];
    }
    return [$status, $location, $body];
};
$csrf = static fn(string $html): string => preg_match('/name="_csrf" value="([^"]+)"/', $html, $m) ? html_entity_decode($m[1]) : '';
/** Login numa sessão nova (sem cookie anterior). Devolve [Location, cookie]. */
$login = static function (string $email, string $senha) use ($http, $csrf): array {
    $cookie = '';
    [, , $html] = $http('GET', ['r' => 'login'], [], $cookie);
    [, $loc] = $http('POST', ['r' => 'login'], ['_csrf' => $csrf($html), 'email' => $email, 'senha' => $senha], $cookie);
    return [$loc, $cookie];
};
$entrou = static fn(string $loc): bool => str_contains($loc, 'r=dashboard');
$tentativas = static fn(): int => (int) Database::value('SELECT COUNT(*) FROM login_tentativas');

[$loc] = $login('diretor@teste.local', 'segredo123');
$assert($entrou($loc), 'servidor embutido no ar e login do diretor funciona');

/* ---- CA4.3: limite de login no banco, por IP+e-mail, sem depender do cookie ---- */
$recusadas = 0;
for ($i = 1; $i <= 8; $i++) {
    [$loc] = $login('diretor@teste.local', "senha-errada-$i");
    if (str_contains($loc, 'r=login')) $recusadas++;
}
$assert($recusadas === 8 && $tentativas() === 8, '8 erros, cada um numa sessão nova, ficam gravados no banco');
[$loc] = $login('DIRETOR@teste.local', 'segredo123');
$assert(!$entrou($loc) && str_contains($loc, 'r=login'), '9ª tentativa para o mesmo IP+e-mail é recusada sem cookie, mesmo com a senha certa');
Database::run('UPDATE login_tentativas SET criado_em = :d', [':d' => date('Y-m-d H:i:s', time() - 16 * 60)]);
[$loc] = $login('diretor@teste.local', 'segredo123');
$assert($entrou($loc), 'passados 15 minutos, o login certo funciona');
$assert($tentativas() === 0, 'login certo apaga as tentativas daquele IP+e-mail');
for ($i = 0; $i < 30; $i++) Database::insert('login_tentativas', ['ip' => '127.0.0.1', 'email' => "outro$i@teste.local", 'criado_em' => now()]);
[$loc] = $login('diretor@teste.local', 'segredo123');
$assert(!$entrou($loc), '30 erros do mesmo IP em 15 minutos bloqueiam qualquer e-mail');
Database::run('UPDATE login_tentativas SET criado_em = :d', [':d' => date('Y-m-d H:i:s', time() - 2 * 86400)]);
[$loc, $admin] = $login('diretor@teste.local', 'segredo123');
$assert($entrou($loc) && $tentativas() === 0, 'tentativas com mais de 1 dia são apagadas na checagem');

/* ---- CA4.4: senha mínima de 10 caracteres (usuários, perfil, redefinição) ---- */
[, , $html] = $http('GET', ['r' => 'usuarios/form'], [], $admin);
foreach (['nove@teste.local' => '123456789', 'dez@teste.local' => '1234567890'] as $email => $senha) {
    $http('POST', ['r' => 'usuarios/salvar'], ['_csrf' => $csrf($html), 'nome' => 'Sub ' . strlen($senha), 'email' => $email, 'perfil' => 'subadmin', 'senha' => $senha], $admin);
}
$assert(!Database::value("SELECT COUNT(*) FROM usuarios WHERE email = 'nove@teste.local'"), 'cadastro de usuário recusa senha de 9 caracteres');
$dez = (int) Database::value("SELECT id FROM usuarios WHERE email = 'dez@teste.local'");
$assert($dez > 0, 'cadastro de usuário aceita senha de 10 caracteres');
$hash = static fn(): string => (string) Database::value('SELECT senha_hash FROM usuarios WHERE id = :id', [':id' => $dez]);
[, $sub] = $login('dez@teste.local', '1234567890');
[, , $html] = $http('GET', ['r' => 'perfil'], [], $sub);
$http('POST', ['r' => 'perfil'], ['_csrf' => $csrf($html), 'senha_atual' => '1234567890', 'senha' => 'abcdefghi', 'senha_confirmacao' => 'abcdefghi'], $sub);
$assert(password_verify('1234567890', $hash()), 'troca de senha no perfil recusa 9 caracteres');
$http('POST', ['r' => 'perfil'], ['_csrf' => $csrf($html), 'senha_atual' => '1234567890', 'senha' => 'abcdefghij', 'senha_confirmacao' => 'abcdefghij'], $sub);
$assert(password_verify('abcdefghij', $hash()), 'troca de senha no perfil aceita 10 caracteres');
$token = basename(parse_url(AuthController::criarToken($dez), PHP_URL_QUERY));
parse_str($token, $q);
$anon = '';
[, , $html] = $http('GET', ['r' => 'redefinir-senha', 'token' => $q['token']], [], $anon);
$http('POST', ['r' => 'redefinir-senha', 'token' => $q['token']], ['_csrf' => $csrf($html), 'senha' => 'redefine9', 'senha_confirmacao' => 'redefine9'], $anon);
$assert(password_verify('abcdefghij', $hash()), 'redefinição de senha recusa 9 caracteres');
$http('POST', ['r' => 'redefinir-senha', 'token' => $q['token']], ['_csrf' => $csrf($html), 'senha' => 'redefine10', 'senha_confirmacao' => 'redefine10'], $anon);
$assert(password_verify('redefine10', $hash()), 'redefinição de senha aceita 10 caracteres');

/* ---- CA4.5: CSV não vira fórmula no Excel ---- */
$escola = Database::insert('escolas', ['nome' => 'Escola CSV', 'cestas_destinadas' => 1, 'ativo' => 1, 'criado_em' => now()]);
Database::insert('familias', ['escola_id' => $escola, 'responsavel_nome' => '=HYPERLINK("x")', 'ativo' => 1, 'criado_em' => now(), 'atualizado_em' => now()]);
Database::insert('financeiro', ['tipo' => 'entrada', 'categoria' => 'outros', 'descricao' => '@SOMA(A1)', 'valor' => 123.45, 'data' => today(), 'criado_em' => now()]);
[, , $csv] = $http('GET', ['r' => 'relatorios/exportar', 'tipo' => 'familias', 'formato' => 'csv'], [], $admin);
$assert(str_contains($csv, '"\'=HYPERLINK(""x"")"') && !preg_match('/(^|;)"?=HYPERLINK/m', $csv), 'CSV: família =HYPERLINK("x") sai como \'=HYPERLINK("x")');
[, , $csv] = $http('GET', ['r' => 'relatorios/exportar', 'tipo' => 'financeiro', 'formato' => 'csv'], [], $admin);
$assert(str_contains($csv, "'@SOMA(A1)") && (bool) preg_match('/;123,45(;|\r?$)/m', $csv) && !str_contains($csv, "'123,45"), 'CSV: texto com @ ganha \' e o valor em dinheiro continua numérico');

/* ---- Rifas: pagar sem login vai para o login ---- */
$semLogin = '';
[$status, $loc] = $http('POST', ['r' => 'rifas/pagar'], ['id' => 1], $semLogin);
$assert($status === 302 && str_contains($loc, 'r=login'), 'rifas/pagar sem login redireciona para o login');

/* ---- Exclusão coletiva de famílias: diretor, confirmação e proteção das entregas ---- */
$familiaExcluir = Database::insert('familias', [
    'escola_id' => $escola, 'responsavel_nome' => 'Família para exclusão', 'entregue' => 1, 'ativo' => 1,
    'criado_em' => now(), 'atualizado_em' => now(),
]);
Database::insert('familia_integrantes', ['familia_id' => $familiaExcluir, 'nome' => 'Integrante para exclusão', 'dependente' => 1]);
[, , $configHtml] = $http('GET', ['r' => 'configuracoes'], [], $admin);
$configCsrf = $csrf($configHtml);
$quantidadeFamilias = (int) Database::value('SELECT COUNT(*) FROM familias');
[$status] = $http('POST', ['r' => 'familias/apagar-todas'], ['_csrf' => $configCsrf, 'confirmacao' => 'APAGAR'], $sub);
$assert($status === 403 && (int) Database::value('SELECT COUNT(*) FROM familias') === $quantidadeFamilias, 'exclusão coletiva de famílias é restrita ao diretor');
[$status] = $http('POST', ['r' => 'familias/apagar-todas'], ['_csrf' => $configCsrf, 'confirmacao' => 'apagar'], $admin);
$assert($status === 302 && (int) Database::value('SELECT COUNT(*) FROM familias') === $quantidadeFamilias, 'exclusão coletiva exige confirmação explícita');
[$status] = $http('POST', ['r' => 'familias/apagar-todas'], ['_csrf' => $configCsrf, 'confirmacao' => 'APAGAR'], $admin);
$assert($status === 302 && (int) Database::value('SELECT COUNT(*) FROM familias') === $quantidadeFamilias, 'exclusão coletiva bloqueia famílias com cesta entregue');
Database::update('familias', $familiaExcluir, ['entregue' => 0]);
[$status] = $http('POST', ['r' => 'familias/apagar-todas'], ['_csrf' => $configCsrf, 'confirmacao' => 'APAGAR'], $admin);
$assert($status === 302 && (int) Database::value('SELECT COUNT(*) FROM familias') === 0 && (int) Database::value('SELECT COUNT(*) FROM familia_integrantes') === 0, 'exclusão coletiva remove famílias e integrantes quando não há entregas');

proc_terminate($server);
proc_close($server);

/* ---- CA4.7: banco antigo (versão 8) ganha login_tentativas; rodar de novo não quebra ---- */
Database::pdo()->exec('DROP TABLE login_tentativas');
Settings::set('schema_version', '8');
Installer::migrate();
Installer::migrate(true);
$assert(Settings::get('schema_version') === Installer::SCHEMA_VERSION && (int) Database::value("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'login_tentativas'") === 1, 'migração cria login_tentativas num banco antigo e é idempotente');

printf("\n%d passed, %d failed\n", $passed, $failed);
exit($failed === 0 ? 0 : 1);
