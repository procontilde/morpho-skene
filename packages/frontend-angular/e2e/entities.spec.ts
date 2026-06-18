import { test, expect } from '@playwright/test';
import { authenticate } from './helpers/auth';
import { API, MOCK_ENTITY, mockStartupCalls } from './helpers/mocks';

const ENTITY_LIST = {
  data: [MOCK_ENTITY],
  total: 1,
  per_page: 15,
  current_page: 1,
  last_page: 1,
};

test.beforeEach(async ({ page }) => {
  await mockStartupCalls(page);
  await authenticate(page);
});

test.describe('Entities — list', () => {
  test('shows entity table with correct data', async ({ page }) => {
    await page.route(`${API}/entities`, route =>
      route.fulfill({ json: ENTITY_LIST }),
    );

    await page.goto('/dashboard/entities');

    await expect(page.locator('td').filter({ hasText: 'Patients' })).toBeVisible();
    await expect(page.locator('code').filter({ hasText: 'patients' })).toBeVisible();
  });

  test('shows empty state when no entities and onboarding dismissed', async ({ page }) => {
    await page.route(`${API}/entities`, route =>
      route.fulfill({ json: { data: [], total: 0, per_page: 15, current_page: 1, last_page: 1 } }),
    );

    await page.goto('/dashboard/entities');

    await expect(page.locator('.empty')).toBeVisible();
  });

  test('shows error state on API failure', async ({ page }) => {
    await page.route(`${API}/entities`, route =>
      route.fulfill({ status: 500, json: { message: 'Server error' } }),
    );

    await page.goto('/dashboard/entities');

    await expect(page.locator('.state-msg.error')).toBeVisible();
  });
});

test.describe('Entities — create', () => {
  test('create entity navigates back to list on success', async ({ page }) => {
    await page.route(`${API}/entities`, async route => {
      if (route.request().method() === 'GET') {
        await route.fulfill({ json: ENTITY_LIST });
      } else {
        await route.fulfill({ json: MOCK_ENTITY });
      }
    });

    await page.goto('/dashboard/entities/new');

    await page.fill('[data-testid="input-display-name"]', 'Patients');
    await page.fill('[data-testid="input-slug"]', 'patients');
    await page.click('[data-testid="btn-save-entity"]');

    await expect(page).toHaveURL(/\/dashboard\/entities$/);
  });

  test('back button navigates to entity list', async ({ page }) => {
    await page.route(`${API}/entities`, route =>
      route.fulfill({ json: ENTITY_LIST }),
    );

    await page.goto('/dashboard/entities/new');
    await page.click('a.btn-ghost');

    await expect(page).toHaveURL(/\/dashboard\/entities$/);
  });
});

test.describe('Entities — edit', () => {
  test('edit form pre-fills existing entity data', async ({ page }) => {
    await page.route(`${API}/entities/patients`, route =>
      route.fulfill({ json: MOCK_ENTITY }),
    );

    await page.goto('/dashboard/entities/patients/edit');

    await expect(page.locator('[data-testid="input-display-name"]')).toHaveValue('Patients');
    await expect(page.locator('[data-testid="input-slug"]')).toHaveValue('patients');
  });

  test('save changes calls PUT and returns to list', async ({ page }) => {
    const updated = { ...MOCK_ENTITY, display_name: 'Updated Patients' };

    await page.route(`${API}/entities/patients`, async route => {
      if (route.request().method() === 'GET') {
        await route.fulfill({ json: MOCK_ENTITY });
      } else {
        await route.fulfill({ json: updated });
      }
    });
    await page.route(`${API}/entities`, route =>
      route.fulfill({ json: { ...ENTITY_LIST, data: [updated] } }),
    );

    await page.goto('/dashboard/entities/patients/edit');
    await page.fill('[data-testid="input-display-name"]', 'Updated Patients');
    await page.click('[data-testid="btn-save-entity"]');

    await expect(page).toHaveURL(/\/dashboard\/entities$/);
  });
});

test.describe('Entities — delete', () => {
  test('delete removes entity from list', async ({ page }) => {
    await page.route(`${API}/entities`, route =>
      route.fulfill({ json: ENTITY_LIST }),
    );
    await page.route(`${API}/entities/patients`, route =>
      route.fulfill({ status: 204, body: '' }),
    );

    await page.goto('/dashboard/entities');

    page.once('dialog', dialog => dialog.accept());
    await page.click('button.btn-sm.danger');

    await expect(page.locator('td').filter({ hasText: 'Patients' })).not.toBeVisible();
  });
});
