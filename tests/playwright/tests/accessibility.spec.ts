import { test, expect } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';

/**
 * Automated WCAG 2.2 A/AA checks with axe-core. Automated checks find only a
 * subset of issues; see docs/accessibility.md for the manual test procedure.
 */
const pages = ['/', '/careers/jobs', '/careers/jobs?keywords=drupal', '/careers/search?keys=engineer', '/careers/departments',
  '/careers/remote-jobs', '/faq', '/about', '/career-resources', '/accessibility', '/privacy', '/contact', '/careers/saved-jobs',
  '/careers/job-alerts', '/api/docs', '/user/login'];

for (const path of pages) {
  test(`axe: ${path}`, async ({ page }) => {
    await page.goto(path);
    const results = await new AxeBuilder({ page })
      .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'])
      .exclude('.sf-toolbar')
      .analyze();
    const serious = results.violations.filter((v) => ['serious', 'critical'].includes(v.impact ?? ''));
    expect(serious.map((v) => `${v.id}: ${v.nodes.length} node(s) – ${v.help}`)).toEqual([]);
  });
}

test('axe: job details page', async ({ page }) => {
  await page.goto('/careers/jobs');
  await page.locator('.hrflow-job-card__title a').first().click();
  const results = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag22aa']).analyze();
  expect(results.violations.filter((v) => ['serious', 'critical'].includes(v.impact ?? '')).map((v) => v.id)).toEqual([]);
});

test('keyboard: skip link moves focus to main content', async ({ page }) => {
  await page.goto('/careers/jobs');
  await page.keyboard.press('Tab');
  const skip = page.getByRole('link', { name: 'Skip to main content' });
  await expect(skip).toBeFocused();
  await page.keyboard.press('Enter');
  await expect(page).toHaveURL(/#main-content/);
});

test('keyboard: filters and results are reachable without a mouse', async ({ page }) => {
  await page.goto('/careers/jobs');
  await page.getByLabel('Keywords').focus();
  await page.keyboard.type('engineer');
  await page.keyboard.press('Enter');
  await expect(page).toHaveURL(/keywords=engineer/);
  await expect(page.locator('.hrflow-result-count')).toHaveAttribute('aria-live', 'polite');
});
