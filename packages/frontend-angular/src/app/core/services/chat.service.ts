import { Injectable, signal } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable, tap } from 'rxjs';
import { TenantService } from './tenant.service';
import { EchoService } from '../realtime/echo.service';
import { Paginated } from './notification.service';

export interface ChatThread {
  id: string;
  virtual_data_id: string;
  created_by: string | null;
  is_active: boolean;
}

export interface ChatMessage {
  id: string;
  thread_id: string;
  user_id: string;
  body: string;
  created_at: string;
  author_name?: string;
}

export interface ChatParticipant {
  id: string;
  thread_id: string;
  user_id: string;
  user?: { id: string; name: string; email: string };
}

export interface WorkspaceMember {
  id: string;
  name: string;
  email: string;
  role: string;
}

interface ChatShowResponse {
  thread: ChatThread;
  participants: ChatParticipant[];
  messages: Paginated<ApiMessage>;
}

/** Message as returned by the REST layer (author is an object). */
interface ApiMessage extends Omit<ChatMessage, 'author_name'> {
  author?: { id: string; name: string };
}

/** Message as delivered over the broadcast channel (author is a name string). */
interface BroadcastMessage extends Omit<ChatMessage, 'author_name'> {
  author?: string;
}

/**
 * Chat for a single lead. Holds the live message list as a signal: connect()
 * loads history and subscribes to the Reverb channel; new messages append in
 * real time. The component stays thin.
 */
@Injectable({ providedIn: 'root' })
export class ChatService {
  readonly thread = signal<ChatThread | null>(null);
  readonly participants = signal<ChatParticipant[]>([]);
  readonly messages = signal<ChatMessage[]>([]);

  private channelThreadId: string | null = null;

  constructor(
    private http: HttpClient,
    private tenant: TenantService,
    private echo: EchoService,
  ) {}

  private get base(): string { return this.tenant.apiBase; }

  // ---- REST ---------------------------------------------------------------

  /** Fetch the lead's thread + history. 404 means chat is not activated. */
  show(entitySlug: string, recordId: string): Observable<ChatShowResponse> {
    return this.http
      .get<ChatShowResponse>(`${this.base}/data/${entitySlug}/${recordId}/chat`)
      .pipe(tap(res => {
        this.thread.set(res.thread);
        this.participants.set(res.participants);
        this.messages.set(res.messages.data.map(m => this.fromApi(m)));
      }));
  }

  activate(entitySlug: string, recordId: string): Observable<{ thread: ChatThread }> {
    return this.http
      .post<{ thread: ChatThread }>(`${this.base}/data/${entitySlug}/${recordId}/chat/activate`, {})
      .pipe(tap(res => this.thread.set(res.thread)));
  }

  deactivate(threadId: string): Observable<{ thread: ChatThread }> {
    return this.http
      .post<{ thread: ChatThread }>(`${this.base}/chat/threads/${threadId}/deactivate`, {})
      .pipe(tap(res => this.thread.set(res.thread)));
  }

  send(threadId: string, body: string): Observable<ApiMessage> {
    return this.http
      .post<ApiMessage>(`${this.base}/chat/threads/${threadId}/messages`, { body })
      // Append our own message immediately — the channel broadcasts toOthers().
      .pipe(tap(msg => this.appendUnique(this.fromApi(msg))));
  }

  listParticipants(threadId: string): Observable<ChatParticipant[]> {
    return this.http
      .get<ChatParticipant[]>(`${this.base}/chat/threads/${threadId}/participants`)
      .pipe(tap(list => this.participants.set(list)));
  }

  /** Workspace members not yet in the thread — the add-participant picker. */
  candidates(threadId: string): Observable<WorkspaceMember[]> {
    return this.http.get<WorkspaceMember[]>(`${this.base}/chat/threads/${threadId}/candidates`);
  }

  addParticipant(threadId: string, userId: string): Observable<ChatParticipant> {
    return this.http.post<ChatParticipant>(
      `${this.base}/chat/threads/${threadId}/participants`,
      { user_id: userId },
    );
  }

  removeParticipant(threadId: string, userId: string): Observable<{ message: string }> {
    return this.http.delete<{ message: string }>(
      `${this.base}/chat/threads/${threadId}/participants/${userId}`,
    );
  }

  // ---- Realtime -----------------------------------------------------------

  /** Subscribe to the thread's private channel; new messages append live. */
  connect(threadId: string): void {
    if (this.channelThreadId === threadId) return;
    this.disconnect();
    this.channelThreadId = threadId;
    this.echo.listen<BroadcastMessage>(`chat.thread.${threadId}`, 'message.sent', msg => {
      this.appendUnique(this.fromBroadcast(msg));
    });
  }

  disconnect(): void {
    if (this.channelThreadId) {
      this.echo.leave(`chat.thread.${this.channelThreadId}`);
      this.channelThreadId = null;
    }
  }

  /** Clear all in-memory state (e.g. when navigating away). */
  reset(): void {
    this.disconnect();
    this.thread.set(null);
    this.participants.set([]);
    this.messages.set([]);
  }

  // ---- helpers ------------------------------------------------------------

  private fromApi(m: ApiMessage): ChatMessage {
    return { ...m, author_name: m.author?.name };
  }

  private fromBroadcast(m: BroadcastMessage): ChatMessage {
    return { ...m, author_name: m.author };
  }

  private appendUnique(msg: ChatMessage): void {
    this.messages.update(list => (list.some(m => m.id === msg.id) ? list : [...list, msg]));
  }
}
