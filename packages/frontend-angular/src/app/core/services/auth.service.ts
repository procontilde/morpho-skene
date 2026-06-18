import { Injectable, signal, computed } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { catchError, tap } from 'rxjs/operators';
import { Observable, of } from 'rxjs';
import { TenantService } from './tenant.service';

export interface AuthUser {
  id: string;
  name: string;
  email: string;
  role: string;
}

interface AuthResponse {
  token: string;
  user: AuthUser;
}

const TOKEN_KEY = 'morpho_token';
const USER_KEY  = 'morpho_user';

@Injectable({ providedIn: 'root' })
export class AuthService {
  private readonly _token = signal<string | null>(localStorage.getItem(TOKEN_KEY));
  private readonly _user  = signal<AuthUser | null>(
    JSON.parse(localStorage.getItem(USER_KEY) ?? 'null'),
  );

  readonly isAuthenticated = computed(() => !!this._token());
  readonly token           = this._token.asReadonly();
  readonly user            = this._user.asReadonly();
  readonly isSuperAdmin    = computed(() => this._user()?.role === 'superadmin');
  readonly isAdmin         = computed(() => ['admin', 'superadmin'].includes(this._user()?.role ?? ''));
  // Members + admins can write data; viewers are read-only.
  readonly canWrite        = computed(() => ['user', 'admin', 'superadmin'].includes(this._user()?.role ?? ''));

  constructor(private http: HttpClient, private tenant: TenantService) {}

  register(
    name: string,
    email: string,
    password: string,
    passwordConfirmation: string,
    inviteToken?: string,
  ): Observable<AuthResponse> {
    return this.http
      .post<AuthResponse>(`${this.tenant.apiBase}/auth/register`, {
        name,
        email,
        password,
        password_confirmation: passwordConfirmation,
        ...(inviteToken ? { invite_token: inviteToken } : {}),
      })
      .pipe(tap(res => this.store(res)));
  }

  login(email: string, password: string): Observable<AuthResponse> {
    return this.http
      .post<AuthResponse>(`${this.tenant.apiBase}/auth/login`, { email, password })
      .pipe(tap(res => this.store(res)));
  }

  logout(): Observable<void> {
    return this.http
      .post<void>(`${this.tenant.apiBase}/auth/logout`, {})
      .pipe(tap(() => this.clearToken()));
  }

  /**
   * Re-fetch the authenticated user and refresh the cached identity. Called on
   * app boot so a server-side role change (e.g. promotion to admin) takes
   * effect without a manual re-login. Silently no-ops when not authenticated.
   */
  refreshUser(): Observable<{ user: AuthUser } | null> {
    if (!this._token()) return of(null);
    return this.http.get<{ user: AuthUser }>(`${this.tenant.apiBase}/auth/me`).pipe(
      tap(res => this.setUser(res.user)),
      catchError(() => of(null)),
    );
  }

  private setUser(user: AuthUser): void {
    localStorage.setItem(USER_KEY, JSON.stringify(user));
    this._user.set(user);
  }

  clearToken(): void {
    localStorage.removeItem(TOKEN_KEY);
    localStorage.removeItem(USER_KEY);
    this._token.set(null);
    this._user.set(null);
  }

  private store(res: AuthResponse): void {
    localStorage.setItem(TOKEN_KEY, res.token);
    localStorage.setItem(USER_KEY, JSON.stringify(res.user));
    this._token.set(res.token);
    this._user.set(res.user);
  }
}
