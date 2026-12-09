import { HttpClient } from '@angular/common/http';
import { Injectable, computed, inject, signal } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';
import { Observable, catchError, firstValueFrom, map, of, tap } from 'rxjs';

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
  const me = await inject(AuthService).load();
  return me ? true : router.createUrlTree(['/connexion'], { queryParams: { retour: state.url } });
};

/** Administration : rôle administrateur requis (l'API le vérifie de toute façon). */
export const adminGuard: CanActivateFn = async () => {
  const router = inject(Router);
  const me = await inject(AuthService).load();
  return me?.admin ? true : router.createUrlTree(me ? ['/espace'] : ['/connexion']);
};
