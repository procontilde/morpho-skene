import { TranslatePipe } from '@ngx-translate/core';
import {
  Component,
  Input,
  Output,
  EventEmitter,
  OnInit,
  OnChanges,
  SimpleChanges,
} from '@angular/core';
import { ReactiveFormsModule, FormGroup, FormControl, Validators } from '@angular/forms';
import { SchemaField, FieldType } from '../../core/services/entity.service';
import { VirtualData } from '../../core/services/data.service';
import { FIELD_TYPE_LABELS, FIELD_TYPE_ICONS, fieldLabel } from '../../core/utils/field-type.utils';
import { generateClaveOptions } from '../../core/utils/clave.utils';

@Component({
  selector: 'app-dynamic-form',
  imports: [ReactiveFormsModule, TranslatePipe],
  templateUrl: './dynamic-form.html',
  styleUrl: './dynamic-form.scss',
})
export class DynamicForm implements OnInit, OnChanges {
  @Input() schema: SchemaField[] = [];
  @Input() initialData: Record<string, unknown> = {};
  @Input() saving = false;
  @Input() serverErrors: Record<string, string[]> = {};
  // keyed by field name (e.g. 'pacientes_ids') → list of records to pick from
  @Input() relatedRecords: Map<string, VirtualData[]> = new Map();

  @Output() submitted = new EventEmitter<Record<string, unknown>>();
  @Output() cancelled = new EventEmitter<void>();

  form!: FormGroup;

  // selections for _ids fields — managed outside FormGroup
  private relatedSelections = new Map<string, Set<string>>();

  ngOnInit(): void {
    this.buildForm();
    this.initRelatedSelections();
  }

  ngOnChanges(changes: SimpleChanges): void {
    if (changes['schema'] && !changes['schema'].firstChange) {
      this.buildForm();
      this.initRelatedSelections();
    }
    if (changes['initialData'] && !changes['initialData'].firstChange && this.form) {
      this.patchValues();
      this.initRelatedSelections();
    }
  }

  isRelationField(field: SchemaField): boolean {
    return field.name.endsWith('_ids');
  }

  claveOptions(field: SchemaField): string[] {
    const sourceName = field.source ?? this.schema.find(
      f => f.type === 'string' && /nombre|name|apellido/i.test(f.name)
    )?.name ?? this.schema.find(f => f.type === 'string')?.name;
    if (!sourceName) return [];
    const val = this.form?.get(sourceName)?.value ?? '';
    return generateClaveOptions(String(val));
  }

  selectClave(fieldName: string, value: string): void {
    this.form.get(fieldName)?.setValue(value);
  }

  private buildForm(): void {
    const controls: Record<string, FormControl> = {};
    for (const field of this.schema) {
      if (this.isRelationField(field)) continue; // handled separately
      const validators = field.required ? [Validators.required] : [];
      if (field.type === 'email') validators.push(Validators.email);
      const initial = this.initialData[field.name] ?? this.defaultValue(field);
      controls[field.name] = new FormControl(initial, validators);
    }
    this.form = new FormGroup(controls);
  }

  private patchValues(): void {
    for (const field of this.schema) {
      if (this.isRelationField(field)) continue;
      const ctrl = this.form.get(field.name);
      if (ctrl) ctrl.setValue(this.initialData[field.name] ?? this.defaultValue(field));
    }
  }

  private initRelatedSelections(): void {
    this.relatedSelections = new Map();
    for (const field of this.schema) {
      if (!this.isRelationField(field)) continue;
      const ids = (this.initialData[field.name] as string[]) ?? [];
      this.relatedSelections.set(field.name, new Set(ids));
    }
  }

  private defaultValue(field: SchemaField): unknown {
    if (field.type === 'boolean') return false;
    if (field.type === 'integer' || field.type === 'decimal') return null;
    return '';
  }

  relatedRecordsFor(fieldName: string): VirtualData[] {
    return this.relatedRecords.get(fieldName) ?? [];
  }

  isRelationSelected(fieldName: string, id: string): boolean {
    return this.relatedSelections.get(fieldName)?.has(id) ?? false;
  }

  toggleRelation(fieldName: string, id: string): void {
    const set = this.relatedSelections.get(fieldName) ?? new Set<string>();
    if (set.has(id)) {
      set.delete(id);
    } else {
      set.add(id);
    }
    this.relatedSelections.set(fieldName, set);
  }

  selectedRelationIds(fieldName: string): string[] {
    return [...(this.relatedSelections.get(fieldName) ?? [])];
  }

  submit(): void {
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }
    const value: Record<string, unknown> = { ...this.form.value };
    for (const field of this.schema) {
      if (this.isRelationField(field)) {
        value[field.name] = this.selectedRelationIds(field.name);
      }
    }
    this.submitted.emit(value);
  }

  fieldError(name: string): string | null {
    const ctrl = this.form.get(name);
    const es = navigator.language.startsWith('es');
    if (ctrl?.touched && ctrl.errors?.['required']) return es ? 'Requerido' : 'Required';
    if (ctrl?.touched && ctrl.errors?.['email']) return es ? 'Email inválido' : 'Invalid email';
    return this.serverErrors[name]?.[0] ?? null;
  }

  fieldLabel(name: string): string {
    return fieldLabel(name);
  }

  fieldTypeLabel(type: FieldType): string {
    return FIELD_TYPE_LABELS[type] ?? type;
  }

  fieldTypeIcon(type: FieldType): string {
    return FIELD_TYPE_ICONS[type] ?? '?';
  }
}
