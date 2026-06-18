import { Injectable } from '@angular/core';

const WORKSPACE_KEY = 'ms_workspace';
const API_BASE_KEY = 'ms_api_base';
const DEFAULT_API_BASE = 'http://localhost/api';

/**
 * Single source of truth for the active tenant.
 *
 * Browser clients resolve the tenant from the URL subdomain ({slug}.domain).
 * Native/PWA clients on a bare API domain have no subdomain, so the tenant is
 * chosen once (workspace selector) and persisted; every request then carries it
 * in the X-Workspace header (see auth.interceptor). The backend prioritises the
 * host and falls back to the header (ResolveWorkspaceFromHeader).
 */
@Injectable({ providedIn: 'root' })
export class TenantService {
  private readonly hostSlug: string | null;
  private readonly hostApiBase: string | null;

  constructor() {
    const parts = window.location.hostname.split('.');
    const first = parts[0];
    const hasSubdomain = parts.length > 1 && first !== 'www' && first !== 'localhost';

    this.hostSlug = hasSubdomain ? first : null;
    this.hostApiBase = hasSubdomain
      ? `${window.location.protocol}//${window.location.host}/api`
      : null;
  }

  /** True when the tenant comes from the URL subdomain (browser). */
  get resolvedFromHost(): boolean {
    return this.hostSlug !== null;
  }

  /** Active tenant slug: subdomain (web) or the stored selection (mobile/bare domain). */
  get slug(): string | null {
    return this.hostSlug ?? localStorage.getItem(WORKSPACE_KEY);
  }

  /** No subdomain and nothing chosen yet → the UI must ask which workspace to enter. */
  get needsSelection(): boolean {
    return !this.resolvedFromHost && !localStorage.getItem(WORKSPACE_KEY);
  }

  /** API origin. Subdomain host for web; an absolute/default base otherwise. */
  get apiBase(): string {
    return this.hostApiBase ?? localStorage.getItem(API_BASE_KEY) ?? DEFAULT_API_BASE;
  }

  setWorkspace(slug: string): void {
    localStorage.setItem(WORKSPACE_KEY, slug.trim().toLowerCase());
  }

  clearWorkspace(): void {
    localStorage.removeItem(WORKSPACE_KEY);
  }
}
