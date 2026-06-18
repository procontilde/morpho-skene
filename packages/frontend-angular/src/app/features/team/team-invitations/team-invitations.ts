import { Component, OnInit, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { HttpErrorResponse } from '@angular/common/http';
import { TranslatePipe } from '@ngx-translate/core';
import { Invitation, InvitationService } from '../../../core/services/invitation.service';

@Component({
  selector: 'app-team-invitations',
  imports: [FormsModule, TranslatePipe],
  templateUrl: './team-invitations.html',
  styleUrl: './team-invitations.scss',
})
export class TeamInvitations implements OnInit {
  invitations = signal<Invitation[]>([]);
  email = signal('');
  role = signal('user');
  errors = signal<Record<string, string[]>>({});
  loading = signal(false);
  copiedId = signal<string | null>(null);

  constructor(private invites: InvitationService) {}

  ngOnInit(): void {
    this.load();
  }

  fieldError(field: string): string | null {
    const msgs = this.errors()[field];
    return msgs?.length ? msgs[0] : null;
  }

  load(): void {
    this.invites.list().subscribe(res => this.invitations.set(res.data));
  }

  invite(): void {
    this.errors.set({});
    this.loading.set(true);

    this.invites.create(this.email(), this.role()).subscribe({
      next: () => {
        this.email.set('');
        this.role.set('user');
        this.loading.set(false);
        this.load();
      },
      error: (err: HttpErrorResponse) => {
        if (err.status === 422 && err.error?.errors) {
          this.errors.set(err.error.errors);
        } else {
          this.errors.set({ general: ['Could not create invitation.'] });
        }
        this.loading.set(false);
      },
    });
  }

  revoke(inv: Invitation): void {
    this.invites.revoke(inv.id).subscribe(() => this.load());
  }

  inviteLink(inv: Invitation): string {
    return `${window.location.origin}/register?invite=${inv.token}`;
  }

  copyLink(inv: Invitation): void {
    navigator.clipboard.writeText(this.inviteLink(inv)).then(() => {
      this.copiedId.set(inv.id);
      setTimeout(() => this.copiedId.set(null), 2000);
    });
  }
}
