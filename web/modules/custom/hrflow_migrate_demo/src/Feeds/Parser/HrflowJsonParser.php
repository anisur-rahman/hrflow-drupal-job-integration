<?php

declare(strict_types=1);

namespace Drupal\hrflow_migrate_demo\Feeds\Parser;

use Drupal\feeds\Exception\EmptyFeedException;
use Drupal\feeds\FeedInterface;
use Drupal\feeds\Feeds\Item\DynamicItem;
use Drupal\feeds\Feeds\Parser\ParserBase;
use Drupal\feeds\Result\FetcherResultInterface;
use Drupal\feeds\Result\ParserResult;
use Drupal\feeds\StateInterface;
use JsonMachine\Items;
use JsonMachine\JsonDecoder\ExtJsonDecoder;

/**
 * Streaming JSON parser for Feeds (records at the "/jobs" pointer).
 *
 * Provided because the contributed feeds_ex JSON parser has no stable
 * Drupal 11 release; it uses the same bounded-memory streaming parser as
 * the main pipeline.
 *
 * @FeedsParser(
 *   id = "hrflow_json",
 *   title = "HRFlow JSON",
 *   description = @Translation("Parses job records from a JSON file (USAJOBS fixture format).")
 * )
 */
final class HrflowJsonParser extends ParserBase {

  /**
   * {@inheritdoc}
   */
  public function parse(FeedInterface $feed, FetcherResultInterface $fetcher_result, StateInterface $state) {
    $path = $fetcher_result->getFilePath();
    $result = new ParserResult();
    $count = 0;
    foreach (Items::fromFile($path, ['pointer' => '/jobs', 'decoder' => new ExtJsonDecoder(TRUE)]) as $record) {
      if (!is_array($record) || empty($record['job_id'])) {
        continue;
      }
      $item = new DynamicItem();
      foreach (array_keys($this->getMappingSources()) as $key) {
        $value = $record[$key] ?? NULL;
        $item->set($key, is_scalar($value) ? (string) $value : NULL);
      }
      $result->addItem($item);
      $count++;
    }
    if (!$count) {
      throw new EmptyFeedException();
    }
    return $result;
  }

  /**
   * {@inheritdoc}
   */
  public function getMappingSources() {
    return [
      'job_id' => ['label' => $this->t('Job ID')],
      'title' => ['label' => $this->t('Title')],
      'description' => ['label' => $this->t('Description')],
      'apply_url' => ['label' => $this->t('Apply URL')],
      'status' => ['label' => $this->t('Status')],
    ];
  }

}
