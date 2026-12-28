FROM dunglas/frankenphp:1-php8.4 AS base
RUN install-php-extensions pdo_pgsql pdo_sqlite bcmath intl pcntl opcache zip
WORKDIR /app
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock ./

FROM base AS app
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist
COPY . .
RUN composer dump-autoload --optimize --no-dev --no-scripts \
    && php artisan package:discover \
    && php artisan view:cache \
    && mkdir -p /data /config \
    && chown -R www-data:www-data storage bootstrap/cache /data /config
ENV GOMEMLIMIT=96MiB
USER www-data
EXPOSE 8080
CMD ["frankenphp", "run", "--config", "/app/docker/Caddyfile", "--adapter", "caddyfile"]

FROM base AS gate
RUN apt-get update && apt-get install -y --no-install-recommends git && rm -rf /var/lib/apt/lists/*
RUN composer install --no-scripts --no-autoloader --prefer-dist
# The contract tests need the ERP simulator, and the gate has no network to reach it.
COPY --from=simulator . /simulator
RUN rm -rf /simulator/vendor && composer install --working-dir=/simulator --no-dev --prefer-dist
COPY docker/gate.sh /usr/local/bin/gate
RUN chmod +x /usr/local/bin/gate
USER www-data
ENTRYPOINT ["/usr/local/bin/gate"]
