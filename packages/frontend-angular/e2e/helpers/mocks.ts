import { Page } from '@playwright/test';

export const API = 'http://localhost/api';

export const MOCK_ENTITY = {
  id: '1',
  workspace_id: '1',
  display_name: 'Patients',
  slug: 'patients',
  schema_definition: [
    { name: 'full_name', type: 'string', required: true },
    { name: 'birth_date', type: 'date', required: false },
  ],
  relationships: [],
  created_at: '2024-01-01T00:00:00Z',
  updated_at: '2024-01-01T00:00:00Z',
};

export const MOCK_RECORD = {
  id: '1',
  full_name: 'John Doe',
  birth_date: '1990-01-01',
};

export const PAGINATED_EMPTY = {
  data: [],
  total: 0,
  per_page: 15,
  current_page: 1,
  last_page: 1,
};

export const MOCK_WORKSPACE = {
  id: '1',
  name: 'Test Clinic',
  slug: 'test-clinic',
  deleted_at: null,
  users_count: 3,
  virtual_entities_count: 2,
  created_at: '2024-01-01T00:00:00Z',
};

export async function mockStartupCalls(page: Page) {
  await page.route(`${API}/**`, route => route.fulfill({ json: {} }));
}
