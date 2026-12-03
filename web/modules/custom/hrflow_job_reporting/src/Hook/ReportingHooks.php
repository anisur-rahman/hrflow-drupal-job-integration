<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_reporting\Hook;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Mail\MailManagerInterface;
use Drupal\Core\State\StateInterface;
use Drupal\hrflow_job_reporting\ReportBuilder;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Daily synchronization report email.
 */
final class ReportingHooks {

  public function __construct(
    #[Autowire(service: 'hrflow_job_reporting.builder')]
    private readonly ReportBuilder $builder,
    private readonly StateInterface $state,
    private readonly TimeInterface $time,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly MailManagerInterface $mailManager,
  ) {}

  /**
   * Implements hook_cron(): send the report once per report interval.
   */
  #[Hook('cron')]
  public function cron(): void {
    $interval = (int) ($this->configFactory->get('hrflow_job_import.settings')->get('schedules.report') ?: 86400);
    $last = (int) $this->state->get('hrflow_job_reporting.last_report', 0);
    $now = $this->time->getCurrentTime();
    if ($now - $last < $interval) {
      return;
    }
    $this->state->set('hrflow_job_reporting.last_report', $now);
    $report = $this->builder->build($now - $interval);
    $this->state->set('hrflow_job_reporting.latest', $report);
    $to = $this->configFactory->get('hrflow_job_import.settings')->get('notify_email') ?: $this->configFactory->get('system.site')->get('mail');
    if ($to) {
      $this->mailManager->mail('hrflow_job_reporting', 'daily', $to, 'en', ['report' => $report]);
    }
  }

  /**
   * Implements hook_mail().
   */
  #[Hook('mail')]
  public function mail(string $key, array &$message, array $params): void {
    if ($key !== 'daily') {
      return;
    }
    $r = $params['report'];
    $message['subject'] = sprintf('[HRFlow] Synchronization report: %d active jobs, %d failed run(s)', $r['totals']['active'], $r['runs']['failed_runs']);
    $message['body'][] = sprintf('Window: %s – %s UTC', gmdate('Y-m-d H:i', $r['window']['since']), gmdate('Y-m-d H:i', $r['window']['until']));
    $message['body'][] = sprintf('Jobs: %d total, %d active, %d expired, %d closed; %d open quarantine records; %d duplicates to review.', $r['totals']['total'], $r['totals']['active'], $r['totals']['expired'], $r['totals']['closed'], $r['totals']['failed_records'], $r['totals']['duplicates']);
    $message['body'][] = sprintf('Runs: %d (%d failed); %d created, %d updated, %d unchanged, %d quarantined.', $r['runs']['runs'], $r['runs']['failed_runs'], $r['runs']['created'], $r['runs']['updated'], $r['runs']['unchanged'], $r['runs']['quarantined']);
    foreach ($r['by_provider'] as $p) {
      $message['body'][] = sprintf('- %s: %s, %d active jobs, last success %s', $p['label'], $p['health'], $p['active_jobs'], $p['last_success'] ? gmdate('Y-m-d H:i', $p['last_success']) . ' UTC' : 'never');
    }
  }

}
