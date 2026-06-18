import { Injectable } from '@angular/core';
import { Observable } from 'rxjs';
import { ApiService } from './api.service';

export interface WorkspaceSettings {
  primary_color: string;
  secondary_color: string | null;
  logo_url: string | null;
  font_family: string;
  webhook_url: string | null;
  /** Developer gate: enables syllabic record keys for this workspace. */
  silabic_key_authorized: boolean;
  /** Record-key mode: 'numeric' (default, 1001+) or 'silabic'. */
  key_mode: 'numeric' | 'silabic';
  plan: 'free' | 'pro' | 'enterprise';
}

@Injectable({ providedIn: 'root' })
export class WorkspaceSettingsService {
  constructor(private api: ApiService) {}

  get(): Observable<WorkspaceSettings> {
    return this.api.get<WorkspaceSettings>('/settings');
  }

  update(settings: Partial<Omit<WorkspaceSettings, 'plan'>>): Observable<{ message: string }> {
    return this.api.patch<{ message: string }>('/settings', settings);
  }
}
