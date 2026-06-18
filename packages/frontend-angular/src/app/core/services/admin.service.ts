import { Injectable } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable } from 'rxjs';
import { TenantService } from './tenant.service';

export interface AdminWorkspace {
  id: string;
  name: string;
  slug: string;
  created_at: string;
  deleted_at: string | null;
  users_count: number;
  virtual_entities_count: number;
}

@Injectable({ providedIn: 'root' })
export class AdminService {
  constructor(private http: HttpClient, private tenant: TenantService) {}

  getWorkspaces(): Observable<{ data: AdminWorkspace[] }> {
    return this.http.get<{ data: AdminWorkspace[] }>(`${this.tenant.apiBase}/admin/workspaces`);
  }

  disableWorkspace(id: string): Observable<{ message: string }> {
    return this.http.put<{ message: string }>(
      `${this.tenant.apiBase}/admin/workspaces/${id}/disable`,
      {},
    );
  }

  enableWorkspace(id: string): Observable<{ message: string }> {
    return this.http.put<{ message: string }>(
      `${this.tenant.apiBase}/admin/workspaces/${id}/enable`,
      {},
    );
  }
}
