import { TranslatePipe } from '@ngx-translate/core';
import { Component, OnInit, signal, computed } from '@angular/core';
import { FormsModule } from '@angular/forms';

import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import {
  EntityService,
  SchemaField,
  FIELD_TYPES,
  InferredSchema,
} from '../../../core/services/entity.service';
import { inferFieldType, inferSelectOptions } from '../../../core/utils/field-type-inference';
import { FIELD_TYPE_LABELS } from '../../../core/utils/field-type.utils';

interface EditableField extends SchemaField {
  optionsRaw: string;
  typeAutoSuggested: boolean;
}

function emptyField(): EditableField {
  return { name: '', type: 'string', required: false, options: [], optionsRaw: '', typeAutoSuggested: false };
}

function slugifyFieldName(raw: string): string {
  return raw
    .normalize('NFD').replace(/[̀-ͯ]/g, '')
    .toLowerCase()
    .replace(/\s+/g, '_')
    .replace(/[^a-z0-9_]/g, '')
    .replace(/^[^a-z]+/, '');
}

@Component({
  selector: 'app-entity-form',
  imports: [FormsModule, RouterLink, TranslatePipe],
  templateUrl: './entity-form.html',
  styleUrl: './entity-form.scss',
})
export class EntityForm implements OnInit {
  readonly fieldTypes = FIELD_TYPES;
  readonly fieldTypeLabels = FIELD_TYPE_LABELS;

  isEdit = false;
  editSlug = '';

  displayName = signal('');
  slug = signal('');
  fields = signal<EditableField[]>([emptyField()]);

  saving = signal(false);
  serverErrors = signal<Record<string, string[]>>({});

  aiDescription = signal('');
  aiLoading = signal(false);
  aiError = signal<string | null>(null);
  aiPreview = signal<InferredSchema | null>(null);

  readonly previewFields = computed(() => this.fields());

  constructor(
    private svc: EntityService,
    private route: ActivatedRoute,
    private router: Router,
  ) {}

  ngOnInit(): void {
    const slug = this.route.snapshot.paramMap.get('slug');
    if (slug) {
      this.isEdit = true;
      this.editSlug = slug;
      this.svc.get(slug).subscribe({
        next: entity => {
          this.displayName.set(entity.display_name);
          this.slug.set(entity.slug);
          this.fields.set(
            entity.schema_definition.map(f => ({
              ...f,
              options: f.options ?? [],
              optionsRaw: (f.options ?? []).join(', '),
              typeAutoSuggested: false,
            })),
          );
        },
      });
    }
  }

  addField(): void {
    this.fields.update(f => [...f, emptyField()]);
  }

  removeField(i: number): void {
    this.fields.update(f => f.filter((_, idx) => idx !== i));
  }

  moveUp(i: number): void {
    if (i === 0) return;
    this.fields.update(f => {
      const arr = [...f];
      [arr[i - 1], arr[i]] = [arr[i], arr[i - 1]];
      return arr;
    });
  }

  moveDown(i: number): void {
    this.fields.update(f => {
      if (i >= f.length - 1) return f;
      const arr = [...f];
      [arr[i], arr[i + 1]] = [arr[i + 1], arr[i]];
      return arr;
    });
  }

  onOptionsChange(i: number, raw: string): void {
    this.fields.update(f => {
      const arr = [...f];
      arr[i] = {
        ...arr[i],
        optionsRaw: raw,
        options: raw.split(',').map(s => s.trim()).filter(Boolean),
      };
      return arr;
    });
  }

  onFieldChange(i: number, key: keyof EditableField, value: unknown): void {
    this.fields.update(f => {
      const arr = [...f];

      if (key === 'name') {
        const name = slugifyFieldName(value as string);
        const suggested = inferFieldType(name);
        const isNew = suggested !== 'string' || name === '';
        const opts = suggested === 'select' ? inferSelectOptions(name) : arr[i].options ?? [];
        const optionsRaw = opts.join(', ');
        arr[i] = {
          ...arr[i],
          name,
          type: isNew ? suggested : arr[i].type,
          options: isNew ? opts : arr[i].options,
          optionsRaw: isNew ? optionsRaw : arr[i].optionsRaw,
          typeAutoSuggested: isNew && name !== '',
        };
      } else if (key === 'type') {
        arr[i] = { ...arr[i], type: value as EditableField['type'], typeAutoSuggested: false };
      } else {
        arr[i] = { ...arr[i], [key]: value };
      }

      return arr;
    });
  }

  save(): void {
    this.saving.set(true);
    this.serverErrors.set({});

    const payload = {
      display_name: this.displayName(),
      slug: this.slug(),
      schema_definition: this.fields().map(({ name, type, required, options }) => ({
        name,
        type,
        required,
        ...(type === 'select' ? { options } : {}),
      })),
    };

    const req$ = this.isEdit
      ? this.svc.update(this.editSlug, payload)
      : this.svc.create(payload);

    req$.subscribe({
      next: () => this.router.navigate(['/dashboard/entities']),
      error: err => {
        this.saving.set(false);
        if (err.status === 422) this.serverErrors.set(err.error.errors ?? {});
      },
    });
  }

  inferWithAI(): void {
    const desc = this.aiDescription().trim();
    if (!desc) return;

    this.aiLoading.set(true);
    this.aiError.set(null);
    this.aiPreview.set(null);

    this.svc.inferSchema(desc).subscribe({
      next: res => {
        this.aiPreview.set(res.schema);
        this.aiLoading.set(false);
      },
      error: () => {
        this.aiError.set('AI inference failed. Check ANTHROPIC_API_KEY.');
        this.aiLoading.set(false);
      },
    });
  }

  applyAISchema(): void {
    const schema = this.aiPreview();
    if (!schema) return;

    this.displayName.set(schema.display_name);
    this.slug.set(schema.slug);
    this.fields.set(
      schema.schema_definition.map(f => ({
        ...f,
        options: f.options ?? [],
        optionsRaw: (f.options ?? []).join(', '),
        typeAutoSuggested: false,
      })),
    );
    this.aiPreview.set(null);
    this.aiDescription.set('');
  }
}
