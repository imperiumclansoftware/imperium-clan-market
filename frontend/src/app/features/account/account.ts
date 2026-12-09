import { DatePipe } from '@angular/common';
import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import {
  UiAlert, UiBadge, UiButton, UiCard, UiCardHeader, UiCell, UiDialog, UiFileUpload, UiSelect, UiSelectOption, UiTab, UiTable,
  UiTableColumn, UiTableEmpty, UiTableRowEvent, UiTabs, UiTextField, UiTextarea,
} from 'ic-angular-uikit';
import { AuthService } from '../../core/auth.service';
import { ApiKey, PublisherService, STATUS_LABELS, SEVERITY_LABELS, Submission, apiError } from '../../core/publisher.service';
import { ScanReportView } from './scan-report';

const ARCHIVES = '.zip,.tar,.tar.gz,.tgz';

/** Espace éditeur : soumettre un plugin ou des traductions, suivre ses soumissions, gérer ses clés API. */
@Component({
  selector: 'app-account',
  imports: [
    DatePipe, FormsModule, RouterLink, UiTabs, UiTab, UiCard, UiCardHeader, UiFileUpload, UiTextField, UiTextarea, UiButton, UiAlert,
    UiBadge, UiTable, UiCell, UiTableEmpty, UiSelect, UiDialog, ScanReportView,
  ],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <h1>Espace éditeur</h1>
    <p class="muted">Connecté : {{ auth.me()?.displayName }} ({{ auth.me()?.email }}).
      Les mêmes opérations sont possibles par l’API avec une clé personnelle (<a routerLink="/docs" fragment="publier-api">documentation</a>).</p>

    @if (notice(); as n) {
      <ui-alert [tone]="n.tone" dismissible (dismissed)="notice.set(null)">{{ n.text }}</ui-alert>
    }

    <ui-tabs ariaLabel="Espace éditeur">
      <ui-tab label="Soumettre" icon="lucide:upload">
        <div class="columns">
          <ui-card appearance="outlined">
            <strong uiCardHeader>Paquet de plugin</strong>
            <form class="form" (ngSubmit)="submitPlugin()">
              <ui-file-upload label="Archive du plugin" [accept]="archives" acceptLabel="zip, tar ou tar.gz" maxFileSize="50MB"
                              [(files)]="pluginFiles" hint="plugin.json à la racine (ou dans un dossier unique). Joignez composer.lock et/ou package-lock.json pour l’analyse CVE." />
              <ui-text-field label="URL des sources" name="sourceUrl" type="url" placeholder="https://github.com/…" [(ngModel)]="sourceUrl"
                             hint="Dépôt public des sources (https), affiché sur la fiche du plugin." />
              <ui-textarea label="Notes de version" name="changelog" [rows]="3" [maxLength]="2000" [(value)]="changelog" />
              <button uiButton type="submit" icon="lucide:upload" [loading]="busy()" [disabled]="pluginFiles().length === 0">Soumettre le plugin</button>
            </form>
          </ui-card>
          <ui-card appearance="outlined">
            <strong uiCardHeader>Traductions</strong>
            <form class="form" (ngSubmit)="submitTranslations()">
              <ui-file-upload label="Fichier(s) de traduction" [accept]="translations" acceptLabel="json, zip, tar ou tar.gz" maxFileSize="10MB"
                              [(files)]="translationFiles" hint="Un fichier i18n/<langue>.json, ou une archive de plusieurs langues d’un même plugin (ou « core »)." />
              <p class="muted">Publiées immédiatement si valides : chaînes connues du plugin, paramètres {{ '{' }}nom{{ '}' }} conservés.</p>
              <button uiButton type="submit" icon="lucide:languages" [loading]="busy()" [disabled]="translationFiles().length === 0">Soumettre les traductions</button>
            </form>
          </ui-card>
        </div>
        @if (last(); as s) {
          <ui-card appearance="outlined" class="result">
            <strong uiCardHeader>Résultat : <ui-badge [tone]="statuses[s.status].tone" pill>{{ statuses[s.status].label }}</ui-badge></strong>
            <p>{{ s.message }}</p>
            @if (s.kind === 'plugin') { <app-scan-report [report]="s.scan" /> }
          </ui-card>
        }
      </ui-tab>

      <ui-tab label="Mes soumissions" icon="lucide:package">
        <ui-table [data]="submissions()" [columns]="submissionColumns" caption="Mes soumissions (la plus récente d’abord)" dense clickableRows
                  (rowClick)="open($event)">
          <ng-template uiCell="createdAt" let-value="value">{{ $any(value) | date: 'short' : '' : 'fr' }}</ng-template>
          <ng-template uiCell="status" [uiCellOf]="submissions()" let-s>
            <ui-badge [tone]="statuses[s.status].tone" pill>{{ statuses[s.status].label }}</ui-badge>
          </ng-template>
          <ng-template uiCell="scan" [uiCellOf]="submissions()" let-s>
            @if (s.scan) { <ui-badge [tone]="severity[s.scan.maxSeverity].tone" appearance="outline">{{ severity[s.scan.maxSeverity].label }}</ui-badge> } @else { — }
          </ng-template>
          <ng-template uiTableEmpty><p>Aucune soumission.</p></ng-template>
        </ui-table>
      </ui-tab>

      <ui-tab label="Clés API" icon="lucide:key-round">
        <ui-card appearance="outlined">
          <strong uiCardHeader>Nouvelle clé personnelle</strong>
          <form class="inline" (ngSubmit)="createKey()">
            <ui-text-field label="Nom" name="keyName" placeholder="Ex. assistant IA, CI GitHub" [(ngModel)]="keyName" [maxLength]="80" />
            <ui-select label="Validité" name="validity" [options]="validityOptions" [(ngModel)]="validity" />
            <button uiButton type="submit" icon="lucide:plus" [disabled]="keyName().trim() === ''">Créer</button>
          </form>
          @if (secret(); as s) {
            <ui-alert tone="warning" title="Copiez cette clé maintenant : elle ne sera plus affichée.">
              <code class="secret">{{ s }}</code>
              <button uiButton size="sm" variant="outline" icon="lucide:copy" (click)="copy(s)">Copier</button>
            </ui-alert>
          }
          <p class="muted">Envoyez-la dans l’en-tête <code>Authorization: Bearer …</code>. Elle donne les mêmes droits que votre compte pour soumettre :
            ne la placez ni dans un dépôt de code ni dans un journal. Dix clés actives au plus.</p>
        </ui-card>
        <ui-table [data]="keys()" [columns]="keyColumns" caption="Mes clés API" dense>
          <ng-template uiCell="prefix" let-value="value"><code>{{ value }}…</code></ng-template>
          <ng-template uiCell="status" [uiCellOf]="keys()" let-k>
            <ui-badge [tone]="k.status === 'active' ? 'success' : 'neutral'" pill>{{ keyStatus(k) }}</ui-badge>
          </ng-template>
          <ng-template uiCell="actions" [uiCellOf]="keys()" let-k>
            @if (k.status === 'active') {
              <button uiButton size="sm" variant="ghost" icon="lucide:ban" (click)="revoke(k)" [attr.aria-label]="'Révoquer la clé ' + k.name">Révoquer</button>
            }
          </ng-template>
          <ng-template uiTableEmpty><p>Aucune clé.</p></ng-template>
        </ui-table>
      </ui-tab>

      <ui-tab label="Mot de passe" icon="lucide:shield-check">
        <ui-card appearance="outlined" class="narrow">
          <form class="form" (ngSubmit)="changePassword()">
            <ui-text-field label="Mot de passe actuel" name="current" type="password" autocomplete="current-password" [(ngModel)]="currentPassword" />
            <ui-text-field label="Nouveau mot de passe" name="password" type="password" autocomplete="new-password" [(ngModel)]="newPassword"
                           hint="12 caractères au moins, robuste et non compromis." />
            <button uiButton type="submit" icon="lucide:shield-check">Changer le mot de passe</button>
          </form>
        </ui-card>
      </ui-tab>
    </ui-tabs>

    <ui-dialog [title]="'Soumission ' + (selected()?.originalName ?? '')" size="lg" [open]="selected() !== null" (closed)="selected.set(null)">
      @if (selected(); as s) {
        <dl class="detail">
          <dt>Reçue</dt><dd>{{ s.createdAt | date: 'medium' : '' : 'fr' }} ({{ s.channel === 'api' ? 'API' : 'interface' }})</dd>
          <dt>Élément</dt><dd><code>{{ s.pluginId ?? '—' }}</code> {{ s.version ?? '' }}</dd>
          <dt>État</dt><dd><ui-badge [tone]="statuses[s.status].tone" pill>{{ statuses[s.status].label }}</ui-badge> {{ s.message }}</dd>
          @if (s.sourceUrl) { <dt>Sources</dt><dd><a [href]="s.sourceUrl" target="_blank" rel="noopener noreferrer">{{ s.sourceUrl }}</a></dd> }
        </dl>
        @if (s.kind === 'plugin') { <h3>Analyse des dépendances</h3><app-scan-report [report]="s.scan" /> }
      }
    </ui-dialog>
  `,
  styles: `
    h1 { margin-block-end: .25rem; }
    .muted { color: var(--ui-color-text-muted); }
    .columns { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(min(26rem, 100%), 1fr)); margin-block: 1rem; }
    ui-card { display: block; }
    .form { display: grid; gap: 1rem; }
    .inline { display: flex; flex-wrap: wrap; gap: 1rem; align-items: end; margin-block-end: 1rem; }
    .inline ui-text-field { flex: 1 1 16rem; }
    .result { margin-block: 1rem; }
    .narrow { max-inline-size: 32rem; margin-block: 1rem; }
    .secret { display: block; overflow-wrap: anywhere; margin-block: .5rem; font-size: 1rem; }
    .detail { display: grid; grid-template-columns: max-content 1fr; gap: .4rem 1rem; }
    .detail dt { color: var(--ui-color-text-muted); }
    .detail dd { margin: 0; overflow-wrap: anywhere; }
    ui-table { display: block; margin-block-start: 1rem; }
  `,
})
export class Account {
  protected readonly auth = inject(AuthService);
  private readonly api = inject(PublisherService);

  protected readonly archives = ARCHIVES;
  protected readonly translations = `.json,${ARCHIVES}`;
  protected readonly statuses = STATUS_LABELS;
  protected readonly severity = SEVERITY_LABELS;

  protected readonly pluginFiles = signal<File[]>([]);
  protected readonly translationFiles = signal<File[]>([]);
  protected readonly sourceUrl = signal('');
  protected readonly changelog = signal('');
  protected readonly busy = signal(false);
  protected readonly last = signal<Submission | null>(null);
  protected readonly notice = signal<{ tone: 'success' | 'danger'; text: string } | null>(null);
  protected readonly submissions = signal<Submission[]>([]);
  protected readonly selected = signal<Submission | null>(null);
  protected readonly keys = signal<ApiKey[]>([]);
  protected readonly keyName = signal('');
  protected readonly validity = signal<string>('90');
  protected readonly secret = signal<string | null>(null);
  protected readonly currentPassword = signal('');
  protected readonly newPassword = signal('');

  protected readonly validityOptions: UiSelectOption<string>[] = [
    { value: '30', label: '30 jours' },
    { value: '90', label: '90 jours' },
    { value: '365', label: '1 an' },
    { value: '', label: 'Sans expiration (déconseillé)' },
  ];

  protected readonly submissionColumns: UiTableColumn<Submission>[] = [
    { key: 'createdAt', header: 'Date', width: '10rem' },
    { key: 'kind', header: 'Type', value: (s) => (s.kind === 'plugin' ? 'Plugin' : 'Traductions') },
    { key: 'pluginId', header: 'Élément', value: (s) => `${s.pluginId ?? s.originalName}${s.version ? ' ' + s.version : ''}${Object.keys(s.locales).length ? ' (' + Object.keys(s.locales).join(', ') + ')' : ''}` },
    { key: 'channel', header: 'Canal', value: (s) => (s.channel === 'api' ? 'API' : 'Interface') },
    { key: 'status', header: 'État' },
    { key: 'scan', header: 'CVE' },
    { key: 'message', header: 'Détail' },
  ];

  protected readonly keyColumns: UiTableColumn<ApiKey>[] = [
    { key: 'name', header: 'Nom' },
    { key: 'prefix', header: 'Clé' },
    { key: 'createdAt', header: 'Créée', value: (k) => fmt(k.createdAt) },
    { key: 'lastUsedAt', header: 'Dernière utilisation', value: (k) => fmt(k.lastUsedAt) },
    { key: 'expiresAt', header: 'Expire', value: (k) => (k.expiresAt ? fmt(k.expiresAt) : 'jamais') },
    { key: 'status', header: 'État' },
    { key: 'actions', header: 'Actions' },
  ];

  constructor() {
    this.loadSubmissions();
    this.loadKeys();
  }

  protected submitPlugin(): void {
    const file = this.pluginFiles()[0];
    if (!file) return;
    this.busy.set(true);
    this.api.submitPlugin(file, this.sourceUrl().trim(), this.changelog()).subscribe({
      next: (s) => this.done(s, () => { this.pluginFiles.set([]); this.changelog.set(''); }),
      error: (e: unknown) => this.failed(e),
    });
  }

  protected submitTranslations(): void {
    const file = this.translationFiles()[0];
    if (!file) return;
    this.busy.set(true);
    this.api.submitTranslations(file).subscribe({
      next: (s) => this.done(s, () => this.translationFiles.set([])),
      error: (e: unknown) => this.failed(e),
    });
  }

  protected open(event: UiTableRowEvent<Submission>): void {
    this.selected.set(event.row);
  }

  protected createKey(): void {
    const days = this.validity() === '' ? null : Number(this.validity());
    this.api.createKey(this.keyName().trim(), days).subscribe({
      next: (k) => {
        this.secret.set(k.secret ?? null);
        this.keyName.set('');
        this.loadKeys();
      },
      error: (e: unknown) => this.notice.set({ tone: 'danger', text: apiError(e) }),
    });
  }

  protected revoke(key: ApiKey): void {
    this.api.revokeKey(key.id).subscribe({
      next: () => {
        this.notice.set({ tone: 'success', text: `Clé « ${key.name} » révoquée.` });
        this.loadKeys();
      },
      error: (e: unknown) => this.notice.set({ tone: 'danger', text: apiError(e) }),
    });
  }

  protected keyStatus(key: ApiKey): string {
    return key.status === 'active' ? 'Active' : key.status === 'expired' ? 'Expirée' : 'Révoquée';
  }

  protected copy(secret: string): void {
    void navigator.clipboard?.writeText(secret).then(() => this.notice.set({ tone: 'success', text: 'Clé copiée.' }));
  }

  protected changePassword(): void {
    this.api.changePassword(this.currentPassword(), this.newPassword()).subscribe({
      next: () => {
        this.currentPassword.set('');
        this.newPassword.set('');
        this.notice.set({ tone: 'success', text: 'Mot de passe modifié.' });
      },
      error: (e: unknown) => this.notice.set({ tone: 'danger', text: apiError(e) }),
    });
  }

  private done(submission: Submission, reset: () => void): void {
    this.busy.set(false);
    this.last.set(submission);
    reset();
    this.loadSubmissions();
  }

  private failed(error: unknown): void {
    this.busy.set(false);
    // 422 d'une soumission invalide : le corps est la soumission elle-même (motif dans « message »).
    const body = (error as { error?: unknown }).error;
    if (typeof body === 'object' && body !== null && 'status' in body && 'kind' in body) {
      this.last.set(body as Submission);
      this.loadSubmissions();
      return;
    }
    this.notice.set({ tone: 'danger', text: apiError(error) });
  }

  private loadSubmissions(): void {
    this.api.submissions().subscribe({ next: (list) => this.submissions.set(list), error: () => this.submissions.set([]) });
  }

  private loadKeys(): void {
    this.api.keys().subscribe({ next: (list) => this.keys.set(list), error: () => this.keys.set([]) });
  }
}

const formatter = new Intl.DateTimeFormat('fr-FR', { dateStyle: 'short', timeStyle: 'short' });

function fmt(value: string | null): string {
  return value ? formatter.format(new Date(value)) : '—';
}
