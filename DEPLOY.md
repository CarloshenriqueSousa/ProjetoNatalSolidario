# Colocar o Natal Solidário no ar (servidor Linux)

Passo a passo para instalar o sistema num servidor **Ubuntu 22.04/24.04 ou Debian 12** com Apache, PHP 8.3 e MariaDB, com HTTPS automático e backup diário. Tudo é feito pelo script `deploy/instalar.sh`.

> Por que Apache com `mod_php` (e não php-fpm): é um serviço a menos para subir e vigiar, e o `.htaccess` do sistema funciona sem ajuste. Para o tamanho deste uso, é o mais simples e estável.

## 1. Antes de começar
- Um servidor com Ubuntu ou Debian e acesso de administrador (`sudo`).
- O **domínio** (ex.: `natal.suaescola.com.br`) apontando para o IP do servidor (registro DNS tipo A). Confira com `ping natal.suaescola.com.br`.
- As **portas 80 e 443** abertas no firewall do servidor/provedor (se usar `ufw`: `sudo ufw allow 80,443/tcp`).

## 2. Baixar o sistema
```bash
sudo apt-get update && sudo apt-get install -y git
sudo git clone https://github.com/CarloshenriqueSousa/ProjetoNatalSolidario.git /var/www/natal-solidario
cd /var/www/natal-solidario
```

## 3. Preencher a configuração
```bash
sudo install -m 600 .env.example /etc/natal-solidario.env
sudo nano /etc/natal-solidario.env
```
Preencha o domínio (`NS_DOMINIO`), o e-mail do HTTPS (`NS_ACME_EMAIL`), a senha do banco (`NS_DB_PASS`) e os dados do diretor (`NS_ADMIN_*`). Para gerar senhas fortes: `openssl rand -base64 24`.

O arquivo fica em `/etc/natal-solidario.env`, fora da pasta do sistema, com permissão só para o administrador (`chmod 600`). **Ele nunca vai para o GitHub.**

## 4. Instalar
```bash
sudo bash deploy/instalar.sh
```
O script instala Apache, PHP 8.3 e MariaDB, cria o banco e o usuário, cria as tabelas (sem dados de demonstração), configura o site, liga o HTTPS (certbot, com renovação automática), agenda o backup e deixa tudo para **subir sozinho quando o servidor reiniciar** (com reinício automático se algum serviço cair). Pode rodar o script de novo quando quiser: ele não apaga nada.

Abra `https://SEU-DOMÍNIO` no navegador.

## 5. Primeiro acesso do diretor
- **Com o PR-A ("fix/producao-segura") já no sistema:** o diretor é criado pelo script com `NS_ADMIN_NOME`, `NS_ADMIN_EMAIL` e `NS_ADMIN_SENHA`. Entre com esse e-mail e senha.
- **Antes do PR-A entrar:** o script cria as tabelas, mas o diretor é criado pelo assistente na tela. **Logo depois de instalar, abra o site você mesmo e crie a conta do diretor**, antes de divulgar o endereço (quem abrir primeiro cria a conta). **Não marque** "Carregar dados de demonstração".

Depois do primeiro login: troque a senha em **"Minha conta"** e apague o valor de `NS_ADMIN_SENHA` do `/etc/natal-solidario.env` (deixe `NS_ADMIN_SENHA=`).

## 6. Atualizar o sistema
```bash
cd /var/www/natal-solidario
sudo git pull origin main
sudo bash deploy/instalar.sh
```
O script aplica as mudanças de banco e reinicia o Apache.

## 7. Backup
Todo dia às 02:30 o servidor guarda em `/var/backups/natal-solidario`:
- `db_DATA.sql.gz`: cópia do banco;
- `uploads_DATA.tar.gz`: logos enviados.

Arquivos com mais de 14 dias são apagados. Fazer um backup agora: `sudo bash deploy/backup.sh`.

Listar: `sudo ls -lh /var/backups/natal-solidario`

**Restaurar** (troque `DATA` pela data escolhida):
```bash
gunzip -c /var/backups/natal-solidario/db_DATA.sql.gz | sudo mariadb natal_solidario
sudo tar -xzf /var/backups/natal-solidario/uploads_DATA.tar.gz -C /var/www/natal-solidario/public/uploads
sudo chown -R www-data:www-data /var/www/natal-solidario/public/uploads
```
Faça um teste de restauração uma vez antes do evento. A cópia do backup para fora do servidor ainda não está pronta: por enquanto, baixe os arquivos de vez em quando (`scp`).

## 8. Onde ver erros (logs)
- Site: `sudo tail -f /var/log/apache2/natal-solidario-error.log`
- Serviços: `sudo journalctl -u apache2 -u mariadb --since today`
- Backup: `sudo tail /var/log/natal-solidario-backup.log`
- HTTPS: `sudo certbot certificates`

## 9. Dados pessoais (LGPD)
O sistema guarda dados pessoais das famílias (nomes, documentos, telefones, endereços). Por isso:
- o `/etc/natal-solidario.env` e os backups **não saem do servidor** (nem por WhatsApp/e-mail);
- **nunca** use dados de demonstração em produção, nem dados reais em testes;
- dê acesso ao sistema só a quem precisa, cada pessoa com sua própria conta;
- combine com a escola quem é responsável pelos dados e quando apagá-los depois do evento.
