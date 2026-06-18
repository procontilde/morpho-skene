import { inferFieldType, inferSelectOptions } from './field-type-inference';

describe('inferFieldType', () => {
  it('returns string for empty name', () => expect(inferFieldType('')).toBe('string'));
  it('returns string for unknown name', () => expect(inferFieldType('foo')).toBe('string'));

  // email
  it('email → email', () => expect(inferFieldType('email')).toBe('email'));
  it('patient_email → email', () => expect(inferFieldType('patient_email')).toBe('email'));
  it('correo → email', () => expect(inferFieldType('correo')).toBe('email'));

  // boolean
  it('active → boolean', () => expect(inferFieldType('active')).toBe('boolean'));
  it('activo → boolean', () => expect(inferFieldType('activo')).toBe('boolean'));
  it('is_paid → boolean', () => expect(inferFieldType('is_paid')).toBe('boolean'));
  it('has_insurance → boolean', () => expect(inferFieldType('has_insurance')).toBe('boolean'));
  it('es_verificado → boolean', () => expect(inferFieldType('es_verificado')).toBe('boolean'));

  // date
  it('fecha → date', () => expect(inferFieldType('fecha')).toBe('date'));
  it('date → date', () => expect(inferFieldType('date')).toBe('date'));
  it('fecha_nacimiento → date', () => expect(inferFieldType('fecha_nacimiento')).toBe('date'));
  it('birth_date → date', () => expect(inferFieldType('birth_date')).toBe('date'));
  it('created_at → date', () => expect(inferFieldType('created_at')).toBe('date'));
  it('date_inicio → date', () => expect(inferFieldType('date_inicio')).toBe('date'));
  it('fecha_vencimiento → date', () => expect(inferFieldType('fecha_vencimiento')).toBe('date'));

  // decimal
  it('precio → decimal', () => expect(inferFieldType('precio')).toBe('decimal'));
  it('price → decimal', () => expect(inferFieldType('price')).toBe('decimal'));
  it('amount → decimal', () => expect(inferFieldType('amount')).toBe('decimal'));
  it('unit_price → decimal', () => expect(inferFieldType('unit_price')).toBe('decimal'));
  it('total_amount → decimal', () => expect(inferFieldType('total_amount')).toBe('decimal'));

  // integer
  it('stock → integer', () => expect(inferFieldType('stock')).toBe('integer'));
  it('edad → integer', () => expect(inferFieldType('edad')).toBe('integer'));
  it('cantidad → integer', () => expect(inferFieldType('cantidad')).toBe('integer'));
  it('session_count → integer', () => expect(inferFieldType('session_count')).toBe('integer'));
  it('patient_id → integer', () => expect(inferFieldType('patient_id')).toBe('integer'));

  // longtext
  it('description → longtext', () => expect(inferFieldType('description')).toBe('longtext'));
  it('notas → longtext', () => expect(inferFieldType('notas')).toBe('longtext'));
  it('diagnostico → longtext', () => expect(inferFieldType('diagnostico')).toBe('longtext'));
  it('session_notes → longtext', () => expect(inferFieldType('session_notes')).toBe('longtext'));

  // select
  it('status → select', () => expect(inferFieldType('status')).toBe('select'));
  it('estado → select', () => expect(inferFieldType('estado')).toBe('select'));
  it('genero → select', () => expect(inferFieldType('genero')).toBe('select'));
  it('prioridad → select', () => expect(inferFieldType('prioridad')).toBe('select'));
});

describe('inferSelectOptions', () => {
  it('status → active/inactive/pending', () => expect(inferSelectOptions('status')).toEqual(['active', 'inactive', 'pending']));
  it('estado → activo/inactivo/pendiente', () => expect(inferSelectOptions('estado')).toEqual(['activo', 'inactivo', 'pendiente']));
  it('priority → low/medium/high', () => expect(inferSelectOptions('priority')).toEqual(['low', 'medium', 'high']));
  it('unknown → empty array', () => expect(inferSelectOptions('categoria')).toEqual([]));
});
