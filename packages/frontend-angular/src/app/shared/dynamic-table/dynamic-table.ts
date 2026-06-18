import { TranslatePipe } from '@ngx-translate/core';
import { Component, Input, Output, EventEmitter } from '@angular/core';
import { RouterLink } from '@angular/router';
import { SchemaField, FieldType } from '../../core/services/entity.service';
import { VirtualData } from '../../core/services/data.service';
import { FIELD_TYPE_ICONS, fieldLabel } from '../../core/utils/field-type.utils';

@Component({
  selector: 'app-dynamic-table',
  imports: [RouterLink, TranslatePipe],
  templateUrl: './dynamic-table.html',
  styleUrl: './dynamic-table.scss',
})
export class DynamicTable {
  @Input() schema: SchemaField[] = [];
  @Input() records: VirtualData[] = [];
  @Input() loading = false;
  @Input() page = 1;
  @Input() lastPage = 1;
  @Input() emptyCtaLabel = '';
  @Input() emptyCtaLink = '';
  // When false, hide edit/delete actions and the empty-state CTA (read-only roles).
  @Input() canWrite = true;

  @Output() editRecord = new EventEmitter<VirtualData>();
  @Output() deleteRecord = new EventEmitter<VirtualData>();
  @Output() pageChange = new EventEmitter<number>();

  readonly skeletonRows = Array(5);

  get claveField(): SchemaField | undefined {
    return this.schema.find(f => f.type === 'clave');
  }

  get visibleSchema(): SchemaField[] {
    return this.schema.filter(f => f.type !== 'clave');
  }

  fieldLabel(name: string): string {
    return fieldLabel(name);
  }

  fieldTypeIcon(type: FieldType): string {
    return FIELD_TYPE_ICONS[type] ?? '?';
  }

  cellValue(record: VirtualData, field: SchemaField): string {
    const val = record.content[field.name];
    if (val === null || val === undefined) return '—';
    if (field.type === 'boolean') return val ? 'Sí' : 'No';
    if (field.name.endsWith('_ids') && Array.isArray(val)) {
      return val.length === 0 ? '—' : `${val.length} relacionado${val.length !== 1 ? 's' : ''}`;
    }
    return String(val);
  }

  prevPage(): void {
    if (this.page > 1) this.pageChange.emit(this.page - 1);
  }

  nextPage(): void {
    if (this.page < this.lastPage) this.pageChange.emit(this.page + 1);
  }
}
