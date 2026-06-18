import { Component, EventEmitter, Output, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { TranslatePipe } from '@ngx-translate/core';
import {
  EntityService,
  InferredSchema,
  SchemaField,
  SuggestedField,
  VirtualEntity,
} from '../../../core/services/entity.service';

type WizardStep = 'idle' | 'loading' | 'review' | 'creating';

@Component({
  selector: 'app-entity-wizard',
  imports: [FormsModule, TranslatePipe],
  templateUrl: './entity-wizard.html',
  styleUrl: './entity-wizard.scss',
})
export class EntityWizard {
  @Output() entityCreated = new EventEmitter<VirtualEntity>();
  @Output() cancelled = new EventEmitter<void>();
  @Output() openManual = new EventEmitter<void>();

  step = signal<WizardStep>('idle');
  schema = signal<InferredSchema | null>(null);
  error = signal<string | null>(null);
  selected = signal<Set<string>>(new Set());

  description = '';
  entityName = '';

  constructor(private entitySvc: EntityService) {}

  generate(): void {
    if (this.description.trim().length < 10) return;
    this.step.set('loading');
    this.error.set(null);

    this.entitySvc.inferSchema(this.description).subscribe({
      next: res => {
        this.schema.set(res.schema);
        this.entityName = res.schema.display_name;
        this.selected.set(new Set());
        this.step.set('review');
      },
      error: () => {
        this.error.set('wizard.error_ai');
        this.step.set('idle');
      },
    });
  }

  toggle(name: string): void {
    const s = new Set(this.selected());
    s.has(name) ? s.delete(name) : s.add(name);
    this.selected.set(s);
  }

  isSelected(name: string): boolean {
    return this.selected().has(name);
  }

  create(): void {
    const schema = this.schema();
    if (!schema) return;

    const extra: SchemaField[] = (schema.suggestions ?? [])
      .filter((s: SuggestedField) => this.selected().has(s.name))
      .map((s: SuggestedField) => ({ name: s.name, type: s.type, required: false }));

    this.step.set('creating');
    this.entitySvc.create({
      display_name: this.entityName.trim() || schema.display_name,
      slug: schema.slug,
      schema_definition: [...schema.schema_definition, ...extra],
      relationships: (schema.relationships ?? []) as VirtualEntity['relationships'],
    }).subscribe({
      next: created => this.entityCreated.emit(created),
      error: () => {
        this.error.set('wizard.error_create');
        this.step.set('review');
      },
    });
  }

  back(): void {
    this.step.set('idle');
  }

  typeIcon(type: string): string {
    const map: Record<string, string> = {
      string: 'Aa', integer: '123', decimal: '1.5', boolean: '✓',
      date: 'cal', select: 'opt', longtext: '¶', email: '@',
    };
    return map[type] ?? '?';
  }
}
