import { TestBed } from '@angular/core/testing';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { provideHttpClient } from '@angular/common/http';
import { AdminService, AdminWorkspace } from './admin.service';
import { TenantService } from './tenant.service';

const mockTenant = { slug: 'test', apiBase: 'http://test.localhost/api' };

const clinic: AdminWorkspace = {
  id: 'uuid-1',
  name: 'Test Workspace',
  slug: 'test-workspace',
  created_at: '2026-01-01T00:00:00Z',
  deleted_at: null,
  users_count: 2,
  virtual_entities_count: 3,
};

const setup = () => {
  TestBed.configureTestingModule({
    providers: [
      provideHttpClient(),
      provideHttpClientTesting(),
      { provide: TenantService, useValue: mockTenant },
    ],
  });
  return {
    service: TestBed.inject(AdminService),
    http: TestBed.inject(HttpTestingController),
  };
};

describe('AdminService', () => {
  afterEach(() => TestBed.inject(HttpTestingController).verify());

  it('getWorkspaces calls GET /admin/workspaces', () => {
    const { service, http } = setup();
    const result: AdminWorkspace[] = [];
    service.getWorkspaces().subscribe(v => result.push(...v.data));

    http.expectOne('http://test.localhost/api/admin/workspaces').flush({ data: [clinic] });
    expect(result).toHaveLength(1);
    expect(result[0].slug).toBe('test-workspace');
  });

  it('disableWorkspace calls PUT /admin/workspaces/:id/disable', () => {
    const { service, http } = setup();
    service.disableWorkspace('uuid-1').subscribe();

    http.expectOne('http://test.localhost/api/admin/workspaces/uuid-1/disable').flush({ message: 'Workspace disabled.' });
  });

  it('enableWorkspace calls PUT /admin/workspaces/:id/enable', () => {
    const { service, http } = setup();
    service.enableWorkspace('uuid-1').subscribe();

    http.expectOne('http://test.localhost/api/admin/workspaces/uuid-1/enable').flush({ message: 'Workspace enabled.' });
  });
});
