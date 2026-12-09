import { HttpClient, HttpErrorResponse } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';

export type SubmissionStatus = 'published' | 'pending_review' | 'rejected' | 'invalid';
export type Severity = 'none' | 'low' | 'moderate' | 'unknown' | 'high' | 'critical';

export interface ScanFinding {
  readonly id: string;
  readonly package: string;
  readonly version: string;
  readonly ecosystem: string;
  readonly severity: Severity;
  readonly summary: string;
}

export interface ScanReport {
  readonly checked: boolean;
  readonly maxSeverity: Severity;
  readonly packages: number;
  readonly findings: readonly ScanFinding[];
  readonly notes: readonly string[];
}

export interface Submission {
  readonly id: string;
  readonly kind: 'plugin' | 'translation';
  readonly channel: 'web' | 'api';
  readonly status: SubmissionStatus;
  readonly pluginId: string | null;
  readonly version: string | null;
  readonly locales: Readonly<Record<string, number>>;
  readonly originalName: string;
  readonly sourceUrl: string | null;
  readonly changelog: string;
  readonly message: string;
  readonly scan: ScanReport | null;
  readonly submitter: string;
  readonly createdAt: string;
  readonly reviewedAt: string | null;
}

export interface ApiKey {
  readonly id: string;
  readonly name: string;
  readonly prefix: string;
  readonly createdAt: string;
  readonly lastUsedAt: string | null;
  readonly expiresAt: string | null;
  readonly status: 'active' | 'expired' | 'revoked';
  readonly secret?: string;
}

export const STATUS_LABELS: Record<SubmissionStatus, { readonly label: string; readonly tone: 'success' | 'warning' | 'danger' | 'neutral' }> = {
  published: { label: 'Publiée', tone: 'success' },
  pending_review: { label: 'En revue', tone: 'warning' },
  rejected: { label: 'Refusée', tone: 'danger' },
  invalid: { label: 'Invalide', tone: 'danger' },
};

export const SEVERITY_LABELS: Record<Severity, { readonly label: string; readonly tone: 'success' | 'neutral' | 'warning' | 'danger' }> = {
  none: { label: 'Aucune', tone: 'success' },
  low: { label: 'Faible', tone: 'neutral' },
  moderate: { label: 'Moyenne', tone: 'warning' },
  unknown: { label: 'Inconnue', tone: 'warning' },
  high: { label: 'Élevée', tone: 'danger' },
  critical: { label: 'Critique', tone: 'danger' },
};

/** Espace éditeur (session) : soumissions, clés API, mot de passe. */
@Injectable({ providedIn: 'root' })
export class PublisherService {
  private readonly http = inject(HttpClient);

  submissions(): Observable<Submission[]> {
    return this.http.get<Submission[]>('/api/account/submissions');
  }

  submitPlugin(file: File, sourceUrl: string, changelog: string): Observable<Submission> {
    const body = new FormData();
    body.append('file', file, file.name);
    body.append('sourceUrl', sourceUrl);
    body.append('changelog', changelog);
    return this.http.post<Submission>('/api/account/submissions/plugins', body);
  }

  submitTranslations(file: File): Observable<Submission> {
    const body = new FormData();
    body.append('file', file, file.name);
    return this.http.post<Submission>('/api/account/submissions/translations', body);
  }

  keys(): Observable<ApiKey[]> {
    return this.http.get<ApiKey[]>('/api/account/keys');
  }

  createKey(name: string, validDays: number | null): Observable<ApiKey> {
    return this.http.post<ApiKey>('/api/account/keys', { name, validDays });
  }

  revokeKey(id: string): Observable<ApiKey> {
    return this.http.delete<ApiKey>(`/api/account/keys/${encodeURIComponent(id)}`);
  }

  changePassword(current: string, password: string): Observable<unknown> {
    return this.http.put('/api/account/password', { current, password });
  }
}

/** Message d'erreur de l'API ({ error }), d'une soumission refusée (message) ou générique. */
export function apiError(error: unknown): string {
  if (error instanceof HttpErrorResponse) {
    const body: unknown = error.error;
    if (typeof body === 'object' && body !== null) {
      const record = body as { error?: unknown; message?: unknown };
      if (typeof record.error === 'string') return record.error;
      if (typeof record.message === 'string' && record.message !== '') return record.message;
    }
    if (error.status === 413) return 'Fichier trop volumineux.';
    return error.status === 0 ? 'Le market ne répond pas.' : `Erreur ${error.status}.`;
  }
  return 'Erreur inattendue.';
}
