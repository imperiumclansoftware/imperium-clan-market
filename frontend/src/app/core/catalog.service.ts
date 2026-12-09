import { HttpClient, HttpParams } from '@angular/common/http';
import { DOCUMENT, Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { withAppBase } from './app-base';

export type PluginKind = 'feature' | 'service' | 'admin';

export const PLUGIN_KINDS: Record<PluginKind, { readonly label: string; readonly tone: 'primary' | 'neutral' | 'warning' }> = {
  feature: { label: 'Fonctionnalité', tone: 'primary' },
  service: { label: 'Service', tone: 'neutral' },
  admin: { label: 'Administration', tone: 'warning' },
};

export interface PluginSummary {
  readonly id: string;
  readonly name: string;
  readonly vendor: string;
  readonly summary: string;
  readonly latestVersion: string;
  readonly type: PluginKind;
  /** Plugins requis par la dernière version : identifiant → contrainte (ex. { "imperium.tmdb": "^1.2" }). */
  readonly dependencies?: Readonly<Record<string, string>>;
}

export interface CatalogPage {
  readonly items: readonly PluginSummary[];
  readonly page: number;
  readonly total: number;
}

export interface ReleaseSummary {
  readonly version: string;
  readonly core: string;
  readonly publishedAt: string;
  readonly changelog: string;
  /** Plugins requis par cette version : identifiant → contrainte. */
  readonly dependencies?: Readonly<Record<string, string>>;
}

export interface PluginDetails extends PluginSummary {
  readonly description: string;
  /** Dépôt des sources (https), indiqué par l'éditeur. */
  readonly sourceUrl?: string | null;
  readonly updatedAt: string;
  readonly releases: readonly ReleaseSummary[];
}

/** Paquet de traductions validé par la modération (domaine « core » ou identifiant de plugin). */
export interface TranslationPackSummary {
  readonly domain: string;
  readonly locale: string;
  readonly version: number;
  readonly count: number;
  readonly updatedAt: string;
}

export interface ReleaseDetails extends ReleaseSummary {
  readonly id: string;
  readonly size: number;
  readonly sha256: string;
  readonly keyId: string;
  readonly signature: string;
  readonly downloadUrl: string;
}

/** API publique du catalogue (contrat v1, le même que celui utilisé par Imperium Clan Central). */
@Injectable({ providedIn: 'root' })
export class CatalogService {
  private readonly http = inject(HttpClient);
  private readonly document = inject(DOCUMENT);

  search(query: string, page = 1): Observable<CatalogPage> {
    return this.http.get<CatalogPage>('/api/v1/plugins', { params: new HttpParams().set('q', query).set('page', page) });
  }

  plugin(id: string): Observable<PluginDetails> {
    return this.http.get<PluginDetails>(`/api/v1/plugins/${encodeURIComponent(id)}`);
  }

  translations(domain: string): Observable<{ items: TranslationPackSummary[] }> {
    return this.http.get<{ items: TranslationPackSummary[] }>('/api/v1/translations', { params: new HttpParams().set('domain', domain) });
  }

  release(id: string, version: string): Observable<ReleaseDetails> {
    return this.http.get<ReleaseDetails>(`/api/v1/plugins/${encodeURIComponent(id)}/releases/${encodeURIComponent(version)}`);
  }

  keys(): Observable<Record<string, string>> {
    return this.http.get<Record<string, string>>('/api/v1/keys');
  }

  /** Lien de téléchargement direct (navigateur), sous le chemin de base de l'interface. */
  downloadUrl(id: string, version: string): string {
    return withAppBase(`/api/v1/plugins/${encodeURIComponent(id)}/releases/${encodeURIComponent(version)}/download`, this.document);
  }
}
