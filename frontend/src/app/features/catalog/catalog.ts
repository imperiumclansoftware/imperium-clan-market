import { HttpErrorResponse } from '@angular/common/http';
import { ChangeDetectionStrategy, Component, DestroyRef, computed, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { UiAlert, UiBadge, UiBannerHeader, UiButton, UiCard, UiCardHeader, UiLoader, UiSelect, UiSelectOption, UiTextField } from 'ic-angular-uikit';
import { Subject, catchError, debounceTime, distinctUntilChanged, of, startWith, switchMap, tap } from 'rxjs';
import { CatalogPage, CatalogService, PLUGIN_KINDS, PluginKind, PluginSummary } from '../../core/catalog.service';

@Component({
  selector: 'app-catalog',
  imports: [FormsModule, RouterLink, UiBannerHeader, UiTextField, UiSelect, UiCard, UiCardHeader, UiBadge, UiButton, UiAlert, UiLoader],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <ui-banner-header heading="Imperium Clan Market" eyebrow="Plugins pour Imperium Clan Central"
                      motto="Signés, vérifiés, installables en un clic depuis votre instance." />

    <div class="toolbar">
      <ui-text-field label="Rechercher un plugin" type="search" prefixIcon="lucide:search" clearable
                     [ngModel]="query()" (ngModelChange)="search($event)" />
      <ui-select label="Type" [options]="kindOptions" [ngModel]="kind()" (ngModelChange)="kind.set($event)" />
      <p class="count" aria-live="polite">
        @if (!loading()) { {{ shown().length }} plugin{{ shown().length > 1 ? 's' : '' }} }
      </p>
    </div>

    @if (error()) {
      <ui-alert tone="danger" title="Catalogue indisponible">{{ error() }}</ui-alert>
    } @else if (loading()) {
      <ui-loader label="Chargement du catalogue" />
    } @else {
      <div class="grid">
        @for (plugin of shown(); track plugin.id) {
          <ui-card appearance="outlined">
            <div uiCardHeader class="head">
              <strong>{{ plugin.name }}</strong>
              <ui-badge tone="primary" pill>v{{ plugin.latestVersion }}</ui-badge>
            </div>
            <p class="vendor">{{ plugin.vendor }} · <code>{{ plugin.id }}</code></p>
            <ui-badge class="kind" [tone]="kinds[plugin.type].tone" appearance="outline">{{ kinds[plugin.type].label }}</ui-badge>
            <p>{{ plugin.summary }}</p>
            <a uiButton variant="outline" size="sm" [routerLink]="['/plugins', plugin.id]">Voir le plugin</a>
          </ui-card>
        } @empty {
          <p class="muted">
            Aucun plugin ne correspond. Vous développez ?
            <a routerLink="/docs">Publiez le vôtre</a>.
          </p>
        }
      </div>
    }
  `,
  styles: `
    .toolbar { display: flex; flex-wrap: wrap; align-items: end; gap: 1rem; margin-block: 1.5rem 1rem; }
    .toolbar ui-text-field { flex: 0 1 28rem; }
    .toolbar ui-select { flex: 0 1 14rem; }
    .kind { display: inline-block; margin-bottom: 0.5rem; }
    .count { margin: 0 0 0.6rem; color: var(--ui-color-text-muted); }
    .grid { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fill, minmax(min(18rem, 100%), 1fr)); }
    .head { display: flex; justify-content: space-between; align-items: center; gap: 0.5rem; }
    .vendor, .muted { color: var(--ui-color-text-muted); }
    .vendor { margin: 0 0 0.5rem; font-size: 0.875rem; }
  `,
})
export class Catalog {
  private readonly catalog = inject(CatalogService);
  private readonly queries = new Subject<string>();

  protected readonly kinds = PLUGIN_KINDS;
  protected readonly kindOptions: UiSelectOption<PluginKind | ''>[] = [
    { value: '', label: 'Tous les types' },
    ...(Object.keys(PLUGIN_KINDS) as PluginKind[]).map((k) => ({ value: k, label: PLUGIN_KINDS[k].label })),
  ];
  protected readonly kind = signal<PluginKind | ''>('');
  protected readonly query = signal('');
  protected readonly plugins = signal<readonly PluginSummary[]>([]);
  protected readonly total = signal(0);
  protected readonly loading = signal(true);
  protected readonly error = signal<string | null>(null);
  protected readonly shown = computed(() => this.plugins().filter((p) => this.kind() === '' || (p.type ?? 'feature') === this.kind()));

  constructor() {
    this.queries
      .pipe(
        startWith(''),
        debounceTime(250),
        distinctUntilChanged(),
        tap(() => this.error.set(null)),
        switchMap((q) =>
          this.catalog.search(q).pipe(
            catchError((e: unknown) => {
              this.error.set(e instanceof HttpErrorResponse ? `Erreur ${e.status}.` : 'Erreur inattendue.');
              return of<CatalogPage>({ items: [], page: 1, total: 0 });
            }),
          ),
        ),
        takeUntilDestroyed(inject(DestroyRef)),
      )
      .subscribe((page) => {
        this.plugins.set(page.items);
        this.total.set(page.total);
        this.loading.set(false);
      });
  }

  protected search(query: string): void {
    this.query.set(query);
    this.queries.next(query);
  }
}
