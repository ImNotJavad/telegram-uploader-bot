#!/usr/bin/env bash
# Ubuntu 22.04/24.04 VPS setup script (PHP 8.4 + Nginx + MySQL + Redis + Supervisor)
set -euo pipefail

PHP_VER="8.4"
APP_DIR="/var/www/uploderbot"

echo "=== 1. Installing system packages ==="
sudo apt-get update
sudo apt-get install -y software-properties-common curl unzip nginx mysql-server redis-server supervisor composer
sudo add-apt-repository -y ppa:ondrej/php
sudo apt-get update
sudo apt-get install -y \
  php${PHP_VER}-fpm php${PHP_VER}-cli php${PHP_VER}-mysql php${PHP_VER}-sqlite3 php${PHP_VER}-curl \
  php${PHP_VER}-mbstring php${PHP_VER}-xml php${PHP_VER}-zip php${PHP_VER}-redis php${PHP_VER}-apcu

echo "=== 2. Preparing Composer autoload and storage directories ==="
cd "${APP_DIR}"
mkdir -p \
  "${APP_DIR}/storage/logs" \
  "${APP_DIR}/storage/locks" \
  "${APP_DIR}/storage/db" \
  "${APP_DIR}/storage/tmp" \
  "${APP_DIR}/storage/backups" \
  "${APP_DIR}/storage/cache"
composer dump-autoload --optimize --no-dev
sudo chown -R www-data:www-data "${APP_DIR}"
sudo chmod 750 "${APP_DIR}"

echo "=== 3. Installing Supervisor worker config ==="
sudo cp "${APP_DIR}/deploy/supervisor-worker.conf" /etc/supervisor/conf.d/uploderbot-worker.conf
sudo supervisorctl reread

if [[ -f "${APP_DIR}/.env" ]]; then
  echo "=== .env detected; updating Supervisor worker ==="
  sudo chmod 600 "${APP_DIR}/.env"
  sudo chown www-data:www-data "${APP_DIR}/.env"
  sudo supervisorctl update
else
  echo "=== Skipping worker startup until .env and database setup are complete ==="
fi

echo ""
echo "=== Remaining manual steps ==="
echo "1) cp .env.example .env && chmod 600 .env && nano .env"
echo "   Set BOT_TOKEN, BOT_OWNER, INSTALL_KEY, CRON_KEY, DB_PASS, and REDIS_ENABLED=true"
echo "2) Initialize database tables & migrations:"
echo "   sudo -u www-data php bin/setup.php YOUR_INSTALL_KEY"
echo "3) Enable and start the background worker:"
echo "   sudo supervisorctl update && sudo supervisorctl start uploderbot-worker:*"
echo "4) Copy deploy/nginx.conf to /etc/nginx/sites-available/uploderbot and configure TLS (certbot --nginx)"
echo "5) Register Telegram webhook:"
echo "   sudo -u www-data php bin/setwebhook.php YOUR_INSTALL_KEY set https://bot.example.com/webhook.php"
