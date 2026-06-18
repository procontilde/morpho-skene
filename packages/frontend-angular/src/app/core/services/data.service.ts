import { Injectable } from '@angular/core';
import { Observable } from 'rxjs';
import { ApiService } from './api.service';
import { Paginated } from './entity.service';

export interface VirtualData {
  id: string;
  workspace_id: string;
  entity_slug: string;
  /** User-facing record key (numeric "1001"+ or a syllabic code). */
  clave?: string | null;
  content: Record<string, unknown>;
  created_at: string;
  updated_at: string;
}

export interface ClaveOptions {
  options: string[];
  family_clave: string | null;
}

export interface VirtualPivot {
  id: string;
  entity_a_slug: string;
  record_a_id: string;
  entity_b_slug: string;
  record_b_id: string;
  pivot_data: Record<string, unknown> | null;
  created_at: string;
  updated_at: string;
}

@Injectable({ providedIn: 'root' })
export class DataService {
  constructor(private api: ApiService) {}

  list(entitySlug: string, page = 1): Observable<Paginated<VirtualData>> {
    return this.api.get<Paginated<VirtualData>>(`/data/${entitySlug}?page=${page}`);
  }

  get(entitySlug: string, id: string): Observable<VirtualData> {
    return this.api.get<VirtualData>(`/data/${entitySlug}/${id}`);
  }

  getWithIncludes(entitySlug: string, id: string, includes: string[]): Observable<VirtualData & { _relations?: Record<string, VirtualData[]> }> {
    return this.api.get(`/data/${entitySlug}/${id}?include=${includes.join(',')}`);
  }

  create(entitySlug: string, content: Record<string, unknown>, clave?: string): Observable<VirtualData> {
    return this.api.post<VirtualData>(`/data/${entitySlug}`, clave ? { ...content, clave } : content);
  }

  claveOptions(entitySlug: string, apellidos: string): Observable<ClaveOptions> {
    return this.api.get<ClaveOptions>(`/data/${entitySlug}/clave-options?apellidos=${encodeURIComponent(apellidos)}`);
  }

  update(entitySlug: string, id: string, content: Record<string, unknown>): Observable<VirtualData> {
    return this.api.put<VirtualData>(`/data/${entitySlug}/${id}`, content);
  }

  remove(entitySlug: string, id: string): Observable<void> {
    return this.api.delete<void>(`/data/${entitySlug}/${id}`);
  }

  attachPivot(entitySlug: string, id: string, targetSlug: string, targetId: string, pivotData?: Record<string, unknown>): Observable<VirtualPivot> {
    return this.api.post<VirtualPivot>(`/data/${entitySlug}/${id}/pivot/${targetSlug}`, {
      target_id: targetId,
      ...(pivotData ? { pivot_data: pivotData } : {}),
    });
  }

  detachPivot(entitySlug: string, id: string, targetSlug: string, targetId: string): Observable<void> {
    return this.api.delete<void>(`/data/${entitySlug}/${id}/pivot/${targetSlug}/${targetId}`);
  }

  exportCsv(entitySlug: string): Observable<Blob> {
    return this.api.getBlob(`/data/${entitySlug}/export?format=csv`);
  }
}
