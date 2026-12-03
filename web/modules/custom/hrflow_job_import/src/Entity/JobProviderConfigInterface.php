<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Entity;

use Drupal\Core\Config\Entity\ConfigEntityInterface;

/**
 * A configured recruitment provider feed.
 *
 * The provider ID is the feed identity: two Greenhouse boards are two
 * providers with the same plugin and different IDs.
 */
interface JobProviderConfigInterface extends ConfigEntityInterface {

  /**
   * The provider plugin ID (usajobs, workday, ...).
   */
  public function getPluginId(): string;

  /**
   * Base URL of the remote service, if any.
   */
  public function getBaseUrl(): string;

  /**
   * Endpoint path, object key or file name.
   */
  public function getEndpoint(): string;

  /**
   * Local, SFTP or S3 location for file based providers.
   */
  public function getFileLocation(): string;

  /**
   * Authentication settings (references to secrets, never secret values).
   *
   * @return array<string, string>
   *   Settings keyed by method, header_name, credential_ref, ...
   */
  public function getAuth(): array;

  /**
   * Request timeout in seconds.
   */
  public function getTimeout(): int;

  /**
   * Allowed requests per minute.
   */
  public function getRateLimit(): int;

  /**
   * Page size (0 = provider default).
   */
  public function getPageSize(): int;

  /**
   * Maximum pages read in one run.
   */
  public function getMaxPages(): int;

  /**
   * Synchronization interval in minutes.
   */
  public function getSyncInterval(): int;

  /**
   * Import mode: "full" (authoritative snapshot) or "incremental".
   */
  public function getImportMode(): string;

  /**
   * Provider time zone used for naive dates.
   */
  public function getTimezone(): string;

  /**
   * Hours a job may be missing from complete snapshots before closing.
   */
  public function getGracePeriodHours(): int;

  /**
   * Whether the live provider API contract has been verified.
   */
  public function isContractVerified(): bool;

  /**
   * Domains application URLs must belong to (empty = any public HTTPS host).
   *
   * @return string[]
   *   Domains.
   */
  public function getAllowedApplyDomains(): array;

  /**
   * Canonical field => source path overrides.
   *
   * @return array<string, string>
   *   Mapping.
   */
  public function getFieldMapping(): array;

}
