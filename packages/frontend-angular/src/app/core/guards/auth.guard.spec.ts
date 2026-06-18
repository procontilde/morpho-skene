import { TestBed } from '@angular/core/testing';
import { provideRouter, Router, UrlTree } from '@angular/router';
import { authGuard } from './auth.guard';
import { provideHttpClient } from '@angular/common/http';
import { provideHttpClientTesting } from '@angular/common/http/testing';
import { TenantService } from '../services/tenant.service';
import { ActivatedRouteSnapshot, RouterStateSnapshot } from '@angular/router';

const mockTenant = { slug: 'test', apiBase: 'http://test.localhost/api' };

const setup = () => {
  TestBed.configureTestingModule({
    providers: [
      provideRouter([]),
      provideHttpClient(),
      provideHttpClientTesting(),
      { provide: TenantService, useValue: mockTenant },
    ],
  });
  return { router: TestBed.inject(Router) };
};

const runGuard = () =>
  TestBed.runInInjectionContext(() =>
    authGuard({} as ActivatedRouteSnapshot, {} as RouterStateSnapshot),
  );

describe('authGuard', () => {
  beforeEach(() => localStorage.clear());

  it('returns true when token in localStorage', () => {
    localStorage.setItem('morpho_token', 'valid-token');
    setup();
    expect(runGuard()).toBe(true);
  });

  it('returns UrlTree to /login when not authenticated', () => {
    const { router } = setup();
    const result = runGuard();
    expect(result).toBeInstanceOf(UrlTree);
    expect(router.serializeUrl(result as UrlTree)).toBe('/login');
  });
});
