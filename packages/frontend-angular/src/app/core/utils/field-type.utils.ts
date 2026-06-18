import { FieldType } from '../services/entity.service';

export const FIELD_TYPE_LABELS: Record<FieldType, string> = {
  string: 'Texto',
  integer: 'Número',
  decimal: 'Decimal',
  boolean: 'Sí/No',
  date: 'Fecha',
  select: 'Lista',
  longtext: 'Texto largo',
  email: 'Email',
  clave: 'Clave',
};

export const FIELD_TYPE_ICONS: Record<FieldType, string> = {
  string: 'Aa',
  integer: '123',
  decimal: '1.0',
  boolean: '☑',
  date: '▦',
  select: '▾',
  longtext: '¶',
  email: '@',
  clave: '🔑',
};

export function fieldLabel(name: string): string {
  return name.split('_').map(w => w.charAt(0).toUpperCase() + w.slice(1)).join(' ');
}
