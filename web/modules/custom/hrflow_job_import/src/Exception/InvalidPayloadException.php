<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Exception;

/**
 * The provider response is not valid JSON or does not match the contract.
 */
final class InvalidPayloadException extends ProviderException {

  public function __construct(string $message, ?\Throwable $previous = NULL) {
    parent::__construct($message, 0, FALSE, NULL, $previous);
  }

}
