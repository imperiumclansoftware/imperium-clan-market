import { DatePipe } from '@angular/common';
import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Observable } from 'rxjs';
import {
  UiAlert, UiBadge, UiButton, UiCard, UiCardHeader, UiCell, UiCheckbox, UiDialog, UiDialogFooter, UiSelect, UiSelectOption, UiTab, UiTable,
  UiTableColumn, UiTableEmpty, UiTabs, UiTextField, UiTextarea,
} from 'ic-angular-uikit';
import { AdminPack, AdminPlugin, AdminRelease, AdminService, AdminUser } from '../../core/admin.service';
import { AuthService } from '../../core/auth.service';
import { STATUS_LABELS, SEVERITY_LABELS, Submission, apiError } from '../../core/publisher.service';
import { ScanReportView } from '../account/scan-report';

/** Action demandant un motif (retrait, refus) : le motif est visible par l'éditeur ou les instances. */
interface ReasonRequest {
  readonly title: string;
  readonly hint: string;
  readonly confirm: string;
  readonly run: (reason: string) => Observable<unknown>;
  readonly done: string;
}

/** Administration du market : revue des soumissions, retraits, traductions, comptes. */
@Component({
  selector: 'app-admin',
  imports: [
    DatePipe, FormsModule, UiTabs, UiTab, UiTable, UiCell, UiTableEmpty, UiBadge, UiButton, UiAlert, UiCard, UiCardHeader, UiDialog,
    UiDialogFooter, UiTextField, UiTextarea, UiCheckbox, UiSelect, ScanReportView,
  ],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <header class="head">
      <h1>Administration du market</h1>
      <button uiButton variant="outline" icon="lucide:refresh-cw" (click)="loadAll()">Actualiser</button>
    </header>

    @if (notice(); as n) {
      <ui-alert [tone]="n.tone" dismissible (dismissed)="notice.set(null)">{{ n.text }}</ui-alert>
    }

    <ui-tabs ariaLabel="Administration">
      <ui-tab [label]="'Revue (' + pending().length + ')'" icon="lucide:shield-check">
        <p class="muted">Paquets dont l’analyse des dépendances signale une gravité élevée, critique ou inconnue (ou impossible). Les autres sont publiés automatiquement.</p>
        <ui-table [data]="pending()" [columns]="reviewColumns" caption="Soumissions en attente de revue" dense>
          <ng-template uiCell="createdAt" let-value="value">{{ $any(value) | date: 'short' : '' : 'fr' }}</ng-template>
          <ng-template uiCell="scan" [uiCellOf]="pending()" let-s>
            @if (s.scan) { <ui-badge [tone]="severity[s.scan.maxSeverity].tone" pill>{{ severity[s.scan.maxSeverity].label }}</ui-badge> }
          </ng-template>
          <ng-template uiCell="actions" [uiCellOf]="pending()" let-s>
            <div class="actions">
              <button uiButton size="sm" variant="ghost" icon="lucide:eye" (click)="detail.set(s)">Rapport</button>
              <button uiButton size="sm" icon="lucide:check" (click)="approve(s)">Publier</button>
              <button uiButton size="sm" variant="danger" icon="lucide:ban" (click)="reject(s)">Refuser</button>
            </div>
          </ng-template>
          <ng-template uiTableEmpty><p>Aucune soumission en attente.</p></ng-template>
        </ui-table>
      </ui-tab>

      <ui-tab label="Plugins" icon="lucide:package">
        <ui-table [data]="plugins()" [columns]="pluginColumns" caption="Plugins du market" dense>
          <ng-template uiCell="id" [uiCellOf]="plugins()" let-p>
            <strong>{{ p.name }}</strong> <code class="muted">{{ p.id }}</code>
            @if (p.sourceUrl) { <a class="block" [href]="p.sourceUrl" target="_blank" rel="noopener noreferrer">sources</a> }
          </ng-template>
          <ng-template uiCell="disabled" [uiCellOf]="plugins()" let-p>
            @if (p.disabled) { <ui-badge tone="danger" pill>Retiré</ui-badge> <small class="block muted">{{ p.disabledReason }}</small> }
            @else { <ui-badge tone="success" pill>Disponible</ui-badge> }
          </ng-template>
          <ng-template uiCell="actions" [uiCellOf]="plugins()" let-p>
            <div class="actions">
              <button uiButton size="sm" variant="ghost" icon="lucide:package" (click)="versions.set(p)">Versions</button>
              <button uiButton size="sm" variant="ghost" icon="lucide:user" (click)="ownerOf.set(p); ownerEmail.set(p.owner ?? '')">Propriétaire</button>
              @if (p.disabled) {
                <button uiButton size="sm" variant="outline" icon="lucide:rotate-ccw" (click)="restorePlugin(p)">Remettre</button>
              } @else {
                <button uiButton size="sm" variant="danger" icon="lucide:ban" (click)="disablePlugin(p)">Retirer</button>
              }
            </div>
          </ng-template>
          <ng-template uiTableEmpty><p>Aucun plugin.</p></ng-template>
        </ui-table>
      </ui-tab>

      <ui-tab label="Traductions" icon="lucide:languages">
        <ui-table [data]="packs()" [columns]="packColumns" caption="Paquets de traductions" dense>
          <ng-template uiCell="disabled" [uiCellOf]="packs()" let-p>
            @if (p.disabled) { <ui-badge tone="danger" pill>Retiré</ui-badge> <small class="block muted">{{ p.disabledReason }}</small> }
            @else { <ui-badge tone="success" pill>Diffusé</ui-badge> }
          </ng-template>
          <ng-template uiCell="actions" [uiCellOf]="packs()" let-p>
            @if (p.disabled) {
              <button uiButton size="sm" variant="outline" icon="lucide:rotate-ccw" (click)="restorePack(p)">Remettre</button>
            } @else {
              <button uiButton size="sm" variant="danger" icon="lucide:ban" (click)="disablePack(p)">Retirer</button>
            }
          </ng-template>
          <ng-template uiTableEmpty><p>Aucune traduction partagée.</p></ng-template>
        </ui-table>
      </ui-tab>

      <ui-tab label="Comptes" icon="lucide:users">
        <ui-card appearance="outlined">
          <strong uiCardHeader>Nouveau compte</strong>
          <form class="inline" (ngSubmit)="createUser()">
            <ui-text-field label="Adresse e-mail" name="email" type="email" [(ngModel)]="newEmail" [maxLength]="180" />
            <ui-text-field label="Nom affiché (éditeur)" name="displayName" [(ngModel)]="newName" [maxLength]="80" />
            <ui-checkbox [checked]="newAdmin()" (changed)="newAdmin.set($event)">Administrateur</ui-checkbox>
            <button uiButton type="submit" icon="lucide:user-plus" [disabled]="newEmail().trim() === ''">Créer</button>
          </form>
          @if (password(); as p) {
            <ui-alert tone="warning" [title]="'Mot de passe provisoire de ' + p.email + ' (affiché une seule fois)'">
              <code class="secret">{{ p.password }}</code>
              <span class="muted">À transmettre par un canal sûr ; l’utilisateur le change dans son espace.</span>
            </ui-alert>
          }
        </ui-card>
        <ui-table [data]="users()" [columns]="userColumns" caption="Comptes du market" dense>
          <ng-template uiCell="admin" [uiCellOf]="users()" let-u>
            <ui-checkbox [checked]="u.admin" [disabled]="u.id === auth.me()?.id" (changed)="updateUser(u, { admin: $event })"
                         [attr.aria-label]="'Administrateur : ' + u.email" />
          </ng-template>
          <ng-template uiCell="enabled" [uiCellOf]="users()" let-u>
            <ui-checkbox [checked]="u.enabled" [disabled]="u.id === auth.me()?.id" (changed)="updateUser(u, { enabled: $event })"
                         [attr.aria-label]="'Compte actif : ' + u.email" />
          </ng-template>
          <ng-template uiCell="actions" [uiCellOf]="users()" let-u>
            <button uiButton size="sm" variant="ghost" icon="lucide:key-round" (click)="resetPassword(u)">Nouveau mot de passe</button>
          </ng-template>
        </ui-table>
      </ui-tab>

      <ui-tab label="Historique" icon="lucide:refresh-cw">
        <ui-select label="État" [options]="historyOptions" [ngModel]="historyStatus()" (ngModelChange)="historyStatus.set($event); loadHistory()" />
        <ui-table [data]="history()" [columns]="historyColumns" caption="Soumissions" dense clickableRows (rowClick)="detail.set($event.row)">
          <ng-template uiCell="createdAt" let-value="value">{{ $any(value) | date: 'short' : '' : 'fr' }}</ng-template>
          <ng-template uiCell="status" [uiCellOf]="history()" let-s>
            <ui-badge [tone]="statuses[s.status].tone" pill>{{ statuses[s.status].label }}</ui-badge>
          </ng-template>
          <ng-template uiTableEmpty><p>Aucune soumission.</p></ng-template>
        </ui-table>
      </ui-tab>
    </ui-tabs>

    <ui-dialog [title]="'Rapport : ' + (detail()?.pluginId ?? '') + ' ' + (detail()?.version ?? '')" size="lg" [open]="detail() !== null" (closed)="detail.set(null)">
      @if (detail(); as s) {
        <p>Soumis par <strong>{{ s.submitter }}</strong> ({{ s.channel === 'api' ? 'API' : 'interface' }}) le {{ s.createdAt | date: 'medium' : '' : 'fr' }}.
          {{ s.message }}</p>
        @if (s.sourceUrl) { <p>Sources : <a [href]="s.sourceUrl" target="_blank" rel="noopener noreferrer">{{ s.sourceUrl }}</a></p> }
        @if (s.changelog) { <p class="pre">{{ s.changelog }}</p> }
        @if (s.kind === 'plugin') { <app-scan-report [report]="s.scan" /> }
      }
    </ui-dialog>

    <ui-dialog [title]="'Versions de ' + (versions()?.name ?? '')" size="md" [open]="versions() !== null" (closed)="versions.set(null)">
      @if (versions(); as p) {
        <ul class="versions">
          @for (r of p.releases; track r.version) {
            <li>
              <code>{{ r.version }}</code> <small class="muted">{{ r.publishedAt | date: 'shortDate' : '' : 'fr' }}</small>
              @if (r.disabled) {
                <ui-badge tone="danger" pill>Retirée</ui-badge> <small class="muted">{{ r.disabledReason }}</small>
                <button uiButton size="sm" variant="outline" icon="lucide:rotate-ccw" (click)="restoreRelease(p, r)">Remettre</button>
              } @else {
                <button uiButton size="sm" variant="danger" icon="lucide:ban" (click)="disableRelease(p, r)">Retirer</button>
              }
            </li>
          }
        </ul>
      }
    </ui-dialog>

    <ui-dialog [title]="'Propriétaire de ' + (ownerOf()?.id ?? '')" size="sm" [open]="ownerOf() !== null" (closed)="ownerOf.set(null)">
      <form id="owner-form" (ngSubmit)="saveOwner()">
        <ui-text-field label="Adresse e-mail du compte" name="owner" type="email" [(ngModel)]="ownerEmail"
                       hint="Seul ce compte (et les administrateurs) pourra publier de nouvelles versions. Vide = administrateurs seulement." />
      </form>
      <footer uiDialogFooter>
        <button uiButton variant="ghost" (click)="ownerOf.set(null)">Annuler</button>
        <button uiButton type="submit" form="owner-form" icon="lucide:check">Enregistrer</button>
      </footer>
    </ui-dialog>

    <ui-dialog [title]="reasonRequest()?.title ?? ''" size="sm" [open]="reasonRequest() !== null" (closed)="reasonRequest.set(null)">
      <form id="reason-form" (ngSubmit)="confirmReason()">
        <ui-textarea label="Motif" [hint]="reasonRequest()?.hint ?? ''" [rows]="3" [maxLength]="500" [(value)]="reason" />
      </form>
      <footer uiDialogFooter>
        <button uiButton variant="ghost" (click)="reasonRequest.set(null)">Annuler</button>
        <button uiButton type="submit" form="reason-form" variant="danger" [disabled]="reason().trim() === ''">{{ reasonRequest()?.confirm }}</button>
      </footer>
    </ui-dialog>
  `,
  styles: `
    .head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1rem; }
    .muted { color: var(--ui-color-text-muted); }
    .block { display: block; }
    .actions { display: flex; flex-wrap: wrap; gap: .25rem; }
    ui-card { display: block; margin-block: 1rem; }
    ui-table { display: block; margin-block-start: 1rem; }
    .inline { display: flex; flex-wrap: wrap; gap: 1rem; align-items: end; }
    .inline ui-text-field { flex: 1 1 14rem; }
    .secret { display: block; font-size: 1.1rem; margin-block: .5rem; }
    .versions { list-style: none; padding: 0; display: grid; gap: .5rem; }
    .versions li { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; }
    .pre { white-space: pre-wrap; }
  `,
})
export class Admin {
  protected readonly auth = inject(AuthService);
  private readonly api = inject(AdminService);

  protected readonly statuses = STATUS_LABELS;
  protected readonly severity = SEVERITY_LABELS;
  protected readonly notice = signal<{ tone: 'success' | 'danger'; text: string } | null>(null);
  protected readonly pending = signal<Submission[]>([]);
  protected readonly history = signal<Submission[]>([]);
  protected readonly historyStatus = signal('all');
  protected readonly plugins = signal<AdminPlugin[]>([]);
  protected readonly packs = signal<AdminPack[]>([]);
  protected readonly users = signal<AdminUser[]>([]);
  protected readonly detail = signal<Submission | null>(null);
  protected readonly versions = signal<AdminPlugin | null>(null);
  protected readonly ownerOf = signal<AdminPlugin | null>(null);
  protected readonly ownerEmail = signal('');
  protected readonly reasonRequest = signal<ReasonRequest | null>(null);
  protected readonly reason = signal('');
  protected readonly newEmail = signal('');
  protected readonly newName = signal('');
  protected readonly newAdmin = signal(false);
  protected readonly password = signal<{ email: string; password: string } | null>(null);

  protected readonly historyOptions: UiSelectOption<string>[] = [
    { value: 'all', label: 'Toutes' },
    { value: 'published', label: 'Publiées' },
    { value: 'pending_review', label: 'En revue' },
    { value: 'rejected', label: 'Refusées' },
    { value: 'invalid', label: 'Invalides' },
  ];

  protected readonly reviewColumns: UiTableColumn<Submission>[] = [
    { key: 'createdAt', header: 'Reçue', width: '10rem' },
    { key: 'pluginId', header: 'Plugin', value: (s) => `${s.pluginId ?? '—'} ${s.version ?? ''}` },
    { key: 'submitter', header: 'Éditeur' },
    { key: 'scan', header: 'Gravité' },
    { key: 'message', header: 'Motif de la revue' },
    { key: 'actions', header: 'Actions' },
  ];
  protected readonly historyColumns: UiTableColumn<Submission>[] = [
    { key: 'createdAt', header: 'Reçue', width: '10rem' },
    { key: 'kind', header: 'Type', value: (s) => (s.kind === 'plugin' ? 'Plugin' : 'Traductions') },
    { key: 'pluginId', header: 'Élément', value: (s) => `${s.pluginId ?? s.originalName} ${s.version ?? Object.keys(s.locales).join(', ')}` },
    { key: 'submitter', header: 'Éditeur' },
    { key: 'channel', header: 'Canal', value: (s) => (s.channel === 'api' ? 'API' : 'Interface') },
    { key: 'status', header: 'État' },
    { key: 'message', header: 'Détail' },
  ];
  protected readonly pluginColumns: UiTableColumn<AdminPlugin>[] = [
    { key: 'id', header: 'Plugin' },
    { key: 'latestVersion', header: 'Dernière version' },
    { key: 'owner', header: 'Propriétaire', value: (p) => p.owner ?? 'administrateurs' },
    { key: 'disabled', header: 'État' },
    { key: 'actions', header: 'Actions' },
  ];
  protected readonly packColumns: UiTableColumn<AdminPack>[] = [
    { key: 'domain', header: 'Domaine' },
    { key: 'locale', header: 'Langue' },
    { key: 'version', header: 'Version' },
    { key: 'count', header: 'Chaînes' },
    { key: 'disabled', header: 'État' },
    { key: 'actions', header: 'Actions' },
  ];
  protected readonly userColumns: UiTableColumn<AdminUser>[] = [
    { key: 'email', header: 'E-mail' },
    { key: 'displayName', header: 'Nom affiché' },
    { key: 'admin', header: 'Admin' },
    { key: 'enabled', header: 'Actif' },
    { key: 'lastLoginAt', header: 'Dernière connexion', value: (u) => (u.lastLoginAt ? new Date(u.lastLoginAt).toLocaleString('fr-FR') : 'jamais') },
    { key: 'actions', header: 'Actions' },
  ];

  constructor() {
    this.loadAll();
  }

  protected loadAll(): void {
    this.api.submissions('pending_review').subscribe({ next: (l) => this.pending.set(l), error: (e: unknown) => this.show(e) });
    this.api.plugins().subscribe({ next: (l) => this.plugins.set(l), error: (e: unknown) => this.show(e) });
    this.api.packs().subscribe({ next: (l) => this.packs.set(l), error: (e: unknown) => this.show(e) });
    this.api.users().subscribe({ next: (l) => this.users.set(l), error: (e: unknown) => this.show(e) });
    this.loadHistory();
  }

  protected loadHistory(): void {
    this.api.submissions(this.historyStatus()).subscribe({ next: (l) => this.history.set(l), error: (e: unknown) => this.show(e) });
  }

  protected approve(s: Submission): void {
    this.api.review(s.id, true, '').subscribe({ next: () => this.ok(`${s.pluginId} ${s.version} publié.`), error: (e: unknown) => this.fail(e) });
  }

  protected reject(s: Submission): void {
    this.ask({ title: `Refuser ${s.pluginId} ${s.version}`, hint: 'Visible par l’éditeur.', confirm: 'Refuser', done: 'Soumission refusée.', run: (r) => this.api.review(s.id, false, r) });
  }

  protected disablePlugin(p: AdminPlugin): void {
    this.ask({ title: `Retirer ${p.name}`, hint: 'Affiché aux instances qui l’ont installé.', confirm: 'Retirer', done: `${p.id} retiré.`, run: (r) => this.api.pluginAvailability(p.id, false, r) });
  }

  protected restorePlugin(p: AdminPlugin): void {
    this.api.pluginAvailability(p.id, true, '').subscribe({ next: () => this.ok(`${p.id} remis à disposition.`), error: (e: unknown) => this.fail(e) });
  }

  protected disableRelease(p: AdminPlugin, r: AdminRelease): void {
    this.versions.set(null);
    this.ask({ title: `Retirer ${p.id} ${r.version}`, hint: 'Affiché aux instances qui ont installé cette version.', confirm: 'Retirer', done: `${p.id} ${r.version} retirée.`, run: (reason) => this.api.releaseAvailability(p.id, r.version, false, reason) });
  }

  protected restoreRelease(p: AdminPlugin, r: AdminRelease): void {
    this.versions.set(null);
    this.api.releaseAvailability(p.id, r.version, true, '').subscribe({ next: () => this.ok(`${p.id} ${r.version} remise à disposition.`), error: (e: unknown) => this.fail(e) });
  }

  protected disablePack(p: AdminPack): void {
    this.ask({ title: `Retirer les traductions ${p.domain} / ${p.locale}`, hint: 'Elles ne seront plus proposées aux instances.', confirm: 'Retirer', done: 'Traductions retirées.', run: (r) => this.api.packAvailability(p.domain, p.locale, false, r) });
  }

  protected restorePack(p: AdminPack): void {
    this.api.packAvailability(p.domain, p.locale, true, '').subscribe({ next: () => this.ok('Traductions remises à disposition.'), error: (e: unknown) => this.fail(e) });
  }

  protected saveOwner(): void {
    const plugin = this.ownerOf();
    if (!plugin) return;
    this.api.setOwner(plugin.id, this.ownerEmail().trim()).subscribe({
      next: () => {
        this.ownerOf.set(null);
        this.ok(`Propriétaire de ${plugin.id} enregistré.`);
      },
      error: (e: unknown) => this.fail(e),
    });
  }

  protected createUser(): void {
    this.api.createUser(this.newEmail().trim(), this.newName().trim(), this.newAdmin()).subscribe({
      next: (r) => {
        this.password.set({ email: r.user.email, password: r.password });
        this.newEmail.set('');
        this.newName.set('');
        this.newAdmin.set(false);
        this.ok(`Compte ${r.user.email} créé.`);
      },
      error: (e: unknown) => this.fail(e),
    });
  }

  protected updateUser(user: AdminUser, changes: Partial<Pick<AdminUser, 'admin' | 'enabled'>>): void {
    this.api.updateUser(user.id, changes).subscribe({ next: () => this.ok(`Compte ${user.email} modifié.`), error: (e: unknown) => this.fail(e) });
  }

  protected resetPassword(user: AdminUser): void {
    this.api.resetPassword(user.id).subscribe({
      next: (r) => this.password.set({ email: user.email, password: r.password }),
      error: (e: unknown) => this.fail(e),
    });
  }

  protected confirmReason(): void {
    const request = this.reasonRequest();
    if (!request) return;
    request.run(this.reason().trim()).subscribe({
      next: () => {
        this.reasonRequest.set(null);
        this.ok(request.done);
      },
      error: (e: unknown) => this.fail(e),
    });
  }

  private ask(request: ReasonRequest): void {
    this.reason.set('');
    this.reasonRequest.set(request);
  }

  private ok(text: string): void {
    this.notice.set({ tone: 'success', text });
    this.loadAll();
  }

  private fail(error: unknown): void {
    this.show(error);
    this.loadAll();
  }

  /** Erreur de chargement : affichée sans recharger (évite une boucle si l'API est indisponible). */
  private show(error: unknown): void {
    this.notice.set({ tone: 'danger', text: apiError(error) });
  }
}
