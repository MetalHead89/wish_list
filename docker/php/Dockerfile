# ───────────────────────────────────────────
# Базовый образ (общий для dev и prod)
# ───────────────────────────────────────────
FROM php:8.3-fpm-alpine AS base

# Устанавливаем системные зависимости
RUN apk add --no-cache \
    git \
    curl \
    zip \
    unzip \
    postgresql-dev

# Устанавливаем PHP-расширения
RUN docker-php-ext-install \
    pdo \
    pdo_pgsql \
    opcache

# Устанавливаем Composer
COPY --from=composer:2.7 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/backend

# ───────────────────────────────────────────
# Стадия разработки
# ───────────────────────────────────────────
FROM base AS dev

# В dev устанавливаем все зависимости включая dev-пакеты
COPY backend/composer.json backend/composer.lock ./
RUN composer install --no-scripts --no-autoloader

COPY backend/ .
RUN composer dump-autoload --optimize

EXPOSE 9000
CMD ["php-fpm"]

# ───────────────────────────────────────────
# Стадия продакшена
# ───────────────────────────────────────────
FROM base AS prod

# В prod — только production зависимости, оптимизированный автолоадер
COPY backend/composer.json backend/composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --optimize-autoloader

COPY backend/ .
RUN composer dump-autoload --no-dev --optimize \
    && php artisan config:cache \
    && php artisan route:cache \
    && php artisan view:cache

EXPOSE 9000
CMD ["php-fpm"]
