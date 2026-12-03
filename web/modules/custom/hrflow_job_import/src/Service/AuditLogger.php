<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Service;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Session\AccountProxyInterface;
use Psr\Log\LoggerInterface;

/**
 * Structured audit trail (database table + Drupal logger channel).
 */
final class AuditLogger {

  public function __construct(
    private readonly Connection $database,
    private readonly TimeInterface $time,
    private readonly AccountProxyInterface $currentUser,
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * Records an audit event. Context is redacted before storage.
   */
  public function log(string $action, string $message, array $context = [], string $providerId = '', int $runId = 0, string $level = 'info'): void {
    $redacted = Redactor::redact($context);
    $this->database->insert('hrflow_job_audit')->fields([
      'timestamp' => $this->time->getCurrentTime(),
      'uid' => (int) $this->currentUser->id(),
      'action' => mb_substr($action, 0, 64),
      'provider_id' => mb_substr($providerId, 0, 64),
      'run_id' => $runId,
      'message' => mb_substr(Redactor::redact($message), 0, 4000),
      'context' => $redacted ? Redactor::toJson($redacted, 16384) : NULL,
    ])->execute();
    $this->logger->log($level, '[@action] @message', ['@action' => $action, '@message' => Redactor::redact($message), 'provider' => $providerId, 'run' => $runId]);
  }

}
