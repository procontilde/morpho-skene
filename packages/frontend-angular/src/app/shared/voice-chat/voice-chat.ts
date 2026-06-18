import {
  Component, signal, computed, effect,
  ViewChild, ElementRef, inject,
} from '@angular/core';
import { FormsModule } from '@angular/forms';
import { TranslatePipe } from '@ngx-translate/core';
import { VoiceAgentService, ChatMessage } from '../../core/services/voice-agent.service';

@Component({
  selector: 'app-voice-chat',
  standalone: true,
  imports: [FormsModule, TranslatePipe],
  templateUrl: './voice-chat.html',
  styleUrl:    './voice-chat.scss',
})
export class VoiceChat {
  private agent = inject(VoiceAgentService);

  @ViewChild('bottom') private bottomEl!: ElementRef<HTMLDivElement>;

  readonly isOpen      = signal(false);
  readonly messages    = signal<ChatMessage[]>([]);
  readonly inputText   = signal('');

  readonly isListening = this.agent.isListening;
  readonly isSpeaking  = this.agent.isSpeaking;
  readonly isLoading   = this.agent.isLoading;
  readonly isSupported = this.agent.isSupported;

  readonly statusKey = computed<string | null>(() => {
    if (this.isListening()) return 'voice.listening';
    if (this.isLoading())   return 'voice.thinking';
    if (this.isSpeaking())  return 'voice.speaking';
    return null;
  });

  constructor() {
    effect(() => {
      if (this.messages().length) this.scrollToBottom();
    });
  }

  toggle(): void {
    this.isOpen.update(v => !v);
    if (!this.isOpen()) {
      this.agent.stopListening();
      this.agent.stopSpeaking();
    }
  }

  startVoice(): void {
    if (this.isListening()) {
      this.agent.stopListening();
      return;
    }
    this.agent.startListening().subscribe({
      next: transcript => {
        if (transcript) {
          this.inputText.set(transcript);
          this.send();
        }
      },
      error: err => console.warn('Speech recognition error:', err),
    });
  }

  send(): void {
    const text = this.inputText().trim();
    if (!text || this.isLoading()) return;

    this.inputText.set('');
    const history = this.messages();
    this.messages.update(msgs => [...msgs, { role: 'user', content: text }]);

    this.agent.sendMessage(text, history).subscribe({
      next: reply => {
        this.messages.update(msgs => [...msgs, { role: 'assistant', content: reply }]);
        this.agent.speak(reply);
      },
      error: () => {
        this.messages.update(msgs => [
          ...msgs,
          { role: 'assistant', content: '⚠ Error al conectar con la IA. Inténtalo de nuevo.' },
        ]);
      },
    });
  }

  onKeydown(event: KeyboardEvent): void {
    if (event.key === 'Enter' && !event.shiftKey) {
      event.preventDefault();
      this.send();
    }
  }

  stopSpeaking(): void {
    this.agent.stopSpeaking();
  }

  clearHistory(): void {
    this.messages.set([]);
    this.agent.stopSpeaking();
  }

  private scrollToBottom(): void {
    setTimeout(() => this.bottomEl?.nativeElement?.scrollIntoView({ behavior: 'smooth' }), 60);
  }
}
