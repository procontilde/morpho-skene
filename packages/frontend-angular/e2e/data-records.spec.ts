import { test, expect } from '@playwright/test';
import { authenticate } from './helpers/auth';
import { API, MOCK_ENTITY, MOCK_RECORD, mockStartupCalls } from './helpers/mocks';

const RECORDS_RESPONSE = {
  data: [MOCK_RECORD],
  total: 1,
  per_page: 15,
  current_page: 1,
  last_page: 1,
};

test.beforeEach(async ({ page }) => {
  await mockStartupCalls(page);
  await authenticate(page);
  await page.route(`${API}/entities/patients`, route =>
    route.fulfill({ json: MOCK_ENTITY }),
  );
});

test.describe('Data Records — list', () => {
  test('shows records table for entity', async ({ page }) => {
    await page.route(`${API}/data/patients`, route =>
      route.fulfill({ json: RECORDS_RESPONSE }),
    );

    await page.goto('/dashboard/entities/patients/data');

    await expect(page.locator('td').filter({ hasText: 'John Doe' })).toBeVisible();
  });

  test('empty state shows when no records', async ({ page }) => {
    await page.route(`${API}/data/patients`, route =>
      route.fulfill({ json: { data: [], total: 0, per_page: 15, current_page: 1, last_page: 1 } }),
    );

    await page.goto('/dashboard/entities/patients/data');

    await expect(page.locator('text=No records yet.')).toBeVisible();
  });

  test('new record button links to correct route', async ({ page }) => {
    await page.route(`${API}/data/patients`, route =>
      route.fulfill({ json: RECORDS_RESPONSE }),
    );

    await page.goto('/dashboard/entities/patients/data');

    const newBtn = page.locator('a.btn-primary', { hasText: '+ New Record' });
    await expect(newBtn).toHaveAttribute('href', /patients\/data\/new/);
  });
});

test.describe('Data Records — create', () => {
  test('create record navigates back to data list on success', async ({ page }) => {
    await page.route(`${API}/data/patients`, async route => {
      if (route.request().method() === 'GET') {
        await route.fulfill({ json: RECORDS_RESPONSE });
      } else {
        await route.fulfill({ json: { id: '2', full_name: 'Jane Doe' } });
      }
    });

    await page.goto('/dashboard/entities/patients/data/new');

    await page.fill('input.input[type="text"]', 'Jane Doe');
    await page.click('button[type="submit"]');

    await expect(page).toHaveURL(/\/patients\/data$/);
  });
});

test.describe('Data Records — edit', () => {
  test('edit form pre-fills existing record data', async ({ page }) => {
    await page.route(`${API}/data/patients/1`, route =>
      route.fulfill({ json: MOCK_RECORD }),
    );

    await page.goto('/dashboard/entities/patients/data/1/edit');

    await expect(page.locator('input.input[type="text"]')).toHaveValue('John Doe');
  });

  test('save record calls PUT and returns to list', async ({ page }) => {
    const updated = { ...MOCK_RECORD, full_name: 'Updated Name' };

    await page.route(`${API}/data/patients/1`, async route => {
      if (route.request().method() === 'GET') {
        await route.fulfill({ json: MOCK_RECORD });
      } else {
        await route.fulfill({ json: updated });
      }
    });
    await page.route(`${API}/data/patients`, route =>
      route.fulfill({ json: RECORDS_RESPONSE }),
    );

    await page.goto('/dashboard/entities/patients/data/1/edit');
    await page.fill('input.input[type="text"]', 'Updated Name');
    await page.click('button[type="submit"]');

    await expect(page).toHaveURL(/\/patients\/data$/);
  });
});

test.describe('Data Records — delete', () => {
  test('delete record removes it from table', async ({ page }) => {
    await page.route(`${API}/data/patients`, route =>
      route.fulfill({ json: RECORDS_RESPONSE }),
    );
    await page.route(`${API}/data/patients/1`, route =>
      route.fulfill({ status: 204, body: '' }),
    );

    await page.goto('/dashboard/entities/patients/data');

    page.once('dialog', dialog => dialog.accept());
    await page.locator('button', { hasText: 'Delete' }).click();

    await expect(page.locator('td').filter({ hasText: 'John Doe' })).not.toBeVisible();
  });
});

test.describe('Data Records — export CSV', () => {
  test('export button is visible in data list', async ({ page }) => {
    await page.route(`${API}/data/patients`, route =>
      route.fulfill({ json: RECORDS_RESPONSE }),
    );

    await page.goto('/dashboard/entities/patients/data');

    await expect(page.locator('button', { hasText: 'Export CSV' })).toBeVisible();
  });

  test('clicking export triggers file download', async ({ page }) => {
    await page.route(`${API}/data/patients`, route =>
      route.fulfill({ json: RECORDS_RESPONSE }),
    );
    await page.route(`${API}/data/patients/export*`, route =>
      route.fulfill({
        status: 200,
        headers: { 'Content-Type': 'text/csv; charset=UTF-8' },
        body: 'id,created_at,full_name,birth_date\n1,2024-01-01,John Doe,1990-01-01\n',
      }),
    );

    await page.goto('/dashboard/entities/patients/data');

    const downloadPromise = page.waitForEvent('download');
    await page.locator('button', { hasText: 'Export CSV' }).click();
    const download = await downloadPromise;

    expect(download.suggestedFilename()).toBe('patients-export.csv');
  });
});
