<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Attribute;

use Drupal\Component\Plugin\Attribute\Plugin;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Defines a recruitment provider adapter plugin.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class JobProvider extends Plugin {

  /**
   * Constructs a JobProvider attribute.
   *
   * @param string $id
   *   Plugin ID.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup $label
   *   Human readable name.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup|null $description
   *   Description, including the contract the adapter was written against.
   * @param string $transport
   *   Transport: http, sftp, s3 or file.
   * @param string[] $auth_methods
   *   Supported authentication methods.
   * @param bool $supports_incremental
   *   Whether the adapter can request only records changed since a date.
   * @param string $source
   *   Canonical job source key (job_sources vocabulary).
   * @param string $file_format
   *   Upload file format: json or csv.
   * @param class-string|null $deriver
   *   Deriver class.
   */
  public function __construct(
    public readonly string $id,
    public readonly TranslatableMarkup $label,
    public readonly ?TranslatableMarkup $description = NULL,
    public readonly string $transport = 'http',
    public readonly array $auth_methods = ['none'],
    public readonly bool $supports_incremental = FALSE,
    public readonly string $source = '',
    public readonly string $file_format = 'json',
    public readonly ?string $deriver = NULL,
  ) {}

}
