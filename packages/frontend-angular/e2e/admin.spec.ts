import { test, expect } from '@playwright/test';
import { authenticate, SUPERADMIN_USER } from './helpers/auth';
import { API, MOCK_WORKSPACE, mockStartupCalls } from './helpers/mocks';

const WORKSPACES_RESPONSE = [MOCK_WORKSPACE];

test.beforeEach(async ({ page }) => {
  await mockStartupCalls(page);
});

test.describe('Admin — access control', () => {
  test('non-superadmin redirected away from /admin', async ({ page }) => {
    await authenticate(page);
    await page.goto('/dashboard/admin/workspaces');
    await expect(page).not.toHaveURL(/\/admin\/workspaces/);
  });

  test('superadmin can access /admin/workspaces', async ({ page }) => {
    await page.route(`${API}/admin/workspaces`, route =>
      route.fulfill({ json: WORKSPACES_RESPONSE }),
    );

    await authenticate(page, SUPERADMIN_USER);
    await page.goto('/dashboard/admin/workspaces');

    await expect(page).toHaveURL(/\/admin\/workspaces/);
  });
});

test.describe('Admin — workspace list', () => {
  test.beforeEach(async ({ page }) => {
    await authenticate(page, SUPERADMIN_USER);
  });

  test('shows workspace table with correct data', async ({ page }) => {
    await page.route(`${API}/admin/workspaces`, route =>
      route.fulfill({ json: WORKSPACES_RESPONSE }),
    );

    await page.goto('/dashboard/admin/workspaces');

    await expect(page.locator('td .workspace-name').filter({ hasText: 'Test Clinic' })).toBeVisible();
    await expect(page.locator('.badge-active')).toBeVisible();
  });

  test('shows empty state when no workspaces', async ({ page }) => {
    await page.route(`${API}/admin/workspaces`, route =>
      route.fulfill({ json: [] }),
    );

    await page.goto('/dashboard/admin/workspaces');

    await expect(page.locator('.state-msg')).toBeVisible();
  });
});

test.describe('Admin — workspace actions', () => {
  test.beforeEach(async ({ page }) => {
    await authenticate(page, SUPERADMIN_USER);
  });

  test('disable workspace calls PUT /disable and updates badge', async ({ page }) => {
    const disabled = { ...MOCK_WORKSPACE, deleted_at: '2024-06-01T00:00:00Z' };

    await page.route(`${API}/admin/workspaces`, route =>
      route.fulfill({ json: WORKSPACES_RESPONSE }),
    );
    await page.route(`${API}/admin/workspaces/1/disable`, route =>
      route.fulfill({ json: disabled }),
    );

    await page.goto('/dashboard/admin/workspaces');

    await page.click('button.btn-sm.danger');

    await expect(page.locator('.badge-disabled')).toBeVisible();
  });

  test('enable workspace calls PUT /enable and updates badge', async ({ page }) => {
    const disabledWorkspace = { ...MOCK_WORKSPACE, deleted_at: '2024-06-01T00:00:00Z' };
    const enabled = { ...MOCK_WORKSPACE, deleted_at: null };

    await page.route(`${API}/admin/workspaces`, route =>
      route.fulfill({ json: [disabledWorkspace] }),
    );
    await page.route(`${API}/admin/workspaces/1/enable`, route =>
      route.fulfill({ json: enabled }),
    );

    await page.goto('/dashboard/admin/workspaces');

    await page.click('button.btn-sm.success');

    await expect(page.locator('.badge-active')).toBeVisible();
  });
});
