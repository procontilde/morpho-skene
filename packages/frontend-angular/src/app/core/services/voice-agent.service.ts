import { Injectable, signal } from '@angular/core';
import { Observable } from 'rxjs';
import { map, finalize } from 'rxjs/operators';
import { ApiService } from './api.service';
import { LanguageService } from './language.service';

export interface ChatMessage {
  role: 'user' | 'assistant';
  content: string;
}

declare global {
  interface Window {
    SpeechRecognition: typeof SpeechRecognition;
    webkitSpeechRecognition: typeof SpeechRecognition;
  }
}

@Injectable({ providedIn: 'root' })
export class VoiceAgentService {
  private recognition: SpeechRecognition | null = null;
  private synth = window.speechSynthesis;

  readonly isListening = signal(false);
  readonly isSpeaking  = signal(false);
  readonly isLoading   = signal(false);

  readonly isSupported: boolean;

  constructor(private api: ApiService, private lang: LanguageService) {
    const Ctor = window.SpeechRecognition ?? window.webkitSpeechRecognition;
    this.isSupported = !!Ctor;
    if (Ctor) {
      this.recognition = new Ctor();
      this.recognition.continuous    = false;
      this.recognition.interimResults = false;
    }
  }

  startListening(): Observable<string> {
    return new Observable<string>(observer => {
      if (!this.recognition) {
        observer.error('not-supported');
        return;
      }

      this.recognition.lang = this.resolveLocale();
      this.isListening.set(true);

      this.recognition.onresult = (event: SpeechRecognitionEvent) => {
        const transcript = event.results[0][0].transcript.trim();
        observer.next(transcript);
        observer.complete();
      };

      this.recognition.onerror = (event: SpeechRecognitionErrorEvent) => {
        this.isListening.set(false);
        observer.error(event.error);
      };

      this.recognition.onend = () => {
        this.isListening.set(false);
      };

      this.recognition.start();

      return () => {
        try { this.recognition?.stop(); } catch { /* already stopped */ }
      };
    });
  }

  stopListening(): void {
    try { this.recognition?.stop(); } catch { /* ignore */ }
    this.isListening.set(false);
  }

  speak(text: string): void {
    this.synth.cancel();
    const utterance  = new SpeechSynthesisUtterance(text);
    utterance.lang   = this.resolveLocale();
    utterance.rate   = 1.0;
    utterance.pitch  = 1.0;
    utterance.onstart = () => this.isSpeaking.set(true);
    utterance.onend   = () => this.isSpeaking.set(false);
    utterance.onerror = () => this.isSpeaking.set(false);
    this.synth.speak(utterance);
  }

  stopSpeaking(): void {
    this.synth.cancel();
    this.isSpeaking.set(false);
  }

  sendMessage(message: string, history: ChatMessage[]): Observable<string> {
    this.isLoading.set(true);
    return this.api
      .post<{ reply: string }>('/ai/chat', { message, history })
      .pipe(
        map(r => r.reply),
        finalize(() => this.isLoading.set(false)),
      );
  }

  private resolveLocale(): string {
    const code = this.lang.currentCode;
    const map: Record<string, string> = {
      'es': 'es-ES', 'en': 'en-US', 'fr': 'fr-FR', 'de': 'de-DE',
      'it': 'it-IT', 'pt': 'pt-PT', 'ca': 'ca-ES', 'gl': 'gl-ES',
      'eu': 'eu-ES', 'zh': 'zh-CN', 'ja': 'ja-JP', 'ko': 'ko-KR',
      'ru': 'ru-RU', 'ar': 'ar-SA', 'nl': 'nl-NL', 'pl': 'pl-PL',
      'sv': 'sv-SE', 'da': 'da-DK', 'no': 'nb-NO', 'fi': 'fi-FI',
      'tr': 'tr-TR', 'uk': 'uk-UA', 'hi': 'hi-IN', 'id': 'id-ID',
      'vi': 'vi-VN', 'th': 'th-TH', 'he': 'he-IL', 'zh-TW': 'zh-TW',
    };
    return map[code] ?? navigator.language ?? 'en-US';
  }
}
