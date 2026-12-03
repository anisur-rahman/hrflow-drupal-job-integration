import { test, expect } from '@playwright/test';
import { mkdirSync } from 'node:fs';
import { join } from 'node:path';

/**
 * Admin screenshots. Requires ADMIN_LOGIN_URL (a one-time login link from
 * `ddev drush uli`), so it is skipped unless explicitly provided.
 */
const loginUrl = process.env.ADMIN_LOGIN_URL;

test.describe('admin screenshots', () => {
  test.skip(!loginUrl, 'ADMIN_LOGIN_URL not set');
  test('admin pages', async ({ page }, info) => {
    const dir = join(__dirname, '..', '..', '..', 'docs', 'screenshots', info.project.name);
    mkdirSync(dir, { recursive: true });
    await page.goto(loginUrl!);
    for (const [name, path] of [
      ['admin-dashboard', '/admin/hrflow/jobs/dashboard'],
      ['admin-sources', '/admin/hrflow/jobs/sources'],
      ['admin-history', '/admin/hrflow/jobs/history'],
      ['admin-errors', '/admin/hrflow/jobs/errors'],
      ['admin-upload', '/admin/hrflow/jobs/upload'],
      ['admin-reports', '/admin/hrflow/jobs/reports'],
    ]) {
      const response = await page.goto(path);
      expect(response?.status(), path).toBe(200);
      await page.screenshot({ path: join(dir, `${name}.png`), fullPage: true });
    }
  });
});
