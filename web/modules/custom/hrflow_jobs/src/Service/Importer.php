<?php
namespace Drupal\hrflow_jobs\Service;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Lock\LockBackendInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
final class Importer {
  public function __construct(private EntityTypeManagerInterface $entities, private LockBackendInterface $lock, private LoggerChannelFactoryInterface $logger) {}
  public function import(array $job): string {
    foreach (['external_id','source','title','apply'] as $key) {
      if (!isset($job[$key]) || !is_string($job[$key]) || trim($job[$key]) === '' || strlen($job[$key]) > 255) throw new \InvalidArgumentException("Invalid $key");
    }
    if (!filter_var($job['apply'], FILTER_VALIDATE_URL) || parse_url($job['apply'], PHP_URL_SCHEME) !== 'https') throw new \InvalidArgumentException('HTTPS application URL required');
    foreach (['salary_min','salary_max'] as $key) if (isset($job[$key]) && (!is_int($job[$key]) || $job[$key] < 0)) throw new \InvalidArgumentException('Invalid salary');
    if (isset($job['salary_min'],$job['salary_max']) && $job['salary_min'] > $job['salary_max']) throw new \InvalidArgumentException('Invalid salary range');
    if (!empty($job['closing'])) { $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $job['closing']); if (!$date || $date->format('Y-m-d') !== $job['closing']) throw new \InvalidArgumentException('Invalid closing date'); }
    $key = 'hrflow_jobs:' . hash('sha256', $job['source'] . ':' . $job['external_id']);
    if (!$this->lock->acquire($key, 60)) throw new \RuntimeException('Job locked; retry');
    try {
      $storage = $this->entities->getStorage('node');
      $ids = $storage->getQuery()->accessCheck(FALSE)->condition('type','job_listing')->condition('field_job_source',$job['source'])->condition('field_job_external_id',$job['external_id'])->range(0,1)->execute();
      $node = $ids ? $storage->load(reset($ids)) : $storage->create(['type'=>'job_listing','uid'=>0]);
      $published = ($job['status'] ?? 'open') === 'open' && (empty($job['closing']) || $job['closing'] >= gmdate('Y-m-d'));
      ksort($job); $checksum = hash('sha256',json_encode($job, JSON_THROW_ON_ERROR));
      if ($ids && $node->get('field_job_checksum')->value === $checksum && $node->isPublished() === $published) return 'unchanged';
      $node->setTitle($job['title']);
      foreach (['external_id','source','organization','location','department','work_mode','employment','salary_min','salary_max','closing','description'] as $field) $node->set('field_job_'.$field,$job[$field] ?? NULL);
      $node->set('field_job_apply',['uri'=>$job['apply']]);
      $node->set('field_job_checksum',$checksum); $node->setPublished($published);
      $violations = $node->validate(); if ($violations->count()) throw new \InvalidArgumentException((string)$violations);
      $node->save(); return $ids ? 'updated' : 'created';
    } finally { $this->lock->release($key); }
  }
}
