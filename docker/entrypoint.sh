#!/bin/sh
# Démarre Imperium Clan Market : complète la configuration (secrets générés au premier lancement, connexion à la
# base déduite du mot de passe que le conteneur PostgreSQL a généré), prépare la base, publie les plugins livrés,
# affiche le code d'installation tant qu'aucun compte n'existe, puis lance le serveur web.
set -e

# Autre commande (ex. php bin/console market:public-key) : lancée telle quelle.
if [ "$1" != 'frankenphp' ]; then
	exec "$@"
fi

# Secrets et réglages calculés, sur le volume persistant ; Symfony les lit via /app/.env.prod.local (lien vers ce
# fichier), y compris pour « docker compose exec market php bin/console ». Une variable d'environnement non vide
# reste prioritaire. À sauvegarder : perdre MARKET_SIGNING_KEY oblige les instances à approuver une nouvelle clé.
SECRETS_FILE=/data/.env.prod.local

mkdir -p "$MARKET_STORAGE_DIR" /data/caddy /data/caddy-config

# set_value NOM VALEUR : remplace la ligne NOM du fichier.
set_value() {
	(
		umask 077
		tmp="$SECRETS_FILE.$$"
		{ [ -f "$SECRETS_FILE" ] && grep -v "^$1=" "$SECRETS_FILE" || true; } > "$tmp"
		printf "%s='%s'\n" "$1" "$2" >> "$tmp"
		mv "$tmp" "$SECRETS_FILE"
	)
}

generated=''
# ensure_secret NOM 'code PHP qui affiche une valeur' : variable fournie > fichier > génération
ensure_secret() {
	eval "value=\${$1:-}"
	[ -n "$value" ] && return 0
	unset "$1" # vide : laisser Symfony lire le fichier
	if [ -f "$SECRETS_FILE" ] && grep -q "^$1=" "$SECRETS_FILE"; then
		return 0
	fi
	set_value "$1" "$(php -r "$2")"
	generated="$generated $1"
}

ensure_secret APP_SECRET 'echo bin2hex(random_bytes(32));'
ensure_secret MARKET_SIGNING_KEY 'echo base64_encode(sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair()));'
[ -n "$generated" ] && echo "Imperium Clan Market : secrets générés dans $SECRETS_FILE :$generated (sauvegardez le volume /data)."

# Connexion à PostgreSQL : DATABASE_URL fournie, sinon déduite du fichier de mot de passe partagé par le conteneur
# de la base (généré par lui au premier lancement, relu à chaque démarrage : un changement est repris).
if [ -z "${DATABASE_URL:-}" ]; then
	unset DATABASE_URL
	password_file=${DATABASE_PASSWORD_FILE:-/run/market-db/password}
	tries=0
	until [ -s "$password_file" ]; do
		tries=$((tries + 1))
		if [ "$tries" -ge 30 ]; then
			echo "Imperium Clan Market : ni DATABASE_URL ni mot de passe de la base ($password_file) : voir docker/compose.yaml." >&2
			exit 1
		fi
		sleep 2
	done
	# Mot de passe encodé pour l'URL ; « % » doublé car Symfony résout DATABASE_URL (%paramètre%).
	DATABASE_URL=$(DB_PASSWORD_FILE="$password_file" php -r '
		$p = rawurlencode(trim((string) file_get_contents(getenv("DB_PASSWORD_FILE"))));
		$h = getenv("DATABASE_HOST") ?: "database"; $o = getenv("DATABASE_PORT") ?: "5432";
		$u = rawurlencode(getenv("DATABASE_USER") ?: "market"); $n = rawurlencode(getenv("DATABASE_NAME") ?: "market");
		echo "postgresql://$u:".str_replace("%", "%%", $p)."@$h:$o/$n?serverVersion=16&charset=utf8";')
	export DATABASE_URL
	set_value DATABASE_URL "$DATABASE_URL"
fi

echo 'Imperium Clan Market : attente de la base de données…'
tries=0
until error=$(php bin/console dbal:run-sql -q 'SELECT 1' 2>&1); do
	tries=$((tries + 1))
	case "$error" in
	*'password authentication failed'*)
		# Le conteneur de la base réapplique son mot de passe à chaque démarrage : laisser le temps de le faire.
		if [ "$tries" -ge 15 ]; then
			echo "Imperium Clan Market : PostgreSQL refuse le mot de passe. Avec la base fournie (compose), redémarrez-la ; sinon vérifiez DATABASE_URL." >&2
			exit 1
		fi
		;;
	esac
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

# Clé publique de signature, au format ICC_PLUGIN_TRUSTED_KEYS ; publiée dans un fichier pour une instance voisine
# (compose complet : ICC_PLUGIN_TRUSTED_KEYS_FILE).
public_key=$(php bin/console market:public-key)
if [ -n "${MARKET_PUBLIC_KEY_FILE:-}" ]; then
	tmp="$MARKET_PUBLIC_KEY_FILE.$$"
	printf '%s\n' "$public_key" > "$tmp" && chmod 644 "$tmp" && mv "$tmp" "$MARKET_PUBLIC_KEY_FILE"
fi
echo "Imperium Clan Market : ICC_PLUGIN_TRUSTED_KEYS des instances = $public_key"

# Tant qu'aucun compte n'existe : code à saisir dans l'interface pour créer le premier administrateur.
php bin/console app:setup:code --no-interaction

exec "$@"
