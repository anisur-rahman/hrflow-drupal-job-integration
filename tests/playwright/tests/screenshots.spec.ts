import { test } from '@playwright/test';
import { mkdirSync } from 'node:fs';
import { join } from 'node:path';

/**
 * Captures real screenshots of the running site for the README.
 * Output: docs/screenshots/<project>/<name>.png
 */
const pages: Array<[string, string]> = [
  ['home', '/'],
  ['search-jobs', '/careers/jobs'],
  ['search-filtered', '/careers/jobs?keywords=engineer&work_arrangement%5B%5D=remote'],
  ['remote-jobs', '/careers/remote-jobs'],
  ['departments', '/careers/departments'],
  ['faq', '/faq'],
  ['api-docs', '/api/docs'],
];

test.describe('screenshots', () => {
  for (const [name, path] of pages) {
    test(name, async ({ page }, info) => {
      const dir = join(__dirname, '..', '..', '..', 'docs', 'screenshots', info.project.name);
      mkdirSync(dir, { recursive: true });
      await page.goto(path);
      await page.screenshot({ path: join(dir, `${name}.png`), fullPage: true });
    });
  }

  test('job-details', async ({ page }, info) => {
    const dir = join(__dirname, '..', '..', '..', 'docs', 'screenshots', info.project.name);
    await page.goto('/careers/jobs');
    await page.locator('.hrflow-job-card__title a').first().click();
    await page.waitForLoadState('networkidle');
    await page.screenshot({ path: join(dir, 'job-details.png'), fullPage: true });
  });
});
