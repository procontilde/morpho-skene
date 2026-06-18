import { Injectable } from '@angular/core';
import { SchemaField } from './entity.service';

export interface WorkspaceEntityTemplate {
  display_name: string;
  slug: string;
  schema_definition: SchemaField[];
}

export interface WorkspaceTemplate {
  id: string;
  name: string;
  icon: string;
  description: string;
  entities: WorkspaceEntityTemplate[];
}

const TEMPLATES: WorkspaceTemplate[] = [
  {
    id: 'psicologia',
    name: 'Psicología',
    icon: '🧠',
    description: 'Pacientes, sesiones y citas para consulta psicológica',
    entities: [
      {
        display_name: 'Pacientes',
        slug: 'pacientes',
        schema_definition: [
          { name: 'nombre', type: 'string', required: true },
          { name: 'fecha_nacimiento', type: 'date', required: false },
          { name: 'email', type: 'email', required: false },
          { name: 'telefono', type: 'string', required: false },
          { name: 'diagnostico', type: 'longtext', required: false },
          { name: 'activo', type: 'boolean', required: false },
        ],
      },
      {
        display_name: 'Sesiones',
        slug: 'sesiones',
        schema_definition: [
          { name: 'fecha', type: 'date', required: true },
          { name: 'paciente', type: 'string', required: true },
          { name: 'notas', type: 'longtext', required: false },
          { name: 'duracion_minutos', type: 'integer', required: false },
          { name: 'estado', type: 'select', required: false, options: ['pendiente', 'completada', 'cancelada'] },
        ],
      },
    ],
  },
  {
    id: 'medicina-general',
    name: 'Medicina General',
    icon: '🏥',
    description: 'Pacientes, consultas y prescripciones para medicina familiar',
    entities: [
      {
        display_name: 'Pacientes',
        slug: 'pacientes',
        schema_definition: [
          { name: 'nombre', type: 'string', required: true },
          { name: 'fecha_nacimiento', type: 'date', required: false },
          { name: 'email', type: 'email', required: false },
          { name: 'telefono', type: 'string', required: false },
          { name: 'grupo_sanguineo', type: 'select', required: false, options: ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'] },
          { name: 'alergias', type: 'longtext', required: false },
          { name: 'activo', type: 'boolean', required: false },
        ],
      },
      {
        display_name: 'Consultas',
        slug: 'consultas',
        schema_definition: [
          { name: 'fecha', type: 'date', required: true },
          { name: 'paciente', type: 'string', required: true },
          { name: 'motivo', type: 'string', required: false },
          { name: 'diagnostico', type: 'longtext', required: false },
          { name: 'tratamiento', type: 'longtext', required: false },
        ],
      },
    ],
  },
  {
    id: 'fisioterapia',
    name: 'Fisioterapia',
    icon: '💪',
    description: 'Pacientes, tratamientos y evolución para consultas de fisioterapia',
    entities: [
      {
        display_name: 'Pacientes',
        slug: 'pacientes',
        schema_definition: [
          { name: 'nombre', type: 'string', required: true },
          { name: 'fecha_nacimiento', type: 'date', required: false },
          { name: 'telefono', type: 'string', required: false },
          { name: 'lesion', type: 'string', required: false },
          { name: 'medico_derivante', type: 'string', required: false },
          { name: 'activo', type: 'boolean', required: false },
        ],
      },
      {
        display_name: 'Sesiones',
        slug: 'sesiones',
        schema_definition: [
          { name: 'fecha', type: 'date', required: true },
          { name: 'paciente', type: 'string', required: true },
          { name: 'tecnicas_aplicadas', type: 'longtext', required: false },
          { name: 'evolucion', type: 'select', required: false, options: ['mejora', 'estable', 'empeora'] },
          { name: 'notas', type: 'longtext', required: false },
        ],
      },
    ],
  },
  {
    id: 'nutricion',
    name: 'Nutrición',
    icon: '🥗',
    description: 'Pacientes, planes nutricionales y seguimiento de peso',
    entities: [
      {
        display_name: 'Pacientes',
        slug: 'pacientes',
        schema_definition: [
          { name: 'nombre', type: 'string', required: true },
          { name: 'fecha_nacimiento', type: 'date', required: false },
          { name: 'email', type: 'email', required: false },
          { name: 'objetivo', type: 'select', required: false, options: ['perder_peso', 'ganar_masa', 'mantenimiento', 'salud_general'] },
          { name: 'restricciones_alimentarias', type: 'longtext', required: false },
          { name: 'activo', type: 'boolean', required: false },
        ],
      },
      {
        display_name: 'Seguimiento',
        slug: 'seguimiento',
        schema_definition: [
          { name: 'fecha', type: 'date', required: true },
          { name: 'paciente', type: 'string', required: true },
          { name: 'peso_kg', type: 'decimal', required: false },
          { name: 'imc', type: 'decimal', required: false },
          { name: 'notas', type: 'longtext', required: false },
        ],
      },
    ],
  },
  {
    id: 'veterinaria',
    name: 'Veterinaria',
    icon: '🐾',
    description: 'Mascotas, propietarios y consultas para consultorios veterinarios',
    entities: [
      {
        display_name: 'Mascotas',
        slug: 'mascotas',
        schema_definition: [
          { name: 'nombre', type: 'string', required: true },
          { name: 'especie', type: 'select', required: false, options: ['perro', 'gato', 'ave', 'reptil', 'otro'] },
          { name: 'raza', type: 'string', required: false },
          { name: 'fecha_nacimiento', type: 'date', required: false },
          { name: 'propietario', type: 'string', required: false },
          { name: 'telefono_propietario', type: 'string', required: false },
          { name: 'activo', type: 'boolean', required: false },
        ],
      },
      {
        display_name: 'Consultas',
        slug: 'consultas',
        schema_definition: [
          { name: 'fecha', type: 'date', required: true },
          { name: 'mascota', type: 'string', required: true },
          { name: 'motivo', type: 'string', required: false },
          { name: 'diagnostico', type: 'longtext', required: false },
          { name: 'tratamiento', type: 'longtext', required: false },
          { name: 'proxima_visita', type: 'date', required: false },
        ],
      },
    ],
  },
];

@Injectable({ providedIn: 'root' })
export class WorkspaceTemplatesService {
  getAll(): WorkspaceTemplate[] {
    return TEMPLATES;
  }

  getById(id: string): WorkspaceTemplate | undefined {
    return TEMPLATES.find(t => t.id === id);
  }
}
