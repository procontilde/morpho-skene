import { ComponentFixture, TestBed } from '@angular/core/testing';
import { provideTranslateService } from '@ngx-translate/core';
import { DynamicForm } from './dynamic-form';
import { SchemaField } from '../../core/services/entity.service';
import { VirtualData } from '../../core/services/data.service';

const makeVirtualData = (id: string): VirtualData => ({
  id, workspace_id: 'c1', entity_slug: 'test', content: {}, created_at: '', updated_at: '',
});

const schema: SchemaField[] = [
  { name: 'full_name', type: 'string', required: true },
  { name: 'email',     type: 'email',   required: true },
  { name: 'age',       type: 'integer', required: false },
  { name: 'active',    type: 'boolean', required: false },
];

describe('DynamicForm', () => {
  let fixture: ComponentFixture<DynamicForm>;
  let component: DynamicForm;

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [DynamicForm],
      providers: [provideTranslateService({ fallbackLang: 'en' })],
    }).compileComponents();

    fixture = TestBed.createComponent(DynamicForm);
    component = fixture.componentInstance;
    component.schema = schema;
    fixture.detectChanges();
  });

  it('builds FormGroup with one control per schema field', () => {
    expect(Object.keys(component.form.controls)).toEqual(['full_name', 'email', 'age', 'active']);
  });

  it('required fields have Validators.required', () => {
    const ctrl = component.form.get('full_name')!;
    ctrl.setValue('');
    expect(ctrl.hasError('required')).toBe(true);
  });

  it('email fields have Validators.email', () => {
    const ctrl = component.form.get('email')!;
    ctrl.setValue('not-an-email');
    expect(ctrl.hasError('email')).toBe(true);
  });

  it('boolean fields default to false', () => {
    expect(component.form.get('active')!.value).toBe(false);
  });

  it('integer fields default to null', () => {
    expect(component.form.get('age')!.value).toBeNull();
  });

  it('submit emits form value when valid', () => {
    const emitted: Record<string, unknown>[] = [];
    component.submitted.subscribe(v => emitted.push(v));

    component.form.setValue({ full_name: 'Ana', email: 'ana@test.com', age: 30, active: true });
    component.submit();

    expect(emitted).toHaveLength(1);
    expect(emitted[0]).toMatchObject({ full_name: 'Ana', email: 'ana@test.com' });
  });

  it('submit does not emit when form is invalid', () => {
    const emitted: unknown[] = [];
    component.submitted.subscribe(v => emitted.push(v));

    component.submit();

    expect(emitted).toHaveLength(0);
    expect(component.form.get('full_name')!.touched).toBe(true);
  });

  it('fieldError returns Required for untouched then touched required control', () => {
    expect(component.fieldError('full_name')).toBeNull();

    component.form.get('full_name')!.markAsTouched();
    expect(component.fieldError('full_name')).toBe('Required');
  });

  it('fieldError returns Invalid email for invalid email', () => {
    const ctrl = component.form.get('email')!;
    ctrl.setValue('bad');
    ctrl.markAsTouched();
    expect(component.fieldError('email')).toBe('Invalid email');
  });

  it('fieldError returns server error when present', () => {
    component.serverErrors = { 'full_name': ['Too long'] };
    expect(component.fieldError('full_name')).toBe('Too long');
  });

  it('rebuilds form when schema input changes', () => {
    const newSchema: SchemaField[] = [{ name: 'title', type: 'string', required: false }];
    component.schema = newSchema;
    component.ngOnChanges({
      schema: { currentValue: newSchema, previousValue: schema, firstChange: false, isFirstChange: () => false },
    });
    expect(Object.keys(component.form.controls)).toEqual(['title']);
  });

  /* ── _ids relation fields ────────────────────────────────── */

  it('isRelationField returns true for _ids field', () => {
    const rel: SchemaField = { name: 'sesiones_ids', type: 'string', required: false };
    expect(component.isRelationField(rel)).toBe(true);
  });

  it('isRelationField returns false for normal field', () => {
    expect(component.isRelationField(schema[0])).toBe(false);
  });

  it('_ids field is excluded from FormGroup', () => {
    const schemaWithRel: SchemaField[] = [
      ...schema,
      { name: 'sesiones_ids', type: 'string', required: false },
    ];
    component.schema = schemaWithRel;
    component.ngOnChanges({
      schema: { currentValue: schemaWithRel, previousValue: schema, firstChange: false, isFirstChange: () => false },
    });
    expect(component.form.get('sesiones_ids')).toBeNull();
  });

  it('isRelationSelected returns false by default', () => {
    expect(component.isRelationSelected('sesiones_ids', '1')).toBe(false);
  });

  it('toggleRelation selects an ID', () => {
    component.toggleRelation('sesiones_ids', '5');
    expect(component.isRelationSelected('sesiones_ids', '5')).toBe(true);
  });

  it('toggleRelation deselects an already-selected ID', () => {
    component.toggleRelation('sesiones_ids', '5');
    component.toggleRelation('sesiones_ids', '5');
    expect(component.isRelationSelected('sesiones_ids', '5')).toBe(false);
  });

  it('selectedRelationIds returns selected IDs as array', () => {
    component.toggleRelation('sesiones_ids', '3');
    component.toggleRelation('sesiones_ids', '7');
    expect(component.selectedRelationIds('sesiones_ids')).toEqual(expect.arrayContaining(['3', '7']));
    expect(component.selectedRelationIds('sesiones_ids')).toHaveLength(2);
  });

  it('submit includes _ids selections in emitted value', () => {
    const schemaWithRel: SchemaField[] = [
      { name: 'full_name', type: 'string', required: false },
      { name: 'sesiones_ids', type: 'string', required: false },
    ];
    component.schema = schemaWithRel;
    component.ngOnChanges({
      schema: { currentValue: schemaWithRel, previousValue: schema, firstChange: false, isFirstChange: () => false },
    });
    component.toggleRelation('sesiones_ids', '2');
    component.toggleRelation('sesiones_ids', '4');

    const emitted: Record<string, unknown>[] = [];
    component.submitted.subscribe(v => emitted.push(v));
    component.form.setValue({ full_name: 'Ana' });
    component.submit();

    expect(emitted).toHaveLength(1);
    expect(emitted[0]['sesiones_ids']).toEqual(expect.arrayContaining(['2', '4']));
  });

  it('initialData pre-populates relation selections', () => {
    const schemaWithRel: SchemaField[] = [
      { name: 'sesiones_ids', type: 'string', required: false },
    ];
    component.schema = schemaWithRel;
    component.initialData = { sesiones_ids: ['10', '20'] };
    component.ngOnChanges({
      schema: { currentValue: schemaWithRel, previousValue: schema, firstChange: false, isFirstChange: () => false },
      initialData: { currentValue: { sesiones_ids: ['10', '20'] }, previousValue: {}, firstChange: false, isFirstChange: () => false },
    });
    expect(component.isRelationSelected('sesiones_ids', '10')).toBe(true);
    expect(component.isRelationSelected('sesiones_ids', '20')).toBe(true);
    expect(component.isRelationSelected('sesiones_ids', '99')).toBe(false);
  });

  it('relatedRecordsFor returns empty array when no records provided', () => {
    expect(component.relatedRecordsFor('sesiones_ids')).toEqual([]);
  });

  it('relatedRecordsFor returns provided records', () => {
    const records = [makeVirtualData('1'), makeVirtualData('2')];
    component.relatedRecords = new Map([['sesiones_ids', records]]);
    expect(component.relatedRecordsFor('sesiones_ids')).toEqual(records);
  });

  it('patches values when initialData changes', () => {
    component.initialData = { full_name: 'Patched' };
    component.ngOnChanges({
      initialData: {
        currentValue: { full_name: 'Patched' },
        previousValue: {},
        firstChange: false,
        isFirstChange: () => false,
      },
    });
    expect(component.form.get('full_name')!.value).toBe('Patched');
  });
});
