import { test, expect, Page } from '@playwright/test';
import { mkdirSync } from 'node:fs';
import { join } from 'node:path';

/**
 * Captures real screenshots of the running site for the README and
 * docs/screenshots.md. Not part of the regular test run:
 *   SCREENSHOTS=1 ADMIN_LOGIN_URL="$(ddev drush uli --no-browser)" npx playwright test tests/screenshots.spec.ts
 * Output: docs/screenshots/{frontend,account,backend,mobile}/NN-name.png
 */
test.skip(!process.env.SCREENSHOTS, 'set SCREENSHOTS=1 to capture screenshots');

const root = join(__dirname, '..', '..', '..', 'docs', 'screenshots');
const shot = async (page: Page, folder: string, name: string) => {
  mkdirSync(join(root, folder), { recursive: true });
  await page.waitForLoadState('networkidle');
  await page.screenshot({ path: join(root, folder, `${name}.png`), fullPage: true });
};

const frontend: Array<[string, string]> = [
  ['01-home', '/'],
  ['02-search-jobs', '/careers/jobs'],
  ['03-search-filtered', '/careers/jobs?keywords=engineer&salary%5Bmin%5D=120000'],
  ['04-search-api-facets', '/careers/search?keys=engineer'],
  ['06-featured-jobs', '/careers/featured-jobs'],
  ['07-latest-jobs', '/careers/latest-jobs'],
  ['08-remote-jobs', '/careers/remote-jobs'],
  ['09-hybrid-jobs', '/careers/hybrid-jobs'],
  ['10-federal-government-jobs', '/careers/government-jobs'],
  ['11-it-jobs', '/careers/it-jobs'],
  ['12-drupal-jobs', '/careers/drupal-jobs'],
  ['13-ai-ml-jobs', '/careers/ai-jobs'],
  ['14-cybersecurity-jobs', '/careers/cybersecurity-jobs'],
  ['15-devops-jobs', '/careers/devops-jobs'],
  ['16-departments', '/careers/departments'],
  ['17-jobs-by-department', '/careers/department/engineering'],
  ['18-organizations', '/careers/organizations'],
  ['19-jobs-by-organization', '/careers/organization/hrflow-technologies'],
  ['20-locations', '/careers/locations'],
  ['21-jobs-by-location', '/careers/location/va'],
  ['22-career-resources', '/career-resources'],
  ['23-about', '/about'],
  ['24-faq', '/faq'],
  ['25-contact', '/contact'],
  ['26-accessibility-statement', '/accessibility'],
  ['27-privacy-policy', '/privacy'],
  ['28-api-documentation', '/api/docs'],
  ['29-saved-jobs-signed-out', '/careers/saved-jobs'],
  ['30-job-alerts-signed-out', '/careers/job-alerts'],
  ['31-sign-in', '/user/login'],
];

test.describe('desktop', () => {
  test.skip(({ isMobile }) => isMobile, 'desktop only');

  test('frontend', async ({ page }) => {
    for (const [name, path] of frontend) {
      const response = await page.goto(path);
      expect(response?.status(), path).toBe(200);
      await shot(page, 'frontend', name);
    }
    await page.goto('/careers/jobs');
    await page.locator('.hrflow-job-card__title a').first().click();
    await shot(page, 'frontend', '05-job-details');
  });

  test('job seeker account', async ({ page }) => {
    await page.goto('/user/login');
    await page.getByLabel('Username').fill('jobseeker');
    await page.getByLabel('Password').fill('demo-jobseeker');
    await page.getByRole('button', { name: 'Log in' }).click();
    for (const index of [0, 1]) {
      await page.goto('/careers/jobs');
      await page.locator('.hrflow-job-card__title a').nth(index).click();
      const save = page.getByRole('link', { name: 'Save job' });
      if (await save.count()) {
        await save.click();
      }
    }
    await shot(page, 'account', '01-job-saved');
    await page.goto('/careers/saved-jobs');
    await shot(page, 'account', '02-saved-jobs');
    await page.goto('/careers/job-alerts?keywords=drupal');
    if (!(await page.getByRole('row', { name: /Drupal roles/ }).count())) {
      await page.getByLabel('Alert name').fill('Drupal roles');
      await page.getByRole('button', { name: 'Create job alert' }).click();
    }
    await shot(page, 'account', '03-job-alerts');
  });

  test('backend', async ({ page }) => {
    test.skip(!process.env.ADMIN_LOGIN_URL, 'ADMIN_LOGIN_URL not set');
    await page.goto(process.env.ADMIN_LOGIN_URL!);
    const pages: Array<[string, string]> = [
      ['01-dashboard', '/admin/hrflow/jobs/dashboard'],
      ['02-job-sources', '/admin/hrflow/jobs/sources'],
      ['03-add-job-source', '/admin/hrflow/jobs/sources/add'],
      ['04-edit-job-source', '/admin/hrflow/jobs/sources/workday_hrflow'],
      ['05-synchronize-provider', '/admin/hrflow/jobs/sources/usajobs_federal/sync'],
      ['06-test-connection', '/admin/hrflow/jobs/sources/usajobs_federal/test'],
      ['07-upload-json', '/admin/hrflow/jobs/upload'],
      ['08-synchronization-history', '/admin/hrflow/jobs/history'],
      ['10-errors-and-quarantine', '/admin/hrflow/jobs/errors'],
      ['12-duplicate-review', '/admin/hrflow/jobs/duplicates'],
      ['13-queue', '/admin/hrflow/jobs/queue'],
      ['14-settings', '/admin/hrflow/jobs/settings'],
      ['15-reports', '/admin/hrflow/jobs/reports'],
      ['16-job-listing-edit-form', '/node/1/edit'],
      ['17-views-ui', '/admin/structure/views/view/hrflow_job_listings'],
      ['18-search-api-index', '/admin/config/search/search-api/index/hrflow_jobs'],
    ];
    for (const [name, path] of pages) {
      const response = await page.goto(path);
      expect(response?.status(), path).toBe(200);
      await shot(page, 'backend', name);
    }
    await page.goto('/admin/hrflow/jobs/history');
    await page.locator('table a[href*="/history/"]').first().click();
    await shot(page, 'backend', '09-synchronization-run');
    await page.goto('/admin/hrflow/jobs/errors');
    await page.locator('table').getByRole('link', { name: 'View', exact: true }).first().click();
    await shot(page, 'backend', '11-quarantined-record');
    await page.goto('/admin/hrflow/jobs/sources/usajobs_federal/test');
    await page.getByRole('button', { name: 'Test connection' }).click();
    await shot(page, 'backend', '06-test-connection');
  });
});

test.describe('mobile', () => {
  test.skip(({ isMobile }) => !isMobile, 'mobile only');
  test('mobile pages', async ({ page }) => {
    for (const [name, path] of [['01-home', '/'], ['02-search-jobs', '/careers/jobs'], ['04-faq', '/faq'], ['05-departments', '/careers/departments']]) {
      await page.goto(path);
      await shot(page, 'mobile', name);
    }
    await page.goto('/careers/jobs');
    await page.locator('.hrflow-job-card__title a').first().click();
    await shot(page, 'mobile', '03-job-details');
    await page.goto('/');
    await page.getByRole('button', { name: 'Menu' }).click();
    await page.waitForTimeout(400);
    await page.screenshot({ path: join(root, 'mobile', '06-navigation-menu.png') });
  });
});
