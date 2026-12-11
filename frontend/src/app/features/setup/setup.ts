import { ChangeDetectionStrategy, Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Router } from '@angular/router';
import { UiAlert, UiButton, UiCard, UiCardHeader, UiTextField } from 'ic-angular-uikit';
import { AuthService } from '../../core/auth.service';

/**
 * Installation : création du premier administrateur, possible tant qu'aucun compte n'existe.
 * Le code d'installation est affiché dans les journaux du conteneur (`docker compose logs`).
 */
@Component({
  selector: 'app-setup',
  imports: [FormsModule, UiCard, UiCardHeader, UiTextField, UiButton, UiAlert],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="wrap">
      <ui-card appearance="outlined" class="card">
        <strong uiCardHeader>Installation du market</strong>
        <p class="muted">Créez le compte du premier administrateur. Le code d’installation est affiché dans les journaux du serveur (docker compose logs).</p>
        <form class="form" (ngSubmit)="submit()">
          <ui-text-field label="Code d’installation" name="code" autocomplete="off" placeholder="XXXX-XXXX-XXXX-XXXX" [(ngModel)]="code" required [maxLength]="64" />
          <ui-text-field label="Adresse e-mail" name="email" type="email" autocomplete="username" [(ngModel)]="email" required [maxLength]="180" />
          <ui-text-field label="Nom affiché" name="displayName" autocomplete="name" [(ngModel)]="displayName" [maxLength]="80" />
          <ui-text-field label="Mot de passe" name="password" type="password" autocomplete="new-password" [(ngModel)]="password" required
                         hint="12 caractères au moins, robuste et non compromis." />
          <ui-text-field label="Confirmation du mot de passe" name="confirm" type="password" autocomplete="new-password" [(ngModel)]="confirm" required
                         [error]="mismatch() ? 'Les mots de passe ne correspondent pas.' : null" />
          @if (error()) {
            <ui-alert tone="danger">{{ error() }}</ui-alert>
          }
          <button uiButton type="submit" icon="lucide:log-in" [loading]="busy()" [disabled]="!ready() || busy()">Créer l’administrateur</button>
        </form>
      </ui-card>
    </div>
  `,
  styles: `
    .wrap { display: grid; place-items: center; padding-block: 3rem; }
    .card { inline-size: min(30rem, 100%); }
    .form { display: grid; gap: 1rem; }
    .muted { color: var(--ui-color-text-muted); font-size: .9rem; margin-block-start: 0; }
  `,
})
export class Setup {
  private readonly auth = inject(AuthService);
  private readonly router = inject(Router);

  protected readonly code = signal('');
  protected readonly email = signal('');
  protected readonly displayName = signal('');
  protected readonly password = signal('');
  protected readonly confirm = signal('');
  protected readonly busy = signal(false);
  protected readonly error = signal<string | null>(null);
  protected readonly mismatch = computed(() => this.confirm() !== '' && this.confirm() !== this.password());
  protected readonly ready = computed(
    () => this.code().trim() !== '' && this.email().trim() !== '' && this.password().length >= 12 && this.confirm() === this.password(),
  );

  protected submit(): void {
    if (!this.ready()) {
      return;
    }
    this.busy.set(true);
    this.error.set(null);
    this.auth.setup({ code: this.code(), email: this.email(), displayName: this.displayName(), password: this.password() }).subscribe({
      next: () => void this.router.navigateByUrl('/admin'),
      error: (e: unknown) => {
        this.busy.set(false);
        this.error.set(message(e));
      },
    });
  }
}

/** Message de l'API ({ error } ou violations de validation), sinon générique. */
function message(e: unknown): string {
  const body = (e as { error?: unknown } | null)?.error;
  if (body && typeof body === 'object') {
    if ('error' in body && typeof body.error === 'string') {
      return body.error;
    }
    if ('violations' in body && Array.isArray(body.violations)) {
      const titles = body.violations.map((v: unknown) => (v && typeof v === 'object' && 'title' in v && typeof v.title === 'string' ? v.title : '')).filter((t: string) => t !== '');
      if (titles.length > 0) {
        return titles.join(' ');
      }
    }
  }
  return 'Erreur inattendue : réessayez.';
}
