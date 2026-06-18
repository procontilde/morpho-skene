import { TranslatePipe } from '@ngx-translate/core';
import { Component, OnInit, signal } from '@angular/core';
import { DatePipe } from '@angular/common';
import { AdminService, AdminWorkspace } from '../../../core/services/admin.service';

@Component({
  selector: 'app-workspace-list',
  imports: [DatePipe, TranslatePipe],
  templateUrl: './workspace-list.html',
  styleUrl: './workspace-list.scss',
})
export class WorkspaceList implements OnInit {
  workspaces = signal<AdminWorkspace[]>([]);
  loading    = signal(true);
  error      = signal<string | null>(null);
  busy       = signal<string | null>(null);

  constructor(private svc: AdminService) {}

  ngOnInit(): void {
    this.load();
  }

  private load(): void {
    this.loading.set(true);
    this.error.set(null);
    this.svc.getWorkspaces().subscribe({
      next: res => { this.workspaces.set(res.data); this.loading.set(false); },
      error: ()  => { this.error.set('Failed to load workspaces.'); this.loading.set(false); },
    });
  }

  disable(workspace: AdminWorkspace): void {
    if (!confirm(`Disable "${workspace.name}"? Users will lose access immediately.`)) return;
    this.busy.set(workspace.id);
    this.svc.disableWorkspace(workspace.id).subscribe({
      next: () => { this.busy.set(null); this.load(); },
      error: () => { this.busy.set(null); alert('Failed to disable workspace.'); },
    });
  }

  enable(workspace: AdminWorkspace): void {
    this.busy.set(workspace.id);
    this.svc.enableWorkspace(workspace.id).subscribe({
      next: () => { this.busy.set(null); this.load(); },
      error: () => { this.busy.set(null); alert('Failed to enable workspace.'); },
    });
  }
}
