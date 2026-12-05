#!/bin/bash
set -e

export APP_ENV=${APP_ENV:-production}
echo "🜂 Racksephnox starting..."
echo "   Environment: ${APP_ENV}"

# ─── Filesystem prep ─────────────────────────────────────────────
mkdir -p storage/framework/sessions storage/framework/views \
         storage/framework/cache/data storage/logs bootstrap/cache database \
         /var/log/supervisor /var/log/nginx /run
chown -R www-data:www-data storage bootstrap/cache database /run 2>/dev/null || true
chmod -R 775 storage bootstrap/cache database 2>/dev/null || true

# ─── Reverb key validation ───────────────────────────────────────
if [ "${BROADCAST_CONNECTION}" = "reverb" ]; then
    if [ -z "${REVERB_APP_KEY}" ] || [ -z "${REVERB_APP_SECRET}" ] || [ -z "${REVERB_APP_ID}" ]; then
        echo "⚠️  Reverb keys missing. Real-time updates disabled."
    else
        echo "✅ Reverb keys present."
    fi
fi

# ─── Autoloader ──────────────────────────────────────────────────
echo "📦 Refreshing autoloader..."
composer dump-autoload --optimize --no-scripts --classmap-authoritative

# ─── Migrations ──────────────────────────────────────────────────
echo "🗃️  Running migrations..."
php artisan migrate --force

# ─── Critical Caching Step (Fast enough to run before Nginx) ─────
echo "⚙️  Clearing old caches and rebuilding..."
php artisan optimize:clear
php artisan route:clear
php artisan view:clear

php artisan route:cache
php artisan config:cache
php artisan view:cache

# ─── START SUPERVISOR (Nginx + PHP-FPM) EARLY ────────────────────
echo ""
echo "🚀 Starting core services (nginx, php-fpm) to bind port immediately..."
/usr/bin/supervisord -c /etc/supervisord.conf &
SUPERVISOR_PID=$!
echo "✅ Core services bound to port."

# ─── BACKGROUND TASKS (Heavy operations) ─────────────────────────
(
    # 1. Warm Dashboard Cache
    echo "🔥 Warming admin dashboard cache (background)..."
    php artisan admin:warm-cache || echo "⚠️  Cache warm failed — continuing."
    
    # 2. Seeders (Only run if SKIP_SEED is not set)
    if [ -z "$SKIP_SEED" ]; then
        echo "🌱 Seeding reference data (background)..."
        if php artisan db:seed --force; then
            echo "✅ Seeding complete."
        else
            echo "⚠️  Seeding failed — deploy continues."
        fi
    else
        echo "⏭  SKIP_SEED set — skipping seeder."
    fi

    # 3. Post-deploy verification
    echo ""
    echo "🔎 Post-deploy verification (background)..."
    if php artisan deploy:verify; then
        echo "✅ Verification complete."
    else
        echo "⚠️  Verification command failed — deploy continues."
    fi
    echo ""
    echo "🎉 Background startup tasks fully complete!"
) &

# ─── Startup summary ─────────────────────────────────────────────
echo "🚀 Background processes started:"
echo "   • Cache Warmer & Seeder"
echo ""
echo "Waiting for services to exit..."

# Keep the container alive by waiting on supervisor
wait $SUPERVISOR_PID
