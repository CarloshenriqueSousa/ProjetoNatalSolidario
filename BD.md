# Configuração do banco de dados

Requer PHP 8.3 ou superior; o XAMPP com PHP 8.2 não é mais suportado.
Produção é por Docker (veja `DEPLOY.md`).

O sistema usa MySQL/MariaDB por padrão. O SQLite também está disponível para
desenvolvimento local. Este guia configura o banco MySQL sem apagar dados
existentes.

## MySQL ou MariaDB

1. Inicie o serviço MySQL/MariaDB. No XAMPP, inicie o MySQL pelo painel.
2. Crie o banco e um usuário dedicado. No Linux, abra o cliente administrativo:

   ```bash
   sudo mysql
   ```

   Execute no prompt do MySQL, substituindo a senha de exemplo por uma senha
   própria:

   ```sql
   CREATE DATABASE IF NOT EXISTS natal_solidario
     CHARACTER SET utf8mb4
     COLLATE utf8mb4_unicode_ci;

   CREATE USER IF NOT EXISTS 'admin'@'127.0.0.1'
     IDENTIFIED BY 'substitua-por-uma-senha-forte';

   GRANT ALL PRIVILEGES ON natal_solidario.*
     TO 'admin'@'127.0.0.1';

   FLUSH PRIVILEGES;
   EXIT;
   ```

   Se esse usuário já existir, `CREATE USER IF NOT EXISTS` não troca a senha.
   Use a senha existente na configuração local ou altere-a conscientemente no
   MySQL. Não é necessário executar `DROP DATABASE` para uma instalação nova.

3. Crie `config/config.local.php` na raiz do projeto. Esse arquivo é ignorado
   pelo Git; não publique credenciais:

   ```php
   <?php
   return [
       'DB_DRIVER' => 'mysql',
       'DB_HOST'   => '127.0.0.1',
       'DB_PORT'   => '3306',
       'DB_NAME'   => 'natal_solidario',
       'DB_USER'   => 'admin',
       'DB_PASS'   => 'substitua-pela-senha-configurada-no-mysql',
   ];
   ```

   O host `127.0.0.1` deve corresponder ao usuário MySQL criado como
   `'admin'@'127.0.0.1'`. Se mudar host ou usuário, ajuste ambos de forma
   compatível.

4. Na raiz do projeto, crie as tabelas e configurações padrão:

   ```bash
   php database/install.php
   ```

   Para incluir contas e registros de demonstração em um ambiente de teste:

   ```bash
   php database/install.php --demo
   ```

   Com `NS_APP_ENV=production`, `--demo` é recusado (código 1). Em produção, o
   diretor é criado pela linha de comando quando `NS_ADMIN_NOME`, `NS_ADMIN_EMAIL`
   e `NS_ADMIN_SENHA` (10+ caracteres) estão definidas e ainda não há diretor. O instalador cria o esquema
   definido em `database/schema.php`; não é preciso importar um arquivo SQL
   manualmente.

### XAMPP / Windows

Só para desenvolvimento, com PHP 8.3. Inicie o MySQL no XAMPP, crie o banco e o usuário pelo phpMyAdmin ou pelo
cliente MySQL com os comandos acima. Depois crie `config/config.local.php` e
execute `php database/install.php` usando o PHP CLI instalado no computador.

## SQLite (sem servidor MySQL)

Crie `config/config.local.php` com:

```php
<?php
return ['DB_DRIVER' => 'sqlite'];
```

O SQLite usa `storage/natal_solidario.sqlite`. Para criar o banco com os dados
de demonstração:

```bash
php database/install.php --fresh --demo
```

`--fresh` só funciona com SQLite e apaga o arquivo local do banco antes de
recriá-lo. **Não use essa opção se quiser preservar os dados.**

## Atenção antes de recriar um banco

Apagar um banco é irreversível sem backup. Antes de qualquer `DROP DATABASE`,
confirme que está no ambiente correto e faça uma cópia de segurança. Para uma
instalação inicial, use `CREATE DATABASE IF NOT EXISTS` e o instalador; não
execute comandos de remoção.

Se a conexão falhar, confira se o serviço está ativo, se host/porta e
credenciais em `config/config.local.php` correspondem ao usuário MySQL e se o
PHP tem a extensão PDO do driver habilitada (`pdo_mysql` para MySQL ou
`pdo_sqlite` para SQLite).
