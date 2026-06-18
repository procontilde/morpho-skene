import { Page } from '@playwright/test';

export const TEST_TOKEN = 'fake-e2e-token';

export const TEST_USER = {
  id: '1',
  name: 'Test User',
  email: 'test@example.com',
  role: 'admin',
};

export const SUPERADMIN_USER = {
  id: '2',
  name: 'Super Admin',
  email: 'super@example.com',
  role: 'superadmin',
};

export async function authenticate(page: Page, user = TEST_USER) {
  await page.goto('/login');
  await page.evaluate(
    ({ token, u }) => {
      localStorage.setItem('morpho_token', token);
      localStorage.setItem('morpho_user', JSON.stringify(u));
      localStorage.setItem('morpho_onboarding_dismissed', '1');
    },
    { token: TEST_TOKEN, u: user },
  );
}
