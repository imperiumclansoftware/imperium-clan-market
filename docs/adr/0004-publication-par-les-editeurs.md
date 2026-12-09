# 0004 — Publication par les éditeurs : comptes, clés API, analyse CVE, retraits

Date : 2026-11-30 · Statut : accepté

## Contexte

Les plugins n'étaient publiés que par l'équipe du market (CLI `market:publish`). Il faut permettre aux éditeurs —
et à leurs outils (IA, CI, applications tierces) — de livrer des plugins et des traductions, vérifier les
dépendances déclarées, et pouvoir retirer un élément diffusé.

## Décision

- **Comptes créés par les administrateurs** (pas d'inscription publique) ; mot de passe provisoire affiché une
  fois, changé par l'utilisateur ; suspension possible (UserChecker).
- **Clés personnelles** `icmk_…` (256 bits), affichées une seule fois, empreinte HMAC-SHA256 (APP_SECRET),
  expiration facultative, révocables, 10 actives par compte. Firewall dédié `^/api/v1/publisher/`, sans état
  ni cookie (hors CSRF). L'interface web utilise les mêmes contrôleurs sous `/api/account/…` (session + CSRF).
- **Formats** : zip, tar, tar.gz détectés par signature ; lecteur tar maison (pas de PharData), réécriture en
  zip contrôlé (chemins sûrs, pas de lien ni de fichier spécial, tailles plafonnées, dossier racine unique retiré)
  puis contrôles habituels (SafeZipExtractor, manifeste) — identiques à ceux des instances.
- **Propriété** : le premier éditeur qui publie un identifiant en devient propriétaire ; plugins existants sans
  propriétaire = administrateurs seulement (réattribuables).
- **Analyse CVE** : lockfiles joints à la racine (`composer.lock`, `package-lock.json`, dépendances d'exécution
  seulement), interrogés sur OSV.dev, puis retirés du paquet diffusé. Gravité (base GitHub Advisory, sinon score
  CVSS v3 calculé) : maximum ≤ moyenne → publication automatique ; élevée, critique, inconnue ou analyse
  impossible → quarantaine et revue d'un administrateur. Sans lockfile : publié avec la mention « dépendances non
  vérifiées ».
- **Traductions** des éditeurs : publiées aussitôt si valides (chaînes de `i18n/sources.json` du plugin,
  paramètres `{nom}` conservés) ; les contributions des instances restent modérées (ADR ICC 0007).
- **Retraits** (plugin, version, paquet de traductions) avec motif : plus listés ni téléchargeables (410) ;
  `GET /api/v1/status` permet aux instances de **signaler** le retrait (elles ne désactivent rien).
- Limitation : 30 soumissions par heure et par compte.

## Conséquences

- Le market fait désormais confiance au code des éditeurs dans la limite des contrôles automatiques : la revue
  humaine ne porte que sur les paquets signalés par l'analyse. Un administrateur peut retirer a posteriori.
- L'analyse CVE dépend d'OSV.dev (service externe) : en cas d'indisponibilité, les paquets attendent une revue.
- Les lockfiles des plugins Imperium Clan Central décrivent les dépendances de l'hôte (partagées) : l'analyse
  porte sur ce que l'éditeur déclare, pas sur le code du plugin lui-même.
