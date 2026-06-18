/**
 * Reverb (Pusher protocol) client settings.
 *
 * The app key is a public client credential (like a Pusher key), safe to ship.
 * Host/port/scheme default to a local Reverb process and can be overridden at
 * runtime via localStorage for staging/production without a rebuild.
 */
export interface ReverbConfig {
  key: string;
  host: string;
  port: number;
  scheme: 'http' | 'https';
}

const DEFAULTS: ReverbConfig = {
  key: 'mw2zoglsj11wups7idjp',
  host: 'localhost',
  port: 8080,
  scheme: 'http',
};

export function reverbConfig(): ReverbConfig {
  const override = localStorage.getItem('ms_reverb');
  if (override) {
    try {
      return { ...DEFAULTS, ...JSON.parse(override) };
    } catch {
      /* fall through to defaults on malformed override */
    }
  }
  return DEFAULTS;
}
