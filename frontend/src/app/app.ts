import { ChangeDetectionStrategy, Component, inject } from '@angular/core';
import { Router, RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { UiAppBar, UiAppBarEnd, UiAppBarStart, UiButton, UiLayout, UiMenu, UiMenuItem, UiSubmenu } from 'ic-angular-uikit';
import { AuthService } from './core/auth.service';
import { manageLayoutScroll } from './core/layout-scroll';

@Component({
  selector: 'app-root',
  imports: [RouterOutlet, RouterLink, RouterLinkActive, UiLayout, UiAppBar, UiAppBarStart, UiAppBarEnd, UiMenu, UiMenuItem, UiSubmenu, UiButton],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <ui-layout contentLabel="Contenu">
      <ui-app-bar>
        <a uiAppBarStart routerLink="/" class="brand">Imperium Clan Market</a>
        <ui-menu orientation="horizontal" ariaLabel="Navigation principale">
          <a uiMenuItem icon="lucide:store" routerLink="/" routerLinkActive #cat="routerLinkActive"
             [routerLinkActiveOptions]="{ exact: true }" [active]="cat.isActive">Catalogue</a>
          <a uiMenuItem icon="lucide:book-open" routerLink="/docs" routerLinkActive #doc="routerLinkActive"
             [active]="doc.isActive">Documentation</a>
          @if (auth.me()) {
            <a uiMenuItem icon="lucide:upload" routerLink="/espace" routerLinkActive #pub="routerLinkActive" [active]="pub.isActive">Publier</a>
          }
          @if (auth.isAdmin()) {
            <a uiMenuItem icon="lucide:settings" routerLink="/admin" routerLinkActive #adm="routerLinkActive" [active]="adm.isActive">Administration</a>
          }
        </ui-menu>
        <div uiAppBarEnd>
          @if (auth.me(); as me) {
            <ui-menu orientation="horizontal" ariaLabel="Mon compte" [landmark]="false">
              <ui-submenu [label]="me.displayName" icon="lucide:user">
                <a uiMenuItem icon="lucide:upload" routerLink="/espace">Espace éditeur</a>
                <button uiMenuItem icon="lucide:log-out" (click)="logout()">Se déconnecter</button>
              </ui-submenu>
            </ui-menu>
          } @else if (auth.loaded()) {
            <a uiButton variant="ghost" size="sm" icon="lucide:log-in" routerLink="/connexion">Connexion éditeur</a>
          }
        </div>
      </ui-app-bar>
      <router-outlet />
    </ui-layout>
  `,
  styles: `
    .brand { color: inherit; text-decoration: none; font-family: var(--ui-font-display, inherit); font-size: 1.25rem; white-space: nowrap; }
  `,
})
export class App {
  protected readonly auth = inject(AuthService);
  private readonly router = inject(Router);

  constructor() {
    manageLayoutScroll();
    void this.auth.load();
  }

  protected logout(): void {
    this.auth.logout().subscribe(() => void this.router.navigate(['/']));
  }
}
