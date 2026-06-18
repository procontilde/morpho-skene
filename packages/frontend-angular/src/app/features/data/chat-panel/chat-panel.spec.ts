import { TestBed } from '@angular/core/testing';
import { signal } from '@angular/core';
import { ChatPanel } from './chat-panel';
import { ChatService } from '../../../core/services/chat.service';
import { AuthService } from '../../../core/services/auth.service';

const participants = signal([
  { id: 'p1', thread_id: 't1', user_id: '1', user: { id: '1', name: 'Fernández', email: 'f@x.com' } },
  { id: 'p2', thread_id: 't1', user_id: '2', user: { id: '2', name: 'Ferreiro', email: 'r@x.com' } },
  { id: 'p3', thread_id: 't1', user_id: '3', user: { id: '3', name: 'Gómez', email: 'g@x.com' } },
]);

const chatStub = {
  participants,
  thread: signal(null),
  messages: signal([]),
  reset: () => {},
};

const authStub = {
  isAdmin: signal(false),
  user: signal(null),
};

const make = (): ChatPanel => {
  TestBed.configureTestingModule({
    providers: [
      ChatPanel,
      { provide: ChatService, useValue: chatStub },
      { provide: AuthService, useValue: authStub },
    ],
  });
  return TestBed.inject(ChatPanel);
};

describe('ChatPanel @mentions', () => {
  it('opens the picker and filters members when typing @', () => {
    const c = make();
    c.onDraftChange('hola @Fer');

    expect(c.mentionOpen()).toBe(true);
    expect(c.mentionMatches()).toEqual(['Fernández', 'Ferreiro']);
  });

  it('lists all members for a bare @', () => {
    const c = make();
    c.onDraftChange('@');

    expect(c.mentionMatches()).toEqual(['Fernández', 'Ferreiro', 'Gómez']);
  });

  it('does not open without a trailing @token', () => {
    const c = make();
    c.onDraftChange('just text');

    expect(c.mentionOpen()).toBe(false);
    expect(c.mentionMatches()).toEqual([]);
  });

  it('pickMention replaces the trailing token and closes', () => {
    const c = make();
    c.onDraftChange('oye @Fer');
    c.pickMention('Fernández');

    expect(c.draft()).toBe('oye @Fernández ');
    expect(c.mentionOpen()).toBe(false);
  });

  it('only the last @token is treated as a mention', () => {
    const c = make();
    c.onDraftChange('@Fernández gracias @Góm');

    expect(c.mentionMatches()).toEqual(['Gómez']);
    c.pickMention('Gómez');
    expect(c.draft()).toBe('@Fernández gracias @Gómez ');
  });
});
