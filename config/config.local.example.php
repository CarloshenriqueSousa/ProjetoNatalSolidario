<?php
// Copie para config/config.local.php e ajuste. Este arquivo local NÃO vai para o GitHub.
return [
    'DB_DRIVER' => 'mysql',      // 'mysql' ou 'sqlite'
    'DB_HOST'   => '127.0.0.1',  // MySQL local
    'DB_PORT'   => '3306',
    'DB_NAME'   => 'natal_solidario',
    'DB_USER'   => 'natal_app',
    'DB_PASS'   => 'PREENCHER_SENHA_CRIADA_NO_MYSQL',
    'APP_ENV'   => 'development',
    'APP_URL'   => '',           // vazio usa o endereço local da requisição
    'APP_DEBUG' => false,        // true mostra detalhes de erros (apenas em desenvolvimento)
];
