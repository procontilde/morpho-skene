import { DatePipe } from '@angular/common';
import { Component, OnDestroy, OnInit, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { TranslatePipe } from '@ngx-translate/core';
import { AppNotification, NotificationService } from '../../core/services/notification.service';

@Component({
  selector: 'app-notification-bell',
  imports: [RouterLink, TranslatePipe, DatePipe],
  templateUrl: './notification-bell.html',
  styleUrl: './notification-bell.scss',
})
export class NotificationBell implements OnInit, OnDestroy {
  readonly open          = signal(false);
  readonly loading       = signal(false);
  readonly notifications = signal<AppNotification[]>([]);

  private pollHandle?: ReturnType<typeof setInterval>;
  private static readonly POLL_MS = 60_000;

  constructor(readonly notify: NotificationService) {}

  ngOnInit(): void {
    this.notify.refreshUnreadCount().subscribe();
    this.pollHandle = setInterval(
      () => this.notify.refreshUnreadCount().subscribe(),
      NotificationBell.POLL_MS,
    );
  }

  ngOnDestroy(): void {
    if (this.pollHandle) clearInterval(this.pollHandle);
  }

  toggle(): void {
    const next = !this.open();
    this.open.set(next);
    if (next) this.load();
  }

  close(): void { this.open.set(false); }

  private load(): void {
    this.loading.set(true);
    this.notify.list().subscribe({
      next: res => { this.notifications.set(res.data); this.loading.set(false); },
      error: () => this.loading.set(false),
    });
  }

  markRead(n: AppNotification): void {
    if (n.read_at) return;
    this.notify.markRead(n.id).subscribe(() => {
      this.notifications.update(list =>
        list.map(item => item.id === n.id ? { ...item, read_at: new Date().toISOString() } : item),
      );
    });
  }

  markAllRead(): void {
    this.notify.markAllRead().subscribe(() => {
      const now = new Date().toISOString();
      this.notifications.update(list => list.map(item => ({ ...item, read_at: item.read_at ?? now })));
    });
  }
}
