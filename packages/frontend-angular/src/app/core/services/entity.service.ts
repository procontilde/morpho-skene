import { Injectable } from '@angular/core';
import { Observable } from 'rxjs';
import { ApiService } from './api.service';

export const FIELD_TYPES = [
  'string', 'integer', 'decimal', 'boolean',
  'date', 'select', 'longtext', 'email', 'clave',
] as const;
export type FieldType = typeof FIELD_TYPES[number];

export interface SchemaField {
  name: string;
  type: FieldType;
  required: boolean;
  options?: string[];
  source?: string; // for clave fields: name of the field to derive syllables from
}

export interface EntityRelationship {
  type: 'hasMany' | 'belongsTo' | 'belongsToMany';
  target: string;
  via?: 'pivot';
}

export interface VirtualEntity {
  id: string;
  workspace_id: string;
  display_name: string;
  slug: string;
  schema_definition: SchemaField[];
  relationships: EntityRelationship[];
  created_at: string;
  updated_at: string;
}

export interface Paginated<T> {
  data: T[];
  total: number;
  per_page: number;
  current_page: number;
  last_page: number;
}

export interface SuggestedField {
  name: string;
  type: FieldType;
  label: string;
  reason: string;
}

export interface InferredSchema {
  display_name: string;
  slug: string;
  schema_definition: SchemaField[];
  relationships?: unknown[];
  suggestions?: SuggestedField[];
}

@Injectable({ providedIn: 'root' })
export class EntityService {
  constructor(private api: ApiService) {}

  list(): Observable<Paginated<VirtualEntity>> {
    return this.api.get<Paginated<VirtualEntity>>('/entities');
  }

  get(slug: string): Observable<VirtualEntity> {
    return this.api.get<VirtualEntity>(`/entities/${slug}`);
  }

  create(data: Partial<VirtualEntity>): Observable<VirtualEntity> {
    return this.api.post<VirtualEntity>('/entities', data);
  }

  update(slug: string, data: Partial<VirtualEntity>): Observable<VirtualEntity> {
    return this.api.put<VirtualEntity>(`/entities/${slug}`, data);
  }

  remove(slug: string): Observable<void> {
    return this.api.delete<void>(`/entities/${slug}`);
  }

  inferSchema(description: string): Observable<{ schema: InferredSchema }> {
    return this.api.post<{ schema: InferredSchema }>('/ai/infer-schema', {
      description,
      apply: false,
    });
  }
}
