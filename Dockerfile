# ═══════════════════════════════════════════════════════════════
#  RACKSEPHNOX · DOCKERFILE (PostgreSQL/Neon · Debian · Production)
# ═══════════════════════════════════════════════════════════════

# ─── Stage 1: Composer vendor ───
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install \
    --no-dev \
    --no-interaction \
    --no-scripts \
    --prefer-dist \
    --optimize-autoloader \
    --ignore-platform-reqs

# ─── Stage 2: Frontend build ───
FROM node:20-alpine AS frontend
WORKDIR /app
COPY package.json package-lock.json* ./
RUN npm ci --no-audit --no-fund || npm install --no-audit --no-fund
COPY vite.config.js postcss.config.js tailwind.config.js ./
COPY resources ./resources
COPY public ./public
RUN npm run build
RUN cp -n public/build/.vite/manifest.json public/build/manifest.json 2>/dev/null || true

# ─── Stage 3: Runtime ───
FROM php:8.4-fpm-bookworm AS runtime

# 🜂 CACHE BUST: Forces Render to rebuild extensions when this changes
ARG CACHEBUST=2

# Copy Composer binary for autoloader generation
COPY --from=vendor /usr/bin/composer /usr/local/bin/composer

# Use mlocati's extension installer for reliable build
COPY --from=mlocati/php-extension-installer:latest /usr/bin/install-php-extensions /usr/local/bin/

# Install PHP extensions (Postgres, SQLite fallback, Reverb pcntl/posix)
RUN install-php-extensions \
        pdo_pgsql \
        pgsql \
        pdo_sqlite \
        pcntl \
        posix \
        bcmath \
        ctype \
        fileinfo \
        mbstring \
        tokenizer \
        xml \
        gd \
        intl \
        opcache \
        zip

# Install system packages
RUN apt-get update && apt-get install -y --no-install-recommends \
        bash \
        curl \
        git \
        unzip \
        zip \
        nginx \
        supervisor \
        ca-certificates \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

# Config files
COPY docker/nginx.conf /etc/nginx/nginx.conf
COPY docker/supervisord.conf /etc/supervisord.conf
COPY docker/php/opcache.ini /usr/local/etc/php/conf.d/opcache.ini
COPY docker/php/99-production.ini /usr/local/etc/php/conf.d/99-production.ini

# 🜂 CRITICAL: Overwrite the default FPM pool to fix max_children
COPY docker/php/fpm-pool.conf /usr/local/etc/php-fpm.d/www.conf

# Use production PHP config
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

WORKDIR /var/www/html

# Application code
COPY . .
COPY --from=vendor /app/vendor ./vendor
COPY --from=frontend /app/public/build ./public/build

# Optimized autoloader
RUN composer dump-autoload --optimize --classmap-authoritative --no-scripts

# Permissions + fallback SQLite creation
RUN mkdir -p \
        storage/framework/sessions \
        storage/framework/views \
        storage/framework/cache/data \
        storage/logs \
        bootstrap/cache \
        database \
        /var/log/nginx \
        /var/log/supervisor \
        /run \
    && touch database/database.sqlite \
    && chown -R www-data:www-data storage bootstrap/cache database /run \
    && chmod -R 775 storage bootstrap/cache database \
    && chmod 666 database/database.sqlite \
    && ln -sf /dev/stdout /var/log/nginx/access.log \
    && ln -sf /dev/stderr /var/log/nginx/error.log

# Entrypoint
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

EXPOSE 10000

HEALTHCHECK --interval=30s --timeout=5s --start-period=40s --retries=3 \
    CMD curl -f http://localhost:10000/health || exit 1

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["/usr/bin/supervisord", "-c", "/etc/supervisord.conf"]
