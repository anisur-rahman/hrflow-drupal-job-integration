<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Service;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Lock\LockBackendInterface;
use Drupal\hrflow_job_core\Taxonomy\CanonicalTermRegistry;
use Drupal\hrflow_job_import\Exception\TransientImportException;

/**
 * Resolves provider values to taxonomy term IDs without creating duplicates.
 *
 * Resolution order: canonical registry synonyms, the term's stored canonical
 * key, synonyms editors added to terms, then automatic creation. Creation is
 * serialized with the Lock API so concurrent workers never create the same
 * term twice; "Full-time", "Full Time", "FULL_TIME" and "fulltime" all
 * resolve to the single canonical "full_time" term.
 */
final class TaxonomyResolver {

  /**
   * Request-level cache: vid => key => tid.
   *
   * @var array<string, array<string, int>>
   */
  private array $resolved = [];

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly CanonicalTermRegistry $registry,
    private readonly LockBackendInterface $lock,
  ) {}

  /**
   * Returns the term ID for a provider value, creating the term if needed.
   *
   * @param string $vid
   *   Vocabulary ID.
   * @param string|null $value
   *   Provider value (label, synonym or canonical key).
   * @param bool $create
   *   Create unknown terms. Fixed vocabularies pass FALSE.
   */
  public function resolve(string $vid, ?string $value, bool $create = TRUE): ?int {
    $value = trim((string) $value);
    if ($value === '' || mb_strlen($value) > 255) {
      return NULL;
    }
    $key = $this->registry->resolveKey($vid, $value) ?? CanonicalTermRegistry::machineKey($value);
    if ($key === '') {
      return NULL;
    }
    if (isset($this->resolved[$vid][$key])) {
      return $this->resolved[$vid][$key];
    }
    $tid = $this->lookup($vid, $key, $value);
    if ($tid === NULL && $create) {
      $tid = $this->create($vid, $key, $value);
    }
    if ($tid !== NULL) {
      $this->resolved[$vid][$key] = $tid;
    }
    return $tid;
  }

  /**
   * Resolves several values (unique, order preserved).
   *
   * @param string $vid
   *   Vocabulary ID.
   * @param string[] $values
   *   Values.
   * @param bool $create
   *   Create unknown terms.
   *
   * @return int[]
   *   Term IDs.
   */
  public function resolveMultiple(string $vid, array $values, bool $create = TRUE): array {
    $tids = [];
    foreach ($values as $value) {
      if (is_string($value) && ($tid = $this->resolve($vid, $value, $create))) {
        $tids[$tid] = $tid;
      }
    }
    return array_values($tids);
  }

  /**
   * Clears the request cache (tests, long-running workers).
   */
  public function reset(): void {
    $this->resolved = [];
  }

  /**
   * Finds a term by canonical key or editor-maintained synonym.
   */
  private function lookup(string $vid, string $key, string $value): ?int {
    $storage = $this->entityTypeManager->getStorage('taxonomy_term');
    $ids = $storage->getQuery()->accessCheck(FALSE)
      ->condition('vid', $vid)
      ->condition('field_canonical_key', $key)
      ->sort('tid')
      ->range(0, 1)
      ->execute();
    if (!$ids) {
      $ids = $storage->getQuery()->accessCheck(FALSE)
        ->condition('vid', $vid)
        ->condition('field_synonyms', CanonicalTermRegistry::normalize($value))
        ->sort('tid')
        ->range(0, 1)
        ->execute();
    }
    return $ids ? (int) reset($ids) : NULL;
  }

  /**
   * Creates a term under a lock (double-checked).
   */
  private function create(string $vid, string $key, string $value): int {
    $lockName = 'hrflow_term:' . $vid . ':' . $key;
    if (!$this->lock->acquire($lockName, 10)) {
      if ($this->lock->wait($lockName, 5) || !$this->lock->acquire($lockName, 10)) {
        $tid = $this->lookup($vid, $key, $value);
        if ($tid !== NULL) {
          return $tid;
        }
        throw new TransientImportException(sprintf('Could not lock term creation for %s:%s.', $vid, $key));
      }
    }
    try {
      $tid = $this->lookup($vid, $key, $value);
      if ($tid !== NULL) {
        return $tid;
      }
      $definition = $this->registry->definition($vid, $key);
      $label = $definition['label'] ?? $this->label($value);
      $term = $this->entityTypeManager->getStorage('taxonomy_term')->create([
        'vid' => $vid,
        'name' => $label,
        'field_canonical_key' => $key,
        'field_synonyms' => $definition ? array_map([CanonicalTermRegistry::class, 'normalize'], $definition['synonyms']) : [],
      ]);
      $term->save();
      return (int) $term->id();
    }
    finally {
      $this->lock->release($lockName);
    }
  }

  /**
   * Builds a display label for a new term.
   */
  private function label(string $value): string {
    $value = trim(preg_replace('/\s+/u', ' ', strip_tags($value)) ?? $value);
    // Keep acronyms and mixed case ("AWS", "PostgreSQL"); title-case shouting.
    if (mb_strtoupper($value) === $value && mb_strlen($value) > 4 && str_contains($value, ' ')) {
      return mb_convert_case(mb_strtolower($value), MB_CASE_TITLE);
    }
    return $value;
  }

}
