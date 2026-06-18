import { ComponentFixture, TestBed } from '@angular/core/testing';
import { provideTranslateService } from '@ngx-translate/core';
import { provideRouter } from '@angular/router';
import { Component } from '@angular/core';
import { of, throwError } from 'rxjs';

@Component({ template: '', standalone: true })
class StubComponent {}
import { OnboardingWizard } from './onboarding-wizard';
import { EntityService } from '../../../core/services/entity.service';
import { OnboardingService } from '../../../core/services/onboarding.service';
import { WorkspaceTemplatesService } from '../../../core/services/workspace-templates.service';

const fakeEntity = {
  id: '1', workspace_id: 'c1', display_name: 'Pacientes', slug: 'pacientes',
  schema_definition: [], relationships: [], created_at: '', updated_at: '',
};

const mockEntitySvc = {
  create: vi.fn(() => of(fakeEntity)),
  inferSchema: vi.fn(),
};

const mockOnboarding = { dismiss: vi.fn() };

describe('OnboardingWizard', () => {
  let fixture: ComponentFixture<OnboardingWizard>;
  let component: OnboardingWizard;

  beforeEach(async () => {
    mockEntitySvc.create.mockReturnValue(of(fakeEntity));
    mockEntitySvc.inferSchema.mockReset();
    mockOnboarding.dismiss.mockReset();

    await TestBed.configureTestingModule({
      imports: [OnboardingWizard],
      providers: [
        provideRouter([{ path: '**', component: StubComponent }]),
        provideTranslateService({ fallbackLang: 'en' }),
        { provide: EntityService, useValue: mockEntitySvc },
        { provide: OnboardingService, useValue: mockOnboarding },
        WorkspaceTemplatesService,
      ],
    }).compileComponents();

    fixture = TestBed.createComponent(OnboardingWizard);
    component = fixture.componentInstance;
    fixture.detectChanges();
  });

  it('starts on choose-template step', () => {
    expect(component.step()).toBe('choose-template');
  });

  it('loads templates from WorkspaceTemplatesService', () => {
    expect(component.templates.length).toBe(5);
  });

  it('pickTemplate sets selectedTemplate and goes to template-preview', () => {
    const t = component.templates[0];
    component.pickTemplate(t);
    expect(component.selectedTemplate()).toBe(t);
    expect(component.step()).toBe('template-preview');
  });

  it('backToChoose returns to choose-template', () => {
    component.pickTemplate(component.templates[0]);
    component.backToChoose();
    expect(component.step()).toBe('choose-template');
  });

  it('goCustom goes to welcome step', () => {
    component.goCustom();
    expect(component.step()).toBe('welcome');
  });

  it('applyTemplate calls create for each entity in template', async () => {
    const t = component.templates[0]; // psicologia: 2 entities
    component.pickTemplate(t);
    component.applyTemplate();

    expect(mockEntitySvc.create).toHaveBeenCalledTimes(t.entities.length);
    expect(mockOnboarding.dismiss).toHaveBeenCalled();
  });

  it('applyTemplate sets templateError on failure', () => {
    mockEntitySvc.create.mockReturnValue(throwError(() => new Error('fail')));
    component.pickTemplate(component.templates[0]);
    component.applyTemplate();

    expect(component.templateError()).toBeTruthy();
    expect(component.creatingTemplate()).toBe(false);
  });

  it('startAI goes to ai-describe step', () => {
    component.goCustom();
    component.startAI();
    expect(component.step()).toBe('ai-describe');
  });

  it('backToWelcome returns to welcome from ai-describe', () => {
    component.goCustom();
    component.startAI();
    component.backToWelcome();
    expect(component.step()).toBe('welcome');
  });

  it('skip calls dismiss', () => {
    component.goCustom();
    component.skip();
    expect(mockOnboarding.dismiss).toHaveBeenCalled();
  });

  it('pickTemplate clears previous templateError', () => {
    mockEntitySvc.create.mockReturnValueOnce(throwError(() => new Error('fail')));
    component.pickTemplate(component.templates[0]);
    component.applyTemplate();
    expect(component.templateError()).toBeTruthy();

    component.pickTemplate(component.templates[1]);
    expect(component.templateError()).toBeNull();
  });
});
