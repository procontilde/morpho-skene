import { ComponentFixture, TestBed } from '@angular/core/testing';
import { provideTranslateService } from '@ngx-translate/core';
import { DynamicTable } from './dynamic-table';
import { SchemaField } from '../../core/services/entity.service';
import { VirtualData } from '../../core/services/data.service';

const schema: SchemaField[] = [
  { name: 'name',    type: 'string',  required: true },
  { name: 'active',  type: 'boolean', required: false },
  { name: 'score',   type: 'integer', required: false },
];

const makeRecord = (content: Record<string, unknown>): VirtualData => ({
  id: '1',
  workspace_id: 'clinic-1',
  entity_slug: 'test',
  content,
  created_at: '',
  updated_at: '',
});

describe('DynamicTable', () => {
  let fixture: ComponentFixture<DynamicTable>;
  let component: DynamicTable;

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [DynamicTable],
      providers: [provideTranslateService({ fallbackLang: 'en' })],
    }).compileComponents();

    fixture = TestBed.createComponent(DynamicTable);
    component = fixture.componentInstance;
    component.schema = schema;
    fixture.detectChanges();
  });

  describe('cellValue', () => {
    it('returns em dash for null', () => {
      expect(component.cellValue(makeRecord({ name: null }), schema[0])).toBe('—');
    });

    it('returns em dash for undefined', () => {
      expect(component.cellValue(makeRecord({}), schema[0])).toBe('—');
    });

    it('returns Sí for boolean true', () => {
      expect(component.cellValue(makeRecord({ active: true }), schema[1])).toBe('Sí');
    });

    it('returns No for boolean false', () => {
      expect(component.cellValue(makeRecord({ active: false }), schema[1])).toBe('No');
    });

    it('returns string representation for numbers', () => {
      expect(component.cellValue(makeRecord({ score: 42 }), schema[2])).toBe('42');
    });

    it('returns string value as-is', () => {
      expect(component.cellValue(makeRecord({ name: 'Ana' }), schema[0])).toBe('Ana');
    });

    it('returns em dash for empty _ids array', () => {
      const relField: SchemaField = { name: 'sesiones_ids', type: 'string', required: false };
      expect(component.cellValue(makeRecord({ sesiones_ids: [] }), relField)).toBe('—');
    });

    it('returns "N relacionados" for non-empty _ids array', () => {
      const relField: SchemaField = { name: 'sesiones_ids', type: 'string', required: false };
      expect(component.cellValue(makeRecord({ sesiones_ids: [1, 2, 3] }), relField)).toBe('3 relacionados');
    });

    it('returns singular "1 relacionado" for one-element _ids array', () => {
      const relField: SchemaField = { name: 'sesiones_ids', type: 'string', required: false };
      expect(component.cellValue(makeRecord({ sesiones_ids: [7] }), relField)).toBe('1 relacionado');
    });
  });

  describe('pagination', () => {
    it('prevPage emits page - 1 when page > 1', () => {
      component.page = 3;
      component.lastPage = 5;
      const emitted: number[] = [];
      component.pageChange.subscribe(p => emitted.push(p));

      component.prevPage();

      expect(emitted).toEqual([2]);
    });

    it('prevPage does not emit when page is 1', () => {
      component.page = 1;
      const emitted: number[] = [];
      component.pageChange.subscribe(p => emitted.push(p));

      component.prevPage();

      expect(emitted).toHaveLength(0);
    });

    it('nextPage emits page + 1 when page < lastPage', () => {
      component.page = 2;
      component.lastPage = 5;
      const emitted: number[] = [];
      component.pageChange.subscribe(p => emitted.push(p));

      component.nextPage();

      expect(emitted).toEqual([3]);
    });

    it('nextPage does not emit when page equals lastPage', () => {
      component.page = 5;
      component.lastPage = 5;
      const emitted: number[] = [];
      component.pageChange.subscribe(p => emitted.push(p));

      component.nextPage();

      expect(emitted).toHaveLength(0);
    });
  });
});
