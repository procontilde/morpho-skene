import { test, expect } from '@playwright/test';
import { authenticate, TEST_TOKEN, TEST_USER } from './helpers/auth';
import { API, MOCK_ENTITY, mockStartupCalls } from './helpers/mocks';

test.beforeEach(async ({ page }) => {
  await mockStartupCalls(page);
});

test.describe('Auth — guard redirects', () => {
  test('unauthenticated user on /dashboard redirects to /login', async ({ page }) => {
    await page.goto('/dashboard');
    await expect(page).toHaveURL(/\/login/);
  });

  test('authenticated user on /login redirects to /dashboard', async ({ page }) => {
    await page.route(`${API}/entities`, route =>
      route.fulfill({ json: { data: [MOCK_ENTITY], total: 1, per_page: 15, current_page: 1, last_page: 1 } }),
    );
    await authenticate(page);
    await page.goto('/login');
    await expect(page).toHaveURL(/\/dashboard/);
  });
});

test.describe('Auth — login', () => {
  test('successful login navigates to /dashboard', async ({ page }) => {
    await page.route(`${API}/auth/login`, route =>
      route.fulfill({ json: { token: TEST_TOKEN, user: TEST_USER } }),
    );
    await page.route(`${API}/entities`, route =>
      route.fulfill({ json: { data: [MOCK_ENTITY], total: 1, per_page: 15, current_page: 1, last_page: 1 } }),
    );

    await page.goto('/login');
    await page.fill('input[name="email"]', 'test@example.com');
    await page.fill('input[name="password"]', 'password123');
    await page.click('button[type="submit"]');

    await expect(page).toHaveURL(/\/dashboard/);
  });

  test('invalid credentials shows error message', async ({ page }) => {
    await page.route(`${API}/auth/login`, route =>
      route.fulfill({ status: 401, json: { message: 'Invalid credentials' } }),
    );

    await page.goto('/login');
    await page.fill('input[name="email"]', 'bad@example.com');
    await page.fill('input[name="password"]', 'wrongpass');
    await page.click('button[type="submit"]');

    await expect(page.locator('.error')).toBeVisible();
  });

  test('submit button disabled while loading', async ({ page }) => {
    await page.route(`${API}/auth/login`, async route => {
      await new Promise(r => setTimeout(r, 500));
      await route.fulfill({ json: { token: TEST_TOKEN, user: TEST_USER } });
    });

    await page.goto('/login');
    await page.fill('input[name="email"]', 'test@example.com');
    await page.fill('input[name="password"]', 'password123');
    await page.click('button[type="submit"]');

    await expect(page.locator('button[type="submit"]')).toBeDisabled();
  });
});

test.describe('Auth — register', () => {
  test('successful register navigates to dashboard', async ({ page }) => {
    await page.route(`${API}/auth/register`, route =>
      route.fulfill({ json: { token: TEST_TOKEN, user: TEST_USER } }),
    );
    await page.route(`${API}/entities`, route =>
      route.fulfill({ json: { data: [], total: 0, per_page: 15, current_page: 1, last_page: 1 } }),
    );

    await page.goto('/register');
    await page.fill('input[name="name"]', 'Test User');
    await page.fill('input[name="email"]', 'test@example.com');
    await page.fill('input[name="password"]', 'password123');
    await page.fill('input[name="password_confirmation"]', 'password123');
    await page.click('button[type="submit"]');

    await expect(page).toHaveURL(/\/dashboard/);
  });

  test('validation errors displayed per-field', async ({ page }) => {
    await page.route(`${API}/auth/register`, route =>
      route.fulfill({
        status: 422,
        json: {
          errors: {
            email: ['The email has already been taken.'],
            password: ['The password must be at least 8 characters.'],
          },
        },
      }),
    );

    await page.goto('/register');
    await page.fill('input[name="name"]', 'Test User');
    await page.fill('input[name="email"]', 'taken@example.com');
    await page.fill('input[name="password"]', 'short');
    await page.fill('input[name="password_confirmation"]', 'short');
    await page.click('button[type="submit"]');

    await expect(page.locator('.field-error').first()).toBeVisible();
  });
});

test.describe('Auth — logout', () => {
  test('logout navigates to /login', async ({ page }) => {
    await page.route(`${API}/auth/logout`, route =>
      route.fulfill({ status: 200, json: {} }),
    );
    await page.route(`${API}/entities`, route =>
      route.fulfill({ json: { data: [MOCK_ENTITY], total: 1, per_page: 15, current_page: 1, last_page: 1 } }),
    );

    await authenticate(page);
    await page.goto('/dashboard/entities');
    await page.click('button.logout');

    await expect(page).toHaveURL(/\/login/);
  });
});
