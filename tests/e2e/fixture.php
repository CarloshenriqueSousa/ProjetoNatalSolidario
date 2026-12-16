<?php
/**
 * Cenário do teste e2e num SQLite novo: roda o instalador e cria contas e turmas só de teste.
 * Uso: php tests/e2e/fixture.php /tmp/ns-e2e.sqlite   (o arquivo não pode existir)
 * As contas e senhas abaixo são as mesmas de tests/e2e/e2e.js.
 */
$db = $argv[1] ?? '';
if ($db === '' || file_exists($db)) {
    fwrite(STDERR, "Informe um arquivo SQLite que ainda não existe (ex.: /tmp/ns-e2e.sqlite).\n");
    exit(1);
}
foreach ([
    'NS_DB_DRIVER' => 'sqlite', 'NS_DB_SQLITE' => $db, 'NS_APP_ENV' => 'development', 'NS_ESCOLA_NOME' => 'Escola E2E',
    'NS_ADMIN_NOME' => 'Diretor E2E', 'NS_ADMIN_EMAIL' => 'diretor@e2e.test', 'NS_ADMIN_SENHA' => 'e2e-diretor-senha',
] as $k => $v) putenv("$k=$v");

require __DIR__ . '/../../database/install.php';

$agora = now();
$usuario = static fn(array $u) => Database::insert('usuarios', $u + ['ativo' => 1, 'criado_em' => $agora]);

$tids = [];
foreach ([['3º Ano A', '3º ano'], ['3º Ano B', '3º ano'], ['3º Ano C', '3º ano'], ['1º Ano A', '1º ano']] as [$nome, $serie]) {
    $tids[$nome] = Database::insert('turmas', ['nome' => $nome, 'serie' => $serie, 'curso' => 'Teste', 'turno' => 'Manhã', 'lider_nome' => 'Líder ' . $nome, 'ativo' => 1, 'criado_em' => $agora]);
}

$sub = $usuario(['nome' => 'Sub-admin E2E', 'email' => 'subadmin@e2e.test', 'senha_hash' => password_hash('e2e-subadmin-senha', PASSWORD_DEFAULT), 'perfil' => 'subadmin', 'pode_entregar_rifas' => 1, 'pode_receber_rifas' => 1]);
foreach (['dashboard' => 'ver', 'turmas' => 'ver', 'estoque' => 'editar', 'rifas' => 'editar', 'familias' => 'editar', 'patrocinio' => 'ver', 'relatorios' => 'ver'] as $m => $n) {
    Database::insert('permissoes', ['usuario_id' => $sub, 'modulo' => $m, 'nivel' => $n]);
}
$usuario(['nome' => 'Coleta 3º A E2E', 'email' => 'coleta.3a@e2e.test', 'senha_hash' => password_hash('e2e-coleta-senha', PASSWORD_DEFAULT), 'perfil' => 'coleta', 'turma_id' => $tids['3º Ano A']]);
$usuario(['nome' => 'Turma 3º A E2E', 'email' => 'turma.3a@e2e.test', 'senha_hash' => password_hash('e2e-turma-senha', PASSWORD_DEFAULT), 'perfil' => 'turma', 'turma_id' => $tids['3º Ano A']]);

// Um produto em outra turma (3º Ano B), para o teste de permissão da coleta.
$lote = Database::insert('lotes_produtos', ['codigo' => 'LT-E2E-0001', 'turma_id' => $tids['3º Ano B'], 'categoria' => 'roupa', 'criado_em' => $agora]);
$pid = Database::insert('produtos', ['lote_id' => $lote, 'turma_id' => $tids['3º Ano B'], 'categoria' => 'roupa', 'descricao' => 'Camiseta E2E', 'quantidade_inicial' => 5, 'quantidade' => 5, 'criado_em' => $agora]);
Database::insert('movimentacoes_estoque', ['produto_id' => $pid, 'tipo' => 'entrada', 'quantidade' => 5, 'motivo' => 'Cadastro do lote', 'criado_em' => $agora]);

echo "✔ Cenário e2e criado em $db\n";
