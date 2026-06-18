import { Injectable, signal } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable, tap } from 'rxjs';
import { TenantService } from './tenant.service';

export interface AppNotificationData {
  kind: string;
  entity_slug?: string;
  entity_name?: string;
  record_id?: string;
  title?: string;
  when?: string;
  message: string;
}

export interface AppNotification {
  id: string;
  type: string;
  data: AppNotificationData;
  read_at: string | null;
  created_at: string;
}

export interface Paginated<T> {
  data: T[];
  total: number;
  per_page: number;
  current_page: number;
  last_page: number;
}

export interface ReminderRule {
  id: string;
  virtual_entity_id: string;
  date_field: string;
  title_field: string | null;
  assignee_field: string | null;
  lead_minutes: number;
  enabled: boolean;
  entity?: { id: string; slug: string; display_name: string };
}

export interface CreateReminderRule {
  entity_slug: string;
  date_field: string;
  title_field?: string | null;
  assignee_field?: string | null;
  lead_minutes?: number;
  enabled?: boolean;
}

export interface CalendarSubscription {
  url: string;
  webcal: string;
  show_detail: boolean;
}

@Injectable({ providedIn: 'root' })
export class NotificationService {
  /** Unread badge count, kept in sync by refreshUnreadCount(). */
  readonly unreadCount = signal(0);

  constructor(private http: HttpClient, private tenant: TenantService) {}

  private get base(): string { return this.tenant.apiBase; }

  list(): Observable<Paginated<AppNotification>> {
    return this.http.get<Paginated<AppNotification>>(`${this.base}/notifications`);
  }

  refreshUnreadCount(): Observable<{ count: number }> {
    return this.http.get<{ count: number }>(`${this.base}/notifications/unread-count`).pipe(
      tap(res => this.unreadCount.set(res.count)),
    );
  }

  markRead(id: string): Observable<{ message: string }> {
    return this.http.patch<{ message: string }>(`${this.base}/notifications/${id}/read`, {}).pipe(
      tap(() => this.unreadCount.update(c => Math.max(0, c - 1))),
    );
  }

  markAllRead(): Observable<{ message: string }> {
    return this.http.patch<{ message: string }>(`${this.base}/notifications/read-all`, {}).pipe(
      tap(() => this.unreadCount.set(0)),
    );
  }

  // ---- Reminder rules -----------------------------------------------------

  listRules(): Observable<{ data: ReminderRule[] }> {
    return this.http.get<{ data: ReminderRule[] }>(`${this.base}/reminder-rules`);
  }

  saveRule(rule: CreateReminderRule): Observable<ReminderRule> {
    return this.http.post<ReminderRule>(`${this.base}/reminder-rules`, rule);
  }

  deleteRule(id: string): Observable<{ message: string }> {
    return this.http.delete<{ message: string }>(`${this.base}/reminder-rules/${id}`);
  }

  // ---- Calendar -----------------------------------------------------------

  calendarSubscribeUrl(): Observable<CalendarSubscription> {
    return this.http.get<CalendarSubscription>(`${this.base}/calendar/subscribe`);
  }

  /** Rotate the token, invalidating any previously shared feed URL. */
  rotateCalendar(): Observable<CalendarSubscription> {
    return this.http.post<CalendarSubscription>(`${this.base}/calendar/rotate`, {});
  }

  /** Toggle whether the public feed exposes per-record detail (PHI). */
  setCalendarDetail(showDetail: boolean): Observable<{ show_detail: boolean }> {
    return this.http.patch<{ show_detail: boolean }>(`${this.base}/calendar/settings`, {
      show_detail: showDetail,
    });
  }
}
