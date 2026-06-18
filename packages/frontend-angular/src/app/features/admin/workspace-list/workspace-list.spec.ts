import { ComponentFixture, TestBed } from '@angular/core/testing';
import { provideTranslateService } from '@ngx-translate/core';
import { of, throwError } from 'rxjs';
import { WorkspaceList } from './workspace-list';
import { AdminService, AdminWorkspace } from '../../../core/services/admin.service';

const active: AdminWorkspace  = { id: '1', name: 'Active Workspace',   slug: 'active',   created_at: '2026-01-01T00:00:00Z', deleted_at: null,         users_count: 3, virtual_entities_count: 2 };
const disabled: AdminWorkspace = { id: '2', name: 'Disabled Workspace', slug: 'disabled', created_at: '2026-01-02T00:00:00Z', deleted_at: '2026-03-01', users_count: 1, virtual_entities_count: 0 };

const mockSvc = {
  getWorkspaces:    vi.fn(),
  disableWorkspace: vi.fn(),
  enableWorkspace:  vi.fn(),
};

describe('WorkspaceList', () => {
  let fixture: ComponentFixture<WorkspaceList>;
  let component: WorkspaceList;

  beforeEach(async () => {
    vi.clearAllMocks();
    mockSvc.getWorkspaces.mockReturnValue(of({ data: [active, disabled] }));
    mockSvc.disableWorkspace.mockReturnValue(of({ message: 'Workspace disabled.' }));
    mockSvc.enableWorkspace.mockReturnValue(of({ message: 'Workspace enabled.' }));

    await TestBed.configureTestingModule({
      imports: [WorkspaceList],
      providers: [
        provideTranslateService({ fallbackLang: 'en' }),
        { provide: AdminService, useValue: mockSvc },
      ],
    }).compileComponents();

    fixture = TestBed.createComponent(WorkspaceList);
    component = fixture.componentInstance;
    fixture.detectChanges();
  });

  it('loads workspaces on init', () => {
    expect(mockSvc.getWorkspaces).toHaveBeenCalledTimes(1);
    expect(component.workspaces()).toHaveLength(2);
    expect(component.loading()).toBe(false);
  });

  it('sets error on load failure', () => {
    mockSvc.getWorkspaces.mockReturnValue(throwError(() => new Error('fail')));
    const f = TestBed.createComponent(WorkspaceList);
    f.detectChanges();

    expect(f.componentInstance.error()).toBe('Failed to load workspaces.');
    expect(f.componentInstance.loading()).toBe(false);
  });

  it('disable calls disableWorkspace and reloads', () => {
    vi.spyOn(window, 'confirm').mockReturnValue(true);
    component.disable(active);
    expect(mockSvc.disableWorkspace).toHaveBeenCalledWith('1');
    expect(mockSvc.getWorkspaces).toHaveBeenCalledTimes(2);
  });

  it('disable does nothing when user cancels confirm', () => {
    vi.spyOn(window, 'confirm').mockReturnValue(false);
    component.disable(active);
    expect(mockSvc.disableWorkspace).not.toHaveBeenCalled();
  });

  it('enable calls enableWorkspace and reloads', () => {
    component.enable(disabled);
    expect(mockSvc.enableWorkspace).toHaveBeenCalledWith('2');
    expect(mockSvc.getWorkspaces).toHaveBeenCalledTimes(2);
  });

  it('busy is null after synchronous observable completes', () => {
    vi.spyOn(window, 'confirm').mockReturnValue(true);
    component.disable(active);
    expect(component.busy()).toBeNull();
  });
});
