# Colocar o Natal Solidário no ar (Hostinger, pelo hPanel)

O passo a passo completo, para quem não é de TI, está no guia **[docs/guia-hostinger.pdf](docs/guia-hostinger.pdf)** (fonte editável: `docs/guia-hostinger.html`; gere o PDF de novo com `php docs/gerar-pdf.php`). Este é o resumo. Não é preciso terminal: tudo é feito pelo hPanel.

1. **Subdomínio e PHP**: crie o subdomínio apontando para `public_html/natal-app/public` e escolha o **PHP 8.3**.
2. **Banco**: em *Bancos de dados MySQL*, crie o banco e o usuário (com o prefixo `uXXXXXXX_`) e uma senha forte.
3. **Código**: envie o ZIP do sistema pelo **Gerenciador de Arquivos** e extraia em `public_html/natal-app/`. O `.htaccess` da raiz bloqueia tudo que não for `public/`.
4. **Configuração**: copie `.env.example` para `.env` (na raiz, ao lado do `.htaccess`), preencha e deixe a permissão em **600**.
5. **Tarefas de cron** (hPanel → *Avançado* → *Tarefas Cron*), com o PHP 8.3 (`/opt/alt/php83/usr/bin/php`, a confirmar no hPanel) e o caminho completo do arquivo:

   | Tarefa | Arquivo | Quando |
   |---|---|---|
   | Instalar / atualizar o banco | `database/install.php` | uma vez, depois de instalar ou atualizar; depois apague a tarefa |
   | Verificar a instalação | `database/verificar.php` | uma vez depois de instalar ou atualizar (pode ficar diária) |
   | Backup | `database/backup.php` | todo dia, de madrugada |

   Nenhum deles recebe argumentos: tudo vem do `.env`. O resultado fica em `storage/logs/install.log`, `verificar.log` e `backup.log` (abra pelo Gerenciador de Arquivos). Pela web, os três respondem 404.
6. **Primeiro acesso**: entre com `NS_ADMIN_EMAIL` e `NS_ADMIN_SENHA`, troque a senha em *Minha conta* e **apague a senha do `.env`** (deixe `NS_ADMIN_SENHA=`). O `verificar.php` acusa ERRO enquanto ela estiver lá.
7. **SSL**: ative no hPanel. O `verificar.php` exige `NS_APP_URL` com `https://`.

**Backups**: ficam em `storage/backups` (ou em `NS_BACKUP_DIR`), 14 dias: `db_AAAA-MM-DD_HHMMSS.sql.gz` (banco) e `uploads_AAAA-MM-DD_HHMMSS.zip` (arquivos enviados). Baixe uma cópia para fora da Hostinger de tempos em tempos.

**Restaurar**: o banco pelo **phpMyAdmin** (*Importar* o `.sql.gz`, que recria as tabelas) e os uploads pelo **Gerenciador de Arquivos** (extrair o zip dentro de `public/uploads`).

**Atualizar**: envie o ZIP novo, extraia por cima (sem apagar `.env`, `storage/` e `public/uploads/`) e rode de novo as tarefas de instalar e verificar.
