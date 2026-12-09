import { ChangeDetectionStrategy, Component, input } from '@angular/core';
import { UiBadge } from 'ic-angular-uikit';
import { SEVERITY_LABELS, ScanReport } from '../../core/publisher.service';

/** Rapport d'analyse des dépendances (OSV.dev) d'une soumission. Texte uniquement (interpolation Angular). */
@Component({
  selector: 'app-scan-report',
  imports: [UiBadge],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (report(); as r) {
      <p class="summary">
        Gravité maximale : <ui-badge [tone]="severity[r.maxSeverity].tone" pill>{{ severity[r.maxSeverity].label }}</ui-badge>
        · {{ r.packages }} dépendance(s) analysée(s)
        @if (!r.checked) { · <strong>analyse impossible</strong> }
      </p>
      @for (note of r.notes; track $index) {
        <p class="muted">{{ note }}</p>
      }
      @if (r.findings.length > 0) {
        <ul class="findings">
          @for (f of r.findings; track f.id + f.package) {
            <li>
              <ui-badge [tone]="severity[f.severity].tone" pill>{{ severity[f.severity].label }}</ui-badge>
              <code>{{ f.package }}&#64;{{ f.version }}</code> ({{ f.ecosystem }}) —
              <a [href]="'https://osv.dev/vulnerability/' + f.id" target="_blank" rel="noopener noreferrer">{{ f.id }}</a>
              @if (f.summary) { : {{ f.summary }} }
            </li>
          }
        </ul>
      } @else if (r.checked && r.packages > 0) {
        <p class="muted">Aucune vulnérabilité connue.</p>
      }
    } @else {
      <p class="muted">Pas d’analyse (traductions).</p>
    }
  `,
  styles: `
    .summary { display: flex; flex-wrap: wrap; align-items: center; gap: .4rem; margin-block: 0 .5rem; }
    .muted { color: var(--ui-color-text-muted); margin-block: .25rem; }
    .findings { display: grid; gap: .4rem; padding-inline-start: 1.25rem; }
    code { overflow-wrap: anywhere; }
  `,
})
export class ScanReportView {
  readonly report = input<ScanReport | null>(null);
  protected readonly severity = SEVERITY_LABELS;
}
