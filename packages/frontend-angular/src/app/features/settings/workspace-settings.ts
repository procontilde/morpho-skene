import { Component, OnInit, signal } from '@angular/core';
import { FormBuilder, FormGroup, ReactiveFormsModule, Validators } from '@angular/forms';
import { TranslatePipe } from '@ngx-translate/core';
import { WorkspaceSettingsService } from '../../core/services/workspace-settings.service';
import { ThemeService } from '../../core/services/theme.service';

const PLAN_LABELS: Record<string, string> = {
  free: 'Free (500 records)',
  pro: 'Pro (50,000 records)',
  enterprise: 'Enterprise (unlimited)',
};

/** Curated, human-friendly typeface options. Each is loaded in index.html so
 * the picker can render every label in its own face. All are legible, modern
 * web fonts — three sans-serif, one elegant serif. */
export interface FontOption {
  /** Display name, shown in its own font. */
  name: string;
  /** CSS font-family stack written to --font-family. */
  stack: string;
}

export const FONT_OPTIONS: FontOption[] = [
  { name: 'Inter',      stack: "'Inter', sans-serif" },
  { name: 'Poppins',    stack: "'Poppins', sans-serif" },
  { name: 'Montserrat', stack: "'Montserrat', sans-serif" },
  { name: 'Lora',       stack: "'Lora', serif" },
];

const MAX_LOGO_BYTES = 1024 * 1024; // 1 MB
const LOGO_MAX_DIM = 256;           // downscale target (px)
const ALLOWED_LOGO_TYPES = ['image/png', 'image/jpeg', 'image/webp', 'image/svg+xml'];

export interface Swatch {
  /** i18n key under settings.* for the friendly scheme name. */
  labelKey: string;
  hex: string;
}

function hexToHsl(hex: string): [number, number, number] {
  const r = parseInt(hex.slice(1, 3), 16) / 255;
  const g = parseInt(hex.slice(3, 5), 16) / 255;
  const b = parseInt(hex.slice(5, 7), 16) / 255;
  const max = Math.max(r, g, b);
  const min = Math.min(r, g, b);
  let h = 0;
  let s = 0;
  const l = (max + min) / 2;
  if (max !== min) {
    const d = max - min;
    s = l > 0.5 ? d / (2 - max - min) : d / (max + min);
    switch (max) {
      case r: h = ((g - b) / d + (g < b ? 6 : 0)) / 6; break;
      case g: h = ((b - r) / d + 2) / 6; break;
      case b: h = ((r - g) / d + 4) / 6; break;
    }
  }
  return [Math.round(h * 360), Math.round(s * 100), Math.round(l * 100)];
}

function hslToHex(h: number, s: number, l: number): string {
  const sn = s / 100;
  const ln = l / 100;
  const a = sn * Math.min(ln, 1 - ln);
  const f = (n: number) => {
    const k = (n + h / 30) % 12;
    const color = ln - a * Math.max(Math.min(k - 3, 9 - k, 1), -1);
    return Math.round(255 * color).toString(16).padStart(2, '0');
  };
  return `#${f(0)}${f(8)}${f(4)}`;
}

/** Four curated, named accent tones derived from the primary colour. The
 * labels speak plain language (Contrast / Harmony / Vibrant / Soft) instead of
 * colour-theory jargon. */
function generateSwatches(primary: string): Swatch[] {
  if (!/^#[0-9a-fA-F]{6}$/.test(primary)) return [];
  const [h, s, l] = hexToHsl(primary);
  return [
    { labelKey: 'settings.scheme_contrast',  hex: hslToHex((h + 180) % 360, s, l) },
    { labelKey: 'settings.scheme_analogous', hex: hslToHex((h + 30) % 360, s, l) },
    { labelKey: 'settings.scheme_vivid',     hex: hslToHex((h + 120) % 360, s, l) },
    { labelKey: 'settings.scheme_soft',      hex: hslToHex(h, Math.max(s - 35, 8), Math.min(l + 18, 88)) },
  ];
}

@Component({
  selector: 'app-workspace-settings',
  imports: [ReactiveFormsModule, TranslatePipe],
  templateUrl: './workspace-settings.html',
  styleUrl: './workspace-settings.scss',
})
export class WorkspaceSettings implements OnInit {
  form!: FormGroup;
  saving  = signal(false);
  success = signal(false);
  error   = signal<string | null>(null);
  plan    = signal<string>('free');

  swatches      = signal<Swatch[]>([]);
  logoError     = signal<string | null>(null);
  showAdvanced  = signal(false);

  readonly fonts = FONT_OPTIONS;
  readonly planLabel = (p: string) => PLAN_LABELS[p] ?? p;

  constructor(
    private fb: FormBuilder,
    private settingsSvc: WorkspaceSettingsService,
    private theme: ThemeService,
  ) {}

  ngOnInit(): void {
    this.form = this.fb.group({
      primary_color:   ['#4f46e5', [Validators.pattern(/^#[0-9a-fA-F]{6}$/)]],
      secondary_color: [''],
      logo_url:        [''],
      font_family:     [FONT_OPTIONS[0].stack],
      webhook_url:     [''],
      silabic_key_authorized: [false],
      key_mode:        ['numeric'],
    });

    this.settingsSvc.get().subscribe({
      next: settings => {
        const primary = settings.primary_color ?? '#4f46e5';
        this.form.patchValue({
          primary_color:   primary,
          secondary_color: settings.secondary_color ?? '',
          logo_url:        settings.logo_url ?? '',
          font_family:     settings.font_family ?? FONT_OPTIONS[0].stack,
          webhook_url:     settings.webhook_url ?? '',
          silabic_key_authorized: settings.silabic_key_authorized ?? false,
          key_mode:        settings.key_mode ?? 'numeric',
        });
        this.plan.set(settings.plan ?? 'free');
        this.swatches.set(generateSwatches(primary));
        if (settings.webhook_url || settings.silabic_key_authorized) this.showAdvanced.set(true);
      },
    });

    this.form.get('primary_color')!.valueChanges.subscribe(val => {
      if (/^#[0-9a-fA-F]{6}$/.test(val)) {
        const newSwatches = generateSwatches(val);
        this.swatches.set(newSwatches);
        const current = this.form.get('secondary_color')!.value;
        const stillValid = newSwatches.some(s => s.hex === current);
        if (!stillValid) {
          this.form.get('secondary_color')!.setValue(newSwatches[0]?.hex ?? '');
        }
      }
    });
  }

  selectSwatch(hex: string): void {
    this.form.get('secondary_color')!.setValue(hex);
  }

  selectFont(stack: string): void {
    this.form.get('font_family')!.setValue(stack);
  }

  get logoUrl(): string {
    return this.form?.get('logo_url')?.value ?? '';
  }

  /** Read a device file, downscale to a small square-bounded PNG data URI and
   * store it in logo_url. Keeps the payload tiny and avoids any upload
   * endpoint — the data URI is saved straight into workspace settings. */
  onLogoSelected(event: Event): void {
    this.logoError.set(null);
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    if (!file) return;

    if (!ALLOWED_LOGO_TYPES.includes(file.type)) {
      this.logoError.set('settings.logo_bad_type');
      input.value = '';
      return;
    }
    if (file.size > MAX_LOGO_BYTES) {
      this.logoError.set('settings.logo_too_big');
      input.value = '';
      return;
    }

    const reader = new FileReader();
    reader.onload = () => {
      const dataUrl = reader.result as string;
      // SVG is already tiny and vector — store as-is. Raster types get
      // downscaled through a canvas to cap the stored size.
      if (file.type === 'image/svg+xml') {
        this.form.get('logo_url')!.setValue(dataUrl);
        return;
      }
      const img = new Image();
      img.onload = () => {
        const scale = Math.min(1, LOGO_MAX_DIM / Math.max(img.width, img.height));
        const w = Math.round(img.width * scale);
        const h = Math.round(img.height * scale);
        const canvas = document.createElement('canvas');
        canvas.width = w;
        canvas.height = h;
        canvas.getContext('2d')!.drawImage(img, 0, 0, w, h);
        this.form.get('logo_url')!.setValue(canvas.toDataURL('image/png'));
      };
      img.src = dataUrl;
    };
    reader.readAsDataURL(file);
    input.value = '';
  }

  removeLogo(): void {
    this.logoError.set(null);
    this.form.get('logo_url')!.setValue('');
  }

  save(): void {
    if (this.form.invalid || this.saving()) return;

    this.saving.set(true);
    this.success.set(false);
    this.error.set(null);

    const raw = this.form.value;
    const payload: Record<string, string | boolean | null> = {};

    if (raw['primary_color'])   payload['primary_color']   = raw['primary_color'];
    if (raw['secondary_color']) payload['secondary_color'] = raw['secondary_color'];
    // Logo is sent even when empty so clearing it persists.
    payload['logo_url'] = raw['logo_url'] || null;
    if (raw['font_family'])     payload['font_family']     = raw['font_family'];
    if (raw['webhook_url'])     payload['webhook_url']     = raw['webhook_url'];
    payload['silabic_key_authorized'] = !!raw['silabic_key_authorized'];
    payload['key_mode'] = raw['key_mode'] ?? 'numeric';

    this.settingsSvc.update(payload).subscribe({
      next: () => {
        this.saving.set(false);
        this.success.set(true);
        this.theme.applyVars({
          primary_color:   raw['primary_color'] ?? '#4f46e5',
          secondary_color: raw['secondary_color'] ?? null,
          logo_url:        raw['logo_url'] || null,
          font_family:     raw['font_family'] ?? FONT_OPTIONS[0].stack,
        });
        setTimeout(() => this.success.set(false), 3000);
      },
      error: () => {
        this.saving.set(false);
        this.error.set('Failed to save settings.');
      },
    });
  }
}
