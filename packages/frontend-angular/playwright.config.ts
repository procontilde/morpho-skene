import { defineConfig, devices } from '@playwright/test';

// Default workspace slug used in seed data. Override with BASE_URL env var.
const BASE_URL = process.env['BASE_URL'] ?? 'http://demo.localhost:4200';

export default defineConfig({
  testDir: './e2e',
  fullyParallel: false,
  forbidOnly: !!process.env['CI'],
  retries: process.env['CI'] ? 2 : 0,
  workers: 1,
  reporter: process.env['CI'] ? 'github' : 'html',

  use: {
    baseURL: BASE_URL,
    trace: 'on-first-retry',
    screenshot: 'only-on-failure',
  },

  projects: [
    { name: 'chromium', use: { ...devices['Desktop Chrome'] } },
  ],

  // Local only: start ng serve if not already running.
  // In CI, Angular build is served by nginx (docker compose).
  webServer: process.env['CI'] ? undefined : {
    command: 'npx ng serve --host 0.0.0.0',
    url: 'http://localhost:4200',
    reuseExistingServer: true,
    timeout: 120_000,
  },
});
