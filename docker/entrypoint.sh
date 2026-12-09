#!/bin/sh
# Démarre Imperium Clan Market : vérifie la configuration, prépare la base, publie les plugins livrés,
# puis lance le serveur web.
set -e

# Autre commande (ex. php bin/console market:keygen) : lancée telle quelle.
if [ "$1" != 'frankenphp' ]; then
	exec "$@"
fi

missing=''
for name in APP_SECRET DATABASE_URL MARKET_SIGNING_KEY MARKET_SIGNING_KEY_ID; do
	eval "value=\${$name:-}"
	[ -n "$value" ] || missing="$missing $name"
done
if [ -n "$missing" ]; then
	echo "Imperium Clan Market : variables d'environnement manquantes :$missing (voir docker/.env.example)." >&2
	exit 1
fi

mkdir -p "$MARKET_STORAGE_DIR" /data/caddy /data/caddy-config

echo 'Imperium Clan Market : attente de la base de données…'
tries=0
until error=$(php bin/console dbal:run-sql -q 'SELECT 1' 2>&1); do
	tries=$((tries + 1))
	if [ "$tries" -ge 60 ]; then
		reason=$(printf '%s\n' "$error" | grep -Eo 'FATAL: .*|could not translate host name .*|Connection refused' | head -n 1 | cut -c1-200)
		echo "Imperium Clan Market : base de données injoignable après 2 minutes : ${reason:-$error}" >&2
		exit 1
	fi
	sleep 2
done

php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
php bin/console cache:warmup
php bin/console market:seed --no-interaction
echo "Imperium Clan Market : ICC_PLUGIN_TRUSTED_KEYS des instances = $(php bin/console market:public-key)"

exec "$@"
