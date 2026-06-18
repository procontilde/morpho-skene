import { TestBed } from '@angular/core/testing';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { provideHttpClient } from '@angular/common/http';
import { ChatService } from './chat.service';
import { TenantService } from './tenant.service';
import { EchoService } from '../realtime/echo.service';

const mockTenant = { slug: 'test', apiBase: 'http://test.localhost/api' };

// Capture the channel handler so tests can simulate inbound broadcasts.
class EchoStub {
  handler: ((p: unknown) => void) | null = null;
  listen<T>(_c: string, _e: string, h: (p: T) => void): void {
    this.handler = h as (p: unknown) => void;
  }
  leave(): void {}
}

const setup = () => {
  const echo = new EchoStub();
  TestBed.configureTestingModule({
    providers: [
      provideHttpClient(),
      provideHttpClientTesting(),
      { provide: TenantService, useValue: mockTenant },
      { provide: EchoService, useValue: echo },
    ],
  });
  return {
    service: TestBed.inject(ChatService),
    http: TestBed.inject(HttpTestingController),
    echo,
  };
};

const base = 'http://test.localhost/api';

describe('ChatService', () => {
  afterEach(() => TestBed.inject(HttpTestingController).verify());

  it('show loads thread, participants and normalises message authors', () => {
    const { service, http } = setup();
    service.show('leads', 'lead-1').subscribe();

    http.expectOne(`${base}/data/leads/lead-1/chat`).flush({
      thread: { id: 't1', virtual_data_id: 'lead-1', created_by: '1', is_active: true },
      participants: [{ id: 'p1', thread_id: 't1', user_id: '1' }],
      messages: { data: [{ id: 'm1', thread_id: 't1', user_id: '1', body: 'hi', created_at: 'now', author: { id: '1', name: 'Ana' } }] },
    });

    expect(service.thread()?.id).toBe('t1');
    expect(service.participants().length).toBe(1);
    expect(service.messages()[0].author_name).toBe('Ana');
  });

  it('send appends the posted message immediately', () => {
    const { service, http } = setup();
    service.send('t1', 'hola').subscribe();

    http.expectOne(`${base}/chat/threads/t1/messages`).flush({
      id: 'm2', thread_id: 't1', user_id: '1', body: 'hola', created_at: 'now', author: { id: '1', name: 'Ana' },
    });

    expect(service.messages().map(m => m.id)).toContain('m2');
  });

  it('connect subscribes and inbound broadcasts append without duplicates', () => {
    const { service, echo } = setup();
    service.connect('t1');

    echo.handler!({ id: 'm9', thread_id: 't1', user_id: '2', body: 'yo', created_at: 'now', author: 'Luis' });
    echo.handler!({ id: 'm9', thread_id: 't1', user_id: '2', body: 'yo', created_at: 'now', author: 'Luis' });

    const ours = service.messages().filter(m => m.id === 'm9');
    expect(ours.length).toBe(1);
    expect(ours[0].author_name).toBe('Luis');
  });

  it('activate posts and stores the thread', () => {
    const { service, http } = setup();
    service.activate('leads', 'lead-1').subscribe();

    http.expectOne(`${base}/data/leads/lead-1/chat/activate`).flush({
      thread: { id: 't1', virtual_data_id: 'lead-1', created_by: '1', is_active: true },
    });

    expect(service.thread()?.is_active).toBe(true);
  });

  it('candidates hits the candidates endpoint', () => {
    const { service, http } = setup();
    service.candidates('t1').subscribe(res => expect(res.length).toBe(1));

    http.expectOne(`${base}/chat/threads/t1/candidates`).flush([
      { id: '2', name: 'Luis', email: 'l@x.com', role: 'user' },
    ]);
  });

  it('reset clears state', () => {
    const { service, http } = setup();
    service.show('leads', 'lead-1').subscribe();
    http.expectOne(`${base}/data/leads/lead-1/chat`).flush({
      thread: { id: 't1', virtual_data_id: 'lead-1', created_by: '1', is_active: true },
      participants: [],
      messages: { data: [] },
    });

    service.reset();
    expect(service.thread()).toBeNull();
    expect(service.messages().length).toBe(0);
  });
});
