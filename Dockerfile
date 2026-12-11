# syntax=docker/dockerfile:1

# Imperium Clan Market : une image qui sert l'interface Angular et l'API Symfony (FrankenPHP).
# Plugins livrés (seed/plugins) : Journaux (imperium.logs) et Traduction (imperium.i18n), publiés au
# premier démarrage et signés avec la clé de CE market (MARKET_SIGNING_KEY).

ARG PHP_VERSION=8.4
ARG NODE_VERSION=24

# ---- Interface Angular ----
FROM node:${NODE_VERSION}-bookworm-slim AS frontend
WORKDIR /build
COPY frontend/package.json frontend/package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY frontend/ ./
RUN npx ng build frontend --configuration production

# ---- Application PHP ----
FROM dunglas/frankenphp:1-php${PHP_VERSION}-alpine AS app

ARG APP_VERSION=dev
ENV APP_VERSION=${APP_VERSION} \
    APP_ENV=prod \
    APP_DEBUG=0 \
    COMPOSER_ALLOW_SUPERUSER=1 \
    # Volume persistant : archives publiées (hors de public/) et état de Caddy.
    MARKET_STORAGE_DIR=/data/packages \
    MARKET_SIGNING_KEY_ID=market \
    # Code d'installation (empreinte) tant que le premier administrateur n'est pas créé.
    MARKET_SETUP_CODE_FILE=/data/setup-code \
    XDG_DATA_HOME=/data/caddy \
    XDG_CONFIG_HOME=/data/caddy-config

# Refuse une image de base dont le PHP est vulnérable (failles « PHP2Shell », corrigées en 8.4.27).
ARG PHP_MIN_VERSION=8.4.27
RUN php -r 'exit(version_compare(PHP_VERSION, getenv("PHP_MIN_VERSION"), ">=") ? 0 : 1);' \
    || { echo "PHP $(php -r 'echo PHP_VERSION;') trop ancien : $PHP_MIN_VERSION minimum. Reconstruisez avec --pull." >&2; exit 1; }

RUN install-php-extensions pdo_pgsql intl zip opcache \
    && apk add --no-cache curl libcap-utils \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/php.ini $PHP_INI_DIR/conf.d/zz-market.ini
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

WORKDIR /app

COPY backend/composer.json backend/composer.lock backend/symfony.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-progress --no-interaction

COPY backend/ ./
COPY seed/ ./seed/
COPY --from=frontend /build/dist/frontend/browser/ ./public/
RUN composer dump-autoload --no-dev --classmap-authoritative \
    && mkdir -p /data var /srv/market-public \
    && ln -s /data/.env.prod.local .env.prod.local \
    && chown -R www-data:www-data /data var /srv/market-public \
    && setcap CAP_NET_BIND_SERVICE=+eip /usr/local/bin/frankenphp

COPY docker/Caddyfile /etc/frankenphp/Caddyfile
COPY --chmod=755 docker/entrypoint.sh /usr/local/bin/market-entrypoint

USER www-data
VOLUME /data
EXPOSE 80

HEALTHCHECK --interval=15s --timeout=5s --start-period=120s --retries=5 \
    CMD curl -fsS http://localhost/api/health > /dev/null || exit 1

ENTRYPOINT ["market-entrypoint"]
CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile"]
