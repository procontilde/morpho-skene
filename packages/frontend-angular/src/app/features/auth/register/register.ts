import { TranslatePipe } from '@ngx-translate/core';
import { Component, OnInit, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { HttpErrorResponse } from '@angular/common/http';
import { AuthService } from '../../../core/services/auth.service';
import { InvitationService } from '../../../core/services/invitation.service';

@Component({
  selector: 'app-register',
  imports: [FormsModule, RouterLink, TranslatePipe],
  templateUrl: './register.html',
  styleUrl: './register.scss',
})
export class Register implements OnInit {
  name = signal('');
  email = signal('');
  password = signal('');
  passwordConfirmation = signal('');
  errors = signal<Record<string, string[]>>({});
  loading = signal(false);

  // Invite-only registration: token from ?invite=... query param.
  inviteToken = signal<string | null>(null);
  inviteMode = signal(false);
  inviteInvalid = signal(false);

  constructor(
    private auth: AuthService,
    private router: Router,
    private route: ActivatedRoute,
    private invitations: InvitationService,
  ) {}

  ngOnInit(): void {
    const token = this.route.snapshot.queryParamMap.get('invite');
    if (!token) {
      return;
    }

    this.inviteToken.set(token);
    this.invitations.lookup(token).subscribe({
      next: (invite) => {
        this.inviteMode.set(true);
        this.email.set(invite.email);
      },
      error: () => this.inviteInvalid.set(true),
    });
  }

  fieldError(field: string): string | null {
    const msgs = this.errors()[field];
    return msgs?.length ? msgs[0] : null;
  }

  submit(): void {
    this.errors.set({});
    this.loading.set(true);

    this.auth
      .register(
        this.name(),
        this.email(),
        this.password(),
        this.passwordConfirmation(),
        this.inviteToken() ?? undefined,
      )
      .subscribe({
        next: () => this.router.navigate(['/dashboard/onboarding']),
        error: (err: HttpErrorResponse) => {
          if (err.status === 422 && err.error?.errors) {
            this.errors.set(err.error.errors);
          } else {
            this.errors.set({ general: ['Registration failed. Please try again.'] });
          }
          this.loading.set(false);
        },
      });
  }
}
