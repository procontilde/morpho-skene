import { ComponentFixture, TestBed } from '@angular/core/testing';
import { provideTranslateService } from '@ngx-translate/core';
import { provideRouter, Router } from '@angular/router';
import { Component } from '@angular/core';
import { of, throwError } from 'rxjs';
import { EntityList } from './entity-list';
import { EntityService, VirtualEntity } from '../../../core/services/entity.service';
import { OnboardingService } from '../../../core/services/onboarding.service';

@Component({ template: '', standalone: true })
class StubComponent {}

const entity: VirtualEntity = {
  id: '1', workspace_id: 'c1', display_name: 'Pacientes', slug: 'pacientes',
  schema_definition: [], relationships: [], created_at: '', updated_at: '',
};

const emptyPage  = { data: [], total: 0, per_page: 15, current_page: 1, last_page: 1 };
const filledPage = { data: [entity], total: 1, per_page: 15, current_page: 1, last_page: 1 };

const mockEntitySvc  = { list: vi.fn(), remove: vi.fn() };
const mockOnboarding = { dismissed: false, dismiss: vi.fn() };

describe('EntityList', () => {
  let fixture: ComponentFixture<EntityList>;
  let component: EntityList;
  let router: Router;
  let navigateSpy: ReturnType<typeof vi.spyOn>;

  const setup = async (dismissed = false) => {
    mockOnboarding.dismissed = dismissed;
    vi.clearAllMocks();

    await TestBed.configureTestingModule({
      imports: [EntityList],
      providers: [
        provideRouter([{ path: '**', component: StubComponent }]),
        provideTranslateService({ fallbackLang: 'en' }),
        { provide: EntityService,     useValue: mockEntitySvc },
        { provide: OnboardingService, useValue: mockOnboarding },
      ],
    }).compileComponents();

    fixture   = TestBed.createComponent(EntityList);
    component = fixture.componentInstance;
    router    = TestBed.inject(Router);
    navigateSpy = vi.spyOn(router, 'navigate');
  };

  afterEach(() => TestBed.resetTestingModule());

  it('redirects to sector wizard when empty and not dismissed', async () => {
    await setup(false);
    mockEntitySvc.list.mockReturnValue(of(emptyPage));
    fixture.detectChanges();

    expect(navigateSpy).toHaveBeenCalledWith(['/dashboard/onboarding/wizard']);
  });

  it('stays on page when empty but dismissed', async () => {
    await setup(true);
    mockEntitySvc.list.mockReturnValue(of(emptyPage));
    fixture.detectChanges();

    expect(navigateSpy).not.toHaveBeenCalled();
    expect(component.entities()).toHaveLength(0);
    expect(component.loading()).toBe(false);
  });

  it('renders entities when list returns data', async () => {
    await setup(false);
    mockEntitySvc.list.mockReturnValue(of(filledPage));
    fixture.detectChanges();

    expect(navigateSpy).not.toHaveBeenCalled();
    expect(component.entities()).toHaveLength(1);
    expect(component.entities()[0].slug).toBe('pacientes');
    expect(component.loading()).toBe(false);
  });

  it('sets error on load failure', async () => {
    await setup(false);
    mockEntitySvc.list.mockReturnValue(throwError(() => new Error('fail')));
    fixture.detectChanges();

    expect(component.error()).toBe('Failed to load entities.');
    expect(component.loading()).toBe(false);
  });

  it('delete removes entity from list after confirmation', async () => {
    await setup(false);
    mockEntitySvc.list.mockReturnValue(of(filledPage));
    mockEntitySvc.remove = vi.fn(() => of(undefined));
    vi.spyOn(window, 'confirm').mockReturnValue(true);
    fixture.detectChanges();

    component.delete(entity);
    expect(mockEntitySvc.remove).toHaveBeenCalledWith('pacientes');
    expect(component.entities()).toHaveLength(0);
  });

  it('delete does nothing when user cancels', async () => {
    await setup(false);
    mockEntitySvc.list.mockReturnValue(of(filledPage));
    mockEntitySvc.remove = vi.fn(() => of(undefined));
    vi.spyOn(window, 'confirm').mockReturnValue(false);
    fixture.detectChanges();

    component.delete(entity);
    expect(mockEntitySvc.remove).not.toHaveBeenCalled();
  });
});
