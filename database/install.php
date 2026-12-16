<?php
/**
 * Instalação via linha de comando.
 *
 *   php database/install.php    cria tabelas, configurações padrão e a conta do diretor (NS_ADMIN_* do .env)
 *
 * No MySQL, crie o banco antes:  CREATE DATABASE natal_solidario CHARACTER SET utf8mb4;
 */
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/Installer.php';

Installer::createSchema();
Installer::seedDefaults();
echo "✔ Estrutura do banco criada (" . Database::driver() . ").\n";

if (Database::value("SELECT COUNT(*) FROM usuarios WHERE perfil = 'admin'")) {
    exit(0);
}
// Senha só por variável de ambiente: argumentos ficam visíveis na lista de processos.
$nome = trim((string) ns_env('NS_ADMIN_NOME'));
$email = trim((string) ns_env('NS_ADMIN_EMAIL'));
$senha = (string) ns_env('NS_ADMIN_SENHA');
if ($nome === '' && $email === '' && $senha === '') {
    echo "ℹ Nenhum administrador cadastrado. Preencha NS_ADMIN_NOME, NS_ADMIN_EMAIL e NS_ADMIN_SENHA no .env e rode o instalador de novo.\n";
    exit(0);
}
if ($nome === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($senha) < Auth::SENHA_MIN) {
    fwrite(STDERR, "NS_ADMIN_NOME, NS_ADMIN_EMAIL (e-mail válido) e NS_ADMIN_SENHA (" . Auth::SENHA_MIN . "+ caracteres) são obrigatórios para criar o diretor.\n");
    exit(1);
}
Installer::createAdmin($nome, $email, $senha);
echo "✔ Conta do diretor criada.\n";
