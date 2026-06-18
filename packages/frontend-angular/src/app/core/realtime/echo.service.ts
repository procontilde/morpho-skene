import { Injectable, OnDestroy } from '@angular/core';
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
import { AuthService } from '../services/auth.service';
import { TenantService } from '../services/tenant.service';
import { reverbConfig } from './reverb.config';

// laravel-echo expects Pusher on the global scope when using the Reverb/Pusher
// protocol.
(window as unknown as { Pusher: typeof Pusher }).Pusher = Pusher;

/**
 * Thin wrapper over laravel-echo configured for Reverb. The connection is
 * created lazily on first use, so users who never open a chat pay no socket.
 * Channel auth reuses the Sanctum token + tenant header (same as the HTTP
 * interceptor) against /api/broadcasting/auth.
 */
@Injectable({ providedIn: 'root' })
export class EchoService implements OnDestroy {
  private echo: Echo<'reverb'> | null = null;

  constructor(private auth: AuthService, private tenant: TenantService) {}

  /** Build (once) and return the Echo instance. */
  private instance(): Echo<'reverb'> {
    if (this.echo) return this.echo;

    const cfg = reverbConfig();
    const headers: Record<string, string> = {
      'X-Locale': localStorage.getItem('ms_lang') ?? 'en',
    };
    const token = this.auth.token();
    if (token) headers['Authorization'] = `Bearer ${token}`;
    if (this.tenant.slug) headers['X-Workspace'] = this.tenant.slug;

    this.echo = new Echo({
      broadcaster: 'reverb',
      key: cfg.key,
      wsHost: cfg.host,
      wsPort: cfg.port,
      wssPort: cfg.port,
      forceTLS: cfg.scheme === 'https',
      enabledTransports: ['ws', 'wss'],
      authEndpoint: `${this.tenant.apiBase}/broadcasting/auth`,
      auth: { headers },
    });

    return this.echo;
  }

  /** Subscribe to a private channel and run `handler` on the named event. */
  listen<T>(channel: string, event: string, handler: (payload: T) => void): void {
    this.instance().private(channel).listen(`.${event}`, handler);
  }

  /** Leave a channel (stops listening + unsubscribes). */
  leave(channel: string): void {
    this.echo?.leave(`private-${channel}`);
  }

  /** Tear down the whole connection (e.g. on logout). */
  disconnect(): void {
    this.echo?.disconnect();
    this.echo = null;
  }

  ngOnDestroy(): void {
    this.disconnect();
  }
}
