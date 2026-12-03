<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Service;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\hrflow_job_import\Exception\ProviderException;

/**
 * Resolves credential references to secret values at runtime.
 *
 * Supported references (configuration only ever stores the reference):
 * - env:VARIABLE_NAME - environment variable (DDEV, Kubernetes Secrets
 *   populated from AWS Secrets Manager by External Secrets Operator).
 * - key:key_id - a Key module key (when the Key module is enabled).
 */
final class CredentialResolver {

  public function __construct(
    private readonly ModuleHandlerInterface $moduleHandler,
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Returns the secret for a reference.
   *
   * @throws \Drupal\hrflow_job_import\Exception\ProviderException
   */
  public function resolve(string $reference): string {
    $reference = trim($reference);
    if ($reference === '') {
      throw new ProviderException('No credential reference is configured.');
    }
    [$type, $name] = array_pad(explode(':', $reference, 2), 2, '');
    $value = match ($type) {
      'env' => preg_match('/^[A-Z0-9_]{1,128}$/', $name) ? getenv($name) : FALSE,
      'key' => $this->fromKeyModule($name),
      default => throw new ProviderException(sprintf('Unsupported credential reference type "%s". Use env: or key:.', $type)),
    };
    if (!is_string($value) || $value === '') {
      throw new ProviderException(sprintf('Credential reference "%s" is not available in this environment.', $reference));
    }
    return $value;
  }

  /**
   * Whether a reference can be resolved, without revealing the value.
   */
  public function isAvailable(string $reference): bool {
    try {
      $this->resolve($reference);
      return TRUE;
    }
    catch (ProviderException) {
      return FALSE;
    }
  }

  /**
   * Validates the syntax of a reference (used by forms).
   */
  public static function isValidReference(string $reference): bool {
    return $reference === '' || (bool) preg_match('/^(env:[A-Z0-9_]{1,128}|key:[a-z0-9_]{1,128})$/', $reference);
  }

  /**
   * Reads a key from the Key module.
   */
  private function fromKeyModule(string $id): string|false {
    if (!$this->moduleHandler->moduleExists('key')) {
      throw new ProviderException('The Key module is not enabled; key: references cannot be resolved.');
    }
    /** @var \Drupal\key\KeyInterface|null $key */
    $key = $this->entityTypeManager->getStorage('key')->load($id);
    return $key ? (string) $key->getKeyValue() : FALSE;
  }

}
