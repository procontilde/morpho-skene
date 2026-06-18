import { DatePipe } from '@angular/common';
import { Component, OnDestroy, OnInit, computed, inject, input, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { TranslatePipe } from '@ngx-translate/core';
import { AuthService } from '../../../core/services/auth.service';
import { ChatService, WorkspaceMember } from '../../../core/services/chat.service';

/**
 * Per-lead chat panel embedded in the record detail. Admins activate the chat
 * and manage its participant allow-list; listed participants exchange messages
 * in real time over Reverb.
 */
@Component({
  selector: 'app-chat-panel',
  imports: [FormsModule, TranslatePipe, DatePipe],
  templateUrl: './chat-panel.html',
  styleUrl: './chat-panel.scss',
})
export class ChatPanel implements OnInit, OnDestroy {
  private chat = inject(ChatService);
  private auth = inject(AuthService);

  readonly entitySlug = input.required<string>();
  readonly recordId = input.required<string>();

  readonly loading = signal(true);
  readonly notActivated = signal(false);
  readonly draft = signal('');
  readonly managing = signal(false);
  readonly candidates = signal<WorkspaceMember[]>([]);

  readonly thread = this.chat.thread;
  readonly messages = this.chat.messages;
  readonly participants = this.chat.participants;

  readonly isAdmin = this.auth.isAdmin;
  readonly myId = computed(() => this.auth.user()?.id ?? null);

  // ---- @mention autocomplete --------------------------------------------
  readonly mentionOpen = signal(false);
  private readonly mentionQuery = signal('');

  /** Matches the trailing "@partial" token at the end of the draft. */
  private static readonly MENTION_RE = /(^|\s)@([^\s@]*)$/u;

  /** Chat members matching the current @query (deduped, capped). */
  readonly mentionMatches = computed<string[]>(() => {
    if (!this.mentionOpen()) return [];
    const q = this.mentionQuery().toLowerCase();
    const names = this.participants()
      .map(p => p.user?.name)
      .filter((n): n is string => !!n && n.toLowerCase().includes(q));
    return [...new Set(names)].slice(0, 6);
  });

  /** Recompute mention state on every keystroke. */
  onDraftChange(value: string): void {
    this.draft.set(value);
    const m = value.match(ChatPanel.MENTION_RE);
    if (m) {
      this.mentionQuery.set(m[2]);
      this.mentionOpen.set(true);
    } else {
      this.mentionOpen.set(false);
    }
  }

  /** Replace the trailing @token with the chosen member's name. */
  pickMention(name: string): void {
    this.draft.update(v => v.replace(ChatPanel.MENTION_RE, `$1@${name} `));
    this.mentionOpen.set(false);
  }

  /** Enter while the picker is open selects the first match instead of sending. */
  onEnter(event: Event): void {
    const matches = this.mentionMatches();
    if (this.mentionOpen() && matches.length) {
      event.preventDefault();
      this.pickMention(matches[0]);
    }
  }

  ngOnInit(): void {
    this.chat.show(this.entitySlug(), this.recordId()).subscribe({
      next: () => {
        this.loading.set(false);
        const t = this.thread();
        if (t) this.chat.connect(t.id);
      },
      error: err => {
        this.loading.set(false);
        if (err.status === 404) this.notActivated.set(true);
      },
    });
  }

  ngOnDestroy(): void {
    this.chat.reset();
  }

  activate(): void {
    this.chat.activate(this.entitySlug(), this.recordId()).subscribe({
      next: () => {
        this.notActivated.set(false);
        const t = this.thread();
        if (t) {
          this.chat.connect(t.id);
          // Pull history + participants now that the thread exists.
          this.chat.show(this.entitySlug(), this.recordId()).subscribe();
        }
      },
    });
  }

  deactivate(): void {
    const t = this.thread();
    if (t) this.chat.deactivate(t.id).subscribe();
  }

  send(): void {
    const t = this.thread();
    const body = this.draft().trim();
    if (!t || !t.is_active || !body) return;
    this.chat.send(t.id, body).subscribe({ next: () => this.draft.set('') });
  }

  toggleManage(): void {
    const next = !this.managing();
    this.managing.set(next);
    const t = this.thread();
    if (next && t) {
      this.chat.listParticipants(t.id).subscribe();
      this.chat.candidates(t.id).subscribe({ next: list => this.candidates.set(list) });
    }
  }

  add(userId: string): void {
    const t = this.thread();
    if (!t) return;
    this.chat.addParticipant(t.id, userId).subscribe({
      next: () => {
        this.candidates.update(list => list.filter(c => c.id !== userId));
        this.chat.listParticipants(t.id).subscribe();
      },
    });
  }

  remove(userId: string): void {
    const t = this.thread();
    if (!t || userId === this.myId()) return; // never remove yourself by accident
    this.chat.removeParticipant(t.id, userId).subscribe({
      next: () => {
        this.chat.listParticipants(t.id).subscribe();
        this.chat.candidates(t.id).subscribe({ next: list => this.candidates.set(list) });
      },
    });
  }
}
