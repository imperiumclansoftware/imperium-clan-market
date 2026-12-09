import { DatePipe } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { ChangeDetectionStrategy, Component, computed, inject, input, signal } from '@angular/core';
import { rxResource } from '@angular/core/rxjs-interop';
import { RouterLink } from '@angular/router';
import { UiAlert, UiBadge, UiButton, UiCard, UiCardHeader, UiCell, UiLoader, UiTable, UiTableColumn } from 'ic-angular-uikit';
import { CatalogService, PLUGIN_KINDS, ReleaseDetails, ReleaseSummary, TranslationPackSummary } from '../../core/catalog.service';

@Component({
  selector: 'app-plugin-detail',
  imports: [DatePipe, RouterLink, UiCard, UiCardHeader, UiBadge, UiButton, UiAlert, UiLoader, UiTable, UiCell],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <p><a routerLink="/">← Catalogue</a></p>

    @if (plugin.error(); as e) {
      <ui-alert tone="danger" title="Plugin introuvable">{{ message(e) }}</ui-alert>
    } @else if (plugin.value(); as p) {
      <header class="title">
        <h1>{{ p.name }}</h1>
        <ui-badge tone="primary" pill>v{{ p.latestVersion }}</ui-badge>
        <ui-badge [tone]="kinds[p.type ?? 'feature'].tone" appearance="outline">{{ kinds[p.type ?? 'feature'].label }}</ui-badge>
      </header>
      <p class="muted">{{ p.vendor }} · <code>{{ p.id }}</code> · mis à jour le {{ p.updatedAt | date: 'longDate' : '' : 'fr' }}</p>
      <p class="description">{{ p.description }}</p>
      @if (p.sourceUrl) {
        <p><a uiButton variant="outline" size="sm" icon="lucide:external-link" [href]="p.sourceUrl" target="_blank" rel="noopener noreferrer">Code source</a></p>
      }

      <div class="columns">
        <ui-card appearance="outlined">
          <strong uiCardHeader>Installer sur votre instance</strong>
          <ol>
            <li>Ouvrez Imperium Clan Central avec un compte administrateur.</li>
            <li>Allez dans <strong>Plugins › Market</strong> et cherchez <code>{{ p.id }}</code>.</li>
            <li>Cliquez sur <strong>Installer</strong> : l'instance télécharge le paquet, vérifie sa signature, puis l'active.</li>
          </ol>
          <p class="muted">L'instance doit approuver la clé de signature de ce market
            (<a routerLink="/docs" fragment="installer">voir la documentation</a>).</p>
        </ui-card>

        <ui-card appearance="outlined">
          <strong uiCardHeader>Intégrité de la version {{ selected() }}</strong>
          @if (release.value(); as r) {
            <dl class="integrity">
              <dt>Compatible avec</dt><dd>Imperium Clan Central <code>{{ r.core }}</code></dd>
              <dt>Plugins requis</dt>
              <dd>
                @for (dep of dependencies(r); track dep.id) {
                  <a [routerLink]="['/plugins', dep.id]"><code>{{ dep.id }}</code></a>{{ ' ' }}<code>{{ dep.constraint }}</code>@if (!$last) {, }
                } @empty {
                  aucun
                }
              </dd>
              <dt>Taille</dt><dd>{{ size(r) }}</dd>
              <dt>SHA-256</dt><dd><code class="hash">{{ r.sha256 }}</code></dd>
              <dt>Signée par</dt><dd><code>{{ r.keyId }}</code> (Ed25519)</dd>
            </dl>
            <a uiButton variant="outline" size="sm" icon="lucide:download" [href]="downloadUrl()">Télécharger l'archive</a>
          } @else {
            <ui-loader size="sm" label="Chargement de la version" />
          }
        </ui-card>
      </div>

      <h2>Traductions partagées</h2>
      @if (translations.value()?.items; as packs) {
        @if (packs.length > 0) {
          <ul class="packs">
            @for (t of packs; track t.locale) {
              <li><ui-badge appearance="outline">{{ language(t.locale) }}</ui-badge> {{ t.count }} chaîne(s), version {{ t.version }}, mise à jour le {{ t.updatedAt | date: 'longDate' : '' : 'fr' }}</li>
            }
          </ul>
        } @else {
          <p class="muted">Aucune traduction partagée pour le moment. Les instances peuvent en proposer depuis <strong>Administration › Traductions sur le market</strong> (plugin <code>imperium.i18n</code>) ; elles sont diffusées après modération.</p>
        }
      }

      <h2>Versions</h2>
      <ui-table [data]="p.releases" [columns]="columns" caption="Versions publiées">
        <ng-template uiCell="version" [uiCellOf]="p.releases" let-r>
          <button uiButton size="sm" [variant]="r.version === selected() ? 'outline' : 'ghost'"
                  [attr.aria-pressed]="r.version === selected()" (click)="selectedVersion.set(r.version)">{{ r.version }}</button>
        </ng-template>
        <ng-template uiCell="publishedAt" let-value="value">{{ $any(value) | date: 'short' : '' : 'fr' }}</ng-template>
        <ng-template uiCell="core" let-value="value"><code>{{ value }}</code></ng-template>
      </ui-table>
    } @else {
      <ui-loader label="Chargement du plugin" />
    }
  `,
  styles: `
    .title { display: flex; align-items: center; gap: 0.75rem; flex-wrap: wrap; }
    .title h1 { margin: 0; }
    .muted { color: var(--ui-color-text-muted); }
    .description { max-width: 60rem; white-space: pre-line; }
    .columns { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(min(24rem, 100%), 1fr)); margin-block: 1.5rem; }
    .integrity { display: grid; grid-template-columns: max-content 1fr; gap: 0.35rem 1rem; margin: 0 0 1rem; }
    .integrity dt { color: var(--ui-color-text-muted); }
    .integrity dd { margin: 0; min-width: 0; }
    .hash { overflow-wrap: anywhere; font-size: 0.8rem; }
    .packs { list-style: none; padding: 0; display: grid; gap: 0.4rem; }
  `,
})
export class PluginDetail {
  private readonly catalog = inject(CatalogService);

  /** Paramètre de route :id (withComponentInputBinding). */
  readonly id = input.required<string>();

  protected readonly kinds = PLUGIN_KINDS;
  protected readonly selectedVersion = signal<string | null>(null);
  protected readonly plugin = rxResource({ params: () => this.id(), stream: ({ params }) => this.catalog.plugin(params) });
  protected readonly translations = rxResource({ params: () => this.id(), stream: ({ params }) => this.catalog.translations(params) });
  protected readonly selected = computed(() => this.selectedVersion() ?? this.plugin.value()?.latestVersion ?? null);
  protected readonly release = rxResource({
    params: () => {
      const version = this.selected();
      return version ? { id: this.id(), version } : undefined;
    },
    stream: ({ params }) => this.catalog.release(params.id, params.version),
  });
  protected readonly downloadUrl = computed(() => {
    const version = this.selected();
    return version ? this.catalog.downloadUrl(this.id(), version) : null;
  });

  protected readonly columns: UiTableColumn<ReleaseSummary>[] = [
    { key: 'version', header: 'Version' },
    { key: 'core', header: 'Cœur requis' },
    { key: 'publishedAt', header: 'Publiée le' },
    { key: 'changelog', header: 'Notes de version' },
  ];

  /** Nom de la langue en français (ex. « anglais (en) »). */
  protected language(locale: TranslationPackSummary['locale']): string {
    try {
      return `${new Intl.DisplayNames(['fr'], { type: 'language' }).of(locale) ?? locale} (${locale})`;
    } catch {
      return locale;
    }
  }

  /** Plugins requis, installés automatiquement par l'instance s'ils manquent (ADR 0010 d'Imperium Clan Central). */
  protected dependencies(release: ReleaseSummary): { id: string; constraint: string }[] {
    return Object.entries(release.dependencies ?? {}).map(([id, constraint]) => ({ id, constraint }));
  }

  protected size(release: ReleaseDetails): string {
    return release.size >= 1024 * 1024 ? `${(release.size / 1024 / 1024).toFixed(1)} Mo` : `${Math.round(release.size / 1024)} Ko`;
  }

  protected message(error: unknown): string {
    return error instanceof HttpErrorResponse && error.status === 404 ? 'Ce plugin n’existe pas ou a été retiré.' : 'Le market ne répond pas.';
  }
}
