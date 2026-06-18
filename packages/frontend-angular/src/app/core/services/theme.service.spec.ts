import { TestBed } from '@angular/core/testing';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { provideHttpClient } from '@angular/common/http';
import { ThemeService } from './theme.service';
import { ApiService } from './api.service';
import { TenantService } from './tenant.service';

const mockTenant = { slug: 'workspace', apiBase: 'http://clinic.localhost/api' };

describe('ThemeService', () => {
  let service: ThemeService;
  let http: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        { provide: TenantService, useValue: mockTenant },
        ApiService,
      ],
    });
    service = TestBed.inject(ThemeService);
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => http.verify());

  it('init applies primary_color and font_family CSS vars', async () => {
    const promise = service.init();
    http.expectOne('http://clinic.localhost/api/settings').flush({
      primary_color: '#ff0000',
      logo_url: null,
      font_family: 'Roboto, sans-serif',
    });
    await promise;

    expect(document.documentElement.style.getPropertyValue('--primary')).toBe('#ff0000');
    expect(document.documentElement.style.getPropertyValue('--font-family')).toBe('Roboto, sans-serif');
  });

  it('init updates settings signal with API response', async () => {
    const promise = service.init();
    http.expectOne('http://clinic.localhost/api/settings').flush({
      primary_color: '#00ff00',
      logo_url: 'http://example.com/logo.png',
      font_family: 'Inter, sans-serif',
    });
    await promise;

    expect(service.settings().primary_color).toBe('#00ff00');
    expect(service.settings().logo_url).toBe('http://example.com/logo.png');
  });

  it('init falls back to defaults on API error', async () => {
    const promise = service.init();
    http.expectOne('http://clinic.localhost/api/settings').flush('error', {
      status: 500,
      statusText: 'Server Error',
    });
    await promise;

    expect(service.settings().primary_color).toBe('#4f46e5');
    expect(service.settings().font_family).toBe('Inter, sans-serif');
  });
});
