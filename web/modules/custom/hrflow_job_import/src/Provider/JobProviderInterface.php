<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Provider;

use Drupal\Component\Plugin\PluginInspectionInterface;
use Drupal\hrflow_job_import\Entity\JobProviderConfigInterface;

/**
 * Recruitment provider adapter.
 *
 * Adapters only know how to talk to one provider and how to translate its
 * records into the "mapped record" shape. Everything else (normalization,
 * validation, deduplication, queueing, reconciliation) is shared, so adding
 * a provider never requires changes to the import pipeline.
 */
interface JobProviderInterface extends PluginInspectionInterface {

  /**
   * Binds the adapter to a configured provider feed.
   */
  public function setProvider(JobProviderConfigInterface $provider): static;

  /**
   * The configured provider feed.
   */
  public function getProvider(): JobProviderConfigInterface;

  /**
   * Retrieves raw records, following pagination.
   *
   * Implementations must set $context->complete = TRUE only after every page
   * of an authoritative snapshot was read successfully.
   *
   * @return \Generator<int, array>
   *   Raw provider records.
   *
   * @throws \Drupal\hrflow_job_import\Exception\ProviderException
   */
  public function fetch(FetchContext $context): \Generator;

  /**
   * Reads raw records from a local file in this provider's format.
   *
   * Used for manual uploads, validation and file based feeds. Memory use is
   * bounded: records are streamed.
   *
   * @return \Generator<int, array>
   *   Raw provider records.
   */
  public function readFile(string $path): \Generator;

  /**
   * Maps one raw record to the provider-neutral "mapped record" shape.
   *
   * Values are still raw (dates, salary text, location strings); the
   * JobNormalizer turns them into the canonical model.
   *
   * @return array<string, mixed>
   *   Mapped record.
   */
  public function mapRecord(array $raw): array;

  /**
   * Tests connectivity and authentication without importing anything.
   */
  public function testConnection(): ConnectionTestResult;

  /**
   * Whether incremental (changed-since) requests are supported.
   */
  public function supportsIncremental(): bool;

}
