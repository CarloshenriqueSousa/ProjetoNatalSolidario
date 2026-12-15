# Colocar o Natal Solidário no ar (servidor Linux)

Passo a passo para instalar o sistema num servidor **Ubuntu 22.04/24.04** com Apache, PHP 8.3 e MySQL, com HTTPS automático e backup diário. Tudo é feito pelo script `deploy/instalar.sh`.

> Por que Apache com `mod_php` (e não php-fpm): é um serviço a menos para subir e vigiar, e o `.htaccess` do sistema funciona sem ajuste. Para o tamanho deste uso, é o mais simples e estável.

## 1. Antes de começar
- Um servidor com Ubuntu (o Debian 12 não traz o pacote `mysql-server`) e acesso de administrador (`sudo`).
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
O script instala Apache, PHP 8.3 e MySQL, cria o banco e o usuário, cria as tabelas (sem dados de demonstração), configura o site, liga o HTTPS (certbot, com renovação automática), agenda o backup e deixa tudo para **subir sozinho quando o servidor reiniciar** (com reinício automático se algum serviço cair). Pode rodar o script de novo quando quiser: ele não apaga nada (a não ser com `NS_LIMPAR_BANCO=1`, abaixo).

**Começar com o banco vazio (`NS_LIMPAR_BANCO`)**: com `NS_LIMPAR_BANCO=1` no `/etc/natal-solidario.env`, o script **APAGA TODOS OS DADOS** do banco (`DROP DATABASE`) e o recria vazio, com as tabelas e o diretor. Não dá para desfazer: faça um backup antes (`sudo bash deploy/backup.sh`). **Volte para `NS_LIMPAR_BANCO=0` logo depois**, senão a próxima execução (por exemplo, numa atualização) apaga tudo de novo. Com `0` (padrão) ou sem a variável, nada é apagado.

Abra `https://SEU-DOMÍNIO` no navegador.

## 5. Primeiro acesso do diretor
O script cria a conta do diretor com `NS_ADMIN_NOME`, `NS_ADMIN_EMAIL` e `NS_ADMIN_SENHA` (senha com pelo menos 10 caracteres). Entre com esse e-mail e senha. Em produção (`NS_APP_ENV=production`) o assistente de instalação pelo navegador fica desligado e não há dados de demonstração.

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
gunzip -c /var/backups/natal-solidario/db_DATA.sql.gz | sudo mysql natal_solidario
sudo tar -xzf /var/backups/natal-solidario/uploads_DATA.tar.gz -C /var/www/natal-solidario/public/uploads
sudo chown -R www-data:www-data /var/www/natal-solidario/public/uploads
```
Faça um teste de restauração uma vez antes do evento. A cópia do backup para fora do servidor ainda não está pronta: por enquanto, baixe os arquivos de vez em quando (`scp`).

## 8. Onde ver erros (logs)
- Site: `sudo tail -f /var/log/apache2/natal-solidario-error.log`
- Serviços: `sudo journalctl -u apache2 -u mysql --since today`
- Backup: `sudo tail /var/log/natal-solidario-backup.log`
- HTTPS: `sudo certbot certificates`

## 9. Dados pessoais (LGPD)
O sistema guarda dados pessoais das famílias (nomes, documentos, telefones, endereços). Por isso:
- o `/etc/natal-solidario.env` e os backups **não saem do servidor** (nem por WhatsApp/e-mail);
- **nunca** use dados de demonstração em produção, nem dados reais em testes;
- dê acesso ao sistema só a quem precisa, cada pessoa com sua própria conta;
- combine com a escola quem é responsável pelos dados e quando apagá-los depois do evento.
