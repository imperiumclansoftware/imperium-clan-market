import { DOCUMENT, DestroyRef, inject } from '@angular/core';
import { NavigationEnd, NavigationStart, Router } from '@angular/router';

/** Conteneur qui défile dans la mise en page de l'uikit (`ui-layout`) : la fenêtre, elle, ne défile pas. */
const SCROLLER = '.ui-layout__main';

/**
 * Défilement après navigation, appliqué au conteneur de `ui-layout` (le défilement du routeur Angular ne
 * s'applique qu'à la fenêtre) :
 * - lien avec ancre (`/docs#widgets`) : la section visée est amenée en haut et reçoit le focus ;
 * - nouvelle page : retour en haut ;
 * - « Précédent » / « Suivant » du navigateur : position mémorisée restaurée.
 * À appeler une fois, dans le constructeur du composant racine.
 */
export function manageLayoutScroll(): void {
  const router = inject(Router);
  const document = inject(DOCUMENT);
  const positions = new Map<string, number>();
  let popstate = false;

  const scroller = (): HTMLElement | null => document.querySelector<HTMLElement>(SCROLLER);
  const reducedMotion = (): boolean => document.defaultView?.matchMedia('(prefers-reduced-motion: reduce)').matches ?? true;

  const subscription = router.events.subscribe((event) => {
    if (event instanceof NavigationStart) {
      const el = scroller();
      if (el) positions.set(router.url.split('#')[0], el.scrollTop);
      popstate = event.navigationTrigger === 'popstate';
      return;
    }
    if (!(event instanceof NavigationEnd)) return;

    const url = event.urlAfterRedirects;
    const fragment = router.parseUrl(url).fragment;
    // Attendre le rendu de la page (composant chargé à la demande) avant de défiler.
    requestAnimationFrame(() => requestAnimationFrame(() => {
      const el = scroller();
      if (!el) return;
      const target = fragment ? document.getElementById(fragment) : null;
      if (target) {
        target.scrollIntoView({ block: 'start', behavior: reducedMotion() ? 'auto' : 'smooth' });
        const heading = target.querySelector<HTMLElement>('h1, h2, h3') ?? target;
        if (!heading.hasAttribute('tabindex')) heading.setAttribute('tabindex', '-1');
        heading.focus({ preventScroll: true }); // lecteurs d'écran : annonce de la section atteinte
      } else {
        el.scrollTo({ top: popstate ? (positions.get(url.split('#')[0]) ?? 0) : 0 });
      }
    }));
  });
  inject(DestroyRef).onDestroy(() => subscription.unsubscribe());
}
