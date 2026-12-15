<?php
/**
 * Instalação via linha de comando.
 *
 *   php database/install.php                 cria tabelas e configurações padrão
 *   php database/install.php --demo          + dados de demonstração (contas de teste)
 *   php database/install.php --fresh --demo  APAGA o banco SQLite e recria (apenas SQLite)
 *
 * No MySQL, crie o banco antes:  CREATE DATABASE natal_solidario CHARACTER SET utf8mb4;
 * Também é possível instalar pelo navegador: ao abrir o sistema pela primeira vez, o assistente de instalação aparece.
 */
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/Installer.php';

$args = array_slice($argv ?? [], 1);

if (in_array('--demo', $args, true) && APP_ENV === 'production') {
    fwrite(STDERR, "--demo não é permitido com APP_ENV=production (cria contas com senhas públicas).\n");
    exit(1);
}

if (in_array('--fresh', $args, true)) {
    if (Database::driver() !== 'sqlite') {
        fwrite(STDERR, "--fresh só é suportado com SQLite. No MySQL, recrie o banco manualmente.\n");
        exit(1);
    }
    foreach ([DB_SQLITE, DB_SQLITE . '-wal', DB_SQLITE . '-shm'] as $f) {
        if (file_exists($f)) unlink($f);
    }
}

Installer::createSchema();
Installer::seedDefaults();
echo "✔ Estrutura do banco criada (" . Database::driver() . ").\n";

if (in_array('--demo', $args, true)) {
    Installer::seedDemo();
    echo "✔ Dados de demonstração inseridos.\n";
    echo "  admin@natal.local / admin123  ·  subadmin@natal.local / subadmin123\n";
    echo "  coleta.3a@natal.local / coleta123  ·  turma.3a@natal.local / turma123\n";
}

if (Database::value("SELECT COUNT(*) FROM usuarios WHERE perfil = 'admin'")) {
    exit(0);
}
// Senha só por variável de ambiente: argumentos ficam visíveis na lista de processos.
$nome = trim((string) getenv('NS_ADMIN_NOME'));
$email = trim((string) getenv('NS_ADMIN_EMAIL'));
$senha = (string) getenv('NS_ADMIN_SENHA');
if ($nome === '' && $email === '' && $senha === '') {
    echo "ℹ Nenhum administrador cadastrado. Abra o sistema no navegador para criar a conta do diretor.\n";
    exit(0);
}
if ($nome === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($senha) < 10) {
    fwrite(STDERR, "NS_ADMIN_NOME, NS_ADMIN_EMAIL (e-mail válido) e NS_ADMIN_SENHA (10+ caracteres) são obrigatórios para criar o diretor.\n");
    exit(1);
}
Installer::createAdmin($nome, $email, $senha);
echo "✔ Conta do diretor criada.\n";
