# Imperium Clan Market

Market des plugins d'Imperium Clan Central (dépôt séparé : /home/coder/projects/imperium-clan-central).
Avant toute modification, appliquer la skill `symfony-angular-security` (règles DOIT / DEVRAIT).

- Backend : `backend/` — vérifs : `composer audit`, `vendor/bin/phpstan analyse`, `vendor/bin/php-cs-fixer fix --dry-run`, `php bin/phpunit`
- Frontend : `frontend/` — vérifs : `npx ng lint`, `npx ng test --watch=false`, `npx ng build`
- API publique v1 = contrat partagé `imperium-clan-central/docs/plugins/marketplace-api.md` : le modifier dans les deux dépôts.
- `backend/src/Package/` est une COPIE de `imperium-clan-central/backend/src/Plugin/{Manifest,Package}` : garder les règles identiques.
- Documentation développeurs : `frontend/src/app/features/docs/docs-content.ts` (versions imposées dans `PLATFORM`, à aligner sur l'hôte).
- Traductions partagées : `src/Translation/` (jetons d'instance HMAC, règles, modération), API `/api/v1/translations…`
  (hors CSRF : jeton Bearer), commandes `market:instance:create|revoke`, `market:translations:review`.
- Publication par les éditeurs (ADR 0004) : `src/Account` (clés icmk_), `src/Security` (firewall publisher_api,
  UserChecker), `src/Submission` (ArchiveNormalizer zip/tar/tgz, OsvScanner OSV.dev, SubmissionService),
  `src/Admin/Availability` (retraits), contrôleurs `SubmissionController` (routes /api/account + /api/v1/publisher),
  `Admin/AdminController`. Front : `features/account`, `features/admin`, `features/login`.
- Décisions d'architecture : `docs/adr/`
