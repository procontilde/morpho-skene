import { TestBed } from '@angular/core/testing';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { provideHttpClient } from '@angular/common/http';
import { AuthService } from './auth.service';
import { TenantService } from './tenant.service';

const mockTenant = { slug: 'test', apiBase: 'http://test.localhost/api' };

const setup = () => {
  TestBed.configureTestingModule({
    providers: [
      provideHttpClient(),
      provideHttpClientTesting(),
      { provide: TenantService, useValue: mockTenant },
    ],
  });
  return {
    service: TestBed.inject(AuthService),
    http: TestBed.inject(HttpTestingController),
  };
};

describe('AuthService', () => {
  beforeEach(() => localStorage.clear());
  afterEach(() => TestBed.inject(HttpTestingController).verify());

  it('isAuthenticated is false with no stored token', () => {
    const { service } = setup();
    expect(service.isAuthenticated()).toBe(false);
  });

  it('isAuthenticated is true when token already in localStorage', () => {
    localStorage.setItem('morpho_token', 'tok123');
    const { service } = setup();
    expect(service.isAuthenticated()).toBe(true);
    expect(service.token()).toBe('tok123');
  });

  it('login stores token and updates signal', () => {
    const { service, http } = setup();
    const emitted: unknown[] = [];
    service.login('user@test.com', 'pass').subscribe(v => emitted.push(v));

    http.expectOne('http://test.localhost/api/auth/login').flush({
      token: 'abc123',
      user: { id: '1', name: 'Ana', email: 'user@test.com', role: 'user' },
    });

    expect(emitted).toHaveLength(1);
    expect(service.isAuthenticated()).toBe(true);
    expect(service.token()).toBe('abc123');
    expect(localStorage.getItem('morpho_token')).toBe('abc123');
  });

  it('logout clears token and updates signal', () => {
    localStorage.setItem('morpho_token', 'tok-existing');
    const { service, http } = setup();

    service.logout().subscribe();
    http.expectOne('http://test.localhost/api/auth/logout').flush({});

    expect(service.isAuthenticated()).toBe(false);
    expect(service.token()).toBeNull();
    expect(localStorage.getItem('morpho_token')).toBeNull();
  });

  it('clearToken removes token without HTTP call', () => {
    localStorage.setItem('morpho_token', 'tok-clear');
    const { service, http } = setup();

    service.clearToken();

    expect(service.isAuthenticated()).toBe(false);
    expect(localStorage.getItem('morpho_token')).toBeNull();
    http.expectNone('http://test.localhost/api/auth/logout');
  });

  it('isSuperAdmin is false with no stored user', () => {
    const { service } = setup();
    expect(service.isSuperAdmin()).toBe(false);
  });

  it('isSuperAdmin is true when stored user has role superadmin', () => {
    localStorage.setItem('morpho_user', JSON.stringify({ id: '1', name: 'SA', email: 'sa@test.com', role: 'superadmin' }));
    const { service } = setup();
    expect(service.isSuperAdmin()).toBe(true);
  });

  it('isSuperAdmin becomes true after login with superadmin role', () => {
    const { service, http } = setup();
    service.login('sa@test.com', 'pass').subscribe();

    http.expectOne('http://test.localhost/api/auth/login').flush({
      token: 'sa-tok',
      user: { id: '2', name: 'SA', email: 'sa@test.com', role: 'superadmin' },
    });

    expect(service.isSuperAdmin()).toBe(true);
  });

  it('isSuperAdmin is false after clearToken', () => {
    localStorage.setItem('morpho_user', JSON.stringify({ id: '1', name: 'SA', email: 'sa@test.com', role: 'superadmin' }));
    const { service } = setup();
    expect(service.isSuperAdmin()).toBe(true);

    service.clearToken();
    expect(service.isSuperAdmin()).toBe(false);
  });

  it('refreshUser updates the cached role from the server', () => {
    localStorage.setItem('morpho_token', 'tok123');
    localStorage.setItem('morpho_user', JSON.stringify({ id: '1', name: 'A', email: 'a@x.com', role: 'user' }));
    const { service, http } = setup();
    expect(service.isAdmin()).toBe(false);

    service.refreshUser().subscribe();
    http.expectOne('http://test.localhost/api/auth/me').flush({
      user: { id: '1', name: 'A', email: 'a@x.com', role: 'admin' },
    });

    expect(service.isAdmin()).toBe(true);
    expect(JSON.parse(localStorage.getItem('morpho_user')!).role).toBe('admin');
  });

  it('refreshUser is a no-op (no request) when not authenticated', () => {
    const { service, http } = setup();
    service.refreshUser().subscribe();
    http.expectNone('http://test.localhost/api/auth/me');
  });
});
