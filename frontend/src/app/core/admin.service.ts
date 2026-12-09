import { HttpClient, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { Submission } from './publisher.service';

export interface AdminUser {
  readonly id: string;
  readonly email: string;
  readonly displayName: string;
  readonly admin: boolean;
  readonly enabled: boolean;
  readonly createdAt: string;
  readonly lastLoginAt: string | null;
}

export interface AdminRelease {
  readonly version: string;
  readonly publishedAt: string;
  readonly disabled: boolean;
  readonly disabledReason: string;
}

export interface AdminPlugin {
  readonly id: string;
  readonly name: string;
  readonly vendor: string;
  readonly type: string;
  readonly latestVersion: string;
  readonly owner: string | null;
  readonly sourceUrl: string | null;
  readonly disabled: boolean;
  readonly disabledReason: string;
  readonly releases: readonly AdminRelease[];
}

export interface AdminPack {
  readonly domain: string;
  readonly locale: string;
  readonly version: number;
  readonly count: number;
  readonly updatedAt: string;
  readonly disabled: boolean;
  readonly disabledReason: string;
}

/** Administration du market (ROLE_ADMIN, vérifié par l'API). */
@Injectable({ providedIn: 'root' })
export class AdminService {
  private readonly http = inject(HttpClient);

  users(): Observable<AdminUser[]> {
    return this.http.get<AdminUser[]>('/api/admin/users');
  }

  createUser(email: string, displayName: string, admin: boolean): Observable<{ user: AdminUser; password: string }> {
    return this.http.post<{ user: AdminUser; password: string }>('/api/admin/users', { email, displayName, admin });
  }

  updateUser(id: string, changes: Partial<Pick<AdminUser, 'displayName' | 'admin' | 'enabled'>>): Observable<AdminUser> {
    return this.http.put<AdminUser>(`/api/admin/users/${id}`, changes);
  }

  resetPassword(id: string): Observable<{ password: string }> {
    return this.http.post<{ password: string }>(`/api/admin/users/${id}/password`, {});
  }

  submissions(status: string): Observable<Submission[]> {
    return this.http.get<Submission[]>('/api/admin/submissions', { params: new HttpParams().set('status', status) });
  }

  review(id: string, approve: boolean, reason: string): Observable<Submission> {
    return this.http.post<Submission>(`/api/admin/submissions/${id}/review`, { approve, reason });
  }

  plugins(): Observable<AdminPlugin[]> {
    return this.http.get<AdminPlugin[]>('/api/admin/plugins');
  }

  pluginAvailability(id: string, available: boolean, reason: string): Observable<unknown> {
    return this.http.post(`/api/admin/plugins/${encodeURIComponent(id)}/availability`, { available, reason });
  }

  releaseAvailability(id: string, version: string, available: boolean, reason: string): Observable<unknown> {
    return this.http.post(`/api/admin/plugins/${encodeURIComponent(id)}/releases/${encodeURIComponent(version)}/availability`, { available, reason });
  }

  setOwner(id: string, email: string): Observable<unknown> {
    return this.http.put(`/api/admin/plugins/${encodeURIComponent(id)}/owner`, { email });
  }

  packs(): Observable<AdminPack[]> {
    return this.http.get<AdminPack[]>('/api/admin/translations');
  }

  packAvailability(domain: string, locale: string, available: boolean, reason: string): Observable<unknown> {
    return this.http.post(`/api/admin/translations/${encodeURIComponent(domain)}/${encodeURIComponent(locale)}/availability`, { available, reason });
  }
}
