<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Service;

use Drupal\hrflow_job_core\Taxonomy\CanonicalTermRegistry;

/**
 * Assigns canonical job categories from provider categories, titles and skills.
 *
 * Categories drive browse pages (IT, Drupal, AI/ML, Cybersecurity, DevOps,
 * Federal Government). Rules are keyword based and deterministic.
 */
final class JobCategoryClassifier {

  /**
   * Category key => regular expression matched against title and skills.
   */
  private const RULES = [
    'drupal' => '/\bdrupal\b/i',
    'ai_ml' => '/\b(machine learning|ml|artificial intelligence|ai|llm|generative ai|pytorch|tensorflow|mlops|data scientist)\b/i',
    'cybersecurity' => '/\b(cyber|security|siem|incident response|zero trust|nist)\b/i',
    'devops' => '/\b(devops|sre|site reliability|kubernetes|terraform|platform engineer|cloud operations)\b/i',
    'information_technology' => '/\b(software|developer|engineer|it specialist|web|frontend|full stack|systems administration|architect|drupal|devops|data)\b/i',
    'data_science' => '/\b(data scientist|data science|analytics|sql)\b/i',
  ];

  private const GOVERNMENT_ORG = '/\b(federal|department of|national|administration|agency|office of|u\.s\.|bureau)\b/i';

  public function __construct(private readonly CanonicalTermRegistry $registry) {}

  /**
   * Returns canonical category keys or labels for a job.
   *
   * @param string[] $providerCategories
   *   Categories supplied by the provider.
   * @param string $title
   *   Job title.
   * @param string[] $skills
   *   Skills.
   * @param string $organization
   *   Organization name.
   * @param string $source
   *   Canonical source key.
   *
   * @return string[]
   *   Category values (canonical keys where known, otherwise provider labels).
   */
  public function classify(array $providerCategories, string $title, array $skills, string $organization, string $source): array {
    $categories = [];
    foreach ($providerCategories as $category) {
      $category = trim((string) $category);
      if ($category !== '') {
        $categories[] = $this->registry->resolveKey('job_categories', $category) ?? $category;
      }
    }
    $haystack = $title . ' ' . implode(' ', $skills);
    foreach (self::RULES as $key => $pattern) {
      if (preg_match($pattern, $haystack)) {
        $categories[] = $key;
      }
    }
    if ($source === 'usajobs' || preg_match(self::GOVERNMENT_ORG, $organization)) {
      $categories[] = 'government';
    }
    return array_values(array_unique($categories));
  }

}
