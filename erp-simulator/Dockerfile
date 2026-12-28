FROM swaggerapi/swagger-ui:v5.29.0 AS swagger

FROM dunglas/frankenphp:1-php8.4 AS base
RUN install-php-extensions pdo_sqlite bcmath opcache zip
WORKDIR /app
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock ./

FROM base AS test
RUN composer install --no-scripts --no-autoloader --prefer-dist
COPY . .
RUN composer dump-autoload --optimize
CMD ["composer", "check"]

FROM base AS app
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist
COPY . .
COPY --from=swagger /usr/share/nginx/html/swagger-ui.css /usr/share/nginx/html/swagger-ui-bundle.js public/docs/
RUN composer dump-autoload --optimize --no-dev \
    && chmod +x docker-entrypoint.sh bin/erp \
    && mkdir -p /data /config \
    && chown -R www-data:www-data /data /config
ENV ERP_DATABASE=/data/erp.sqlite GOMEMLIMIT=64MiB
USER www-data
EXPOSE 8080 8081
ENTRYPOINT ["/app/docker-entrypoint.sh"]
CMD ["frankenphp", "run", "--config", "/app/Caddyfile", "--adapter", "caddyfile"]
