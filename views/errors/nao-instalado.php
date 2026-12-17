<?php
// Só o motivo geral, sem senhas nem nomes de banco: o detalhe técnico fica em storage/logs/php-error.log.
$dicas = [
    'conexao' => ['O site não conseguiu se conectar ao banco de dados.', 'Confira no arquivo .env (na pasta do sistema, fora de public/) as linhas NS_DB_NAME, NS_DB_USER e NS_DB_PASS: têm de ser iguais às do banco criado no hPanel, com o prefixo da conta (uXXXXXXX_). Confira também se o .env existe com esse nome exato (e não .env.txt ou .env.example).'],
    'tabelas' => ['O banco conecta, mas as tabelas ainda não foram criadas.', 'Rode a instalação (tarefa de cron do database/install.php, passo 9 do guia) e confira o storage/logs/install.log.'],
    'diretor' => ['As tabelas existem, mas a conta do diretor não foi criada.', 'Preencha NS_ADMIN_NOME, NS_ADMIN_EMAIL e NS_ADMIN_SENHA (10+ caracteres) no .env e rode a instalação de novo. O motivo aparece no storage/logs/install.log.'],
];
[$oque, $fazer] = $dicas[$motivo ?? 'tabelas'] ?? $dicas['tabelas'];
?><!doctype html><meta charset="utf-8"><title>Sistema não instalado</title><div style="font-family:system-ui;max-width:640px;margin:80px auto;padding:24px;border:1px solid #f3c2c9;border-radius:12px;background:#fff5f6;color:#7a1626"><h2 style="margin-top:0">Sistema não instalado</h2><p><b><?= e($oque) ?></b></p><p><?= e($fazer) ?></p><p style="font-size:.9em;opacity:.8">A instalação é feita pelo responsável técnico (veja o guia em docs/, seção "Problemas comuns"). O detalhe técnico fica em storage/logs/php-error.log.</p></div>
