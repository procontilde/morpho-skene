import { TranslatePipe } from '@ngx-translate/core';
import { Component, OnInit, signal } from '@angular/core';
import { Router, RouterLink } from '@angular/router';
import { EntityService, VirtualEntity } from '../../../core/services/entity.service';
import { OnboardingService } from '../../../core/services/onboarding.service';
import { AuthService } from '../../../core/services/auth.service';
import { EntityWizard } from '../entity-wizard/entity-wizard';

@Component({
  selector: 'app-entity-list',
  imports: [RouterLink, TranslatePipe, EntityWizard],
  templateUrl: './entity-list.html',
  styleUrl: './entity-list.scss',
})
export class EntityList implements OnInit {
  entities = signal<VirtualEntity[]>([]);
  loading = signal(true);
  error = signal<string | null>(null);
  showWizard = signal(false);
  readonly isAdmin: () => boolean;

  constructor(
    private svc: EntityService,
    private onboarding: OnboardingService,
    private router: Router,
    auth: AuthService,
  ) {
    this.isAdmin = auth.isAdmin;
  }

  ngOnInit(): void {
    this.svc.list().subscribe({
      next: res => {
        if (res.data.length === 0 && !this.onboarding.dismissed) {
          this.router.navigate(['/dashboard/onboarding/wizard']);
          return;
        }
        this.entities.set(res.data);
        this.loading.set(false);
      },
      error: () => {
        this.error.set('Failed to load entities.');
        this.loading.set(false);
      },
    });
  }

  onEntityCreated(entity: VirtualEntity): void {
    this.entities.update(list => [...list, entity]);
    this.showWizard.set(false);
  }

  openManual(): void {
    this.showWizard.set(false);
    this.router.navigate(['/dashboard/entities/new']);
  }

  delete(entity: VirtualEntity): void {
    if (!confirm(`Delete "${entity.display_name}"? This removes all its data.`)) return;

    this.svc.remove(entity.slug).subscribe({
      next: () => this.entities.update(list => list.filter(e => e.id !== entity.id)),
      error: () => alert('Delete failed.'),
    });
  }
}
