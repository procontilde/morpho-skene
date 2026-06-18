import { test, expect } from '@playwright/test';
import { authenticate } from './helpers/auth';
import { API, mockStartupCalls } from './helpers/mocks';

const MOCK_SETTINGS = {
  primary_color: '#4f46e5',
  logo_url: null,
  font_family: 'Inter, sans-serif',
  webhook_url: null,
  plan: 'free',
};

test.beforeEach(async ({ page }) => {
  await mockStartupCalls(page);
});

test.describe('Settings page', () => {
  test('renders settings form with current values', async ({ page }) => {
    await page.route(`${API}/settings`, route =>
      route.fulfill({ json: MOCK_SETTINGS }),
    );

    await authenticate(page);
    await page.goto('/dashboard/settings');

    await expect(page.locator('h2')).toBeVisible();
    await expect(page.locator('#primary_color').last()).toHaveValue('#4f46e5');
    await expect(page.locator('.plan-badge')).toContainText('Free');
  });

  test('saves settings and shows success message', async ({ page }) => {
    await page.route(`${API}/settings`, async route => {
      if (route.request().method() === 'GET') {
        return route.fulfill({ json: MOCK_SETTINGS });
      }
      return route.fulfill({ json: { message: 'Settings updated.' } });
    });

    await authenticate(page);
    await page.goto('/dashboard/settings');

    await page.fill('#webhook_url', 'https://example.com/hook');
    await page.click('button[type="submit"]');

    await expect(page.locator('.success-msg')).toBeVisible();
  });

  test('shows error on save failure', async ({ page }) => {
    await page.route(`${API}/settings`, async route => {
      if (route.request().method() === 'GET') {
        return route.fulfill({ json: MOCK_SETTINGS });
      }
      return route.fulfill({ status: 500, json: { message: 'Server error' } });
    });

    await authenticate(page);
    await page.goto('/dashboard/settings');

    await page.fill('#webhook_url', 'https://example.com/hook');
    await page.click('button[type="submit"]');

    await expect(page.locator('.error-msg')).toBeVisible();
  });

  test('settings link visible in nav', async ({ page }) => {
    await page.route(`${API}/settings`, route =>
      route.fulfill({ json: MOCK_SETTINGS }),
    );

    await authenticate(page);
    await page.goto('/dashboard/entities');

    await expect(page.locator('nav a[href*="settings"]')).toBeVisible();
  });
});
