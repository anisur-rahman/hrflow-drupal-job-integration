import { test, expect } from '@playwright/test';

/**
 * Uses the local demo job seeker account created by "drush hrflow:site:seed --users".
 */
test.describe('job seeker features', () => {
  test.describe.configure({ mode: 'serial' });

  test.beforeEach(async ({ page }) => {
    await page.goto('/user/login');
    await page.getByLabel('Username').fill('jobseeker');
    await page.getByLabel('Password').fill('demo-jobseeker');
    await page.getByRole('button', { name: 'Log in' }).click();
    // The header link sits inside the collapsed mobile menu, so check it is present.
    await expect(page.getByRole('link', { name: 'Saved jobs', includeHidden: true }).first()).toBeAttached();
  });

  test('save and remove a job', async ({ page }) => {
    await page.goto('/careers/jobs');
    await page.locator('.hrflow-job-card__title a').first().click();
    const title = (await page.locator('h1').textContent())!.trim();
    await page.getByRole('link', { name: 'Save job' }).click();
    await expect(page.getByText(`Saved ${title}`)).toBeVisible();
    await page.goto('/careers/saved-jobs');
    await expect(page.getByRole('link', { name: title }).first()).toBeVisible();
    await page.getByRole('link', { name: `Remove ${title}` }).first().click();
    await expect(page.getByText(`Removed ${title}`)).toBeVisible();
  });

  test('create, pause and delete a job alert', async ({ page }) => {
    await page.goto('/careers/job-alerts?keywords=kubernetes');
    await page.getByLabel('Alert name').fill('Playwright alert');
    await page.locator('label', { hasText: /^Weekly$/ }).click();
    await page.getByRole('button', { name: 'Create job alert' }).click();
    await expect(page.getByText('Job alert created')).toBeVisible();
    const row = page.getByRole('row', { name: /Playwright alert/ });
    await row.getByRole('link', { name: 'Pause' }).click();
    await expect(page.getByText('Alert paused.')).toBeVisible();
    await page.getByRole('row', { name: /Playwright alert/ }).getByRole('link', { name: 'Delete' }).click();
    await expect(page.getByText('Alert deleted.')).toBeVisible();
  });
});

test('anonymous visitors cannot reach administration pages', async ({ page }) => {
  for (const path of ['/admin/hrflow/jobs/dashboard', '/admin/hrflow/jobs/sources', '/admin/hrflow/jobs/settings', '/admin/hrflow/jobs/errors']) {
    const response = await page.goto(path);
    expect(response?.status(), path).toBe(403);
  }
});
