<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_core\Taxonomy;

use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Extension\ModuleExtensionList;
use Symfony\Component\Yaml\Yaml;

/**
 * Canonical taxonomy vocabulary terms and their provider synonyms.
 *
 * The registry is the single source of truth for mapping provider spellings
 * such as "Full-time", "FULL_TIME" or "fulltime" to one canonical key
 * ("full_time"). Definitions live in hrflow_job_core.canonical_terms.yml.
 */
final class CanonicalTermRegistry {

  private const CACHE_ID = 'hrflow_job_core:canonical_terms';

  /**
   * Parsed definitions keyed by vocabulary then canonical key.
   *
   * @var array<string, array<string, array{label: string, synonyms: string[]}>>|null
   */
  private ?array $definitions = NULL;

  /**
   * Lookup index: vocabulary => normalized spelling => canonical key.
   *
   * @var array<string, array<string, string>>|null
   */
  private ?array $index = NULL;

  public function __construct(
    private readonly ModuleExtensionList $moduleList,
    private readonly CacheBackendInterface $cache,
  ) {}

  /**
   * Normalizes a raw provider value for comparison.
   *
   * Lower-cases, folds separators (space, dash, underscore, slash, dot) and
   * collapses whitespace, so "Full-Time", "full_time" and " FULL TIME " are
   * all compared as "full time". "fulltime" is handled through synonyms.
   */
  public static function normalize(string $value): string {
    $value = mb_strtolower(trim(html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5)));
    $value = preg_replace('/[\s\-_.]+/u', ' ', $value) ?? $value;
    return trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
  }

  /**
   * Builds a machine key from an arbitrary label.
   */
  public static function machineKey(string $value): string {
    $key = preg_replace('/[^a-z0-9]+/', '_', self::normalize(str_replace(['/', '&', '+'], [' ', ' and ', ' plus '], $value))) ?? '';
    return substr(trim($key, '_'), 0, 128);
  }

  /**
   * Resolves a provider value to a canonical key, if known.
   */
  public function resolveKey(string $vocabulary, string $value): ?string {
    $normalized = self::normalize($value);
    if ($normalized === '') {
      return NULL;
    }
    $index = $this->index()[$vocabulary] ?? [];
    return $index[$normalized] ?? $index[str_replace(' ', '', $normalized)] ?? NULL;
  }

  /**
   * Returns the definition of a canonical term.
   *
   * @return array{label: string, synonyms: string[]}|null
   *   The definition or NULL.
   */
  public function definition(string $vocabulary, string $key): ?array {
    return $this->definitions()[$vocabulary][$key] ?? NULL;
  }

  /**
   * All definitions keyed by vocabulary.
   *
   * @return array<string, array<string, array{label: string, synonyms: string[]}>>
   *   Definitions.
   */
  public function definitions(): array {
    if ($this->definitions === NULL) {
      if ($cached = $this->cache->get(self::CACHE_ID)) {
        $this->definitions = $cached->data;
      }
      else {
        $file = $this->moduleList->getPath('hrflow_job_core') . '/hrflow_job_core.canonical_terms.yml';
        $raw = Yaml::parseFile($file);
        $this->definitions = [];
        foreach ($raw as $vocabulary => $terms) {
          foreach ($terms as $key => $definition) {
            $this->definitions[$vocabulary][(string) $key] = [
              'label' => (string) $definition['label'],
              'synonyms' => array_map('strval', $definition['synonyms'] ?? []),
            ];
          }
        }
        $this->cache->set(self::CACHE_ID, $this->definitions);
      }
    }
    return $this->definitions;
  }

  /**
   * Builds the synonym lookup index.
   *
   * @return array<string, array<string, string>>
   *   Index.
   */
  private function index(): array {
    if ($this->index === NULL) {
      $this->index = [];
      foreach ($this->definitions() as $vocabulary => $terms) {
        foreach ($terms as $key => $definition) {
          foreach (array_merge([$key, $definition['label']], $definition['synonyms']) as $spelling) {
            $normalized = self::normalize((string) $spelling);
            $this->index[$vocabulary][$normalized] = $key;
            $this->index[$vocabulary][str_replace(' ', '', $normalized)] = $key;
          }
        }
      }
    }
    return $this->index;
  }

}
