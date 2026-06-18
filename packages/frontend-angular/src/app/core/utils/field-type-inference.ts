import { FieldType } from '../services/entity.service';

const BOOLEANS = new Set([
  'activo', 'active', 'enabled', 'disabled', 'published', 'publicado',
  'verificado', 'verified', 'archived', 'archivado', 'visible', 'featured',
  'destacado', 'completado', 'completed', 'pagado', 'paid',
]);

const DATE_KEYWORDS = [
  'nacimiento', 'birth', 'expiry', 'expiration', 'expiracion', 'vencimiento',
  'inicio', 'start', 'fin', 'end', 'cierre', 'apertura', 'opening', 'entrega', 'delivery',
];

const DECIMALS = new Set([
  'precio', 'price', 'cost', 'costo', 'amount', 'total', 'subtotal',
  'descuento', 'discount', 'salario', 'salary', 'wage', 'importe', 'monto',
  'tarifa', 'rate', 'fee', 'balance', 'saldo',
]);

const INTEGERS = new Set([
  'stock', 'cantidad', 'age', 'count', 'qty', 'quantity', 'numero', 'number',
  'edad', 'orden', 'order', 'posicion', 'position', 'capacidad', 'capacity',
  'duracion', 'duration', 'peso', 'weight', 'altura', 'height', 'score', 'puntos',
]);

const LONGTEXTS = new Set([
  'description', 'descripcion', 'notes', 'notas', 'bio', 'comment', 'comentario',
  'observaciones', 'observations', 'resumen', 'summary', 'details', 'detalles',
  'content', 'contenido', 'body', 'cuerpo', 'diagnostico', 'diagnosis', 'anamnesis',
]);

const SELECTS = new Set([
  'status', 'estado', 'tipo', 'type', 'genero', 'gender', 'sexo', 'sex',
  'categoria', 'category', 'rol', 'role', 'prioridad', 'priority', 'nivel',
  'level', 'modalidad', 'modality', 'pais', 'country', 'moneda', 'currency',
]);

const SELECT_DEFAULTS: Record<string, string[]> = {
  status:    ['active', 'inactive', 'pending'],
  estado:    ['activo', 'inactivo', 'pendiente'],
  gender:    ['male', 'female', 'other'],
  genero:    ['masculino', 'femenino', 'otro'],
  sexo:      ['masculino', 'femenino', 'otro'],
  priority:  ['low', 'medium', 'high'],
  prioridad: ['baja', 'media', 'alta'],
  nivel:     ['bajo', 'medio', 'alto'],
  level:     ['low', 'medium', 'high'],
  role:      ['admin', 'user', 'guest'],
  rol:       ['admin', 'usuario', 'invitado'],
  currency:  ['USD', 'EUR', 'MXN'],
  moneda:    ['MXN', 'USD', 'EUR'],
};

export function inferFieldType(name: string): FieldType {
  const n = name.toLowerCase().trim().replace(/\s+/g, '_');
  if (!n) return 'string';

  // email
  if (n.includes('email') || n.includes('correo')) return 'email';

  // boolean
  if (n.startsWith('is_') || n.startsWith('has_') || n.startsWith('es_') || n.startsWith('tiene_')) return 'boolean';
  if (BOOLEANS.has(n)) return 'boolean';

  // date
  if (n === 'date' || n === 'fecha') return 'date';
  if (n.endsWith('_at') || n.endsWith('_date') || n.endsWith('_fecha') || n.endsWith('_on')) return 'date';
  if (n.startsWith('date_') || n.startsWith('fecha_')) return 'date';
  if (DATE_KEYWORDS.some(w => n.includes(w))) return 'date';

  // decimal
  if (DECIMALS.has(n)) return 'decimal';
  if (n.endsWith('_price') || n.endsWith('_cost') || n.endsWith('_amount') ||
      n.endsWith('_total') || n.endsWith('_precio') || n.endsWith('_importe') || n.endsWith('_monto')) return 'decimal';

  // integer
  if (INTEGERS.has(n)) return 'integer';
  if (n.endsWith('_count') || n.endsWith('_qty') || n.endsWith('_quantity') ||
      n.endsWith('_number') || n.endsWith('_numero') || n.endsWith('_id')) return 'integer';

  // longtext
  if (LONGTEXTS.has(n)) return 'longtext';
  if (n.endsWith('_description') || n.endsWith('_descripcion') || n.endsWith('_notes') ||
      n.endsWith('_notas') || n.endsWith('_comment') || n.endsWith('_observaciones') || n.endsWith('_details')) return 'longtext';

  // select
  if (SELECTS.has(n)) return 'select';

  return 'string';
}

export function inferSelectOptions(name: string): string[] {
  const n = name.toLowerCase().trim();
  return SELECT_DEFAULTS[n] ?? [];
}
