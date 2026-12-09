import { HttpErrorResponse, HttpInterceptorFn } from '@angular/common/http';
import { DOCUMENT, Injector, inject } from '@angular/core';
import { Router } from '@angular/router';
import { catchError, throwError } from 'rxjs';
import { withAppBase } from './app-base';
import { AuthService } from './auth.service';

/** Préfixe des appels API. L'interface et l'API sont servies sur le même site. */
export const API_PREFIX = '/api/';

/** Appels de l'espace connecté : un 401 signifie une session expirée. */
const SESSION_APIS = ['/api/account/', '/api/admin/'];

/**
 * - n'envoie les credentials (cookie de session) qu'à l'API, jamais à un domaine tiers ;
 * - préfixe l'URL par le chemin de base (<base href>) quand l'interface est servie sous un sous-chemin ;
 * - session expirée sur l'espace éditeur ou l'administration : retour à la page de connexion.
 * Le catalogue est public : aucune redirection pour lui.
 */
export const apiInterceptor: HttpInterceptorFn = (req, next) => {
  if (!req.url.startsWith(API_PREFIX)) {
    return next(req);
  }
  const injector = inject(Injector);
  const sessionApi = SESSION_APIS.some((prefix) => req.url.startsWith(prefix));
  return next(req.clone({ url: withAppBase(req.url, inject(DOCUMENT)), withCredentials: true })).pipe(
    catchError((error: unknown) => {
      if (sessionApi && error instanceof HttpErrorResponse && error.status === 401) {
        const router = injector.get(Router);
        injector.get(AuthService).forget();
        void router.navigate(['/connexion'], { queryParams: { retour: router.url } });
      }
      return throwError(() => error);
    }),
  );
};
