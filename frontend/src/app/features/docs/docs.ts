import { NgTemplateOutlet } from '@angular/common';
import { ChangeDetectionStrategy, Component, DOCUMENT, computed, inject } from '@angular/core';
import { rxResource } from '@angular/core/rxjs-interop';
import { RouterLink } from '@angular/router';
import { UiAlert, UiMenu, UiMenuItem } from 'ic-angular-uikit';
import { appBasePath } from '../../core/app-base';
import { CatalogService } from '../../core/catalog.service';
import { CodeBlock } from './code-block';
import { DOC_SECTIONS } from './docs-content';

/** Morceau de texte : `code` et **gras** sont reconnus, le reste est du texte échappé par Angular. */
interface Segment {
  readonly text: string;
  readonly code?: boolean;
  readonly bold?: boolean;
}

function segments(text: string): Segment[] {
  return text
    .split(/(`[^`]+`|\*\*[^*]+\*\*)/)
    .filter((part) => part !== '')
    .map((part) =>
      part.startsWith('`') ? { text: part.slice(1, -1), code: true }
      : part.startsWith('**') ? { text: part.slice(2, -2), bold: true }
      : { text: part },
    );
}

@Component({
  selector: 'app-docs',
  imports: [NgTemplateOutlet, RouterLink, UiMenu, UiMenuItem, UiAlert, CodeBlock],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <ng-template #inline let-text>
      @for (s of parse(text); track $index) {@if (s.code) {<code>{{ s.text }}</code>} @else if (s.bold) {<strong>{{ s.text }}</strong>} @else {{{ s.text }}}}
    </ng-template>

    <div class="docs">
      <nav class="toc" aria-label="Sommaire de la documentation">
        <ui-menu ariaLabel="Sommaire" [landmark]="false">
          @for (section of sections; track section.id) {
            <a uiMenuItem routerLink="/docs" [fragment]="section.id">{{ section.title }}</a>
          }
        </ui-menu>
      </nav>

      <article class="content">
        <h1>Créer un plugin</h1>
        <p class="lead">Tout ce qu’il faut pour développer, tester et publier un plugin pour Imperium Clan Central.</p>

        @for (section of sections; track section.id) {
          <section [id]="section.id">
            <h2>{{ section.title }}</h2>
            @for (block of section.blocks; track $index) {
              @switch (block.kind) {
                @case ('p') {
                  <p><ng-container *ngTemplateOutlet="inline; context: { $implicit: block.text }" /></p>
                }
                @case ('list') {
                  @if (block.ordered) {
                    <ol>@for (item of block.items; track $index) { <li><ng-container *ngTemplateOutlet="inline; context: { $implicit: item }" /></li> }</ol>
                  } @else {
                    <ul>@for (item of block.items; track $index) { <li><ng-container *ngTemplateOutlet="inline; context: { $implicit: item }" /></li> }</ul>
                  }
                }
                @case ('code') {
                  <app-code-block [code]="block.code" [title]="block.title" [language]="block.lang" />
                }
                @case ('table') {
                  <div class="table" tabindex="0" role="region" [attr.aria-label]="section.title">
                    <table>
                      <thead><tr>@for (h of block.head; track $index) { <th scope="col">{{ h }}</th> }</tr></thead>
                      <tbody>
                        @for (row of block.rows; track $index) {
                          <tr>@for (cell of row; track $index) { <td><ng-container *ngTemplateOutlet="inline; context: { $implicit: cell }" /></td> }</tr>
                        }
                      </tbody>
                    </table>
                  </div>
                }
                @case ('note') {
                  <ui-alert [tone]="block.tone ?? 'info'"><ng-container *ngTemplateOutlet="inline; context: { $implicit: block.text }" /></ui-alert>
                }
                @case ('keys') {
                  <app-code-block [code]="instanceConfig()" title="Variables d’environnement de l’instance" language="bash" />
                }
              }
            }
          </section>
        }
      </article>
    </div>
  `,
  styles: `
    .docs { display: grid; gap: 2rem; grid-template-columns: minmax(0, 1fr); }
    @media (width >= 64rem) {
      .docs { grid-template-columns: 16rem minmax(0, 1fr); }
      .toc { position: sticky; top: 1rem; align-self: start; }
    }
    .content { max-width: 56rem; }
    .lead { font-size: 1.125rem; color: var(--ui-color-text-muted); }
    section { scroll-margin-top: 1rem; margin-block: 2.5rem; }
    section h2:focus { outline: none; }
    ul, ol { padding-inline-start: 1.5rem; }
    li { margin-block: 0.35rem; }
    code { font-family: var(--ui-font-family-mono); font-size: 0.875em; }
    p code, li code, td code { padding: 0.05rem 0.3rem; border-radius: var(--ui-radius-sm); background: var(--ui-color-surface-sunken); }
    .table { overflow-x: auto; margin: 1rem 0; }
    table { border-collapse: collapse; width: 100%; }
    th, td { text-align: start; vertical-align: top; padding: 0.5rem 0.75rem; border-bottom: 1px solid var(--ui-color-border); }
    th { color: var(--ui-color-text-muted); font-weight: var(--ui-font-weight-medium); }
  `,
})
export class Docs {
  private readonly catalog = inject(CatalogService);
  private readonly document = inject(DOCUMENT);

  protected readonly sections = DOC_SECTIONS;
  protected readonly parse = segments;
  private readonly keys = rxResource({ stream: () => this.catalog.keys() });

  /** Configuration à copier sur une instance, avec l'adresse et la clé réelles de ce market. */
  protected readonly instanceConfig = computed(() => {
    const url = new URL(appBasePath(this.document), this.document.baseURI).href.replace(/\/$/, '');
    const keys = this.keys.value();
    const trusted = keys && Object.keys(keys).length > 0 ? JSON.stringify(keys) : '{"keyId":"clé publique non configurée sur ce market"}';
    return `ICC_MARKETPLACE_URL=${url}\nICC_PLUGIN_TRUSTED_KEYS='${trusted}'`;
  });
}
