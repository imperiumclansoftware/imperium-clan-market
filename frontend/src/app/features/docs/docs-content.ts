import type { CodeLanguage } from './highlight';

/**
 * Documentation développeurs, en données : rendue par Docs sans innerHTML (CSP + Trusted Types).
 * Dans le texte, `code` entre accents graves est affiché en police à chasse fixe.
 */
export type DocBlock =
  | { readonly kind: 'p'; readonly text: string }
  | { readonly kind: 'list'; readonly items: readonly string[]; readonly ordered?: boolean }
  | { readonly kind: 'code'; readonly code: string; readonly title?: string; readonly lang?: CodeLanguage }
  | { readonly kind: 'table'; readonly head: readonly string[]; readonly rows: readonly (readonly string[])[] }
  | { readonly kind: 'note'; readonly text: string; readonly tone?: 'info' | 'warning' }
  | { readonly kind: 'keys' };

export interface DocSection {
  readonly id: string;
  readonly title: string;
  readonly blocks: readonly DocBlock[];
}

/** Versions imposées aux plugins : celles de l'hôte (dépendances partagées en singleton, version stricte). */
export const PLATFORM = {
  core: '0.1.3',
  coreConstraint: '^0.1',
  php: '8.4',
  symfony: '8.1',
  angular: '~22.2.7',
  nativeFederation: '~22.2.5',
  uikit: '0.3.0',
  lucide: '^1.80.0',
} as const;

export const DOC_SECTIONS: readonly DocSection[] = [
  {
    id: 'apercu',
    title: 'Vue d’ensemble',
    blocks: [
      { kind: 'p', text: 'Un plugin ajoute une fonctionnalité à Imperium Clan Central sans redéployer l’application : une partie Symfony (API, entités, migrations, services) et/ou une partie Angular (pages, entrées de menu).' },
      {
        kind: 'list',
        ordered: true,
        items: [
          'Vous développez le plugin et construisez sa partie Angular.',
          'Vous l’empaquetez en archive zip avec `pack-plugin.php`.',
          'Le market valide l’archive, calcule son empreinte SHA-256 et la signe (Ed25519).',
          'Un administrateur l’installe depuis **Plugins › Market** de son instance : l’instance vérifie la signature, extrait le paquet, joue les migrations et active le plugin, sans interruption.',
        ],
      },
      { kind: 'note', tone: 'warning', text: 'Un plugin installé s’exécute avec les droits de l’application (code PHP dans le serveur, JavaScript dans la page). Chaque publication est revue avant signature : écrivez un code que vous accepteriez de faire relire.' },
    ],
  },
  {
    id: 'types',
    title: 'Types de plugins',
    blocks: [
      { kind: 'p', text: 'Le champ `type` de `plugin.json` indique où le plugin s’intègre (par défaut : `feature`).' },
      {
        kind: 'table',
        head: ['Type', 'Pour quoi faire', 'Intégration'],
        rows: [
          ['`feature`', 'Une fonctionnalité pour les membres (événements, galerie…).', 'Pages `/p/{id}`, entrées ajoutées aux menus du site (déplaçables par un administrateur).'],
          ['`service`', 'Un service sans interface : API, tâches, intégrations (Discord, webhooks…).', 'Partie `backend` seulement ; pas de `frontend`.'],
          ['`admin`', 'Un outil d’administration (journaux, sauvegardes, statistiques…).', 'Pages `/admin/p/{id}` dans l’Administration ; **chaque page exige un droit** (`frontend.menu.permission`).'],
        ],
      },
    ],
  },
  {
    id: 'prerequis',
    title: 'Prérequis et versions',
    blocks: [
      { kind: 'p', text: 'Les dépendances Angular sont partagées en singleton avec l’hôte, en version stricte : votre plugin doit être compilé avec exactement les mêmes versions.' },
      {
        kind: 'table',
        head: ['Élément', 'Version'],
        rows: [
          ['Imperium Clan Central (champ `core`)', `${PLATFORM.core} → contrainte \`${PLATFORM.coreConstraint}\``],
          ['PHP / Symfony', `${PLATFORM.php} / ${PLATFORM.symfony}`],
          ['Angular', PLATFORM.angular],
          ['@angular-architects/native-federation', PLATFORM.nativeFederation],
          ['ic-angular-uikit (thème imperium-dark)', PLATFORM.uikit],
          ['lucide (icônes)', PLATFORM.lucide],
        ],
      },
      { kind: 'p', text: 'Pas de dépendance Composer ou npm propre pour l’instant : utilisez ce que fournit le cœur. Un SDK (paquets Composer et npm, gabarit de projet) est prévu.' },
    ],
  },
  {
    id: 'structure',
    title: 'Structure du paquet',
    blocks: [
      {
        kind: 'code',
        title: 'Archive zip',
        lang: 'text',
        code: `plugin.json                 manifeste (obligatoire)
README.md, LICENSE          facultatifs
backend/
  src/HelloPlugin.php       bundle : extends App\\Plugin\\Sdk\\AbstractPlugin
  src/Controller/           routes montées sous /api/ext/{id}
  src/Entity/               entités Doctrine (attributs)
  src/…                     autres services (autowire + autoconfigure)
  migrations/               migrations Doctrine, namespace {namespace}Migrations
frontend/                   build Native Federation du remote (remoteEntry.json, *.js, *.css…)
docs/*.md                   documentation technique (Markdown), affichée aux administrateurs des instances`,
      },
      {
        kind: 'list',
        items: [
          'Chemins relatifs seulement : pas de `..`, d’antislash, de segment vide, de fichier caché ni de lien symbolique.',
          'PHP et YAML uniquement sous `backend/src` et `backend/migrations`.',
          'Sous `frontend/` : `js mjs json css svg png webp jpg woff2 txt` uniquement (pas de HTML).',
          '2 000 fichiers, 10 Mo par fichier, 100 Mo décompressés et 50 Mo compressés au plus.',
        ],
      },
    ],
  },
  {
    id: 'manifeste',
    title: 'Manifeste plugin.json',
    blocks: [
      {
        kind: 'code',
        title: 'plugin.json',
        lang: 'json',
        code: `{
  "schema": 1,
  "id": "imperium.hello",
  "name": "Salutations",
  "version": "1.0.1",
  "description": "Les membres saluent le clan.",
  "vendor": "Imperium Clan Software",
  "core": "^0.1",
  "backend": {
    "namespace": "Plugin\\\\Imperium\\\\Hello\\\\",
    "bundle": "Plugin\\\\Imperium\\\\Hello\\\\HelloPlugin"
  },
  "permissions": [
    { "code": "greetings.view", "label": "Voir les salutations" },
    { "code": "greetings.create", "label": "Saluer le clan", "description": "Publier un message." }
  ],
  "frontend": {
    "remoteEntry": "remoteEntry.json",
    "exposedModule": "./routes",
    "menu": [{ "label": "Salutations", "path": "", "icon": "message-circle", "permission": "greetings.view" }]
  }
}`,
      },
      {
        kind: 'table',
        head: ['Champ', 'Règle'],
        rows: [
          ['`schema`', '`1`'],
          ['`type`', '`feature` (défaut), `service` ou `admin` (voir Types de plugins).'],
          ['`id`', '`editeur.nom` : minuscules, chiffres et tirets, 64 caractères au plus. Unique et définitif.'],
          ['`name`, `vendor`', '80 caractères au plus, sans caractère de contrôle.'],
          ['`version`', 'Version sémantique (`1.2.0`, `2.0.0-beta.1`). Une version publiée est immuable.'],
          ['`description`', 'Facultatif, 500 caractères au plus (affiché dans le catalogue).'],
          ['`core`', 'Contrainte Composer sur la version d’Imperium Clan Central, ex. `^0.1`.'],
          ['`backend.namespace`', '`Plugin\\Editeur\\Nom\\`, unique sur une instance.'],
          ['`backend.bundle`', 'Classe directement dans le namespace, fichier `backend/src/{Classe}.php`.'],
          ['`frontend.remoteEntry`', 'Fichier `.json` sous `frontend/` ; son champ `name` doit valoir `id`.'],
          ['`frontend.exposedModule`', 'Module exposé qui exporte `routes` (ex. `./routes`).'],
          ['`frontend.menu`', '10 entrées au plus : `label` (40 caractères), `path` relatif à `/p/{id}`, `icon` (nom Lucide) et `permission` (droit déclaré) facultatifs.'],
          ['`permissions`', '50 droits au plus : `code` (ex. `greetings.create`), `label`, `description`. Code complet : `{id}.{code}`.'],
          ['`roles`', '20 rôles au plus : `code` (ex. `reader`), `name`, `description`, `permissions` (codes relatifs de droits déclarés). Code complet : `{id}.{code}`.'],
          ['`dependencies`', 'Plugins requis (cœur ≥ 0.1.3) : objet `{"imperium.tmdb": "^1.2"}` (identifiant → contrainte Composer), 10 au plus. Installés automatiquement par l’instance s’ils manquent ; voir « Dépendances entre plugins ».'],
          ['`settings`', '30 réglages au plus (cœur ≥ 0.1.1) : `code`, `label`, `description`, `type` (`text`, `secret`, `url`, `integer`, `boolean`, `choice`), `required`, `default`, `choices`, `min`/`max`, `maxLength`. Saisis par l’administrateur de l’instance (**Plugins › Réglages**) ; un `secret` est chiffré et jamais renvoyé au navigateur. Lecture : `PluginSettingsReader::get(\'{id}\', \'code\')`.'],
          ['`frontend.widgets`', '10 widgets de tableau de bord au plus (cœur ≥ 0.1.2) : `code`, `title`, `description`, `icon`, `permission`, `defaultSize` `{w, h}` (12 colonnes), `minW`/`minH`/`maxW`/`maxH`, `maxInstances`. Avec `frontend.widgetsModule` (ex. `./widgets`) qui exporte `widgets = { code: Composant }`. Un plugin de type `service` peut fournir des widgets (pas de pages).'],
        ],
      },
      { kind: 'note', text: 'Tout champ inconnu fait refuser le paquet : il n’y a pas de script d’installation ou de hook arbitraire.' },
    ],
  },
  {
    id: 'backend',
    title: 'Partie Symfony',
    blocks: [
      { kind: 'p', text: 'La classe de bundle hérite de `AbstractPlugin` : toutes les classes de `backend/src` (sauf `Entity/`) deviennent des services autowirés et autoconfigurés — contrôleurs, Voters, commandes, handlers Messenger.' },
      {
        kind: 'code',
        title: 'backend/src/HelloPlugin.php',
        lang: 'php',
        code: `<?php

declare(strict_types=1);

namespace Plugin\\Imperium\\Hello;

use App\\Plugin\\Sdk\\AbstractPlugin;

final class HelloPlugin extends AbstractPlugin
{
}`,
      },
      {
        kind: 'code',
        title: 'backend/src/Controller/GreetingController.php',
        lang: 'php',
        code: `#[Route('/greetings')]   // → /api/ext/imperium.hello/greetings
final class GreetingController extends AbstractController
{
    #[Route('', name: 'create', methods: ['POST'])]
    public function create(#[CurrentUser] User $user, #[MapRequestPayload] GreetingInput $input): JsonResponse
    {
        $greeting = new Greeting($user, $input->message);
        $this->em->persist($greeting);
        $this->em->flush();

        return $this->json(self::output($greeting), Response::HTTP_CREATED);
    }
}`,
      },
      {
        kind: 'list',
        items: [
          'Routes préfixées par `/api/ext/{id}` et nommées `plugin_{id}_…` : un utilisateur connecté est exigé par défaut.',
          'Un Voter par ressource (`#[IsGranted(..., subject: ...)]`) ; le propriétaire vient de la base, jamais de la requête.',
          'Entrées validées par DTO (`#[MapRequestPayload]`), sorties par DTO : jamais d’entité sérialisée directement.',
          'Entités en UUID v7, tables préfixées `plugin_{id}_` (points et tirets remplacés par `_`).',
          'Migrations dans `backend/migrations/`, jouées à l’installation, à l’activation et à la mise à jour. Désinstaller conserve les tables.',
        ],
      },
    ],
  },
  {
    id: 'droits',
    title: 'Droits et menus',
    blocks: [
      { kind: 'p', text: 'Un plugin déclare ses droits dans `plugin.json`. À l’installation, l’instance les importe : les administrateurs les retrouvent dans **Administration › Rôles et droits** et les attribuent aux rôles de leur choix. Ils sont mis à jour à chaque nouvelle version et **retirés à la désinstallation**, y compris des rôles qui les accordaient.' },
      {
        kind: 'code',
        title: 'Vérifier un droit dans un contrôleur',
        lang: 'php',
        code: `#[Route('', name: 'create', methods: ['POST'])]
#[IsGranted('imperium.hello.greetings.create')]   // {id du plugin}.{code}
public function create(#[CurrentUser] User $user, #[MapRequestPayload] GreetingInput $input): JsonResponse`,
      },
      {
        kind: 'list',
        items: [
          'Le rôle Administrateur a automatiquement tous les droits, y compris ceux de votre plugin.',
          'Proposez des rôles prêts à l’emploi (`roles`) : ils sont importés à l’installation, attribuables aux comptes dans **Administration › Utilisateurs**, tenus à jour à chaque version et retirés à la désinstallation. Les instances ont aussi les rôles Administrateur, Utilisateur et Référent fonctionnel.',
          'Documentez votre plugin dans `docs/*.md` (`index.md` en premier) : les administrateurs le lisent dans **Documentation technique**, avec une fiche générée (routes, droits exigés, rôles, pages). Pas de HTML ni d’images ; titres, listes, blocs de code, liens et tableaux (affichés en listes) sont pris en charge.',
          'Côté Angular, `GET /api/session` renvoie `user.permissions` : servez-vous-en pour masquer un bouton, jamais pour protéger une action.',
          'Les entrées de `frontend.menu` sont ajoutées au menu secondaire (colonne de gauche) ; un administrateur peut les déplacer dans le menu principal, la colonne de droite ou le pied de page. Avec `permission`, seuls les détenteurs du droit les voient.',
          'Icônes disponibles : `house`, `users`, `calendar`, `message-circle`, `newspaper`, `trophy`, `gamepad-2`, `swords`, `crown`, `star`, `heart`, `book-open`, `link`, `info`, `bell`, `image`, `music`, `video`, `map`, `flag`… (sinon `puzzle`).',
        ],
      },
    ],
  },
  {
    id: 'frontend',
    title: 'Partie Angular',
    blocks: [
      { kind: 'p', text: 'La partie Angular est un remote Native Federation chargé à la demande par l’hôte. Son nom est l’identifiant du plugin ; il expose ses routes, montées sous `/p/{id}`.' },
      {
        kind: 'code',
        title: 'federation.config.mjs',
        lang: 'ts',
        code: `import { withNativeFederation, fromPackageJson } from '@angular-architects/native-federation/config';

export default withNativeFederation({
  name: 'imperium.hello',                          // = id du plugin
  exposes: { './routes': './src/app/routes.ts' },
  shared: fromPackageJson({ singleton: true, strictVersion: true, requiredVersion: 'auto', build: 'package' })
    .patch(['@angular/*'], { includeSecondaries: { keepAll: true } }),
  skip: ['rxjs/ajax', 'rxjs/fetch', 'rxjs/testing', 'rxjs/webSocket'],
});`,
      },
      {
        kind: 'code',
        title: 'src/app/routes.ts',
        lang: 'ts',
        code: `import { Routes } from '@angular/router';

export const routes: Routes = [
  { path: '', title: 'Salutations', loadComponent: () => import('./greetings').then((m) => m.Greetings) },
];`,
      },
      {
        kind: 'list',
        items: [
          'N’appelez pas `provideHttpClient` : le `HttpClient` de l’hôte porte déjà le cookie de session, le jeton XSRF et la gestion des 401.',
          'Appelez votre API en `/api/ext/{id}/…`.',
          'Utilisez les composants `ic-angular-uikit` : ils prennent le thème de l’instance.',
          'Aucun `innerHTML`, `bypassSecurityTrust*`, `eval` ni stockage de jeton : la CSP de l’hôte impose Trusted Types.',
          'Liens internes : `/p/{id}/…`, sans segment vide final.',
        ],
      },
    ],
  },
  {
    id: 'widgets',
    title: 'Widgets du tableau de bord',
    blocks: [
      { kind: 'p', text: 'L’accueil d’Imperium Clan Central est un tableau de bord personnalisable (composant `ui-dashboard` de l’uikit) : chaque membre ajoute, déplace et redimensionne ses widgets, l’administrateur définit la disposition par défaut du site. Un plugin — y compris de type `service`, qui n’a pas de pages — peut proposer ses propres widgets (cœur ≥ 0.1.2).' },
      {
        kind: 'code',
        title: '1. plugin.json : déclarer les widgets',
        lang: 'json',
        code: `{
  "core": "^0.1.2",
  "frontend": {
    "remoteEntry": "remoteEntry.json",
    "widgetsModule": "./widgets",
    "widgets": [
      {
        "code": "trending",
        "title": "Tendances TMDB",
        "description": "Films et séries du moment, recherche au verso.",
        "icon": "clapperboard",
        "defaultSize": { "w": 6, "h": 4 },
        "minW": 3, "minH": 3,
        "maxInstances": 3
      }
    ]
  }
}`,
      },
      {
        kind: 'table',
        head: ['Champ', 'Rôle'],
        rows: [
          ['`code`', 'Identifiant du widget dans le plugin (minuscules, chiffres, tirets). Type enregistré dans la disposition : `{id du plugin, points → _}--{code}`.'],
          ['`title`, `description`', 'Textes du catalogue « Personnaliser », traduits dans le domaine du plugin.'],
          ['`icon`', 'Icône Lucide du catalogue (déclarée par l’hôte).'],
          ['`permission`', 'Droit relatif du plugin requis pour voir et ajouter le widget (facultatif).'],
          ['`defaultSize`, `minW`…`maxH`', 'Taille à l’ajout et bornes, en colonnes × lignes d’une grille de 12 colonnes.'],
          ['`maxInstances`', 'Nombre maximal d’exemplaires sur un même tableau de bord (1 à 10).'],
        ],
      },
      { kind: 'note', tone: 'info', text: 'Un plugin sans pages n’a pas besoin de `exposedModule` : `widgetsModule` suffit. Un plugin avec pages garde `exposedModule` et ajoute `widgetsModule`.' },
      {
        kind: 'code',
        title: '2. federation.config.mjs : exposer le module des widgets',
        lang: 'ts',
        code: `export default withNativeFederation({
  name: 'imperium.tmdb',            // = id du plugin
  exposes: {
    './widgets': './projects/plugin-tmdb/src/app/widgets.ts',
  },
  // shared + sharedMappings icc-sdk : comme pour les pages
});`,
      },
      {
        kind: 'code',
        title: '3. widgets.ts : un composant par code déclaré',
        lang: 'ts',
        code: `import { TmdbTrendingWidget } from './trending-widget';

export const widgets = {
  trending: TmdbTrendingWidget,
};`,
      },
      {
        kind: 'code',
        title: '4. Le composant du widget',
        lang: 'ts',
        code: `interface TrendingConfig { window: 'day' | 'week' }

@Component({
  selector: 'tmdb-trending-widget',
  imports: [UiWidgetFront, UiWidgetBack, UiWidgetSettings, UiSelect, FormsModule, TranslatePipe],
  // Le widget s'affiche dans l'accueil, hors des routes du plugin : déclarer son domaine de traduction.
  providers: [provideI18nDomain('imperium.tmdb')],
  template: \`
    <ng-template uiWidgetFront>            <!-- recto (obligatoire) -->
      <p>{{ 'Tendances {w}' | t: { w: window() } }}</p>
    </ng-template>
    <ng-template uiWidgetBack>             <!-- verso (facultatif : bouton « Afficher le verso ») -->
      …
    </ng-template>
    <ng-template uiWidgetSettings>         <!-- réglages, dans la colonne « Personnaliser » -->
      <ui-select [label]="'Période' | t" [options]="options" [ngModel]="window()"
                 (ngModelChange)="ctx.updateConfig({ window: $event })" />
    </ng-template>
  \`,
})
export class TmdbTrendingWidget {
  protected readonly ctx = injectUiWidgetContext<TrendingConfig>();
  // Valeur par défaut : un widget ajouté depuis le catalogue n'a pas encore de réglages.
  protected readonly window = computed(() => this.ctx.config().window ?? 'week');
}`,
      },
      {
        kind: 'list',
        items: [
          '`injectUiWidgetContext()` donne les réglages (`config()`, enregistrés avec la disposition du membre), la taille (`size()`), `updateConfig()` et `flip()`.',
          'Réglages = objet JSON simple de 4 Ko au plus : des choix d’affichage, jamais de secret (utilisez les `settings` du plugin, chiffrés côté serveur).',
          'Données : appelez votre API `/api/ext/{id}` avec le `HttpClient` de l’hôte (session et CSRF inclus) ; images et contenus externes via l’instance (CSP `img-src \'self\'`), rendus par interpolation (jamais `innerHTML`).',
          'Si le module des widgets ne se charge pas, l’hôte affiche un widget « indisponible » : le reste de l’accueil continue de fonctionner.',
          'Relevez les textes du widget avec `tools/i18n/extract.mjs` (les `title` et `description` du manifeste sont inclus).',
          'Exemple complet : `plugins/imperium-tmdb` et `frontend/projects/plugin-tmdb` dans le dépôt Imperium Clan Central.',
        ],
      },
    ],
  },
  {
    id: 'dependances',
    title: 'Dépendances entre plugins',
    blocks: [
      { kind: 'p', text: 'Un plugin peut s’appuyer sur un autre — typiquement un plugin de fonctionnalité sur un plugin de service. Déclarez chaque plugin requis avec une contrainte de version Composer (cœur ≥ 0.1.3) :' },
      {
        kind: 'code',
        title: 'plugin.json',
        lang: 'json',
        code: `{
  "id": "imperium.celebrities",
  "type": "feature",
  "core": "^0.1.3",
  "dependencies": {
    "imperium.tmdb": "^1.2"
  }
}`,
      },
      {
        kind: 'list',
        items: [
          '**Publication** : le market refuse une version dont un plugin requis n’a aucune version disponible qui satisfait la contrainte. Publiez d’abord la dépendance.',
          '**Installation** : l’instance installe automatiquement les plugins requis absents (version compatible la plus récente, dépendances comprises), dans la même opération que votre plugin.',
          'Un plugin requis **déjà installé** doit être activé et compatible : sinon l’installation échoue avec un message explicite (« mettez TMDB à jour »).',
          'Tant que votre plugin est installé, le plugin requis ne peut être ni désactivé ni désinstallé, ni mis à jour vers une version hors de votre contrainte : préférez une contrainte large (`^1.2`).',
          'Le cœur charge les dépendances avant votre plugin : injectez directement leurs services PHP (`public function __construct(private Tmdb $tmdb) {}`) et utilisez leurs clients Angular partagés (`TmdbClient` de `icc-sdk`).',
          'Un service requis peut être installé mais pas encore configuré (jeton manquant) : affichez-le proprement (`TmdbClient.status()`).',
          'Exemple complet : `plugins/imperium-celebrities` et `frontend/projects/plugin-celebrities` dans le dépôt Imperium Clan Central.',
        ],
      },
    ],
  },
  {
    id: 'tester',
    title: 'Tester sur une instance locale',
    blocks: [
      { kind: 'p', text: 'Le dépôt Imperium Clan Central contient un plugin d’exemple complet (`examples/plugins/imperium-hello` et `frontend/projects/plugin-hello`) et un market de développement qui signe avec une clé locale.' },
      {
        kind: 'code',
        title: 'Dans le dépôt imperium-clan-central',
        lang: 'bash',
        code: `cd frontend && npx ng build plugin-hello && cd ..
php tools/dev-market/pack.php examples/plugins/imperium-hello frontend/dist/plugin-hello/browser
php -S 127.0.0.1:8090 tools/dev-market/router.php
tools/dev-worker.sh          # worker des plugins, relancé après chaque bascule`,
      },
      { kind: 'p', text: 'Pointez `ICC_MARKETPLACE_URL` vers `http://127.0.0.1:8090`, approuvez la clé affichée dans `ICC_PLUGIN_TRUSTED_KEYS`, puis installez depuis **Plugins › Market**. En cas de blocage au démarrage : `ICC_SAFE_MODE=1`.' },
    ],
  },
  {
    id: 'publier',
    title: 'Empaqueter et publier',
    blocks: [
      {
        kind: 'code',
        title: 'Empaqueter (PHP 8.4 + extension zip)',
        lang: 'bash',
        code: `php tools/pack-plugin.php <dossier du plugin> <build Angular du remote> -o imperium.hello-1.0.2.zip`,
      },
      { kind: 'p', text: 'L’archive est ensuite soumise à l’équipe du market, qui la publie après revue :' },
      {
        kind: 'code',
        title: 'Publication (serveur du market)',
        lang: 'bash',
        code: `bin/console market:publish imperium.hello-1.0.2.zip --changelog="Ce qui change pour les administrateurs"`,
      },
      {
        kind: 'list',
        items: [
          'Le market refait tous les contrôles d’une instance : archive, manifeste, classe du bundle, nom du remote.',
          'Une version publiée ne peut pas être republiée : augmentez `version` à chaque livraison.',
          'Les instances voient la nouvelle version dans **Plugins › Market** et proposent **Mettre à jour**.',
        ],
      },
    ],
  },
  {
    id: 'traductions',
    title: 'Traductions',
    blocks: [
      { kind: 'p', text: 'Le texte source est en français et sert de clé. Côté Angular, utilisez le SDK partagé `icc-sdk` : pipes `t`, `iccDate`, `iccCurrency`, `iccNumber`, et `provideI18nDomain(\'{id}\')` dans les routes du plugin. Côté Symfony, les messages renvoyés à l’utilisateur passent par `App\\I18n\\Translator` (paramètres nommés `{nom}`).' },
      {
        kind: 'code',
        title: 'src/app/routes.ts et un gabarit',
        lang: 'ts',
        code: `export const routes: Routes = [
  { path: '', providers: [provideI18nDomain('imperium.hello')], children: [/* … */] },
];

<h1>{{ 'Salutations' | t }}</h1>
<p>{{ 'Bonjour {name}' | t: { name: user.name } }} — {{ createdAt | iccDate: 'short' }}</p>`,
      },
      {
        kind: 'code',
        title: 'Relever les chaînes (dépôt imperium-clan-central)',
        lang: 'bash',
        code: `node tools/i18n/extract.mjs --domain imperium.hello --manifest <plugin>/plugin.json \\
     --out <plugin>/i18n <plugin>/backend/src frontend/projects/plugin-hello/src`,
      },
      {
        kind: 'code',
        title: 'i18n/en.json (une langue par fichier : en.json, de.json, pt-BR.json…)',
        lang: 'json',
        code: `{
  "schema": 1,
  "domain": "imperium.hello",
  "locale": "en",
  "translations": {
    "Salutations": "Greetings",
    "Bonjour {name}": "Hello {name}"
  }
}`,
      },
      {
        kind: 'list',
        items: [
          'Le paquet peut livrer `i18n/sources.json` (chaînes traduisibles) et `i18n/<langue>.json` (traductions de l’éditeur).',
          'Phrases entières avec paramètres nommés : pas de concaténation, l’ordre des mots change d’une langue à l’autre.',
          'Seules les chaînes de `sources.json` sont prises en compte ; une traduction reprend exactement les paramètres `{nom}` de sa source (2000 caractères au plus).',
          'Guide complet sur chaque instance : **Documentation technique › Traductions › Ajouter des traductions à un plugin**.',
          'Les instances équipées du plugin `imperium.i18n` traduisent les chaînes manquantes et peuvent les partager ici : une contribution n’est diffusée qu’après modération.',
        ],
      },
    ],
  },
  {
    id: 'publier-api',
    title: 'Publier depuis votre compte ou par l’API',
    blocks: [
      { kind: 'p', text: 'Les comptes éditeurs sont créés par l’équipe du market. Une fois connecté, **Publier** permet d’envoyer un paquet de plugin (zip, tar ou tar.gz) avec l’URL de ses sources, ou des fichiers de traduction. Les mêmes envois sont possibles par l’API avec une **clé personnelle** (onglet Clés API), pour une IA, une CI ou une application tierce.' },
      {
        kind: 'code',
        title: 'Soumettre un plugin par l’API',
        lang: 'bash',
        code: `curl -X POST https://<market>/api/v1/publisher/plugins \\
  -H "Authorization: Bearer $MARKET_API_KEY" \\
  -F "file=@imperium.hello-1.3.0.tar.gz" \\
  -F "sourceUrl=https://github.com/editeur/imperium-hello" \\
  -F "changelog=Ce qui change pour les administrateurs"`,
      },
      {
        kind: 'code',
        title: 'Soumettre des traductions (fichier .json ou archive de plusieurs langues)',
        lang: 'bash',
        code: `curl -X POST https://<market>/api/v1/publisher/translations \\
  -H "Authorization: Bearer $MARKET_API_KEY" \\
  -F "file=@i18n/de.json"`,
      },
      {
        kind: 'table',
        head: ['Réponse', 'Signification'],
        rows: [
          ['`201` `status: published`', 'Publié : visible dans le catalogue et installable.'],
          ['`202` `status: pending_review`', 'Vulnérabilité élevée, critique ou inconnue (ou analyse impossible) : revue par un administrateur.'],
          ['`422` `status: invalid`', 'Refusé : motif dans `message` (format, manifeste, version déjà publiée, identifiant d’un autre éditeur…).'],
          ['`401`', 'Clé absente, expirée ou révoquée.'],
          ['`429`', 'Plus de 30 soumissions dans l’heure.'],
        ],
      },
      { kind: 'p', text: 'Suivi : `GET /api/v1/publisher/submissions` et `GET /api/v1/publisher/submissions/{id}` (état, rapport d’analyse).' },
      {
        kind: 'list',
        items: [
          '**Analyse CVE** : joignez à la racine du paquet `composer.lock` et/ou `package-lock.json` (option `--lock` de `tools/pack-plugin.php`). Le market interroge la base publique OSV.dev ; ces fichiers ne sont pas livrés aux instances.',
          'Gravité maximale faible ou moyenne : publication automatique. Élevée, critique ou inconnue : revue. Sans lockfile : publié, avec la mention « dépendances non vérifiées ».',
          'Le premier éditeur qui publie un identifiant en devient propriétaire : lui seul publie ses versions suivantes.',
          'Traductions : publiées aussitôt si valides (chaînes présentes dans `i18n/sources.json` du plugin, paramètres `{nom}` conservés).',
          'Un administrateur peut retirer un plugin, une version ou des traductions : ils ne sont plus diffusés et les instances qui les ont installés affichent un avertissement.',
          'Ne placez jamais une clé dans un dépôt de code ni dans un journal ; révoquez-la au moindre doute.',
        ],
      },
    ],
  },
  {
    id: 'installer',
    title: 'Approuver ce market',
    blocks: [
      { kind: 'p', text: 'Une instance n’installe que des paquets signés par une clé qu’elle approuve. Renseignez l’adresse de ce market et sa clé publique :' },
      { kind: 'keys' },
      { kind: 'note', tone: 'warning', text: 'Vérifiez la clé publique par un autre canal (équipe du market) avant de l’approuver : quiconque la remplace pourrait faire installer du code arbitraire.' },
    ],
  },
  {
    id: 'api',
    title: 'Contrat d’API (v1)',
    blocks: [
      {
        kind: 'table',
        head: ['Requête', 'Réponse'],
        rows: [
          ['`GET /api/v1/plugins?q=&page=&limit=`', 'Catalogue paginé (`limit` ≤ 50) : `items`, `page`, `total`.'],
          ['`GET /api/v1/plugins/{id}`', 'Fiche du plugin et ses versions (`version`, `core`, `publishedAt`, `changelog`).'],
          ['`GET /api/v1/plugins/{id}/releases/{version}`', 'Détail : `size`, `sha256`, `keyId`, `signature`, `downloadUrl`.'],
          ['`GET …/releases/{version}/download`', 'Archive zip, exactement `size` octets.'],
          ['`GET /api/v1/keys`', 'Clés publiques de signature : `{ "keyId": "base64" }`.'],
          ['`GET /api/v1/status?ids=a.b,c.d`', 'État des plugins installés : retrait du plugin ou de versions, avec le motif.'],
          ['`GET /api/v1/translations?locale=&domain=`', 'Paquets de traductions validés : `domain`, `locale`, `version`, `count`, `updatedAt`.'],
          ['`GET /api/v1/translations/{domain}/{locale}`', 'Contenu d’un paquet : `entries` (texte source → traduction).'],
          ['`POST /api/v1/translations/contributions`', 'Contribution d’une instance (jeton `Bearer`) : `domain`, `locale`, `entries` → 202, `status: pending`.'],
          ['`GET /api/v1/translations/contributions/{id}`', 'État d’une contribution de l’instance : `pending`, `accepted` ou `rejected` (+ `reason`).'],
        ],
      },
      { kind: 'p', text: 'Signature : Ed25519 détachée de `"ICC-PLUGIN-V1\\n{id}\\n{version}\\n{sha256}"`, qui lie l’archive à son identifiant et à sa version.' },
    ],
  },
];
