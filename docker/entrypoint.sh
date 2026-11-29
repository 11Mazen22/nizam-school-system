#!/bin/sh
# Nizam container start-up.
#
# 1. Generate config/config.php from platform environment variables.
# 2. Make the persistent storage paths writable.
# 3. Apply pending migrations (idempotent; a failed migration stops the
#    container instead of serving a half-built schema).
# 4. Serve on the platform's port.
#
# Required: DB_HOST, DB_DATABASE, DB_USERNAME. DB_PASSWORD may be empty for a
# local development database but should be set on Railway.
set -eu

: "${DB_HOST:?DB_HOST is required}"
: "${DB_DATABASE:?DB_DATABASE is required}"
: "${DB_USERNAME:?DB_USERNAME is required}"

DB_DRIVER="${DB_DRIVER:-pgsql}"
DB_PORT="${DB_PORT:-5432}"
DB_PASSWORD="${DB_PASSWORD:-}"
APP_TIMEZONE="${APP_TIMEZONE:-Africa/Cairo}"
SCHEDULED_BACKUP_TOKEN="${SCHEDULED_BACKUP_TOKEN:-}"

# Railway terminates TLS at its edge; the app must trust the forwarded address
# for per-person login throttling instead of treating every user as one IP.
export TRUST_PROXY_HEADERS="${TRUST_PROXY_HEADERS:-1}"

cat > /var/www/html/config/config.php <<PHP
<?php
// Generated at container start-up from the platform environment. Never copy
// this file out of the running service or commit it.
return [
    'driver'   => '${DB_DRIVER}',
    'host'     => '${DB_HOST}',
    'port'     => ${DB_PORT},
    'database' => '${DB_DATABASE}',
    'username' => '${DB_USERNAME}',
    'password' => '${DB_PASSWORD}',
    'charset'  => 'utf8mb4',
    'email' => [
        'enabled'         => filter_var('${MAIL_ENABLED:-false}', FILTER_VALIDATE_BOOLEAN),
        'from_email'      => '${MAIL_FROM_EMAIL:-noreply@school.local}',
        'from_name'       => '${MAIL_FROM_NAME:-Hadaba Al-Ahram Language School}',
        'smtp_host'       => '${MAIL_SMTP_HOST:-}' === '' ? null : '${MAIL_SMTP_HOST:-}',
        'smtp_port'       => '${MAIL_SMTP_PORT:-}' === '' ? null : (int) '${MAIL_SMTP_PORT:-}',
        'smtp_encryption' => '${MAIL_SMTP_ENCRYPTION:-tls}',
        'smtp_user'       => '${MAIL_SMTP_USER:-}' === '' ? null : '${MAIL_SMTP_USER:-}',
        'smtp_password'   => '${MAIL_SMTP_PASSWORD:-}' === '' ? null : '${MAIL_SMTP_PASSWORD:-}',
    ],
    'scheduled_backup_token' => '${SCHEDULED_BACKUP_TOKEN}',
];
PHP
chmod 640 /var/www/html/config/config.php
chown www-data:www-data /var/www/html/config/config.php

mkdir -p /var/www/html/storage/logs \
         /var/www/html/storage/uploads \
         /var/www/html/storage/sessions \
         /var/www/html/database/backups
chown -R www-data:www-data /var/www/html/storage /var/www/html/database/backups

# Apache listens on the platform-provided port.
LISTEN_PORT="${PORT:-8080}"
sed -ri "s/^Listen 80$/Listen ${LISTEN_PORT}/" /etc/apache2/ports.conf
sed -ri "s/:80>/:${LISTEN_PORT}>/" /etc/apache2/sites-available/000-default.conf

if [ "${NIZAM_SKIP_MIGRATIONS:-0}" != "1" ]; then
    if [ "${DB_DRIVER}" = "pgsql" ]; then
        php /var/www/html/database/migrate-pg.php
    else
        php /var/www/html/database/migrate.php
    fi
fi

exec "$@"
