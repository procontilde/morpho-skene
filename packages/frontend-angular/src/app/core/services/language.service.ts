import { Injectable } from '@angular/core';
import { firstValueFrom } from 'rxjs';
import { TranslateService } from '@ngx-translate/core';

export interface Language {
  code: string;
  name: string;
  nativeName: string;
  rtl?: boolean;
}

export const SUPPORTED_LANGUAGES: Language[] = [
  // Priority 1 — Top world
  { code: 'en',    name: 'English',             nativeName: 'English' },
  { code: 'es',    name: 'Spanish',             nativeName: 'Español' },
  { code: 'fr',    name: 'French',              nativeName: 'Français' },
  { code: 'de',    name: 'German',              nativeName: 'Deutsch' },
  { code: 'pt',    name: 'Portuguese',          nativeName: 'Português' },
  { code: 'it',    name: 'Italian',             nativeName: 'Italiano' },
  { code: 'zh',    name: 'Chinese (Simplified)',nativeName: '中文' },
  { code: 'ar',    name: 'Arabic',              nativeName: 'العربية',   rtl: true },
  { code: 'ru',    name: 'Russian',             nativeName: 'Русский' },
  { code: 'ja',    name: 'Japanese',            nativeName: '日本語' },
  // Priority 2 — Spanish regional
  { code: 'ca',    name: 'Catalan',             nativeName: 'Català' },
  { code: 'gl',    name: 'Galician',            nativeName: 'Galego' },
  { code: 'eu',    name: 'Basque',              nativeName: 'Euskera' },
  // Priority 3 — European
  { code: 'nl',    name: 'Dutch',               nativeName: 'Nederlands' },
  { code: 'pl',    name: 'Polish',              nativeName: 'Polski' },
  { code: 'sv',    name: 'Swedish',             nativeName: 'Svenska' },
  { code: 'da',    name: 'Danish',              nativeName: 'Dansk' },
  { code: 'no',    name: 'Norwegian',           nativeName: 'Norsk' },
  { code: 'fi',    name: 'Finnish',             nativeName: 'Suomi' },
  { code: 'cs',    name: 'Czech',               nativeName: 'Čeština' },
  { code: 'hu',    name: 'Hungarian',           nativeName: 'Magyar' },
  { code: 'ro',    name: 'Romanian',            nativeName: 'Română' },
  { code: 'tr',    name: 'Turkish',             nativeName: 'Türkçe' },
  { code: 'el',    name: 'Greek',               nativeName: 'Ελληνικά' },
  { code: 'hr',    name: 'Croatian',            nativeName: 'Hrvatski' },
  { code: 'sk',    name: 'Slovak',              nativeName: 'Slovenčina' },
  { code: 'bg',    name: 'Bulgarian',           nativeName: 'Български' },
  { code: 'sr',    name: 'Serbian',             nativeName: 'Српски' },
  { code: 'uk',    name: 'Ukrainian',           nativeName: 'Українська' },
  { code: 'lt',    name: 'Lithuanian',          nativeName: 'Lietuvių' },
  { code: 'lv',    name: 'Latvian',             nativeName: 'Latviešu' },
  { code: 'et',    name: 'Estonian',            nativeName: 'Eesti' },
  { code: 'sl',    name: 'Slovenian',           nativeName: 'Slovenščina' },
  { code: 'mk',    name: 'Macedonian',          nativeName: 'Македонски' },
  { code: 'sq',    name: 'Albanian',            nativeName: 'Shqip' },
  { code: 'bs',    name: 'Bosnian',             nativeName: 'Bosanski' },
  // Priority 4 — World
  { code: 'ko',    name: 'Korean',              nativeName: '한국어' },
  { code: 'hi',    name: 'Hindi',               nativeName: 'हिन्दी' },
  { code: 'bn',    name: 'Bengali',             nativeName: 'বাংলা' },
  { code: 'id',    name: 'Indonesian',          nativeName: 'Bahasa Indonesia' },
  { code: 'ms',    name: 'Malay',               nativeName: 'Bahasa Melayu' },
  { code: 'vi',    name: 'Vietnamese',          nativeName: 'Tiếng Việt' },
  { code: 'th',    name: 'Thai',                nativeName: 'ภาษาไทย' },
  { code: 'fa',    name: 'Persian',             nativeName: 'فارسی',     rtl: true },
  { code: 'ur',    name: 'Urdu',                nativeName: 'اردو',      rtl: true },
  { code: 'sw',    name: 'Swahili',             nativeName: 'Kiswahili' },
  { code: 'ta',    name: 'Tamil',               nativeName: 'தமிழ்' },
  { code: 'te',    name: 'Telugu',              nativeName: 'తెలుగు' },
  { code: 'mr',    name: 'Marathi',             nativeName: 'मराठी' },
  { code: 'pa',    name: 'Punjabi',             nativeName: 'ਪੰਜਾਬੀ' },
  { code: 'tl',    name: 'Filipino',            nativeName: 'Filipino' },
  { code: 'he',    name: 'Hebrew',              nativeName: 'עברית',     rtl: true },
  { code: 'zh-TW', name: 'Chinese (Traditional)', nativeName: '繁體中文' },
  { code: 'am',    name: 'Amharic',             nativeName: 'አማርኛ' },
  { code: 'az',    name: 'Azerbaijani',         nativeName: 'Azərbaycan' },
  { code: 'kk',    name: 'Kazakh',              nativeName: 'Қазақша' },
  { code: 'uz',    name: 'Uzbek',               nativeName: "O'zbek" },
  { code: 'my',    name: 'Burmese',             nativeName: 'မြန်မာဘာသာ' },
  { code: 'km',    name: 'Khmer',               nativeName: 'ភាសាខ្មែរ' },
  { code: 'ne',    name: 'Nepali',              nativeName: 'नेपाली' },
];

const STORAGE_KEY = 'ms_lang';

@Injectable({ providedIn: 'root' })
export class LanguageService {
  readonly languages = SUPPORTED_LANGUAGES;

  constructor(private translate: TranslateService) {}

  init(): Promise<unknown> {
    const codes = this.languages.map(l => l.code);
    this.translate.addLangs(codes);
    this.translate.setDefaultLang('en');

    const saved = localStorage.getItem(STORAGE_KEY);
    const browser = this.translate.getBrowserLang() ?? 'en';
    const lang = saved ?? (codes.includes(browser) ? browser : 'en');
    return this.setLanguage(lang);
  }

  setLanguage(code: string): Promise<unknown> {
    const lang = this.languages.find(l => l.code === code);
    if (!lang) return Promise.resolve();
    localStorage.setItem(STORAGE_KEY, code);
    document.documentElement.lang = code;
    document.documentElement.dir = lang.rtl ? 'rtl' : 'ltr';
    return firstValueFrom(this.translate.use(code)).catch(() => {});
  }

  get currentCode(): string {
    return this.translate.currentLang ?? 'en';
  }

  get currentLanguage(): Language | undefined {
    return this.languages.find(l => l.code === this.currentCode);
  }
}
