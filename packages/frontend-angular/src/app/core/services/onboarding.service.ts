import { Injectable, signal } from '@angular/core';

const KEY = 'morpho_onboarding_dismissed';

@Injectable({ providedIn: 'root' })
export class OnboardingService {
  private _dismissed = signal(!!localStorage.getItem(KEY));

  get dismissed() { return this._dismissed(); }

  dismiss(): void {
    localStorage.setItem(KEY, '1');
    this._dismissed.set(true);
  }
}
