<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Service;

use Drupal\hrflow_job_import\Exception\InvalidPayloadException;
use JsonMachine\Exception\JsonMachineException;
use JsonMachine\Items;
use JsonMachine\JsonDecoder\ExtJsonDecoder;

/**
 * Streams records out of large JSON and CSV files with bounded memory.
 *
 * JSON is parsed incrementally by halaxa/json-machine, so a 100,000 record
 * file never has to be decoded into one PHP array.
 */
final class JsonFileReader {

  /**
   * Yields items found at a JSON pointer (for example "/jobs").
   *
   * @param string $path
   *   Local file path or stream wrapper URI.
   * @param string $pointer
   *   JSON pointer to the record array; "" for a top-level array.
   *
   * @return \Generator<int, array>
   *   Decoded records.
   *
   * @throws \Drupal\hrflow_job_import\Exception\InvalidPayloadException
   */
  public function iterate(string $path, string $pointer = ''): \Generator {
    if (!is_readable($path)) {
      throw new InvalidPayloadException(sprintf('File %s is not readable.', basename($path)));
    }
    try {
      $items = Items::fromFile($path, ['pointer' => $pointer, 'decoder' => new ExtJsonDecoder(TRUE)]);
      $index = 0;
      foreach ($items as $item) {
        if (!is_array($item)) {
          throw new InvalidPayloadException(sprintf('Record %d is not a JSON object.', $index));
        }
        yield $index++ => $item;
      }
    }
    catch (JsonMachineException $e) {
      throw new InvalidPayloadException(sprintf('Invalid JSON in %s: %s', basename($path), $e->getMessage()), $e);
    }
  }

  /**
   * Reads a scalar or object value at a JSON pointer without loading records.
   */
  public function value(string $path, string $pointer): mixed {
    try {
      foreach (Items::fromFile($path, ['pointer' => $pointer, 'decoder' => new ExtJsonDecoder(TRUE)]) as $key => $value) {
        return $value;
      }
    }
    catch (JsonMachineException) {
      return NULL;
    }
    return NULL;
  }

  /**
   * Yields CSV rows as associative arrays keyed by the header row.
   *
   * @return \Generator<int, array<string, string>>
   *   Rows.
   */
  public function iterateCsv(string $path, string $delimiter = ','): \Generator {
    $file = new \SplFileObject($path, 'r');
    $file->setFlags(\SplFileObject::READ_CSV | \SplFileObject::SKIP_EMPTY | \SplFileObject::READ_AHEAD | \SplFileObject::DROP_NEW_LINE);
    $file->setCsvControl($delimiter, '"', '\\');
    $header = NULL;
    $index = 0;
    foreach ($file as $row) {
      if (!is_array($row) || $row === [NULL]) {
        continue;
      }
      if ($header === NULL) {
        $header = array_map(static fn($h) => trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h) ?? ''), $row);
        continue;
      }
      if (count($row) !== count($header)) {
        throw new InvalidPayloadException(sprintf('CSV row %d has %d columns; expected %d.', $index + 2, count($row), count($header)));
      }
      yield $index++ => array_combine($header, array_map('strval', $row));
    }
  }

}
