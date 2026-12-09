# ADR 0003 — Signature des paquets de plugins

- Statut : accepté (version 1, à durcir)
- Date : 2026-11-25

## Contexte
Les instances Imperium Clan Central n'installent que des paquets signés par une clé qu'elles approuvent.
Un plugin installé s'exécute avec les droits de l'application : la clé de signature du market est donc
l'actif le plus sensible du système.

## Décision
- Signature Ed25519 (libsodium) de `ICC-PLUGIN-V1\n{id}\n{version}\n{sha256}` à la publication, par
  `market:publish`. La clé secrète vient de `MARKET_SIGNING_KEY` (coffre Symfony en production), son nom de
  `MARKET_SIGNING_KEY_ID`.
- Une version publiée est immuable (contrainte d'unicité plugin + version) : une instance ne voit jamais deux
  contenus pour un même couple.
- Le market applique les mêmes contrôles que les instances avant de signer.
- `GET /api/v1/keys` publie la clé publique ; les administrateurs la vérifient par un autre canal.

## Conséquences et suites
- V1 : la clé secrète est présente sur le serveur qui publie. Évolution prévue : signature sur une machine de
  publication dédiée ou un HSM, le serveur web ne gardant que les signatures.
- Rotation : publier avec une nouvelle `MARKET_SIGNING_KEY_ID` après que les instances l'ont approuvée ; les
  anciennes versions restent vérifiables tant que l'ancienne clé est approuvée.
