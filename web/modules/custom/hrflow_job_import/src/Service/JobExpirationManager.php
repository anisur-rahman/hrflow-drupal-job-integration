<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Service;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\hrflow_job_core\Enum\JobStatus;
use Drupal\hrflow_job_import\Event\HrflowJobEvents;
use Drupal\hrflow_job_import\Event\JobsDeactivatedEvent;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Unpublishes jobs whose closing time has passed.
 *
 * Closing times are stored in UTC after converting the provider's local
 * end-of-day, so comparing with the current UTC time honours time zones.
 * Jobs are unpublished and kept for reporting; they are never deleted here.
 */
final class JobExpirationManager {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly Connection $database,
    private readonly EventDispatcherInterface $eventDispatcher,
    private readonly TimeInterface $time,
    private readonly AuditLogger $audit,
  ) {}

  /**
   * Expires overdue jobs in bounded batches.
   *
   * @return int[]
   *   Expired node IDs.
   */
  public function expire(?string $providerId = NULL, int $batchSize = 200, int $maxBatches = 50): array {
    $storage = $this->entityTypeManager->getStorage('node');
    $now = gmdate(DateNormalizer::STORAGE_DATETIME, $this->time->getCurrentTime());
    $expired = [];
    for ($batch = 0; $batch < $maxBatches; $batch++) {
      $query = $storage->getQuery()->accessCheck(FALSE)
        ->condition('type', 'job_listing')
        ->condition('field_job_status', JobStatus::publicValues(), 'IN')
        ->condition('field_closing_date', $now, '<')
        ->range(0, $batchSize);
      if ($providerId) {
        $query->condition('field_provider_id', $providerId);
      }
      $ids = $query->execute();
      if (!$ids) {
        break;
      }
      foreach ($storage->loadMultiple($ids) as $node) {
        /** @var \Drupal\node\NodeInterface $node */
        $node->set('field_job_status', JobStatus::Expired->value);
        $node->setUnpublished();
        $node->setNewRevision(TRUE);
        $node->setRevisionLogMessage('Expired: closing date passed.');
        $node->save();
        $expired[] = (int) $node->id();
      }
      $storage->resetCache($ids);
    }
    if ($expired) {
      $this->database->update('hrflow_job_identity')->fields(['status' => 'expired'])->condition('nid', $expired, 'IN')->execute();
      $this->eventDispatcher->dispatch(new JobsDeactivatedEvent($expired, 'expired'), HrflowJobEvents::JOBS_DEACTIVATED);
      $this->audit->log('expire', sprintf('Expired %d job(s).', count($expired)), ['nids' => array_slice($expired, 0, 100)], (string) $providerId);
    }
    return $expired;
  }

}
