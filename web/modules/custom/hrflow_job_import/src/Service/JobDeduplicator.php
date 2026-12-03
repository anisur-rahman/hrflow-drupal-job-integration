<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Service;

use Drupal\Core\Database\Query\Merge;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Database\Connection;
use Drupal\hrflow_job_core\Taxonomy\CanonicalTermRegistry;

/**
 * Duplicate detection.
 *
 * Level 1 (authoritative, automatic): provider feed + external ID through
 * the unique identity table. Levels 2-3 (canonical application URL and
 * organization + requisition number) only *flag* potential duplicates for
 * administrator review; unrelated jobs are never merged automatically and
 * similar titles alone never count as a match.
 */
final class JobDeduplicator {

  /**
   * Query parameters stripped when canonicalizing application URLs.
   */
  private const TRACKING_PARAMS = '/^(utm_.*|gh_src|gh_jid|source|src|ref|referrer|lever-source.*|trk|mc_cid|mc_eid|fbclid|gclid)$/i';

  public function __construct(
    private readonly IdentityRepository $identities,
    private readonly Connection $database,
    private readonly TimeInterface $time,
  ) {}

  /**
   * Canonical form of an application URL.
   */
  public function canonicalUrl(string $url): string {
    $parts = parse_url(trim($url));
    if (!$parts || empty($parts['host'])) {
      return strtolower(trim($url));
    }
    $query = [];
    parse_str($parts['query'] ?? '', $query);
    $query = array_filter($query, static fn($key) => !preg_match(self::TRACKING_PARAMS, (string) $key), ARRAY_FILTER_USE_KEY);
    ksort($query);
    $port = isset($parts['port']) && !in_array((int) $parts['port'], [80, 443], TRUE) ? ':' . $parts['port'] : '';
    $path = rtrim($parts['path'] ?? '', '/');
    return 'https://' . strtolower($parts['host']) . $port . $path . ($query ? '?' . http_build_query($query) : '');
  }

  /**
   * Hash of the canonical application URL.
   */
  public function applyUrlHash(string $url): ?string {
    return $url === '' ? NULL : hash('sha256', $this->canonicalUrl($url));
  }

  /**
   * Hash of organization + requisition number, when both are known.
   */
  public function orgRequisitionKey(?string $organization, ?string $requisition): ?string {
    if (!$organization || !$requisition) {
      return NULL;
    }
    return hash('sha256', CanonicalTermRegistry::normalize($organization) . '|' . CanonicalTermRegistry::normalize($requisition));
  }

  /**
   * Records potential duplicates of a freshly imported job.
   *
   * @return int
   *   Number of new potential duplicate pairs.
   */
  public function flagPotentialDuplicates(int $identityId, int $nid, string $providerId, ?string $applyUrlHash, ?string $orgRequisitionKey): int {
    $flagged = 0;
    foreach ($this->identities->findCandidates($applyUrlHash, $orgRequisitionKey, $identityId) as $candidate) {
      if ((int) $candidate['nid'] === $nid) {
        continue;
      }
      $reason = ($applyUrlHash && $candidate['apply_url_hash'] === $applyUrlHash) ? 'apply_url' : 'org_requisition';
      $score = $reason === 'apply_url' ? 95 : 80;
      if ($candidate['provider_id'] === $providerId) {
        // Same feed, different external ID: the provider probably re-keyed a job.
        $reason .= '_same_feed';
      }
      [$a, $b] = [min($nid, (int) $candidate['nid']), max($nid, (int) $candidate['nid'])];
      $flagged += (int) $this->database->merge('hrflow_job_duplicate')
        ->keys(['nid' => $a, 'duplicate_nid' => $b, 'reason' => $reason])
        ->insertFields(['nid' => $a, 'duplicate_nid' => $b, 'reason' => $reason, 'score' => $score, 'status' => 'pending', 'created' => $this->time->getCurrentTime(), 'resolved' => 0, 'resolved_by' => 0])
        ->execute() === Merge::STATUS_INSERT;
    }
    return $flagged;
  }

  /**
   * Classifies a job without writing (dry runs).
   *
   * @return string
   *   new, updated or unchanged.
   */
  public function classify(string $providerId, string $externalId, string $checksum): string {
    $row = $this->identities->find($providerId, $externalId);
    if (!$row || !$row['nid']) {
      return 'new';
    }
    return $row['checksum'] === $checksum ? 'unchanged' : 'updated';
  }

}
