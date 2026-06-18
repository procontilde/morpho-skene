import { TranslatePipe } from '@ngx-translate/core';
import { Component, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { AuthService } from '../../../core/services/auth.service';
import { TenantService } from '../../../core/services/tenant.service';

@Component({
  selector: 'app-login',
  imports: [FormsModule, RouterLink, TranslatePipe],
  templateUrl: './login.html',
  styleUrl: './login.scss',
})
export class Login {
  email = signal('');
  password = signal('');
  workspace = signal('');
  error = signal<string | null>(null);
  loading = signal(false);

  /** Shown only when the tenant is not resolved from a subdomain (mobile/PWA/bare API). */
  readonly showWorkspace: boolean;

  constructor(private auth: AuthService, private router: Router, private tenant: TenantService) {
    this.showWorkspace = !tenant.resolvedFromHost;
    this.workspace.set(tenant.slug ?? '');
  }

  submit(): void {
    if (this.showWorkspace) {
      const slug = this.workspace().trim();
      if (!slug) {
        this.error.set('Workspace is required.');
        return;
      }
      this.tenant.setWorkspace(slug);
    }

    this.error.set(null);
    this.loading.set(true);

    this.auth.login(this.email(), this.password()).subscribe({
      next: () => this.router.navigate(['/dashboard']),
      error: () => {
        this.error.set('Invalid credentials.');
        this.loading.set(false);
      },
    });
  }
}
