import { TestBed } from '@angular/core/testing';
import { HttpClient, provideHttpClient, withInterceptors } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { authInterceptor } from './auth.interceptor';
import { AuthService } from '../services/auth.service';
import { TenantService } from '../services/tenant.service';

const mockTenant = { slug: 'test', apiBase: 'http://test.localhost/api' };

describe('authInterceptor', () => {
  let http: HttpClient;
  let httpMock: HttpTestingController;

  beforeEach(() => {
    localStorage.clear();
    TestBed.configureTestingModule({
      providers: [
        provideHttpClient(withInterceptors([authInterceptor])),
        provideHttpClientTesting(),
        { provide: TenantService, useValue: mockTenant },
      ],
    });
    http = TestBed.inject(HttpClient);
    httpMock = TestBed.inject(HttpTestingController);
  });

  afterEach(() => httpMock.verify());

  it('attaches Authorization header when token present', () => {
    localStorage.setItem('morpho_token', 'my-token');
    TestBed.inject(AuthService);

    http.get('/api/test').subscribe();
    const req = httpMock.expectOne('/api/test');

    expect(req.request.headers.get('Authorization')).toBe('Bearer my-token');
    req.flush({});
  });

  it('does not attach Authorization header when no token', () => {
    http.get('/api/test').subscribe();
    const req = httpMock.expectOne('/api/test');

    expect(req.request.headers.has('Authorization')).toBe(false);
    req.flush({});
  });

  it('attaches the X-Workspace header from the tenant slug', () => {
    http.get('/api/test').subscribe();
    const req = httpMock.expectOne('/api/test');

    expect(req.request.headers.get('X-Workspace')).toBe('test');
    req.flush({});
  });
});
