<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_reporting\Controller;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Url;
use Drupal\hrflow_job_reporting\Form\ReportFilterForm;
use Drupal\hrflow_job_reporting\ReportBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Synchronization report page and CSV export.
 */
final class ReportController extends ControllerBase {

  public function __construct(
    private readonly ReportBuilder $builder,
    private readonly TimeInterface $time,
    private readonly DateFormatterInterface $dateFormatter,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('hrflow_job_reporting.builder'), $container->get('datetime.time'), $container->get('date.formatter'));
  }

  /**
   * Reads and validates the window/provider filters.
   *
   * @return array{0: int, 1: ?string, 2: int}
   *   Since, provider, days.
   */
  public function filters(Request $request): array {
    return ReportFilterForm::parse($request, $this->time->getCurrentTime());
  }

  /**
   * Report page.
   */
  public function page(Request $request): array {
    [$since, $provider, $days] = $this->filters($request);
    $report = $this->builder->build($since, $provider);
    $rows = [];
    foreach ($report['by_provider'] as $row) {
      $rows[] = [$row['label'], $row['enabled'] ? $this->t('Yes') : $this->t('No'), $row['active_jobs'], $row['health'], $row['last_success'] ? $this->dateFormatter->format($row['last_success'], 'short') : $this->t('Never'), $row['runs'], $row['failed_runs'], $row['created'], $row['updated'], $row['unchanged'], $row['quarantined'], $row['avg_response_ms'] . ' ms'];
    }
    $r = $report['runs'];
    return [
      'filters' => $this->formBuilder()->getForm(ReportFilterForm::class, $days, $provider),
      'summary' => [
        '#type' => 'table',
        '#caption' => $this->t('Totals for the last @days day(s)', ['@days' => $days]),
        '#header' => [$this->t('Runs'), $this->t('Failed runs'), $this->t('Fetched'), $this->t('Created'), $this->t('Updated'), $this->t('Unchanged'), $this->t('Quarantined'), $this->t('Failed'), $this->t('Closed'), $this->t('Expired'), $this->t('Avg. response'), $this->t('Avg. duration')],
        '#rows' => [[$r['runs'], $r['failed_runs'], $r['fetched'], $r['created'], $r['updated'], $r['unchanged'], $r['quarantined'], $r['failed'], $r['closed'], $r['expired'], $r['avg_response_ms'] . ' ms', $r['avg_duration_ms'] . ' ms']],
      ],
      'providers' => [
        '#type' => 'table',
        '#caption' => $this->t('By provider'),
        '#header' => [$this->t('Provider'), $this->t('Enabled'), $this->t('Active jobs'), $this->t('Health'), $this->t('Last success'), $this->t('Runs'), $this->t('Failed runs'), $this->t('Created'), $this->t('Updated'), $this->t('Unchanged'), $this->t('Quarantined'), $this->t('Avg. response')],
        '#rows' => $rows,
      ],
      'export' => [
        '#type' => 'link',
        '#title' => $this->t('Export CSV'),
        '#url' => Url::fromRoute('hrflow_job_reporting.export', [], ['query' => array_filter(['days' => $days, 'provider' => $provider])]),
        '#attributes' => ['class' => ['button', 'button--primary']],
      ],
      '#cache' => ['max-age' => 0],
    ];
  }

  /**
   * CSV download.
   */
  public function export(Request $request): StreamedResponse {
    [$since, $provider] = $this->filters($request);
    $lines = $this->builder->csv($since, $provider);
    return new StreamedResponse(static function () use ($lines) {
      foreach ($lines as $line) {
        echo $line;
      }
    }, 200, [
      'Content-Type' => 'text/csv; charset=utf-8',
      'Content-Disposition' => 'attachment; filename="hrflow-sync-report-' . gmdate('Ymd') . '.csv"',
      'Cache-Control' => 'private, no-store',
    ]);
  }

}
