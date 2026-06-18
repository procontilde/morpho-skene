import { Injectable, signal } from '@angular/core';
import { firstValueFrom } from 'rxjs';
import { catchError, of } from 'rxjs';
import { ApiService } from './api.service';

export interface WorkspaceSettings {
  primary_color: string;
  secondary_color?: string | null;
  logo_url: string | null;
  font_family: string;
}

const DEFAULTS: WorkspaceSettings = {
  primary_color: '#4f46e5',
  secondary_color: null,
  logo_url: null,
  font_family: 'Inter, sans-serif',
};

@Injectable({ providedIn: 'root' })
export class ThemeService {
  readonly settings = signal<WorkspaceSettings>(DEFAULTS);

  constructor(private api: ApiService) {}

  async init(): Promise<void> {
    const s = await firstValueFrom(
      this.api.get<WorkspaceSettings>('/settings').pipe(catchError(() => of(DEFAULTS))),
    );
    this.applyVars(s);
  }

  applyVars(s: WorkspaceSettings): void {
    this.settings.set(s);
    const root = document.documentElement;
    root.style.setProperty('--primary', s.primary_color);
    root.style.setProperty('--font-family', s.font_family);
    if (s.secondary_color) {
      root.style.setProperty('--secondary', s.secondary_color);
    }
  }
}
