import { Component, OnInit, computed, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { TranslatePipe } from '@ngx-translate/core';
import { EntityService, SchemaField, VirtualEntity } from '../../../core/services/entity.service';
import { NotificationService, ReminderRule } from '../../../core/services/notification.service';

@Component({
  selector: 'app-notification-settings',
  imports: [FormsModule, TranslatePipe],
  templateUrl: './notification-settings.html',
  styleUrl: './notification-settings.scss',
})
export class NotificationSettings implements OnInit {
  readonly entities = signal<VirtualEntity[]>([]);
  readonly rules    = signal<ReminderRule[]>([]);
  readonly webcal     = signal<string | null>(null);
  readonly showDetail = signal(false);
  readonly saving     = signal(false);
  readonly error      = signal<string | null>(null);

  // form state
  readonly entitySlug  = signal('');
  readonly dateField    = signal('');
  readonly titleField   = signal('');
  readonly assigneeField = signal('');
  readonly leadHours    = signal(24);

  /** Entities that actually have at least one date field. */
  readonly eligibleEntities = computed(() =>
    this.entities().filter(e => e.schema_definition.some(f => f.type === 'date')),
  );

  readonly selectedEntity = computed(() =>
    this.entities().find(e => e.slug === this.entitySlug()),
  );

  readonly dateFields = computed<SchemaField[]>(() =>
    this.selectedEntity()?.schema_definition.filter(f => f.type === 'date') ?? [],
  );

  readonly textFields = computed<SchemaField[]>(() =>
    this.selectedEntity()?.schema_definition.filter(f => f.type === 'string') ?? [],
  );

  constructor(private entityService: EntityService, private notify: NotificationService) {}

  ngOnInit(): void {
    this.entityService.list().subscribe(res => this.entities.set(res.data));
    this.loadRules();
  }

  private loadRules(): void {
    this.notify.listRules().subscribe(res => this.rules.set(res.data));
  }

  onEntityChange(slug: string): void {
    this.entitySlug.set(slug);
    this.dateField.set(this.dateFields()[0]?.name ?? '');
    this.titleField.set('');
    this.assigneeField.set('');
  }

  saveRule(): void {
    if (!this.entitySlug() || !this.dateField()) return;
    this.saving.set(true);
    this.error.set(null);

    this.notify.saveRule({
      entity_slug:    this.entitySlug(),
      date_field:     this.dateField(),
      title_field:    this.titleField() || null,
      assignee_field: this.assigneeField() || null,
      lead_minutes:   this.leadHours() * 60,
    }).subscribe({
      next: () => { this.saving.set(false); this.loadRules(); },
      error: err => {
        this.saving.set(false);
        this.error.set(err?.error?.errors?.date_field?.[0] ?? 'Error');
      },
    });
  }

  deleteRule(id: string): void {
    this.notify.deleteRule(id).subscribe(() => this.loadRules());
  }

  subscribeCalendar(): void {
    this.notify.calendarSubscribeUrl().subscribe(res => {
      this.webcal.set(res.webcal);
      this.showDetail.set(res.show_detail);
    });
  }

  rotateCalendar(): void {
    this.notify.rotateCalendar().subscribe(res => {
      this.webcal.set(res.webcal);
      this.showDetail.set(res.show_detail);
    });
  }

  toggleDetail(value: boolean): void {
    this.showDetail.set(value);
    this.notify.setCalendarDetail(value).subscribe();
  }

  copyWebcal(): void {
    const url = this.webcal();
    if (url) navigator.clipboard?.writeText(url);
  }
}
