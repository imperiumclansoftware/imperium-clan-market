# Imperium Clan Market

Market des plugins d'**Imperium Clan Central** dans **une seule image** : interface Angular, API Symfony et serveur
web (FrankenPHP : Caddy + PHP 8.4). Interface en français.

- **Catalogue public** : plugins, versions, notes de version, empreintes SHA-256, documentation développeurs.
- **API v1** consommée par les instances Imperium Clan Central : catalogue, téléchargement, clés de signature.
- **Signature Ed25519** de chaque version publiée : les instances n'installent que des paquets signés par une clé
  qu'elles ont approuvée.
- **Comptes éditeurs** (créés par un administrateur) : clés d'API personnelles, envoi de paquets zip / tar / tar.gz,
  analyse des dépendances sur OSV.dev (quarantaine et revue si vulnérabilité élevée).
- **Traductions partagées** par les instances, modérées avant diffusion.
- **Administration** : retrait d'un plugin, d'une version ou d'un paquet de traductions.

### Plugins livrés

L'image contient deux plugins, publiés automatiquement au premier démarrage et signés avec **la clé de votre market** :

| Plugin | Identifiant | Version |
|---|---|---|
| Journaux | `imperium.logs` | 1.2.0 |
| Traduction | `imperium.i18n` | 1.1.1 |

Une version déjà publiée (ou retirée par un administrateur) n'est jamais republiée aux démarrages suivants.

Code source : https://github.com/imperiumclansoftware/imperium-clan-market
Client : [`iemperor/imperium-clan-central`](https://hub.docker.com/r/iemperor/imperium-clan-central)

## Démarrage rapide (Docker Compose)

Aucun secret à préparer : au **premier lancement**, l'image génère `APP_SECRET` et la **clé de signature**
Ed25519 (`MARKET_SIGNING_KEY`), puis crée le **premier administrateur**. Seul le mot de passe de la base est à choisir.

### 1. Fichier `.env`

```dotenv
POSTGRES_PASSWORD=   # openssl rand -hex 16
MARKET_URL=https://market.exemple.fr
MARKET_ADMIN_EMAIL=vous@exemple.fr
```

### 2. `compose.yaml`

```yaml
services:
  market:
    image: iemperor/imperium-clan-market:latest
    restart: unless-stopped
    ports: ["8040:80"]
    environment:
      DATABASE_URL: postgresql://market:${POSTGRES_PASSWORD}@database:5432/market?serverVersion=16&charset=utf8
      DEFAULT_URI: ${MARKET_URL}
      TRUSTED_PROXIES: private_ranges
      MARKET_ADMIN_EMAIL: ${MARKET_ADMIN_EMAIL:-admin@example.com}
    volumes:
      - market_data:/data
    depends_on:
      database:
        condition: service_healthy

  database:
    image: postgres:16-alpine
    restart: unless-stopped
    environment:
      POSTGRES_DB: market
      POSTGRES_USER: market
      POSTGRES_PASSWORD: ${POSTGRES_PASSWORD:?}
    healthcheck:
      test: ["CMD", "pg_isready", "-d", "market", "-U", "market"]
      interval: 5s
      timeout: 5s
      retries: 10
    volumes:
      - database_data:/var/lib/postgresql/data

volumes:
  market_data:
  database_data:
```

```bash
docker compose up -d
docker compose logs market     # secrets générés, « Publié : imperium.logs 1.2.0 », clé publique
```

### 3. Premier administrateur

Créé au premier lancement avec l'adresse `MARKET_ADMIN_EMAIL` et un mot de passe aléatoire, **jamais affiché dans
les logs** :

```bash
docker compose exec market cat /data/premier-administrateur.txt
```

Connectez-vous, changez le mot de passe (**Espace éditeur**), puis supprimez le fichier :
`docker compose exec market rm /data/premier-administrateur.txt`. Il n'est créé que si aucun compte n'existe.

### 4. Approuver le market sur les instances

```bash
docker compose exec market php bin/console market:public-key
# {"market":"<clé publique base64>"}
```

Sur chaque instance Imperium Clan Central :

```dotenv
ICC_MARKETPLACE_URL=https://market.exemple.fr
ICC_PLUGIN_TRUSTED_KEYS={"market":"<clé publique base64>"}
```

La clé publique est aussi servie par `GET /api/v1/keys` ; vérifiez-la par un autre canal avant de l'approuver.

> **HTTPS obligatoire.** Le conteneur parle HTTP sur le port 80 et l'API redirige vers HTTPS en production : placez
> un reverse proxy TLS devant (Traefik, Caddy, Nginx…) et gardez `TRUSTED_PROXIES` pour qu'il soit reconnu.

## Secrets générés

Les secrets générés sont écrits dans `/data/.env.prod.local` (lisible par le seul utilisateur du conteneur) et
réutilisés à chaque démarrage, y compris par `docker compose exec … php bin/console`. **Sauvegardez le volume
`/data`** : perdre la clé de signature oblige toutes les instances à approuver une nouvelle clé publique.

Pour fournir vos propres valeurs (coffre de secrets, migration), ajoutez-les à `environment` : une variable non vide
est toujours prioritaire. Générer une clé : `docker run --rm iemperor/imperium-clan-market php bin/console market:keygen`.

## Variables d'environnement

| Variable | Obligatoire | Rôle |
|---|---|---|
| `DATABASE_URL` | oui | PostgreSQL 16 |
| `DEFAULT_URI` | conseillé | Adresse publique du market |
| `TRUSTED_PROXIES` | derrière un proxy | Ex. `private_ranges` |
| `MARKET_ADMIN_EMAIL` | non | Adresse du premier administrateur (défaut `admin@example.com`) |
| `APP_SECRET` | non | Secret Symfony (généré sinon) |
| `MARKET_SIGNING_KEY` | non | Clé secrète Ed25519 (générée sinon) |
| `MARKET_SIGNING_KEY_ID` | non | Identifiant de la clé, repris dans `ICC_PLUGIN_TRUSTED_KEYS` (défaut `market`) |
| `MARKET_OSV_URL` | non | Base de vulnérabilités (défaut `https://api.osv.dev`) |

Le volume `/data` contient aussi les archives publiées : sauvegardez-le avec la base.

## Commandes utiles

```bash
docker compose cp plugin.zip market:/tmp/plugin.zip                                       # publier un paquet…
docker compose exec market php bin/console market:publish /tmp/plugin.zip --changelog "Notes"
docker compose exec market php bin/console market:instance:create clan.exemple.fr          # jeton de partage des traductions (ICC_MARKETPLACE_TOKEN)
docker compose exec market php bin/console market:translations:review                       # traductions en attente
```

## Tags

| Tag | Contenu |
|---|---|
| `0.1.1`, `latest` | Secrets et premier administrateur créés au premier lancement |
| `0.1.0` | Première version : Journaux 1.2.0 et Traduction 1.1.1 livrés |
