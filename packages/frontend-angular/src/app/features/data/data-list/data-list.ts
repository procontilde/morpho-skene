import { TranslatePipe } from '@ngx-translate/core';
import { Component, OnInit, signal } from '@angular/core';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { EntityService, VirtualEntity } from '../../../core/services/entity.service';
import { DataService, VirtualData } from '../../../core/services/data.service';
import { AuthService } from '../../../core/services/auth.service';
import { DynamicTable } from '../../../shared/dynamic-table/dynamic-table';

@Component({
  selector: 'app-data-list',
  imports: [RouterLink, DynamicTable, TranslatePipe],
  templateUrl: './data-list.html',
  styleUrl: './data-list.scss',
})
export class DataList implements OnInit {
  entitySlug = '';
  entity = signal<VirtualEntity | null>(null);
  records = signal<VirtualData[]>([]);
  loading = signal(true);
  error = signal<string | null>(null);
  page = signal(1);
  lastPage = signal(1);
  readonly canWrite: () => boolean;

  constructor(
    private route: ActivatedRoute,
    private router: Router,
    private entitySvc: EntityService,
    private dataSvc: DataService,
    auth: AuthService,
  ) {
    this.canWrite = auth.canWrite;
  }

  ngOnInit(): void {
    this.entitySlug = this.route.snapshot.paramMap.get('slug') ?? '';
    this.entitySvc.get(this.entitySlug).subscribe({
      next: entity => {
        this.entity.set(entity);
        this.loadData(1);
      },
      error: () => {
        this.error.set('Failed to load entity.');
        this.loading.set(false);
      },
    });
  }

  loadData(page: number): void {
    this.loading.set(true);
    this.dataSvc.list(this.entitySlug, page).subscribe({
      next: res => {
        this.records.set(res.data);
        this.page.set(res.current_page);
        this.lastPage.set(res.last_page);
        this.loading.set(false);
      },
      error: () => {
        this.error.set('Failed to load records.');
        this.loading.set(false);
      },
    });
  }

  onPageChange(page: number): void {
    this.loadData(page);
  }

  onEdit(record: VirtualData): void {
    this.router.navigate([`/dashboard/entities/${this.entitySlug}/data/${record.id}/edit`]);
  }

  onDelete(record: VirtualData): void {
    const entity = this.entity();
    if (!confirm(`Delete record #${record.id}?`)) return;
    this.dataSvc.remove(this.entitySlug, record.id).subscribe({
      next: () => this.records.update(list => list.filter(r => r.id !== record.id)),
      error: () => alert('Delete failed.'),
    });
  }

  exportCsv(): void {
    this.dataSvc.exportCsv(this.entitySlug).subscribe({
      next: blob => {
        const url = URL.createObjectURL(blob);
        const a   = document.createElement('a');
        a.href     = url;
        a.download = `${this.entitySlug}-export.csv`;
        a.click();
        URL.revokeObjectURL(url);
      },
      error: () => alert('Export failed.'),
    });
  }
}
