#!/bin/bash
# Natal Solidário: instala ou atualiza o sistema num servidor Ubuntu/Debian (Apache + PHP 8.3 + MySQL).
# Pode rodar de novo sem estragar nada (por exemplo, depois de um git pull), exceto com NS_LIMPAR_BANCO=1.
#   sudo bash deploy/instalar.sh            (lê /etc/natal-solidario.env)
#   sudo NS_ENV_FILE=/outro/arquivo bash deploy/instalar.sh
set -eu

APP_DIR="$(cd "$(dirname "$0")/.." && pwd)"
ENV_FILE="${NS_ENV_FILE:-/etc/natal-solidario.env}"

[ "$(id -u)" -eq 0 ] || { echo "Rode com sudo." >&2; exit 1; }
if [ ! -f "$ENV_FILE" ]; then
    install -m 600 "$APP_DIR/.env.example" "$ENV_FILE"
    echo "Criei $ENV_FILE a partir do .env.example. Preencha-o (nano $ENV_FILE) e rode este script de novo." >&2
    exit 1
fi
chmod 600 "$ENV_FILE"
set -a; . "$ENV_FILE"; set +a

for v in NS_DOMINIO NS_DB_NAME NS_DB_USER NS_DB_PASS; do
    eval "val=\${$v:-}"
    [ -n "$val" ] || { echo "Falta $v em $ENV_FILE" >&2; exit 1; }
done
case "$NS_DB_PASS${NS_ADMIN_SENHA:-}" in *troque-por*) echo "Troque as senhas de exemplo em $ENV_FILE por senhas fortes." >&2; exit 1;; esac
printf '%s' "$NS_DB_NAME$NS_DB_USER" | grep -Eq '^[A-Za-z0-9_]+$' || { echo "NS_DB_NAME e NS_DB_USER: só letras, números e _" >&2; exit 1; }
NS_DB_HOST="${NS_DB_HOST:-localhost}"
NS_APP_ENV="${NS_APP_ENV:-production}"
NS_APP_URL="${NS_APP_URL:-https://$NS_DOMINIO/}"
PHP=php8.3

echo "==> Pacotes"
export DEBIAN_FRONTEND=noninteractive
apt-get update -q
if ! apt-cache show php8.3 >/dev/null 2>&1; then
    # Debian 12 e Ubuntu antigos não trazem PHP 8.3: usa o repositório de Ondřej Surý.
    apt-get install -y -q ca-certificates curl lsb-release
    if grep -qi ubuntu /etc/os-release; then
        apt-get install -y -q software-properties-common
        add-apt-repository -y ppa:ondrej/php
    else
        curl -fsSLo /usr/share/keyrings/sury-php.gpg https://packages.sury.org/php/apt.gpg
        echo "deb [signed-by=/usr/share/keyrings/sury-php.gpg] https://packages.sury.org/php/ $(lsb_release -sc) main" > /etc/apt/sources.list.d/sury-php.list
    fi
    apt-get update -q
fi
apt-get install -y -q apache2 mysql-server cron curl \
    libapache2-mod-php8.3 php8.3-cli php8.3-mysql php8.3-gd php8.3-zip php8.3-intl php8.3-mbstring php8.3-xml
[ "${NS_PULAR_HTTPS:-0}" = 1 ] || apt-get install -y -q certbot python3-certbot-apache

echo "==> Subida automática (systemd)"
for s in apache2 mysql cron; do
    mkdir -p "/etc/systemd/system/$s.service.d"
    printf '[Service]\nRestart=on-failure\nRestartSec=5\n' > "/etc/systemd/system/$s.service.d/restart.conf"
done
systemctl daemon-reload
systemctl enable --now mysql apache2 cron

echo "==> Banco de dados"
senha_sql=$(printf '%s' "$NS_DB_PASS" | sed "s/'/''/g; s/\\\\/\\\\\\\\/g")
limpar=""
if [ "${NS_LIMPAR_BANCO:-0}" = 1 ]; then
    echo "!!! NS_LIMPAR_BANCO=1: apagando o banco $NS_DB_NAME e todos os dados. Volte para 0 depois."
    limpar="DROP DATABASE IF EXISTS \`$NS_DB_NAME\`;"
fi
# root local entra por auth_socket (sudo mysql), sem senha.
mysql <<SQL
$limpar
CREATE DATABASE IF NOT EXISTS \`$NS_DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '$NS_DB_USER'@'localhost' IDENTIFIED BY '$senha_sql';
ALTER USER '$NS_DB_USER'@'localhost' IDENTIFIED BY '$senha_sql';
GRANT ALL PRIVILEGES ON \`$NS_DB_NAME\`.* TO '$NS_DB_USER'@'localhost';
FLUSH PRIVILEGES;
SQL

echo "==> Configuração do sistema (config/config.local.php)"
# O sistema já lê config/config.local.php (fora do Git); gerado com var_export para não ter problema com aspas.
NS_DB_HOST="$NS_DB_HOST" NS_APP_URL="$NS_APP_URL" NS_APP_ENV="$NS_APP_ENV" $PHP -r '
echo "<?php\n// Gerado por deploy/instalar.sh. Não edite: mude o .env do servidor e rode o script de novo.\nreturn " . var_export([
    "DB_DRIVER" => "mysql",
    "DB_HOST"   => getenv("NS_DB_HOST"),
    "DB_NAME"   => getenv("NS_DB_NAME"),
    "DB_USER"   => getenv("NS_DB_USER"),
    "DB_PASS"   => getenv("NS_DB_PASS"),
    "APP_URL"   => getenv("NS_APP_URL"),
    "APP_ENV"   => getenv("NS_APP_ENV"),
    "APP_DEBUG" => false,
], true) . ";\n";' > "$APP_DIR/config/config.local.php.tmp"
mv "$APP_DIR/config/config.local.php.tmp" "$APP_DIR/config/config.local.php"
chown root:www-data "$APP_DIR/config/config.local.php"
chmod 640 "$APP_DIR/config/config.local.php"

echo "==> Pastas"
mkdir -p "$APP_DIR/public/uploads"
chown www-data:www-data "$APP_DIR/public/uploads"
find "$APP_DIR/public/uploads" -mindepth 1 -not -name .htaccess -exec chown www-data:www-data {} +

echo "==> Tabelas e primeiro diretor (database/install.php, sem demo)"
(cd "$APP_DIR" && runuser -u www-data -- env \
    NS_APP_ENV="$NS_APP_ENV" NS_APP_DEBUG=false NS_APP_URL="$NS_APP_URL" \
    NS_DB_DRIVER=mysql NS_DB_HOST="$NS_DB_HOST" NS_DB_NAME="$NS_DB_NAME" NS_DB_USER="$NS_DB_USER" NS_DB_PASS="$NS_DB_PASS" \
    NS_ADMIN_NOME="${NS_ADMIN_NOME:-}" NS_ADMIN_EMAIL="${NS_ADMIN_EMAIL:-}" NS_ADMIN_SENHA="${NS_ADMIN_SENHA:-}" \
    $PHP database/install.php)

echo "==> Apache"
sed -e "s|__DOMINIO__|$NS_DOMINIO|g" -e "s|__APP_DIR__|$APP_DIR|g" "$APP_DIR/deploy/apache-vhost.conf" \
    > /etc/apache2/sites-available/natal-solidario.conf
a2dismod -q mpm_event mpm_worker >/dev/null 2>&1 || true
for m in $(ls /etc/apache2/mods-enabled | sed -n 's/^\(php[0-9.]*\)\.load$/\1/p'); do
    [ "$m" = php8.3 ] || a2dismod -q "$m"
done
a2enmod -q mpm_prefork php8.3 rewrite headers
a2dissite -q 000-default >/dev/null 2>&1 || true
a2ensite -q natal-solidario
apache2ctl configtest
systemctl restart apache2

echo "==> Backup diário (cron, 02:30)"
printf 'SHELL=/bin/sh\n30 2 * * * root NS_ENV_FILE=%s bash %s/deploy/backup.sh >> /var/log/natal-solidario-backup.log 2>&1\n' \
    "$ENV_FILE" "$APP_DIR" > /etc/cron.d/natal-solidario
chmod 644 /etc/cron.d/natal-solidario

if [ "${NS_PULAR_HTTPS:-0}" = 1 ]; then
    echo "==> HTTPS pulado (NS_PULAR_HTTPS=1)"
else
    echo "==> HTTPS (certbot)"
    [ -n "${NS_ACME_EMAIL:-}" ] || { echo "Falta NS_ACME_EMAIL em $ENV_FILE" >&2; exit 1; }
    certbot --apache -n --agree-tos --redirect --keep-until-expiring -m "$NS_ACME_EMAIL" -d "$NS_DOMINIO"
    systemctl enable --now certbot.timer
fi

echo "Pronto: abra $NS_APP_URL"
