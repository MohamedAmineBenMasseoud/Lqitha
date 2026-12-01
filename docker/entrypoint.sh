#!/usr/bin/env bash
set -euo pipefail

# Support dynamic $PORT from PaaS hosts (Render, Railway, Fly.io)
PORT="${PORT:-80}"
sed -ri "s/^Listen [0-9]+/Listen ${PORT}/" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

# Ensure upload directories exist and are writable by Apache
mkdir -p /var/www/html/uploads/posts /var/www/html/uploads/avatars /var/www/html/uploads/chat
chown -R www-data:www-data /var/www/html/uploads 2>/dev/null || chmod -R 777 /var/www/html/uploads 2>/dev/null || true

# Auto-import schema & demo data on first boot if database is empty
if [ "${AUTO_IMPORT_DB:-true}" != "false" ]; then
    php /var/www/html/docker/init_db.php || true
fi

exec "$@"
