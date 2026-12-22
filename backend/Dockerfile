FROM dunglas/frankenphp:1.9-php8.5-alpine

WORKDIR /app

RUN install-php-extensions \
        bcmath \
        exif \
        gd \
        intl \
        pcntl \
        pdo_mysql \
        pdo_sqlite \
        zip \
    && rm -rf /var/cache/apk/* /tmp/*

COPY --from=composer:2.8 /usr/bin/composer /usr/bin/composer

COPY --chown=www-data:www-data composer.json composer.lock ./

RUN composer install \
    --no-dev \
    --no-interaction \
    --no-progress \
    --prefer-dist \
    --optimize-autoloader \
    --no-scripts

COPY --chown=www-data:www-data . .

RUN composer dump-autoload --optimize \
    && rm -f /usr/bin/composer \
    && mkdir -p storage/framework/cache \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
        /data/caddy \
        /config/caddy \
    && chown -R www-data:www-data /app/storage /app/bootstrap/cache /data /config \
    && chmod -R ug+rwx /app/storage /app/bootstrap/cache

ENV APP_ENV=production \
    APP_DEBUG=false \
    XDG_DATA_HOME=/data \
    XDG_CONFIG_HOME=/config

USER www-data

EXPOSE 8000

HEALTHCHECK --interval=30s --timeout=5s --start-period=30s --retries=3 \
    CMD php -r '$ctx = stream_context_create(["http" => ["ignore_errors" => true, "timeout" => 3]]); @file_get_contents("http://127.0.0.1:8000/health", false, $ctx); $status = $http_response_header[0] ?? ""; exit(str_contains($status, " 200 ") ? 0 : 1);'

CMD ["frankenphp", "php-server", "--root", "public", "--listen", ":8000"]
