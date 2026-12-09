#!/bin/sh
# Démarre Imperium Clan Market : complète la configuration (secrets générés au premier lancement), prépare la
# base, publie les plugins livrés, crée le premier administrateur, puis lance le serveur web.
set -e

# Autre commande (ex. php bin/console market:public-key) : lancée telle quelle.
if [ "$1" != 'frankenphp' ]; then
	exec "$@"
fi

# Secrets générés au premier lancement, sur le volume persistant ; Symfony les lit via /app/.env.prod.local
# (lien vers ce fichier), y compris pour « docker exec … php bin/console ». Une variable d'environnement non vide
# reste prioritaire. À sauvegarder : perdre MARKET_SIGNING_KEY oblige les instances à approuver une nouvelle clé.
SECRETS_FILE=/data/.env.prod.local
ADMIN_FILE=/data/premier-administrateur.txt

mkdir -p "$MARKET_STORAGE_DIR" /data/caddy /data/caddy-config

generated=''
# ensure_secret NOM 'code PHP qui affiche une valeur' : variable fournie > fichier > génération
ensure_secret() {
	eval "value=\${$1:-}"
	[ -n "$value" ] && return 0
	unset "$1" # vide : laisser Symfony lire le fichier
	if [ -f "$SECRETS_FILE" ] && grep -q "^$1=" "$SECRETS_FILE"; then
		return 0
	fi
	value=$(php -r "$2")
	(umask 077 && printf "%s='%s'\n" "$1" "$value" >> "$SECRETS_FILE")
	generated="$generated $1"
}

ensure_secret APP_SECRET 'echo bin2hex(random_bytes(32));'
ensure_secret MARKET_SIGNING_KEY 'echo base64_encode(sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair()));'
[ -n "$generated" ] && echo "Imperium Clan Market : secrets générés dans $SECRETS_FILE :$generated (sauvegardez le volume /data)."

if [ -z "${DATABASE_URL:-}" ]; then
	echo "Imperium Clan Market : DATABASE_URL manquante (voir docker/.env.example)." >&2
	exit 1
fi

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
php bin/console app:admin:bootstrap --no-interaction "${MARKET_ADMIN_EMAIL:-admin@example.com}" "$ADMIN_FILE"
[ -f "$ADMIN_FILE" ] && echo "Imperium Clan Market : identifiants du premier administrateur : docker compose exec market cat $ADMIN_FILE (puis supprimez le fichier)."
echo "Imperium Clan Market : ICC_PLUGIN_TRUSTED_KEYS des instances = $(php bin/console market:public-key)"

exec "$@"
