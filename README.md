# Imperium Clan Market

Market des plugins d'[Imperium Clan Central](../imperium-clan-central) : catalogue public, documentation
développeurs et API de distribution signée. Construit sur `secure-skeleton` (guidelines sécurité de
l'équipe), habillé par [IC Angular UiKit](https://angular.uikit.imperiumclan.fr/) (thème `imperium-dark`).

| Partie | Rôle |
| --- | --- |
| `backend/` | Symfony 8.1 : API publique v1 (`/api/v1/…`), publication (`market:publish`), signature Ed25519 |
| `frontend/` | Angular 22 : catalogue, fiche plugin (versions, intégrité, téléchargement), documentation développeurs |
| `tools/pack-plugin.php` | empaquetage d'un plugin (autonome, à distribuer aux développeurs) |

Le contrat d'API v1 est défini dans `imperium-clan-central/docs/plugins/marketplace-api.md` : toute évolution
se fait dans les deux dépôts.

## Démarrer en développement

```bash
cd backend
composer install
echo 'APP_SECRET='$(php -r 'echo bin2hex(random_bytes(16));') > .env.local
echo 'DATABASE_URL="postgresql://app:!ChangeMe!@127.0.0.1:5432/icc_market?serverVersion=16&charset=utf8"' >> .env.local
php bin/console market:keygen                    # copier la ligne MARKET_SIGNING_KEY=… dans .env.local
php bin/console doctrine:migrations:migrate -n
symfony server:start --no-tls --port=8040 -d

cd ../frontend
npm ci
npx ng serve                                      # ou : npm run preview (build + CSP, port 4310)
```

## Publier un plugin

```bash
php tools/pack-plugin.php <dossier du plugin> <build Angular du remote> -o mon.plugin-1.0.0.zip
cd backend && php bin/console market:publish ../mon.plugin-1.0.0.zip --changelog="…"
```

La publication refait les contrôles d'une instance (extraction défensive, manifeste strict, cohérence du bundle
et du remote), refuse de republier une version existante, signe et stocke l'archive hors de `public/`.

## Comptes éditeurs et publication

```bash
cd backend && php bin/console app:user:create admin@exemple.org --admin   # premier administrateur
```

Les administrateurs créent ensuite les comptes éditeurs dans **Administration › Comptes**. Un éditeur publie
depuis **Publier** (zip, tar, tar.gz, URL des sources) ou par l'API avec une clé personnelle :
`POST /api/v1/publisher/plugins` / `translations` (`Authorization: Bearer icmk_…`, multipart `file`).
Lockfiles joints (`tools/pack-plugin.php … --lock composer.lock --lock package-lock.json`) → analyse OSV.dev :
publication automatique jusqu'à une gravité moyenne, sinon **Administration › Revue**. Retraits (plugin,
version, traductions) dans l'administration ; les instances les signalent. Voir ADR 0004.
Développement : `backend/php.ini` relève la taille d'envoi à 50 Mo (symfony server) ; à reproduire en production.

## Traductions partagées

Une instance équipée du plugin `imperium.i18n` envoie ses traductions avec un jeton d'instance
(`bin/console market:instance:create <nom>`, à placer dans `ICC_MARKETPLACE_TOKEN` de l'instance ; révocation :
`market:instance:revoke`). Rien n'est diffusé avant modération :

```bash
php bin/console market:translations:review                      # en attente
php bin/console market:translations:review <id>                 # détail
php bin/console market:translations:review <id> --accept        # diffusion (paquet domaine/langue, version + 1)
php bin/console market:translations:review <id> --reject="motif"
```

## Approuver ce market sur une instance

`GET /api/v1/keys` (et la page Documentation) donne la clé publique. Sur l'instance :
l'installation ou Administration → Plugins → Configurer le market (test de connexion, clé affichée puis approuvée),
ou bien `ICC_MARKETPLACE_URL=<adresse du market>` et `ICC_PLUGIN_TRUSTED_KEYS='{"<keyId>":"<clé>"}'`.
Vérifiez la clé par un autre canal avant de l'approuver.

## Production (Docker)

Image `iemperor/imperium-clan-market` (FrankenPHP : interface + API). Elle livre deux plugins,
**Journaux** (`imperium.logs` 1.2.0) et **Traduction** (`imperium.i18n` 1.1.1), rangés dans `seed/plugins/` :
au démarrage, `market:seed` les publie s'ils ne le sont pas encore, signés avec la clé de CE market.

Premier lancement, sans aucun secret à fournir : le conteneur PostgreSQL génère son mot de passe dans un volume
partagé (lu en lecture seule par le market, qui en déduit `DATABASE_URL`) et le réapplique à chaque démarrage ;
`APP_SECRET` et `MARKET_SIGNING_KEY` sont générés dans `/data/.env.prod.local` (lu par Symfony via le lien
`/app/.env.prod.local` ; une variable d'environnement non vide reste prioritaire) ; tant qu'aucun compte n'existe,
`app:setup:code` affiche un code d'installation que la page `/installation` demande pour créer le premier
administrateur (`/api/setup`, public, 10 essais / 15 min par IP, fermé dès le premier compte).

```bash
cp docker/.env.example docker/.env                                        # adresse publique
docker compose -f docker/compose.yaml --env-file docker/.env up -d
docker compose -f docker/compose.yaml logs market   # code d'installation + clé à approuver (ICC_PLUGIN_TRUSTED_KEYS)
```

Avec Imperium Clan Central sur le même serveur : `deploy/compose.yaml` du dépôt imperium-clan-central (la clé du
market y est publiée pour l'instance via `MARKET_PUBLIC_KEY_FILE`).

Le volume `/data` garde les secrets générés et les archives publiées : à sauvegarder. HTTP seulement dans le
conteneur : placez un reverse proxy TLS devant et renseignez `TRUSTED_PROXIES` (l'API redirige vers HTTPS en production).

Présentation Docker Hub : `DOCKERHUB.md`.

## Vérifications

- Backend : `composer audit`, `vendor/bin/phpstan analyse`, `vendor/bin/php-cs-fixer fix --dry-run`, `php bin/phpunit`
- Frontend : `npx ng lint`, `npx ng test --watch=false`, `npx ng build`

## À venir

Comptes éditeurs et publication depuis l'interface (revue, propriété d'un identifiant), clé de signature
hors du serveur web, SDK Composer / npm commun avec Imperium Clan Central.
