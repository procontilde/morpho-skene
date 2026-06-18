import { Component, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Router } from '@angular/router';
import { forkJoin } from 'rxjs';
import { SectorWizardService, EntitySuggestion, SuggestedField } from '../../../core/services/sector-wizard.service';
import { OnboardingService } from '../../../core/services/onboarding.service';
import { EntityService, SchemaField } from '../../../core/services/entity.service';
import { inferFieldType } from '../../../core/utils/field-type-inference';

type WizardStep =
  | 'sector-input'
  | 'entity-picker'
  | 'field-picker'
  | 'relationship-questions'
  | 'summary'
  | 'done';

export const SECTOR_EXAMPLES = [
  'Psicología', 'Fisioterapia', 'Nutrición',
  'Veterinaria', 'Yoga', 'Peluquería',
];

@Component({
  selector: 'app-sector-wizard',
  imports: [FormsModule],
  templateUrl: './sector-wizard.html',
  styleUrl: './sector-wizard.scss',
})
export class SectorWizard {
  step = signal<WizardStep>('sector-input');
  sectorInput = signal('');
  loading = signal(false);
  error = signal<string | null>(null);
  suggestions = signal<EntitySuggestion[]>([]);
  selectedSlugs = signal<Set<string>>(new Set());

  // field-picker state
  selectedFields = signal<Map<string, Set<string>>>(new Map());
  customFields = signal<Map<string, SuggestedField[]>>(new Map());
  customFieldInputs = signal<Record<string, string>>({});

  // relationship-questions state — Map<entity_slug, Map<question_id, boolean>>
  relationshipAnswers = signal<Map<string, Map<string, boolean>>>(new Map());

  // summary/creation state
  creating = signal(false);
  createError = signal<string | null>(null);

  readonly sectorExamples = SECTOR_EXAMPLES;

  constructor(
    private sectorSvc: SectorWizardService,
    private entitySvc: EntityService,
    private onboarding: OnboardingService,
    private router: Router,
  ) {}

  /* ── sector-input ──────────────────────────────────────── */

  pickExample(example: string): void {
    this.sectorInput.set(example);
  }

  loadSuggestions(): void {
    const sector = this.sectorInput().trim();
    if (!sector) return;

    this.loading.set(true);
    this.error.set(null);

    this.sectorSvc.suggestEntities(sector).subscribe({
      next: res => {
        this.suggestions.set(res.entities);
        this.selectedSlugs.set(new Set(res.entities.map(e => e.slug)));
        this.step.set('entity-picker');
        this.loading.set(false);
      },
      error: () => {
        this.error.set('No se pudo cargar las sugerencias. Intenta de nuevo.');
        this.loading.set(false);
      },
    });
  }

  /* ── entity-picker ─────────────────────────────────────── */

  toggleEntity(slug: string): void {
    const next = new Set(this.selectedSlugs());
    if (next.has(slug)) {
      next.delete(slug);
    } else {
      next.add(slug);
    }
    this.selectedSlugs.set(next);
  }

  isSelected(slug: string): boolean {
    return this.selectedSlugs().has(slug);
  }

  selectedCount(): number {
    return this.selectedSlugs().size;
  }

  backToSectorInput(): void {
    this.step.set('sector-input');
    this.error.set(null);
  }

  goToFieldPicker(): void {
    const fields = new Map<string, Set<string>>();
    const customs = new Map<string, SuggestedField[]>();
    const inputs: Record<string, string> = {};

    for (const entity of this.suggestions()) {
      if (!this.isSelected(entity.slug)) continue;
      fields.set(
        entity.slug,
        new Set(entity.suggested_fields.filter(f => f.default_checked).map(f => f.name)),
      );
      customs.set(entity.slug, []);
      inputs[entity.slug] = '';
    }

    this.selectedFields.set(fields);
    this.customFields.set(customs);
    this.customFieldInputs.set(inputs);
    this.step.set('field-picker');
  }

  /* ── field-picker ──────────────────────────────────────── */

  selectedEntities(): EntitySuggestion[] {
    return this.suggestions().filter(e => this.isSelected(e.slug));
  }

  allFieldsForEntity(slug: string): SuggestedField[] {
    const entity = this.suggestions().find(e => e.slug === slug);
    return [
      ...(entity?.suggested_fields ?? []),
      ...(this.customFields().get(slug) ?? []),
    ];
  }

  toggleField(entitySlug: string, fieldName: string): void {
    const next = new Map(this.selectedFields());
    const fields = new Set(next.get(entitySlug) ?? []);
    if (fields.has(fieldName)) {
      fields.delete(fieldName);
    } else {
      fields.add(fieldName);
    }
    next.set(entitySlug, fields);
    this.selectedFields.set(next);
  }

  isFieldSelected(entitySlug: string, fieldName: string): boolean {
    return this.selectedFields().get(entitySlug)?.has(fieldName) ?? false;
  }

  getCustomFieldInput(slug: string): string {
    return this.customFieldInputs()[slug] ?? '';
  }

  setCustomFieldInput(slug: string, value: string): void {
    this.customFieldInputs.update(r => ({ ...r, [slug]: value }));
  }

  addCustomField(entitySlug: string): void {
    const label = this.getCustomFieldInput(entitySlug).trim();
    if (!label) return;

    const name = label.toLowerCase().replace(/\s+/g, '_');
    const type = inferFieldType(name);

    const customs = new Map(this.customFields());
    const list = [...(customs.get(entitySlug) ?? [])];
    list.push({ name, label, type, required: false, default_checked: true });
    customs.set(entitySlug, list);
    this.customFields.set(customs);

    const fields = new Map(this.selectedFields());
    const set = new Set(fields.get(entitySlug) ?? []);
    set.add(name);
    fields.set(entitySlug, set);
    this.selectedFields.set(fields);

    this.customFieldInputs.update(r => ({ ...r, [entitySlug]: '' }));
  }

  backToEntityPicker(): void {
    this.step.set('entity-picker');
  }

  finishFieldPicker(): void {
    const answers = new Map<string, Map<string, boolean>>();
    for (const entity of this.selectedEntities()) {
      answers.set(entity.slug, new Map());
    }
    this.relationshipAnswers.set(answers);

    this.step.set(
      this.entitiesWithQuestions().length > 0 ? 'relationship-questions' : 'summary',
    );
  }

  /* ── relationship-questions ────────────────────────────── */

  entitiesWithQuestions(): EntitySuggestion[] {
    return this.selectedEntities().filter(e => e.relationship_questions.length > 0);
  }

  setRelationshipAnswer(entitySlug: string, questionId: string, answer: boolean): void {
    const next = new Map(this.relationshipAnswers());
    const entityAnswers = new Map(next.get(entitySlug) ?? []);
    entityAnswers.set(questionId, answer);
    next.set(entitySlug, entityAnswers);
    this.relationshipAnswers.set(next);
  }

  getRelationshipAnswer(entitySlug: string, questionId: string): boolean | null {
    return this.relationshipAnswers().get(entitySlug)?.get(questionId) ?? null;
  }

  backFromRelationshipQuestions(): void {
    this.step.set('field-picker');
  }

  goToSummary(): void {
    this.step.set('summary');
  }

  /* ── summary ───────────────────────────────────────────── */

  selectedFieldLabels(entitySlug: string): string[] {
    const all = this.allFieldsForEntity(entitySlug);
    const selected = this.selectedFields().get(entitySlug) ?? new Set();
    return all.filter(f => selected.has(f.name)).map(f => f.label);
  }

  backFromSummary(): void {
    this.step.set(
      this.entitiesWithQuestions().length > 0 ? 'relationship-questions' : 'field-picker',
    );
  }

  createAll(): void {
    this.creating.set(true);
    this.createError.set(null);

    const creates = this.selectedEntities().map(entity =>
      this.entitySvc.create({
        display_name: entity.display_name,
        slug: entity.slug,
        schema_definition: this.buildSchemaForEntity(entity.slug),
      }),
    );

    forkJoin(creates).subscribe({
      next: () => {
        this.onboarding.dismiss();
        this.creating.set(false);
        this.step.set('done');
      },
      error: () => {
        this.creating.set(false);
        this.createError.set('Error al crear las secciones. Intenta de nuevo.');
      },
    });
  }

  /* ── done ──────────────────────────────────────────────── */

  goToEntities(): void {
    this.router.navigate(['/dashboard/entities']);
  }

  goAdvanced(): void {
    this.router.navigate(['/dashboard/entities/new']);
  }

  /* ── shared ────────────────────────────────────────────── */

  skip(): void {
    this.onboarding.dismiss();
    this.router.navigate(['/dashboard/entities']);
  }

  private buildSchemaForEntity(entitySlug: string): SchemaField[] {
    const allFields = this.allFieldsForEntity(entitySlug);
    const selected = this.selectedFields().get(entitySlug) ?? new Set();
    return allFields
      .filter(f => selected.has(f.name))
      .map(f => ({
        name: f.name,
        type: f.type,
        required: f.required,
        ...(f.type === 'select' ? { options: [] } : {}),
      }));
  }
}
