import { TestBed } from '@angular/core/testing';
import { WorkspaceTemplatesService } from './workspace-templates.service';

describe('WorkspaceTemplatesService', () => {
  let service: WorkspaceTemplatesService;

  beforeEach(() => {
    TestBed.configureTestingModule({});
    service = TestBed.inject(WorkspaceTemplatesService);
  });

  it('getAll returns 5 templates', () => {
    expect(service.getAll()).toHaveLength(5);
  });

  it('every template has id, name, icon, description, and at least one entity', () => {
    for (const t of service.getAll()) {
      expect(t.id).toBeTruthy();
      expect(t.name).toBeTruthy();
      expect(t.icon).toBeTruthy();
      expect(t.description).toBeTruthy();
      expect(t.entities.length).toBeGreaterThan(0);
    }
  });

  it('every entity has display_name, slug, and at least one field', () => {
    for (const t of service.getAll()) {
      for (const e of t.entities) {
        expect(e.display_name).toBeTruthy();
        expect(e.slug).toBeTruthy();
        expect(e.schema_definition.length).toBeGreaterThan(0);
      }
    }
  });

  it('every field has a valid type', () => {
    const validTypes = ['string', 'integer', 'decimal', 'boolean', 'date', 'select', 'longtext', 'email'];
    for (const t of service.getAll()) {
      for (const e of t.entities) {
        for (const f of e.schema_definition) {
          expect(validTypes).toContain(f.type);
        }
      }
    }
  });

  it('select fields have options defined', () => {
    for (const t of service.getAll()) {
      for (const e of t.entities) {
        for (const f of e.schema_definition) {
          if (f.type === 'select') {
            expect(f.options).toBeDefined();
            expect((f.options ?? []).length).toBeGreaterThan(0);
          }
        }
      }
    }
  });

  it('getById returns correct template', () => {
    const t = service.getById('psicologia');
    expect(t).toBeDefined();
    expect(t!.name).toBe('Psicología');
  });

  it('getById returns undefined for unknown id', () => {
    expect(service.getById('unknown-xyz')).toBeUndefined();
  });

  it('template ids are unique', () => {
    const ids = service.getAll().map(t => t.id);
    expect(new Set(ids).size).toBe(ids.length);
  });
});
