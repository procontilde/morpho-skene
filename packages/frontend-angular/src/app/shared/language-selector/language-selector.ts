import { Component, ElementRef, ViewChild, signal } from '@angular/core';
import { LanguageService, Language } from '../../core/services/language.service';

@Component({
  selector: 'app-language-selector',
  imports: [],
  templateUrl: './language-selector.html',
  styleUrl: './language-selector.scss',
})
export class LanguageSelector {
  readonly open        = signal(false);
  readonly dropdownPos = signal<{ bottom: string; left: string }>({ bottom: '0px', left: '0px' });

  @ViewChild('trigger') triggerEl!: ElementRef<HTMLButtonElement>;

  constructor(readonly lang: LanguageService) {}

  get languages(): Language[] { return this.lang.languages; }
  get current(): Language | undefined { return this.lang.currentLanguage; }

  select(code: string): void {
    this.lang.setLanguage(code);
    this.open.set(false);
  }

  toggle(): void {
    if (!this.open()) {
      const rect = this.triggerEl.nativeElement.getBoundingClientRect();
      this.dropdownPos.set({
        bottom: `${window.innerHeight - rect.top + 6}px`,
        left:   `${rect.left}px`,
      });
    }
    this.open.update(v => !v);
  }

  close(): void { this.open.set(false); }
}
