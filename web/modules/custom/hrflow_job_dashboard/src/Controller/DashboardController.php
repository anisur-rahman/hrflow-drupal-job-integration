<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_dashboard\Controller;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Url;
use Drupal\hrflow_job_reporting\Form\ReportFilterForm;
use Drupal\hrflow_job_reporting\ReportBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Integration dashboard. Every number comes from the database.
 */
final class DashboardController extends ControllerBase {

  public function __construct(
    private readonly ReportBuilder $builder,
    private readonly DateFormatterInterface $dateFormatter,
    private readonly TimeInterface $time,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('hrflow_job_reporting.builder'), $container->get('date.formatter'), $container->get('datetime.time'));
  }

  /**
   * Builds the dashboard.
   */
  public function dashboard(Request $request): array {
    [$since, $provider, $days] = ReportFilterForm::parse($request, $this->time->getCurrentTime());
    $report = $this->builder->build($since, $provider);
    $t = $report['totals'];
    $r = $report['runs'];
    $lastSuccess = max(array_merge([0], array_column($report['by_provider'], 'last_success')));
    $kpis = [
      ['label' => $this->t('Total imported jobs'), 'value' => $t['total']],
      ['label' => $this->t('Active jobs'), 'value' => $t['active']],
      ['label' => $this->t('Expired jobs'), 'value' => $t['expired']],
      ['label' => $this->t('Closed jobs'), 'value' => $t['closed']],
      ['label' => $this->t('Failed records (open)'), 'value' => $t['failed_records'], 'url' => Url::fromRoute('hrflow_job_import.errors')->toString(), 'alert' => $t['failed_records'] > 0],
      ['label' => $this->t('Duplicates to review'), 'value' => $t['duplicates'], 'url' => Url::fromRoute('hrflow_job_import.duplicates')->toString()],
      ['label' => $this->t('New jobs (@d d)', ['@d' => $days]), 'value' => $r['created']],
      ['label' => $this->t('Updated jobs (@d d)', ['@d' => $days]), 'value' => $r['updated']],
      ['label' => $this->t('Unchanged (@d d)', ['@d' => $days]), 'value' => $r['unchanged']],
      ['label' => $this->t('Queue depth'), 'value' => $report['queue']['depth'] . ($report['queue']['retry'] ? ' (+' . $report['queue']['retry'] . ' retry)' : ''), 'url' => Url::fromRoute('hrflow_job_import.queue')->toString()],
      ['label' => $this->t('Avg. API response'), 'value' => $r['avg_response_ms'] . ' ms'],
      ['label' => $this->t('Avg. sync duration'), 'value' => number_format($r['avg_duration_ms'] / 1000, 1) . ' s'],
      ['label' => $this->t('Last successful sync'), 'value' => $lastSuccess ? $this->dateFormatter->formatTimeDiffSince($lastSuccess) . ' ' . $this->t('ago') : $this->t('Never')],
      ['label' => $this->t('Next scheduled sync'), 'value' => $this->dateFormatter->format($report['next_fetch'], 'custom', 'M j, g:i a')],
    ];
    $chart = function (string $id, $title, $description, array $data, string $unit = '') {
      $bars = [];
      foreach ($data as $label => $value) {
        $bars[] = ['label' => (string) $label, 'value' => (int) $value];
      }
      return ['#theme' => 'hrflow_bar_chart', '#id' => $id, '#title' => $title, '#description' => $description, '#bars' => $bars, '#max' => max(1, ...array_map('intval', array_values($data) ?: [1])), '#unit' => $unit];
    };
    $providerActive = [];
    $responseTimes = [];
    foreach ($report['by_provider'] as $row) {
      $providerActive[$row['label']] = $row['active_jobs'];
      $responseTimes[$row['label']] = $row['avg_response_ms'];
    }
    arsort($providerActive);
    $daily = [];
    foreach ($report['daily'] as $day => $counts) {
      $daily[$day] = $counts['created'] + $counts['updated'];
    }
    $providers = [];
    foreach ($report['by_provider'] as $row) {
      $providers[] = $row + [
        'last_success_label' => $row['last_success'] ? $this->dateFormatter->format($row['last_success'], 'short') : (string) $this->t('Never'),
        'sync_url' => Url::fromRoute('hrflow_job_import.provider_sync', ['hrflow_job_provider' => $row['id']])->toString(),
        'history_url' => Url::fromRoute('hrflow_job_import.history', [], ['query' => ['provider' => $row['id']]])->toString(),
      ];
    }
    return [
      '#theme' => 'hrflow_dashboard',
      '#kpis' => $kpis,
      '#filters' => $this->formBuilder()->getForm(ReportFilterForm::class, $days, $provider),
      '#charts' => [
        $chart('by-provider', $this->t('Active jobs by provider'), $this->t('Number of active job listings currently supplied by each provider feed.'), $providerActive),
        $chart('by-department', $this->t('Active jobs by department'), $this->t('Top departments by active job listings.'), $report['by_department']),
        $chart('by-location', $this->t('Active jobs by location'), $this->t('Top states and regions by active job listings.'), $report['by_location']),
        $chart('daily', $this->t('Jobs created or updated per day'), $this->t('Created plus updated job records per day in the selected range.'), $daily),
        $chart('response', $this->t('Average API response time by provider'), $this->t('Mean HTTP response time of provider requests in the selected range.'), $responseTimes, 'ms'),
      ],
      '#providers' => $providers,
      '#meta' => ['days' => $days, 'provider' => $provider, 'generated' => $this->dateFormatter->format($this->time->getCurrentTime(), 'long')],
      '#attached' => ['library' => ['hrflow_job_dashboard/dashboard']],
      '#cache' => ['max-age' => 0],
    ];
  }

}
