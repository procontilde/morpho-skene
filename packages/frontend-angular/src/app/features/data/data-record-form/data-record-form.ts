import { TranslatePipe } from '@ngx-translate/core';
import { Component, OnInit, computed, signal } from '@angular/core';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { EntityService, VirtualEntity, EntityRelationship } from '../../../core/services/entity.service';
import { DataService, VirtualData } from '../../../core/services/data.service';
import { WorkspaceSettingsService } from '../../../core/services/workspace-settings.service';
import { DynamicForm } from '../../../shared/dynamic-form/dynamic-form';
import { ChatPanel } from '../chat-panel/chat-panel';

@Component({
  selector: 'app-data-record-form',
  imports: [RouterLink, DynamicForm, TranslatePipe, ChatPanel],
  templateUrl: './data-record-form.html',
  styleUrl: './data-record-form.scss',
})
export class DataRecordForm implements OnInit {
  entitySlug = '';
  recordIdStr: string | null = null;

  entity = signal<VirtualEntity | null>(null);
  initialData = signal<Record<string, unknown>>({});
  saving = signal(false);
  serverErrors = signal<Record<string, string[]>>({});
  loadError = signal<string | null>(null);
  relatedRecords = signal<Map<string, VirtualData[]>>(new Map());

  pivotAttached = signal<Record<string, VirtualData[] | undefined>>({});
  pivotAvailable = signal<Record<string, VirtualData[] | undefined>>({});
  pivotSelected = signal<Record<string, string | undefined>>({});

  pivotRelationships = computed(() =>
    (this.entity()?.relationships ?? []).filter(
      (r): r is EntityRelationship & { via: 'pivot' } => r.type === 'belongsToMany' && r.via === 'pivot'
    )
  );

  // Syllabic key state (only for authorised workspaces in silabic mode).
  keyMode = signal<'numeric' | 'silabic'>('numeric');
  silabicAuthorized = signal(false);
  claveModalOpen = signal(false);
  claveOptionList = signal<string[]>([]);
  familyClave = signal<string | null>(null);
  private pendingContent: Record<string, unknown> | null = null;

  get isEdit(): boolean { return this.recordIdStr !== null; }

  /** Surname field name in this module's schema, if any. */
  private apellidosField(): string | null {
    const f = (this.entity()?.schema_definition ?? []).find(f => /apellid|surname|last_?name/i.test(f.name));
    return f?.name ?? null;
  }

  constructor(
    private route: ActivatedRoute,
    private router: Router,
    private entitySvc: EntityService,
    private dataSvc: DataService,
    private settingsSvc: WorkspaceSettingsService,
  ) {}

  ngOnInit(): void {
    this.entitySlug = this.route.snapshot.paramMap.get('slug') ?? '';
    this.recordIdStr = this.route.snapshot.paramMap.get('id');

    this.settingsSvc.get().subscribe({
      next: s => {
        this.keyMode.set(s.key_mode ?? 'numeric');
        this.silabicAuthorized.set(!!s.silabic_key_authorized);
      },
    });

    this.entitySvc.get(this.entitySlug).subscribe({
      next: entity => {
        this.entity.set(entity);
        this.loadRelatedRecords(entity);
        if (this.recordIdStr !== null) {
          this.dataSvc.get(this.entitySlug, this.recordIdStr).subscribe({
            next: record => this.initialData.set(record.content),
            error: () => this.loadError.set('Failed to load record.'),
          });
          this.loadPivotData(entity);
        }
      },
      error: () => this.loadError.set('Failed to load entity.'),
    });
  }

  private loadRelatedRecords(entity: VirtualEntity): void {
    const relFields = entity.schema_definition.filter(f => f.name.endsWith('_ids'));
    if (relFields.length === 0) return;

    for (const field of relFields) {
      const targetSlug = field.name.replace(/_ids$/, '');
      this.dataSvc.list(targetSlug).subscribe({
        next: res => {
          this.relatedRecords.update(m => {
            const next = new Map(m);
            next.set(field.name, res.data);
            return next;
          });
        },
        error: () => {},
      });
    }
  }

  private loadPivotData(entity: VirtualEntity): void {
    const pivotRels = entity.relationships.filter(r => r.type === 'belongsToMany' && r.via === 'pivot');
    if (!pivotRels.length || this.recordIdStr === null) return;

    this.dataSvc.getWithIncludes(this.entitySlug, this.recordIdStr, pivotRels.map(r => r.target)).subscribe({
      next: record => {
        const attached: Record<string, VirtualData[]> = {};
        for (const rel of pivotRels) {
          attached[rel.target] = (record as any)._relations?.[rel.target] ?? [];
        }
        this.pivotAttached.set(attached);
      },
    });

    for (const rel of pivotRels) {
      this.dataSvc.list(rel.target).subscribe({
        next: res => this.pivotAvailable.update(m => ({ ...m, [rel.target]: res.data })),
      });
    }
  }

  getRecordLabel(record: VirtualData): string {
    const first = Object.values(record.content ?? {}).find(v => typeof v === 'string' && (v as string).length > 0);
    return first ? String(first) : `#${record.id}`;
  }

  onPivotSelectChange(targetSlug: string, event: Event): void {
    const value = (event.target as HTMLSelectElement).value;
    this.pivotSelected.update(m => ({ ...m, [targetSlug]: value }));
  }

  doAttach(targetSlug: string): void {
    const targetId = this.pivotSelected()[targetSlug];
    if (!targetId || this.recordIdStr === null) return;

    this.dataSvc.attachPivot(this.entitySlug, this.recordIdStr, targetSlug, targetId).subscribe({
      next: () => {
        const newRecord = (this.pivotAvailable()[targetSlug] ?? []).find(r => r.id === targetId);
        if (newRecord) {
          this.pivotAttached.update(m => ({ ...m, [targetSlug]: [...(m[targetSlug] ?? []), newRecord] }));
        }
        this.pivotSelected.update(m => ({ ...m, [targetSlug]: '' }));
      },
      error: () => alert('Attach failed.'),
    });
  }

  doDetach(targetSlug: string, targetId: string): void {
    if (this.recordIdStr === null) return;
    this.dataSvc.detachPivot(this.entitySlug, this.recordIdStr, targetSlug, targetId).subscribe({
      next: () => {
        this.pivotAttached.update(m => ({
          ...m,
          [targetSlug]: (m[targetSlug] ?? []).filter(r => r.id !== targetId),
        }));
      },
      error: () => alert('Detach failed.'),
    });
  }

  /** True when this record should prompt the user to pick a syllabic key. */
  private needsSilabicKey(content: Record<string, unknown>): boolean {
    const field = this.apellidosField();
    return (
      !this.isEdit &&
      this.silabicAuthorized() &&
      this.keyMode() === 'silabic' &&
      !!field &&
      String(content[field] ?? '').trim() !== ''
    );
  }

  onSubmit(content: Record<string, unknown>): void {
    if (this.needsSilabicKey(content)) {
      this.openClaveModal(content);
      return;
    }
    this.persist(content);
  }

  private openClaveModal(content: Record<string, unknown>): void {
    this.pendingContent = content;
    const apellidos = String(content[this.apellidosField()!] ?? '');
    this.claveOptionList.set([]);
    this.familyClave.set(null);
    this.claveModalOpen.set(true);

    this.dataSvc.claveOptions(this.entitySlug, apellidos).subscribe({
      next: res => {
        this.claveOptionList.set(res.options);
        this.familyClave.set(res.family_clave);
      },
    });
  }

  chooseClave(clave: string): void {
    if (!this.pendingContent) return;
    this.claveModalOpen.set(false);
    this.persist(this.pendingContent, clave);
    this.pendingContent = null;
  }

  cancelClave(): void {
    this.claveModalOpen.set(false);
    this.pendingContent = null;
  }

  private persist(content: Record<string, unknown>, clave?: string): void {
    this.saving.set(true);
    this.serverErrors.set({});

    const req$ = this.isEdit
      ? this.dataSvc.update(this.entitySlug, this.recordIdStr!, content)
      : this.dataSvc.create(this.entitySlug, content, clave);

    req$.subscribe({
      next: () => this.router.navigate([`/dashboard/entities/${this.entitySlug}/data`]),
      error: err => {
        this.saving.set(false);
        if (err.status === 422) this.serverErrors.set(err.error.errors ?? {});
      },
    });
  }

  onCancel(): void {
    this.router.navigate([`/dashboard/entities/${this.entitySlug}/data`]);
  }
}
