<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Exception;

/**
 * A temporary failure (lock contention, deadlock, race) worth retrying.
 */
final class TransientImportException extends \RuntimeException {}
