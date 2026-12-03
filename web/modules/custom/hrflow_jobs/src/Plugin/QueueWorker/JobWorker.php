<?php
namespace Drupal\hrflow_jobs\Plugin\QueueWorker;
use Drupal\Core\Queue\QueueWorkerBase;
use Drupal\Core\Queue\Attribute\QueueWorker;
use Drupal\Core\StringTranslation\TranslatableMarkup;
#[QueueWorker(id: 'hrflow_jobs', title: new TranslatableMarkup('HRFlow job import'), cron: ['time'=>60])]
final class JobWorker extends QueueWorkerBase {
  public function processItem($data): void {
    try { $result = \Drupal::service('hrflow_jobs.importer')->import($data); \Drupal::logger('hrflow_jobs')->notice('Job import: @result',['@result'=>$result]); }
    catch (\InvalidArgumentException $e) { \Drupal::logger('hrflow_jobs')->error('Invalid job record: @message',['@message'=>$e->getMessage()]); }
  }
}
