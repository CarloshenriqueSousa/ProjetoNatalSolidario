<?php
/**
 * Instalação e atualização do banco (cron do hPanel ou linha de comando), sem argumentos:
 *
 *   php database/install.php    cria/atualiza as tabelas, configurações padrão e a conta do diretor (NS_ADMIN_* do .env)
 *
 * Idempotente: rodar de novo não apaga nem duplica nada. Log em storage/logs/install.log.
 * No MySQL, crie o banco antes (no hPanel: Bancos de dados MySQL).
 */
require_once __DIR__ . '/cli.php';
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/Installer.php';

$log = ns_logger('install');
try {
    Installer::createSchema();
    Installer::seedDefaults();
} catch (Throwable $e) {
    $log('ERRO', 'Falha ao criar/atualizar o banco: ' . $e->getMessage());
    exit(1);
}
$log('OK', 'Estrutura do banco criada (' . Database::driver() . ').', '✔ Estrutura do banco criada (' . Database::driver() . ').');

if (Database::value("SELECT COUNT(*) FROM usuarios WHERE perfil = 'admin'")) {
    exit(0);
}
// Senha só pelo .env (ou variável de ambiente): argumentos ficam visíveis na lista de processos.
$nome = trim((string) ns_env('NS_ADMIN_NOME'));
$email = trim((string) ns_env('NS_ADMIN_EMAIL'));
$senha = (string) ns_env('NS_ADMIN_SENHA');
if ($nome === '' && $email === '' && $senha === '') {
    $msg = 'Nenhum administrador cadastrado. Preencha NS_ADMIN_NOME, NS_ADMIN_EMAIL e NS_ADMIN_SENHA no .env e rode o instalador de novo.';
    $log('AVISO', $msg, "ℹ $msg");
    exit(0);
}
if ($nome === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($senha) < Auth::SENHA_MIN) {
    $msg = 'NS_ADMIN_NOME, NS_ADMIN_EMAIL (e-mail válido) e NS_ADMIN_SENHA (' . Auth::SENHA_MIN . '+ caracteres) são obrigatórios para criar o diretor.';
    $log('ERRO', $msg, $msg);
    exit(1);
}
Installer::createAdmin($nome, $email, $senha);
$log('OK', 'Conta do diretor criada.', '✔ Conta do diretor criada.');
