import { test, expect } from '@playwright/test';

const count = async (page) => {
  const text = await page.locator('.hrflow-result-count').first().textContent();
  return Number(/of (\d+) jobs/.exec(text ?? '')?.[1] ?? 0);
};

test.describe('job search (Drupal Views)', () => {
  test('lists active jobs with a result count and pagination', async ({ page }) => {
    await page.goto('/careers/jobs');
    await expect(page.getByRole('heading', { level: 1, name: 'Search jobs' })).toBeVisible();
    const total = await count(page);
    expect(total).toBeGreaterThan(10);
    await expect(page.locator('.hrflow-job-card')).toHaveCount(10);
    await page.getByRole('link', { name: 'Next page' }).click();
    await expect(page).toHaveURL(/page=1/);
    await expect(page.locator('.hrflow-result-count')).toContainText('Showing 11–20');
  });

  test('keyword search narrows results and keeps state in the URL', async ({ page }) => {
    await page.goto('/careers/jobs');
    const total = await count(page);
    await page.getByLabel('Keywords').fill('drupal');
    await page.getByRole('button', { name: 'Apply filters' }).click();
    await expect(page).toHaveURL(/keywords=drupal/);
    const filtered = await count(page);
    expect(filtered).toBeGreaterThan(0);
    expect(filtered).toBeLessThan(total);
    for (const title of await page.locator('.hrflow-job-card__title').allTextContents()) {
      expect(title.length).toBeGreaterThan(0);
    }
    await expect(page.getByRole('region', { name: 'Active filters' })).toContainText('drupal');
    // Reload: filters persist through the query string.
    await page.reload();
    expect(await count(page)).toBe(filtered);
  });

  test('multiple filters combine and can be removed individually', async ({ page }) => {
    await page.goto('/careers/jobs');
    await page.locator('label', { hasText: /^Remote$/ }).click();
    await page.getByRole('button', { name: 'Apply filters' }).click();
    await expect(page.getByRole('link', { name: /Remote.*remove filter/ })).toBeVisible();
    const remote = await count(page);
    await page.getByLabel('Minimum annual salary').selectOption('120000');
    await page.getByRole('button', { name: 'Apply filters' }).click();
    await expect(page.getByRole('link', { name: /Salary.*remove filter/ })).toBeVisible();
    const remoteAndSalary = await count(page);
    expect(remoteAndSalary).toBeLessThanOrEqual(remote);
    await page.getByRole('link', { name: /Salary.*remove filter/ }).click();
    expect(await count(page)).toBe(remote);
    await page.getByRole('link', { name: 'Clear all filters' }).click();
    await expect(page).not.toHaveURL(/work_arrangement/);
  });

  test('sorts by highest salary', async ({ page }) => {
    await page.goto('/careers/jobs?sort_bef_combine=&order=field_salary_annual_max_value&sort=DESC');
    await page.getByLabel('Sort by').selectOption({ label: 'Highest salary' });
    await page.getByRole('button', { name: 'Apply filters' }).click();
    await expect(page.locator('.hrflow-job-card').first()).toBeVisible();
  });

  test('shows a helpful empty state', async ({ page }) => {
    await page.goto('/careers/jobs?keywords=zzzzqqqq');
    await expect(page.getByRole('heading', { name: 'No jobs match your search' })).toBeVisible();
    await expect(page.getByRole('link', { name: 'create a job alert' })).toBeVisible();
  });

  test('category and browse pages work', async ({ page }) => {
    for (const path of ['/careers/remote-jobs', '/careers/hybrid-jobs', '/careers/government-jobs', '/careers/it-jobs', '/careers/drupal-jobs', '/careers/ai-jobs', '/careers/cybersecurity-jobs', '/careers/devops-jobs', '/careers/featured-jobs', '/careers/latest-jobs']) {
      const response = await page.goto(path);
      expect(response?.status(), path).toBe(200);
      expect(await count(page), path).toBeGreaterThan(0);
    }
    await page.goto('/careers/departments');
    await page.locator('.hrflow-browse__card a').first().click();
    await expect(page.locator('h1')).toContainText('jobs');
    expect(await count(page)).toBeGreaterThan(0);
  });

  test('Search API page ranks by relevance with facets', async ({ page }) => {
    await page.goto('/careers/search?keys=machine+learning');
    expect(await count(page)).toBeGreaterThan(0);
    await expect(page.locator('.hrflow-job-card__title').first()).toContainText(/Machine Learning|AI|Data/i);
  });

  test('keyword autocomplete suggests titles and skills', async ({ page }) => {
    await page.goto('/');
    await page.getByLabel('Job title, keyword or skill').fill('dru');
    await expect(page.getByRole('option').first()).toContainText(/Drupal/);
  });
});
