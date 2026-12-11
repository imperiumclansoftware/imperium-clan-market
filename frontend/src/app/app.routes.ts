import { Routes } from '@angular/router';
import { adminGuard, authGuard, installedGuard, setupGuard } from './core/auth.service';

export const routes: Routes = [
  { path: '', pathMatch: 'full', title: 'Catalogue — Imperium Clan Market', canActivate: [installedGuard], loadComponent: () => import('./features/catalog/catalog').then((m) => m.Catalog) },
  { path: 'plugins/:id', title: 'Plugin — Imperium Clan Market', canActivate: [installedGuard], loadComponent: () => import('./features/plugin/plugin-detail').then((m) => m.PluginDetail) },
  { path: 'docs', title: 'Documentation développeurs — Imperium Clan Market', canActivate: [installedGuard], loadComponent: () => import('./features/docs/docs').then((m) => m.Docs) },
  { path: 'installation', title: 'Installation — Imperium Clan Market', canActivate: [setupGuard(true)], loadComponent: () => import('./features/setup/setup').then((m) => m.Setup) },
  { path: 'connexion', title: 'Connexion — Imperium Clan Market', canActivate: [setupGuard(false)], loadComponent: () => import('./features/login/login').then((m) => m.Login) },
  { path: 'espace', title: 'Espace éditeur — Imperium Clan Market', canActivate: [authGuard], loadComponent: () => import('./features/account/account').then((m) => m.Account) },
  { path: 'admin', title: 'Administration — Imperium Clan Market', canActivate: [adminGuard], loadComponent: () => import('./features/admin/admin').then((m) => m.Admin) },
  { path: '**', redirectTo: '' },
];
