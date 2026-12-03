import { test, expect } from '@playwright/test';

test.describe('public JSON API', () => {
  test('lists jobs with pagination metadata', async ({ request }) => {
    const response = await request.get('/api/v1/jobs?per_page=5&sort=salary');
    expect(response.status()).toBe(200);
    const body = await response.json();
    expect(body.data).toHaveLength(5);
    expect(body.meta.per_page).toBe(5);
    expect(body.links.next).toContain('page=2');
    const internal = JSON.stringify(body);
    expect(internal).not.toContain('checksum');
    expect(internal).not.toContain('provider_id');
  });

  test('filters and validates parameters', async ({ request }) => {
    const remote = await (await request.get('/api/v1/jobs?remote=1')).json();
    for (const job of remote.data) expect(job.work_arrangement).toBe('Remote');
    expect((await request.get('/api/v1/jobs?per_page=500')).status()).toBe(400);
    expect((await request.get('/api/v1/jobs/99999999')).status()).toBe(404);
  });

  test('stats, taxonomies, OpenAPI, RSS and Views export', async ({ request }) => {
    expect((await (await request.get('/api/v1/jobs/stats')).json()).data.active_jobs).toBeGreaterThan(0);
    for (const path of ['/api/v1/departments', '/api/v1/organizations', '/api/v1/locations']) {
      expect((await (await request.get(path)).json()).data.length).toBeGreaterThan(0);
    }
    expect((await (await request.get('/api/v1/openapi.json')).json()).openapi).toBe('3.0.3');
    expect(await (await request.get('/careers/jobs/rss')).text()).toContain('<rss');
    expect((await (await request.get('/api/v1/jobs/export?_format=json')).json()).length).toBeGreaterThan(0);
  });
});
