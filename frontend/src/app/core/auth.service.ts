import { HttpClient } from '@angular/common/http';
import { Injectable, computed, inject, signal } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';
import { Observable, catchError, firstValueFrom, map, of, switchMap, tap } from 'rxjs';

export interface Me {
  readonly id: string;
  readonly email: string;
  readonly displayName: string;
  readonly admin: boolean;
}

/** Session de l'utilisateur du market (cookie HttpOnly ; aucun jeton stocké côté navigateur). */
@Injectable({ providedIn: 'root' })
export class AuthService {
  private readonly http = inject(HttpClient);
  private readonly state = signal<Me | null | undefined>(undefined);
  private installed = false;

  readonly me = computed(() => this.state() ?? null);
  readonly loaded = computed(() => this.state() !== undefined);
  readonly isAdmin = computed(() => this.state()?.admin === true);

  /** Charge la session une fois (401 = visiteur). */
  load(): Promise<Me | null> {
    if (this.state() !== undefined) {
      return Promise.resolve(this.state() ?? null);
    }
    return firstValueFrom(
      this.http.get<Me>('/api/me').pipe(
        catchError(() => of(null)),
        tap((me) => this.state.set(me)),
      ),
    );
  }

  /** Installation : vrai tant qu'aucun compte n'existe (formulaire du premier administrateur). */
  setupPending(): Promise<boolean> {
    // Une installation terminée ne redevient jamais en attente : inutile de redemander à chaque navigation.
    if (this.installed) {
      return Promise.resolve(false);
    }
    return firstValueFrom(
      this.http.get<{ pending: boolean }>('/api/setup').pipe(
        map((state) => state.pending),
        catchError(() => of(false)),
        tap((pending) => (this.installed = !pending)),
      ),
    );
  }

  /** Crée le premier administrateur ; le serveur ouvre la session, rechargée ensuite. */
  setup(input: { code: string; email: string; displayName: string; password: string }): Observable<Me | null> {
    return this.http.post<unknown>('/api/setup', input).pipe(
      tap(() => this.state.set(undefined)),
      switchMap(() => this.load()),
    );
  }

  login(email: string, password: string): Observable<Me> {
    return this.http.post<Me>('/api/login', { email, password }).pipe(tap((me) => this.state.set(me)));
  }

  /** Session expirée (401) : l'utilisateur redevient visiteur. */
  forget(): void {
    this.state.set(null);
  }

  logout(): Observable<void> {
    return this.http.post('/api/logout', {}).pipe(
      catchError(() => of(null)),
      map(() => this.state.set(null)),
    );
  }
}

/** Espace éditeur : connexion requise. */
export const authGuard: CanActivateFn = async (_route, state) => {
  const router = inject(Router);
  const auth = inject(AuthService);
  const me = await auth.load();
  if (me) {
    return true;
  }
  return (await auth.setupPending()) ? router.createUrlTree(['/installation']) : router.createUrlTree(['/connexion'], { queryParams: { retour: state.url } });
};

/** Administration : rôle administrateur requis (l'API le vérifie de toute façon). */
export const adminGuard: CanActivateFn = async () => {
  const router = inject(Router);
  const auth = inject(AuthService);
  const me = await auth.load();
  if (me?.admin) {
    return true;
  }
  return router.createUrlTree(me ? ['/espace'] : (await auth.setupPending()) ? ['/installation'] : ['/connexion']);
};

/** Pages publiques (catalogue, documentation…) : tant qu'aucun compte n'existe, l'installation passe d'abord. */
export const installedGuard: CanActivateFn = async () => {
  const router = inject(Router);
  return (await inject(AuthService).setupPending()) ? router.createUrlTree(['/installation']) : true;
};

/** /connexion ↔ /installation : tant qu'aucun compte n'existe, seule l'installation a un sens (et inversement). */
export const setupGuard =
  (expected: boolean): CanActivateFn =>
  async () => {
    const router = inject(Router);
    const pending = await inject(AuthService).setupPending();
    return pending === expected ? true : router.createUrlTree([pending ? '/installation' : '/connexion']);
  };
