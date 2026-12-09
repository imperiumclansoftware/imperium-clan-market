import { ChangeDetectionStrategy, Component, inject, input, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Router } from '@angular/router';
import { UiAlert, UiButton, UiCard, UiCardHeader, UiTextField } from 'ic-angular-uikit';
import { AuthService } from '../../core/auth.service';

/** Connexion des éditeurs et administrateurs (comptes créés par un administrateur du market). */
@Component({
  selector: 'app-login',
  imports: [FormsModule, UiCard, UiCardHeader, UiTextField, UiButton, UiAlert],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="wrap">
      <ui-card appearance="outlined" class="card">
        <strong uiCardHeader>Connexion</strong>
        <form class="form" (ngSubmit)="submit()">
          <ui-text-field label="Adresse e-mail" name="email" type="email" autocomplete="username" [(ngModel)]="email" required />
          <ui-text-field label="Mot de passe" name="password" type="password" autocomplete="current-password" [(ngModel)]="password" required />
          @if (error()) {
            <ui-alert tone="danger">{{ error() }}</ui-alert>
          }
          <button uiButton type="submit" icon="lucide:log-in" [loading]="busy()">Se connecter</button>
        </form>
        <p class="muted">Les comptes éditeurs sont créés par l’équipe du market. Le catalogue et la documentation restent publics.</p>
      </ui-card>
    </div>
  `,
  styles: `
    .wrap { display: grid; place-items: center; padding-block: 3rem; }
    .card { inline-size: min(28rem, 100%); }
    .form { display: grid; gap: 1rem; }
    .muted { color: var(--ui-color-text-muted); font-size: .9rem; margin-block-end: 0; }
  `,
})
export class Login {
  private readonly auth = inject(AuthService);
  private readonly router = inject(Router);

  /** Paramètre ?retour= (chemin interne seulement). */
  readonly retour = input<string>();

  protected readonly email = signal('');
  protected readonly password = signal('');
  protected readonly busy = signal(false);
  protected readonly error = signal<string | null>(null);

  protected submit(): void {
    this.busy.set(true);
    this.error.set(null);
    this.auth.login(this.email(), this.password()).subscribe({
      next: (me) => {
        const target = this.retour();
        // Pas de redirection ouverte : chemin interne uniquement.
        const safe = target && target.startsWith('/') && !target.startsWith('//') ? target : me.admin ? '/admin' : '/espace';
        void this.router.navigateByUrl(safe);
      },
      error: () => {
        this.busy.set(false);
        this.password.set('');
        this.error.set('Identifiants invalides.');
      },
    });
  }
}
