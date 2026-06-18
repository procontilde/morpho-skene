import { TestBed } from '@angular/core/testing';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { provideHttpClient } from '@angular/common/http';
import { NotificationService } from './notification.service';
import { TenantService } from './tenant.service';

const mockTenant = { slug: 'test', apiBase: 'http://test.localhost/api' };

const setup = () => {
  TestBed.configureTestingModule({
    providers: [
      provideHttpClient(),
      provideHttpClientTesting(),
      { provide: TenantService, useValue: mockTenant },
    ],
  });
  return {
    service: TestBed.inject(NotificationService),
    http: TestBed.inject(HttpTestingController),
  };
};

describe('NotificationService', () => {
  afterEach(() => TestBed.inject(HttpTestingController).verify());

  it('refreshUnreadCount updates the signal', () => {
    const { service, http } = setup();
    service.refreshUnreadCount().subscribe();

    http.expectOne('http://test.localhost/api/notifications/unread-count').flush({ count: 5 });
    expect(service.unreadCount()).toBe(5);
  });

  it('markRead decrements the unread signal', () => {
    const { service, http } = setup();
    service.refreshUnreadCount().subscribe();
    http.expectOne('http://test.localhost/api/notifications/unread-count').flush({ count: 2 });

    service.markRead('abc').subscribe();
    http.expectOne('http://test.localhost/api/notifications/abc/read').flush({ message: 'ok' });

    expect(service.unreadCount()).toBe(1);
  });

  it('markAllRead resets the unread signal to zero', () => {
    const { service, http } = setup();
    service.refreshUnreadCount().subscribe();
    http.expectOne('http://test.localhost/api/notifications/unread-count').flush({ count: 9 });

    service.markAllRead().subscribe();
    http.expectOne('http://test.localhost/api/notifications/read-all').flush({ message: 'ok' });

    expect(service.unreadCount()).toBe(0);
  });

  it('saveRule posts to /reminder-rules', () => {
    const { service, http } = setup();
    service.saveRule({ entity_slug: 'citas', date_field: 'fecha', lead_minutes: 120 }).subscribe();

    const req = http.expectOne('http://test.localhost/api/reminder-rules');
    expect(req.request.method).toBe('POST');
    expect(req.request.body.date_field).toBe('fecha');
    req.flush({ id: 'r1', date_field: 'fecha' });
  });

  it('calendarSubscribeUrl fetches the webcal link', () => {
    const { service, http } = setup();
    let webcal = '';
    service.calendarSubscribeUrl().subscribe(r => (webcal = r.webcal));

    http.expectOne('http://test.localhost/api/calendar/subscribe')
        .flush({ url: 'http://x/api/calendar/t.ics', webcal: 'webcal://x/api/calendar/t.ics' });
    expect(webcal).toContain('webcal://');
  });
});
