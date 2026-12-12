#!/usr/bin/env bash
set -e

PORT="${PORT:-8080}"

# Configure Apache to listen on Railway's assigned $PORT
sed -ri "s/Listen 80/Listen ${PORT}/g" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/g" /etc/apache2/sites-available/000-default.conf

# Ensure only mpm_prefork is loaded for mod_php
rm -f /etc/apache2/mods-enabled/mpm_event.* /etc/apache2/mods-enabled/mpm_worker.*

# Ensure storage directories & permissions (including mounted Railway Volume)
mkdir -p /var/www/html/storage/app/public \
         /var/www/html/storage/framework/cache/data \
         /var/www/html/storage/framework/sessions \
         /var/www/html/storage/framework/views \
         /var/www/html/storage/logs \
         /var/www/html/bootstrap/cache
chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache
chmod -R 775 /var/www/html/storage /var/www/html/bootstrap/cache

# Ensure public/storage symlink exists
rm -rf /var/www/html/public/storage
php artisan storage:link

# Run database migrations safely
php artisan migrate --force

# Auto-seed initial roles, accounts, units, and references on fresh DB
PERAN_COUNT=$(php -r "require 'vendor/autoload.php'; \$app = require 'bootstrap/app.php'; \$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); echo \Illuminate\Support\Facades\DB::table('peran')->count();" 2>/dev/null || echo "0")
USER_COUNT=$(php -r "require 'vendor/autoload.php'; \$app = require 'bootstrap/app.php'; \$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); echo \Illuminate\Support\Facades\DB::table('pengguna')->count();" 2>/dev/null || echo "0")
if [ "$PERAN_COUNT" = "0" ]; then
    echo "[Railway Startup] Database kosong terdeteksi, menjalankan DatabaseSeeder awal..."
    php artisan db:seed --force
elif [ "$USER_COUNT" -le "1" ]; then
    echo "[Railway Startup] Melengkapi 12 akun awal untuk 8 peran FTI..."
    php artisan db:seed --class=PeranDanAdminSeeder --force
fi

# Optimize Laravel caches for production
php artisan config:cache
php artisan route:cache
php artisan view:cache

echo "[Railway Startup] Menjalankan Apache pada port ${PORT}..."
exec apache2-foreground
