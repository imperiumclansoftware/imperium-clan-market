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

## Démarrage rapide

**Avec Imperium Clan Central sur le même serveur** (recommandé) : utilisez le compose complet du client,
[`deploy/compose.yaml`](https://github.com/imperiumclansoftware/imperium-clan-central/blob/main/deploy/compose.yaml)
et [son guide](https://github.com/imperiumclansoftware/imperium-clan-central/blob/main/deploy/README.md) : deux adresses
à renseigner, aucun secret, la clé du market est approuvée automatiquement par l'instance.

**Market seul** : [`docker/compose.yaml`](https://github.com/imperiumclansoftware/imperium-clan-market/blob/main/docker/compose.yaml).

```bash
mkdir market && cd market
curl -fsSLO https://raw.githubusercontent.com/imperiumclansoftware/imperium-clan-market/main/docker/compose.yaml
echo 'MARKET_URL=https://market.exemple.fr' > .env
docker compose up -d
docker compose logs market     # secrets générés, « Publié : imperium.logs 1.2.0 », clé publique, code d'installation
```

Aucun secret à préparer : au **premier lancement**, la base PostgreSQL génère son mot de passe (partagé avec le
market par un volume, réappliqué à chaque démarrage), l'image génère `APP_SECRET` et la **clé de signature** Ed25519
(`MARKET_SIGNING_KEY`), puis affiche un **code d'installation**. Votre reverse proxy HTTPS relaie `MARKET_URL` vers
`127.0.0.1:8040`.

### Premier administrateur

Ouvrez `MARKET_URL` : tant qu'aucun compte n'existe, la page **Installation** demande le code affiché dans les
journaux (`docker compose logs market | grep INSTALLATION`), l'adresse e-mail, le nom et le mot de passe
(12 caractères au moins) du premier administrateur. Elle disparaît dès le premier compte créé ; le code change à
chaque redémarrage tant que l'installation n'est pas terminée.

### Approuver le market sur les instances

Sur une instance Imperium Clan Central (0.1.7 et plus), le formulaire d'installation (ou **Administration → Plugins →
Configurer le market**) demande l'adresse du market, la teste et affiche sa clé de signature : comparez-la à celle
des journaux du market, puis approuvez-la. La clé est aussi donnée par :

```bash
docker compose exec market php bin/console market:public-key
# {"market":"<clé publique base64>"}
```

Pour l'imposer par la configuration de l'instance : `ICC_MARKETPLACE_URL=https://market.exemple.fr` et
`ICC_PLUGIN_TRUSTED_KEYS={"market":"<clé publique base64>"}`. La clé est aussi servie par `GET /api/v1/keys`.

> **HTTPS obligatoire.** Le conteneur parle HTTP sur le port 80 et l'API redirige vers HTTPS en production : placez
> un reverse proxy TLS devant (Traefik, Caddy, Nginx…) ; `TRUSTED_PROXIES=private_ranges` par défaut.

## Secrets générés

Les secrets générés sont écrits dans `/data/.env.prod.local` (lisible par le seul utilisateur du conteneur) et
réutilisés à chaque démarrage, y compris par `docker compose exec … php bin/console`. **Sauvegardez le volume
`/data`** : perdre la clé de signature oblige toutes les instances à approuver une nouvelle clé publique.

Pour fournir vos propres valeurs (coffre de secrets, migration), ajoutez-les à `environment` : une variable non vide
est toujours prioritaire. Générer une clé : `docker run --rm iemperor/imperium-clan-market php bin/console market:keygen`.

## Variables d'environnement

| Variable | Obligatoire | Rôle |
|---|---|---|
| `DEFAULT_URI` | conseillé | Adresse publique du market |
| `TRUSTED_PROXIES` | derrière un proxy | Ex. `private_ranges` |
| `DATABASE_PASSWORD_FILE` | non | Mot de passe généré par le conteneur PostgreSQL (`/run/market-db/password`) |
| `DATABASE_HOST`, `DATABASE_PORT`, `DATABASE_NAME`, `DATABASE_USER` | non | Défauts `database`, `5432`, `market`, `market` |
| `DATABASE_URL` | non | Connexion complète, prioritaire sur les précédentes (base externe) |
| `MARKET_PUBLIC_KEY_FILE` | non | Fichier où publier la clé publique (compose complet : lu par l'instance voisine) |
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

## Mise à jour depuis 0.1.1

Les comptes existants sont conservés (supprimez `/data/premier-administrateur.txt` s'il existe encore).
`POSTGRES_PASSWORD` n'est plus demandé : s'il est fourni, il sert une dernière fois à créer le fichier de mot de passe
partagé. Le compose a un nom de projet (`imperium-clan-market`) : pour garder les volumes d'une installation lancée
depuis le dossier `docker/`, ajoutez `-p docker` aux commandes.

## Tags

| Tag | Contenu |
|---|---|
| `0.1.4`, `latest` | Correctif : envoi d’un paquet de nombreux fichiers (erreur 500, mémoire épuisée) |
| `0.1.3` | Toutes les pages mènent à l'installation tant qu'aucun compte n'existe |
| `0.1.2` | Installation sans secret : mot de passe PostgreSQL généré, premier administrateur créé depuis l'interface |
| `0.1.1` | Secrets et premier administrateur créés au premier lancement |
| `0.1.0` | Première version : Journaux 1.2.0 et Traduction 1.1.1 livrés |
