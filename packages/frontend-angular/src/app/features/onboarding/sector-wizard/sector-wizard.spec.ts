import { ComponentFixture, TestBed } from '@angular/core/testing';
import { provideRouter, Router } from '@angular/router';
import { Component } from '@angular/core';
import { of, throwError } from 'rxjs';
import { SectorWizard, SECTOR_EXAMPLES } from './sector-wizard';
import { SectorWizardService, SectorSuggestionsResponse } from '../../../core/services/sector-wizard.service';
import { OnboardingService } from '../../../core/services/onboarding.service';
import { EntityService } from '../../../core/services/entity.service';

@Component({ template: '', standalone: true })
class StubComponent {}

const fakeEntity = {
  id: '1', workspace_id: 'c1', display_name: 'Pacientes', slug: 'pacientes',
  schema_definition: [], relationships: [], created_at: '', updated_at: '',
};

const fakeSuggestions: SectorSuggestionsResponse = {
  sector: 'psicología',
  entities: [
    {
      display_name: 'Pacientes',
      slug: 'pacientes',
      description: 'Registro de personas atendidas',
      suggested_fields: [
        { name: 'nombre_completo', label: 'Nombre completo', type: 'string', required: true, default_checked: true },
        { name: 'email', label: 'Email', type: 'email', required: false, default_checked: true },
        { name: 'nif', label: 'NIF/DNI', type: 'string', required: false, default_checked: false },
      ],
      relationship_questions: [
        {
          id: 'has_sessions',
          question: '¿Cada paciente tendrá sesiones registradas?',
          yes_creates: { type: 'hasMany', target: 'sesiones' },
        },
      ],
    },
    {
      display_name: 'Sesiones',
      slug: 'sesiones',
      description: 'Citas y sesiones de terapia',
      suggested_fields: [
        { name: 'fecha', label: 'Fecha', type: 'date', required: true, default_checked: true },
        { name: 'notas', label: 'Notas', type: 'longtext', required: false, default_checked: false },
      ],
      relationship_questions: [],
    },
  ],
};

const mockSectorSvc = { suggestEntities: vi.fn() };
const mockOnboarding = { dismiss: vi.fn() };
const mockEntitySvc = { create: vi.fn() };

describe('SectorWizard', () => {
  let fixture: ComponentFixture<SectorWizard>;
  let component: SectorWizard;

  beforeEach(async () => {
    mockSectorSvc.suggestEntities.mockReset();
    mockOnboarding.dismiss.mockReset();
    mockEntitySvc.create.mockReset();
    mockSectorSvc.suggestEntities.mockReturnValue(of(fakeSuggestions));
    mockEntitySvc.create.mockReturnValue(of(fakeEntity));

    await TestBed.configureTestingModule({
      imports: [SectorWizard],
      providers: [
        provideRouter([{ path: '**', component: StubComponent }]),
        { provide: SectorWizardService, useValue: mockSectorSvc },
        { provide: OnboardingService, useValue: mockOnboarding },
        { provide: EntityService, useValue: mockEntitySvc },
      ],
    }).compileComponents();

    fixture = TestBed.createComponent(SectorWizard);
    component = fixture.componentInstance;
    fixture.detectChanges();
  });

  /* ── helpers ─────────────────────────────────────────────── */

  const loadSuggestions = (c: SectorWizard) => {
    c.sectorInput.set('psicología');
    c.loadSuggestions();
  };

  const goToFieldPicker = (c: SectorWizard) => {
    loadSuggestions(c);
    c.goToFieldPicker();
  };

  const goToRelationshipQuestions = (c: SectorWizard) => {
    goToFieldPicker(c);
    c.finishFieldPicker();
  };

  const goToSummary = (c: SectorWizard) => {
    goToRelationshipQuestions(c);
    c.goToSummary();
  };

  /* ── sector-input ────────────────────────────────────────── */

  it('starts on sector-input step', () => {
    expect(component.step()).toBe('sector-input');
  });

  it('exposes sector examples', () => {
    expect(component.sectorExamples).toEqual(SECTOR_EXAMPLES);
    expect(component.sectorExamples.length).toBeGreaterThan(0);
  });

  it('pickExample sets sectorInput', () => {
    component.pickExample('Fisioterapia');
    expect(component.sectorInput()).toBe('Fisioterapia');
  });

  it('loadSuggestions does nothing if sectorInput is empty', () => {
    component.loadSuggestions();
    expect(mockSectorSvc.suggestEntities).not.toHaveBeenCalled();
  });

  it('loadSuggestions calls service and advances to entity-picker', () => {
    loadSuggestions(component);

    expect(mockSectorSvc.suggestEntities).toHaveBeenCalledWith('psicología');
    expect(component.step()).toBe('entity-picker');
    expect(component.suggestions()).toEqual(fakeSuggestions.entities);
    expect(component.loading()).toBe(false);
  });

  it('loadSuggestions sets error on service failure', () => {
    mockSectorSvc.suggestEntities.mockReturnValue(throwError(() => new Error('fail')));
    component.sectorInput.set('psicología');
    component.loadSuggestions();

    expect(component.error()).toBeTruthy();
    expect(component.loading()).toBe(false);
    expect(component.step()).toBe('sector-input');
  });

  it('loadSuggestions clears previous error before calling service', () => {
    mockSectorSvc.suggestEntities.mockReturnValueOnce(throwError(() => new Error('fail')));
    component.sectorInput.set('psicología');
    component.loadSuggestions();
    expect(component.error()).toBeTruthy();

    mockSectorSvc.suggestEntities.mockReturnValue(of(fakeSuggestions));
    component.loadSuggestions();
    expect(component.error()).toBeNull();
  });

  it('skip calls onboarding.dismiss', () => {
    component.skip();
    expect(mockOnboarding.dismiss).toHaveBeenCalled();
  });

  /* ── entity-picker ───────────────────────────────────────── */

  it('all entities pre-selected after loadSuggestions', () => {
    loadSuggestions(component);
    expect(component.isSelected('pacientes')).toBe(true);
    expect(component.isSelected('sesiones')).toBe(true);
    expect(component.selectedCount()).toBe(2);
  });

  it('toggleEntity deselects a selected entity', () => {
    loadSuggestions(component);
    component.toggleEntity('pacientes');
    expect(component.isSelected('pacientes')).toBe(false);
    expect(component.selectedCount()).toBe(1);
  });

  it('toggleEntity selects a deselected entity', () => {
    loadSuggestions(component);
    component.toggleEntity('pacientes');
    component.toggleEntity('pacientes');
    expect(component.isSelected('pacientes')).toBe(true);
  });

  it('backToSectorInput returns to sector-input and clears error', () => {
    mockSectorSvc.suggestEntities.mockReturnValue(throwError(() => new Error('fail')));
    component.sectorInput.set('psicología');
    component.loadSuggestions();
    component.backToSectorInput();
    expect(component.step()).toBe('sector-input');
    expect(component.error()).toBeNull();
  });

  it('backToSectorInput from entity-picker goes back', () => {
    loadSuggestions(component);
    component.backToSectorInput();
    expect(component.step()).toBe('sector-input');
  });

  /* ── field-picker ────────────────────────────────────────── */

  it('goToFieldPicker advances to field-picker step', () => {
    goToFieldPicker(component);
    expect(component.step()).toBe('field-picker');
  });

  it('goToFieldPicker pre-selects default_checked fields', () => {
    goToFieldPicker(component);
    expect(component.isFieldSelected('pacientes', 'nombre_completo')).toBe(true);
    expect(component.isFieldSelected('pacientes', 'email')).toBe(true);
    expect(component.isFieldSelected('pacientes', 'nif')).toBe(false);
    expect(component.isFieldSelected('sesiones', 'fecha')).toBe(true);
    expect(component.isFieldSelected('sesiones', 'notas')).toBe(false);
  });

  it('goToFieldPicker only includes selected entities', () => {
    loadSuggestions(component);
    component.toggleEntity('sesiones');
    component.goToFieldPicker();

    expect(component.selectedEntities()).toHaveLength(1);
    expect(component.selectedEntities()[0].slug).toBe('pacientes');
  });

  it('toggleField selects an unchecked field', () => {
    goToFieldPicker(component);
    component.toggleField('pacientes', 'nif');
    expect(component.isFieldSelected('pacientes', 'nif')).toBe(true);
  });

  it('toggleField deselects a checked field', () => {
    goToFieldPicker(component);
    component.toggleField('pacientes', 'nombre_completo');
    expect(component.isFieldSelected('pacientes', 'nombre_completo')).toBe(false);
  });

  it('toggleField on one entity does not affect another', () => {
    goToFieldPicker(component);
    component.toggleField('pacientes', 'nombre_completo');
    expect(component.isFieldSelected('sesiones', 'fecha')).toBe(true);
  });

  it('addCustomField creates field with inferred type and auto-selects it', () => {
    goToFieldPicker(component);
    component.setCustomFieldInput('pacientes', 'precio');
    component.addCustomField('pacientes');

    const customs = component.customFields().get('pacientes') ?? [];
    expect(customs).toHaveLength(1);
    expect(customs[0].name).toBe('precio');
    expect(customs[0].label).toBe('precio');
    expect(customs[0].type).toBe('decimal');
    expect(component.isFieldSelected('pacientes', 'precio')).toBe(true);
  });

  it('addCustomField clears input after adding', () => {
    goToFieldPicker(component);
    component.setCustomFieldInput('pacientes', 'teléfono');
    component.addCustomField('pacientes');
    expect(component.getCustomFieldInput('pacientes')).toBe('');
  });

  it('addCustomField does nothing on empty input', () => {
    goToFieldPicker(component);
    component.setCustomFieldInput('pacientes', '   ');
    component.addCustomField('pacientes');
    expect(component.customFields().get('pacientes')).toHaveLength(0);
  });

  it('allFieldsForEntity returns suggested + custom fields', () => {
    goToFieldPicker(component);
    component.setCustomFieldInput('pacientes', 'teléfono');
    component.addCustomField('pacientes');

    const all = component.allFieldsForEntity('pacientes');
    expect(all).toHaveLength(4); // 3 suggested + 1 custom
    expect(all.at(-1)!.name).toBe('teléfono');
    expect(all.at(-1)!.label).toBe('teléfono');
  });

  it('backToEntityPicker returns to entity-picker', () => {
    goToFieldPicker(component);
    component.backToEntityPicker();
    expect(component.step()).toBe('entity-picker');
  });

  /* ── relationship-questions ──────────────────────────────── */

  it('finishFieldPicker goes to relationship-questions when entities have questions', () => {
    goToFieldPicker(component);
    component.finishFieldPicker();
    // pacientes has relationship_questions
    expect(component.step()).toBe('relationship-questions');
  });

  it('finishFieldPicker goes to summary when no entities have questions', () => {
    loadSuggestions(component);
    component.toggleEntity('pacientes'); // deselect the one with questions
    component.goToFieldPicker();
    component.finishFieldPicker();
    expect(component.step()).toBe('summary');
  });

  it('entitiesWithQuestions returns only entities that have questions', () => {
    goToRelationshipQuestions(component);
    const withQ = component.entitiesWithQuestions();
    expect(withQ).toHaveLength(1);
    expect(withQ[0].slug).toBe('pacientes');
  });

  it('setRelationshipAnswer records a yes answer', () => {
    goToRelationshipQuestions(component);
    component.setRelationshipAnswer('pacientes', 'has_sessions', true);
    expect(component.getRelationshipAnswer('pacientes', 'has_sessions')).toBe(true);
  });

  it('setRelationshipAnswer records a no answer', () => {
    goToRelationshipQuestions(component);
    component.setRelationshipAnswer('pacientes', 'has_sessions', false);
    expect(component.getRelationshipAnswer('pacientes', 'has_sessions')).toBe(false);
  });

  it('getRelationshipAnswer returns null for unanswered question', () => {
    goToRelationshipQuestions(component);
    expect(component.getRelationshipAnswer('pacientes', 'has_sessions')).toBeNull();
  });

  it('setRelationshipAnswer overwrites previous answer', () => {
    goToRelationshipQuestions(component);
    component.setRelationshipAnswer('pacientes', 'has_sessions', true);
    component.setRelationshipAnswer('pacientes', 'has_sessions', false);
    expect(component.getRelationshipAnswer('pacientes', 'has_sessions')).toBe(false);
  });

  it('backFromRelationshipQuestions goes to field-picker', () => {
    goToRelationshipQuestions(component);
    component.backFromRelationshipQuestions();
    expect(component.step()).toBe('field-picker');
  });

  it('goToSummary advances to summary', () => {
    goToRelationshipQuestions(component);
    component.goToSummary();
    expect(component.step()).toBe('summary');
  });

  /* ── summary ─────────────────────────────────────────────── */

  it('selectedFieldLabels returns labels of selected fields', () => {
    goToFieldPicker(component);
    component.finishFieldPicker();
    component.goToSummary();

    const labels = component.selectedFieldLabels('pacientes');
    expect(labels).toContain('Nombre completo');
    expect(labels).toContain('Email');
    expect(labels).not.toContain('NIF/DNI'); // default_checked=false
  });

  it('backFromSummary goes to relationship-questions when questions exist', () => {
    goToSummary(component);
    component.backFromSummary();
    expect(component.step()).toBe('relationship-questions');
  });

  it('backFromSummary goes to field-picker when no entities have questions', () => {
    loadSuggestions(component);
    component.toggleEntity('pacientes'); // deselect entity with questions
    component.goToFieldPicker();
    component.finishFieldPicker(); // goes to summary directly
    component.backFromSummary();
    expect(component.step()).toBe('field-picker');
  });

  /* ── createAll ───────────────────────────────────────────── */

  it('createAll calls entitySvc.create for each selected entity', () => {
    goToSummary(component);
    component.createAll();

    expect(mockEntitySvc.create).toHaveBeenCalledTimes(2); // pacientes + sesiones
    expect(mockEntitySvc.create).toHaveBeenCalledWith(
      expect.objectContaining({ display_name: 'Pacientes', slug: 'pacientes' }),
    );
    expect(mockEntitySvc.create).toHaveBeenCalledWith(
      expect.objectContaining({ display_name: 'Sesiones', slug: 'sesiones' }),
    );
  });

  it('createAll builds schema with only selected fields', () => {
    goToSummary(component);
    component.createAll();

    const pacientesCall = mockEntitySvc.create.mock.calls.find(
      (c: unknown[]) => (c[0] as { slug: string }).slug === 'pacientes',
    );
    const schema = (pacientesCall![0] as { schema_definition: { name: string }[] }).schema_definition;
    const fieldNames = schema.map((f: { name: string }) => f.name);
    expect(fieldNames).toContain('nombre_completo');
    expect(fieldNames).toContain('email');
    expect(fieldNames).not.toContain('nif'); // default_checked=false, not selected
  });

  it('createAll advances to done step on success', () => {
    goToSummary(component);
    component.createAll();

    expect(component.step()).toBe('done');
    expect(component.creating()).toBe(false);
    expect(mockOnboarding.dismiss).toHaveBeenCalled();
  });

  it('createAll sets createError on failure', () => {
    mockEntitySvc.create.mockReturnValue(throwError(() => new Error('fail')));
    goToSummary(component);
    component.createAll();

    expect(component.createError()).toBeTruthy();
    expect(component.creating()).toBe(false);
    expect(component.step()).toBe('summary');
  });

  /* ── M8.5 — advanced mode ────────────────────────────────── */

  it('goAdvanced navigates to entity form', () => {
    const router = TestBed.inject(Router);
    const navigateSpy = vi.spyOn(router, 'navigate');
    component.goAdvanced();
    expect(navigateSpy).toHaveBeenCalledWith(['/dashboard/entities/new']);
  });
});
