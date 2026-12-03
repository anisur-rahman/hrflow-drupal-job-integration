import { test, expect } from '@playwright/test';

test.describe('job details', () => {
  test.beforeEach(async ({ page }) => {
    await page.goto('/careers/jobs');
    await page.locator('.hrflow-job-card__title a').first().click();
  });

  test('shows key facts, sections and a safe Apply link', async ({ page }) => {
    await expect(page.locator('h1')).toBeVisible();
    for (const label of ['Location', 'Employment type', 'Salary', 'Posted', 'Closes']) {
      await expect(page.locator('.hrflow-job__facts dt', { hasText: label })).toBeVisible();
    }
    const apply = page.locator('[data-hrflow-apply]');
    await expect(apply).toHaveAttribute('href', /^https:\/\//);
    await expect(apply).toHaveAttribute('target', '_blank');
    await expect(apply).toHaveAttribute('rel', /noopener/);
    await expect(page.getByText(/HRFlow does not collect applications/)).toBeVisible();
    await expect(page.getByRole('link', { name: 'Sign in to save this job' })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Copy link' })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Related jobs' })).toBeVisible();
  });

  test('publishes valid JobPosting structured data', async ({ page }) => {
    const json = await page.locator('script[type="application/ld+json"]').first().textContent();
    const data = JSON.parse(json ?? '{}');
    expect(data['@type']).toBe('JobPosting');
    expect(data.title).toBeTruthy();
    expect(data.hiringOrganization.name).toBeTruthy();
    expect(data.datePosted).toMatch(/^\d{4}-\d{2}-\d{2}$/);
    expect(new Date(data.validThrough).getTime()).toBeGreaterThan(Date.now());
  });
});

test('rendered descriptions never contain script tags', async ({ page }) => {
  await page.goto('/careers/jobs?keywords=great+role');
  const card = page.locator('.hrflow-job-card__title a').first();
  if (await card.count()) {
    await card.click();
    expect(await page.locator('.hrflow-job__content script').count()).toBe(0);
    expect(await page.content()).not.toContain("alert('xss')");
  }
});
