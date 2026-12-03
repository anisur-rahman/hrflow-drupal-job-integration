<?php

declare(strict_types=1);

namespace Drupal\Tests\hrflow_job_api\Functional;

use Drupal\Core\Test\AssertMailTrait;
use Drupal\node\Entity\Node;
use Drupal\node\NodeInterface;
use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Access control, public pages, API, saved jobs and job alerts.
 */
#[Group('hrflow')]
final class PortalFunctionalTest extends BrowserTestBase {

  use AssertMailTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'hrflow_job_core', 'hrflow_job_import', 'hrflow_job_search', 'hrflow_job_api',
    'hrflow_job_saved', 'hrflow_job_alert', 'hrflow_job_reporting', 'hrflow_job_dashboard',
  ];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Open job.
   */
  private NodeInterface $openJob;
  /**
   * Closed job.
   */
  private NodeInterface $closedJob;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->openJob = $this->createJob('Senior Drupal Developer', 'published', TRUE);
    $this->closedJob = $this->createJob('Retired Position', 'closed', FALSE);
  }

  /**
   * Creates a job listing.
   */
  private function createJob(string $title, string $status, bool $published): NodeInterface {
    $node = Node::create([
      'type' => 'job_listing',
      'title' => $title,
      'status' => (int) $published,
      'field_external_id' => 'T-' . md5($title),
      'field_provider_id' => 'usajobs_federal',
      'field_job_status' => $status,
      'field_apply_url' => ['uri' => 'https://careers.example.com/' . md5($title)],
      'field_checksum' => str_repeat('a', 64),
      'field_posted_date' => gmdate('Y-m-d'),
      'field_closing_date' => gmdate('Y-m-d\TH:i:s', time() + 86400 * 30),
      'field_salary_min' => 120000,
      'field_salary_max' => 150000,
      'field_currency' => 'USD',
      'field_salary_period' => 'year',
      'field_salary_annual_max' => 150000,
    ]);
    $node->save();
    return $node;
  }

  /**
   * Least-privilege access matrix for administrative pages.
   */
  public function testAdminAccessMatrix(): void {
    $pages = [
      'dashboard' => '/admin/hrflow/jobs/dashboard',
      'sources' => '/admin/hrflow/jobs/sources',
      'add_source' => '/admin/hrflow/jobs/sources/add',
      'upload' => '/admin/hrflow/jobs/upload',
      'history' => '/admin/hrflow/jobs/history',
      'errors' => '/admin/hrflow/jobs/errors',
      'duplicates' => '/admin/hrflow/jobs/duplicates',
      'queue' => '/admin/hrflow/jobs/queue',
      'settings' => '/admin/hrflow/jobs/settings',
      'reports' => '/admin/hrflow/jobs/reports',
    ];
    $matrix = [
      'anonymous' => [],
      'job_seeker' => [],
      'auditor' => ['dashboard', 'history', 'errors', 'reports'],
      'hr_manager' => ['dashboard', 'history', 'duplicates', 'reports'],
      'integration_operator' => ['dashboard', 'upload', 'history', 'errors', 'queue', 'reports'],
      'integration_administrator' => array_keys($pages),
    ];
    foreach ($matrix as $role => $allowed) {
      if ($role === 'anonymous') {
        if ($this->loggedInUser) {
          $this->drupalLogout();
        }
      }
      else {
        $account = $this->drupalCreateUser();
        $account->addRole($role);
        $account->save();
        $this->drupalLogin($account);
      }
      foreach ($pages as $key => $path) {
        $this->drupalGet($path);
        $expected = in_array($key, $allowed, TRUE) ? 200 : 403;
        $status = $this->getSession()->getStatusCode();
        $detail = $status === 500 ? mb_substr(strip_tags($this->getSession()->getPage()->getContent()), 0, 400) : '';
        $this->assertSame($expected, $status, "$role $path $detail");
      }
    }
    // Secrets are references only, never shown as values.
    $admin = $this->drupalCreateUser();
    $admin->addRole('integration_administrator');
    $admin->save();
    $this->drupalLogin($admin);
    $this->drupalGet('/admin/hrflow/jobs/sources/workday_hrflow');
    $this->assertSession()->fieldValueEquals('auth[client_secret_ref]', 'env:HRFLOW_OAUTH_CLIENT_SECRET');
    $this->assertSession()->pageTextNotContains('dev-client-secret');
  }

  /**
   * Public listing and API expose only active jobs and public fields.
   */
  public function testPublicPagesAndApi(): void {
    $this->drupalGet('/careers/jobs');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('Senior Drupal Developer');
    $this->assertSession()->pageTextNotContains('Retired Position');

    $this->drupalGet('/careers/jobs', ['query' => ['keywords' => 'drupal']]);
    $this->assertSession()->pageTextContains('Senior Drupal Developer');
    $this->drupalGet('/careers/jobs', ['query' => ['keywords' => 'nonexistentword']]);
    $this->assertSession()->pageTextContains('No jobs match your search');

    $json = json_decode($this->drupalGet('/api/v1/jobs'), TRUE);
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSame(1, $json['meta']['total']);
    $this->assertSame('Senior Drupal Developer', $json['data'][0]['title']);
    $this->assertArrayNotHasKey('checksum', $json['data'][0]);
    $this->assertStringNotContainsString('field_checksum', json_encode($json));

    $this->drupalGet('/api/v1/jobs/' . $this->closedJob->id());
    $this->assertSession()->statusCodeEquals(404);
    $this->drupalGet('/api/v1/jobs', ['query' => ['per_page' => 1000]]);
    $this->assertSession()->statusCodeEquals(400);
    $detail = json_decode($this->drupalGet('/api/v1/jobs/' . $this->openJob->id()), TRUE);
    $this->assertSame('https://careers.example.com/' . md5('Senior Drupal Developer'), $detail['data']['apply_url']);
    $stats = json_decode($this->drupalGet('/api/v1/jobs/stats'), TRUE);
    $this->assertSame(1, $stats['data']['active_jobs']);
  }

  /**
   * Job seekers can save and remove jobs; anonymous users are prompted.
   */
  public function testSavedJobs(): void {
    $this->drupalGet('/careers/saved-jobs');
    $this->assertSession()->pageTextContains('Sign in');

    $seeker = $this->drupalCreateUser();
    $seeker->addRole('job_seeker');
    $seeker->save();
    $this->drupalLogin($seeker);
    $this->drupalGet($this->openJob->toUrl());
    $this->clickLink('Save job');
    $this->assertSession()->pageTextContains('Saved Senior Drupal Developer');
    $this->drupalGet('/careers/saved-jobs');
    $this->assertSession()->linkExists('Senior Drupal Developer');
    $this->drupalGet($this->openJob->toUrl());
    $this->clickLink('Saved – remove from saved jobs');
    $this->drupalGet('/careers/saved-jobs');
    $this->assertSession()->pageTextContains('You have not saved any jobs yet');

    // The toggle route requires a CSRF token.
    $this->drupalGet('/careers/saved-jobs/' . $this->openJob->id() . '/toggle');
    $this->assertSession()->statusCodeEquals(403);
  }

  /**
   * Alerts: create, send through the Mail API (collected, not sent), unsubscribe.
   */
  public function testJobAlerts(): void {
    $seeker = $this->drupalCreateUser();
    $seeker->addRole('job_seeker');
    $seeker->save();
    $this->drupalLogin($seeker);
    $this->drupalGet('/careers/job-alerts');
    $this->submitForm(['label' => 'Drupal roles', 'keywords' => 'Drupal', 'frequency' => 'daily'], 'Create job alert');
    $this->assertSession()->pageTextContains('Job alert created');
    $this->assertSession()->pageTextContains('Drupal roles');

    $repository = $this->container->get('hrflow_job_alert.repository');
    $alert = $repository->forUser((int) $seeker->id())[0];
    $repository->update((int) $alert['id'], ['last_sent' => 0]);
    $totals = $this->container->get('hrflow_job_alert.sender')->sendDue();
    $this->assertSame(1, $totals['sent']);
    $mails = $this->getMails(['key' => 'digest']);
    $this->assertCount(1, $mails);
    $this->assertStringContainsString('Senior Drupal Developer', $mails[0]['body']);
    $this->assertStringContainsString('/careers/job-alerts/unsubscribe/', $mails[0]['body']);

    $this->drupalLogout();
    $this->drupalGet('/careers/job-alerts/unsubscribe/' . $alert['id'] . '/wrong-token-value-1234567');
    $this->assertSession()->statusCodeEquals(404);
    $this->drupalGet('/careers/job-alerts/unsubscribe/' . $alert['id'] . '/' . $alert['token']);
    $this->submitForm([], 'Unsubscribe');
    $this->assertSession()->pageTextContains('You have been unsubscribed');
    $this->assertSame('unsubscribed', $repository->load((int) $alert['id'])['status']);
  }

}
