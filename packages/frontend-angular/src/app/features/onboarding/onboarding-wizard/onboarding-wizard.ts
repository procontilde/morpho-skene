import { TranslatePipe } from '@ngx-translate/core';
import { Component, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Router } from '@angular/router';
import { forkJoin } from 'rxjs';
import { EntityService, InferredSchema } from '../../../core/services/entity.service';
import { OnboardingService } from '../../../core/services/onboarding.service';
import { WorkspaceTemplate, WorkspaceTemplatesService } from '../../../core/services/workspace-templates.service';

type WizardStep = 'choose-template' | 'template-preview' | 'welcome' | 'ai-describe' | 'ai-preview';

@Component({
  selector: 'app-onboarding-wizard',
  imports: [FormsModule, TranslatePipe],
  templateUrl: './onboarding-wizard.html',
  styleUrl: './onboarding-wizard.scss',
})
export class OnboardingWizard {
  step = signal<WizardStep>('choose-template');

  readonly templates: WorkspaceTemplate[];

  selectedTemplate = signal<WorkspaceTemplate | null>(null);
  creatingTemplate = signal(false);
  templateError = signal<string | null>(null);

  aiDescription = signal('');
  aiLoading = signal(false);
  aiError = signal<string | null>(null);
  aiPreview = signal<InferredSchema | null>(null);
  creating = signal(false);

  constructor(
    private entitySvc: EntityService,
    private templatesSvc: WorkspaceTemplatesService,
    private onboarding: OnboardingService,
    private router: Router,
  ) {
    this.templates = this.templatesSvc.getAll();
  }

  /* ── Template flow ─────────────────────────────────────── */

  pickTemplate(template: WorkspaceTemplate): void {
    this.selectedTemplate.set(template);
    this.templateError.set(null);
    this.step.set('template-preview');
  }

  goCustom(): void {
    this.step.set('welcome');
  }

  backToChoose(): void {
    this.step.set('choose-template');
    this.templateError.set(null);
  }

  applyTemplate(): void {
    const template = this.selectedTemplate();
    if (!template) return;

    this.creatingTemplate.set(true);
    this.templateError.set(null);

    const creates = template.entities.map(e => this.entitySvc.create({
      display_name: e.display_name,
      slug: e.slug,
      schema_definition: e.schema_definition,
    }));

    forkJoin(creates).subscribe({
      next: () => {
        this.onboarding.dismiss();
        this.router.navigate(['/dashboard/entities']);
      },
      error: () => {
        this.creatingTemplate.set(false);
        this.templateError.set('Error al crear las entidades. Inténtalo de nuevo.');
      },
    });
  }

  /* ── Manual / AI flow ──────────────────────────────────── */

  goManual(): void {
    this.onboarding.dismiss();
    this.router.navigate(['/dashboard/entities/new']);
  }

  skip(): void {
    this.onboarding.dismiss();
    this.router.navigate(['/dashboard/entities']);
  }

  startAI(): void {
    this.step.set('ai-describe');
  }

  backToWelcome(): void {
    this.step.set('welcome');
    this.aiError.set(null);
    this.aiPreview.set(null);
  }

  infer(): void {
    const desc = this.aiDescription().trim();
    if (!desc) return;

    this.aiLoading.set(true);
    this.aiError.set(null);
    this.aiPreview.set(null);

    this.entitySvc.inferSchema(desc).subscribe({
      next: res => {
        this.aiPreview.set(res.schema);
        this.step.set('ai-preview');
        this.aiLoading.set(false);
      },
      error: () => {
        this.aiError.set('AI inference failed. Check that ANTHROPIC_API_KEY is set.');
        this.aiLoading.set(false);
      },
    });
  }

  retryDescription(): void {
    this.step.set('ai-describe');
    this.aiPreview.set(null);
    this.aiError.set(null);
  }

  createEntity(): void {
    const schema = this.aiPreview();
    if (!schema) return;

    this.creating.set(true);

    const payload = {
      display_name: schema.display_name,
      slug: schema.slug,
      schema_definition: schema.schema_definition.map(f => ({
        name: f.name,
        type: f.type,
        required: f.required,
        ...(f.type === 'select' ? { options: f.options ?? [] } : {}),
      })),
    };

    this.entitySvc.create(payload).subscribe({
      next: entity => {
        this.onboarding.dismiss();
        this.router.navigate(['/dashboard/entities', entity.slug, 'data']);
      },
      error: () => {
        this.creating.set(false);
        this.aiError.set('Failed to create entity. Try again.');
        this.step.set('ai-preview');
      },
    });
  }
}
