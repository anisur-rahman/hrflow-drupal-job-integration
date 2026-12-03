<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_core\Hook;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Session\AccountInterface;

/**
 * Hook implementations for HRFlow Job Core.
 */
final class JobCoreHooks {

  /**
   * Integration-only node fields hidden from the public.
   */
  public const INTERNAL_FIELDS = [
    'field_provider_id',
    'field_checksum',
    'field_sync_run_id',
    'field_last_seen',
    'field_last_sync',
    'field_salary_annual_min',
    'field_salary_annual_max',
  ];

  /**
   * Restricts viewing of provider identity and synchronization metadata.
   *
   * These fields are operational data. They are never rendered for, or
   * serialized to, users without "view hrflow job internals", including via
   * JSON:API or REST. The import pipeline reads them without access checks.
   */
  #[Hook('entity_field_access')]
  public function entityFieldAccess(string $operation, FieldDefinitionInterface $field_definition, AccountInterface $account, ?FieldItemListInterface $items = NULL): AccessResultInterface {
    if ($operation === 'view'
      && $field_definition->getTargetEntityTypeId() === 'node'
      && in_array($field_definition->getName(), self::INTERNAL_FIELDS, TRUE)) {
      return AccessResult::forbiddenIf(!$account->hasPermission('view hrflow job internals'))->cachePerPermissions();
    }
    return AccessResult::neutral();
  }

}
