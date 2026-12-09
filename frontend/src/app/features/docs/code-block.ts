import { ChangeDetectionStrategy, Component, DestroyRef, ElementRef, computed, inject, input, signal, viewChild } from '@angular/core';
import { UiButton } from 'ic-angular-uikit';
import { CodeLanguage, guessLanguage, highlight } from './highlight';

const LANGUAGE_LABELS: Record<CodeLanguage, string> = { json: 'JSON', ts: 'TypeScript', php: 'PHP', bash: 'Shell', text: 'Texte' };

/**
 * Bloc de code de la documentation : coloration syntaxique (jetons rendus par interpolation) et bouton « Copier ».
 * Le texte copié est toujours le code source exact, pas le rendu.
 */
@Component({
  selector: 'app-code-block',
  imports: [UiButton],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <figure class="code">
      <figcaption>
        <span class="title">{{ title() }}</span>
        <span class="lang">{{ languageLabel() }}</span>
        <button uiButton type="button" variant="ghost" size="sm" [icon]="copied() ? 'lucide:check' : 'lucide:copy'" (click)="copy()"
                [attr.aria-label]="copied() ? 'Code copié' : 'Copier le code' + (title() ? ' : ' + title() : '')">
          {{ copied() ? 'Copié' : 'Copier' }}
        </button>
      </figcaption>
      <pre #pre tabindex="0" [attr.aria-label]="title() || 'Exemple de code'"><code>@for (token of tokens(); track $index) {@if (token.type === 'plain') {{{ token.text }}} @else {<span [class]="'tok tok-' + token.type">{{ token.text }}</span>}}</code></pre>
      <span class="sr-only" aria-live="polite">{{ status() }}</span>
    </figure>
  `,
  styles: `
    :host { display: block; }
    .code { margin: 1rem 0; }
    figcaption { display: flex; align-items: center; gap: .5rem; min-block-size: 2rem; margin-block-end: .25rem; font-size: .8rem; color: var(--ui-color-text-muted); }
    .title { flex: 1; min-inline-size: 0; overflow-wrap: anywhere; }
    .lang { padding: .05rem .4rem; border: 1px solid var(--ui-color-border); border-radius: var(--ui-radius-sm); font-size: .7rem; text-transform: uppercase; letter-spacing: .05em; }
    pre { margin: 0; padding: 1rem; overflow: auto; border: 1px solid var(--ui-color-border); border-radius: var(--ui-radius-md);
      background: var(--ui-color-surface-sunken); color: var(--ui-color-text); font-variant-ligatures: none; tab-size: 2; }
    pre:focus-visible { outline: 2px solid var(--ui-color-focus-ring); outline-offset: 2px; }
    code { font-family: var(--ui-font-family-mono); font-size: .875em; }
    /* Couleurs « texte » du thème : contrastes prévus pour les surfaces, en clair comme en sombre. */
    .tok-comment { color: var(--ui-color-text-muted); font-style: italic; }
    .tok-string { color: var(--ui-color-success-text); }
    .tok-keyword { color: var(--ui-color-primary-text); font-weight: 600; }
    .tok-number { color: var(--ui-color-warning-text); }
    .tok-property, .tok-variable { color: var(--ui-color-danger-text); }
    .tok-decorator, .tok-function { color: var(--ui-color-warning-text); }
    .tok-tag { color: var(--ui-color-primary-text); }
    .sr-only { position: absolute; inline-size: 1px; block-size: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
  `,
})
export class CodeBlock {
  readonly code = input.required<string>();
  readonly title = input<string | undefined>();
  readonly language = input<CodeLanguage | undefined>();

  private readonly pre = viewChild.required<ElementRef<HTMLPreElement>>('pre');
  private timer: ReturnType<typeof setTimeout> | undefined;
  protected readonly copied = signal(false);
  protected readonly status = signal('');

  protected readonly resolvedLanguage = computed(() => this.language() ?? guessLanguage(this.title(), this.code()));
  protected readonly languageLabel = computed(() => LANGUAGE_LABELS[this.resolvedLanguage()]);
  protected readonly tokens = computed(() => highlight(this.code(), this.resolvedLanguage()));

  constructor() {
    inject(DestroyRef).onDestroy(() => clearTimeout(this.timer));
  }

  protected async copy(): Promise<void> {
    try {
      await navigator.clipboard.writeText(this.code());
      this.copied.set(true);
      this.status.set('Code copié dans le presse-papiers.');
      clearTimeout(this.timer);
      this.timer = setTimeout(() => {
        this.copied.set(false);
        this.status.set('');
      }, 2000);
    } catch {
      // Presse-papiers indisponible (contexte non sécurisé, permission refusée) : sélection pour Ctrl+C.
      const selection = window.getSelection();
      const range = document.createRange();
      range.selectNodeContents(this.pre().nativeElement);
      selection?.removeAllRanges();
      selection?.addRange(range);
      this.status.set('Copie automatique impossible : le code est sélectionné, utilisez Ctrl+C.');
    }
  }
}
