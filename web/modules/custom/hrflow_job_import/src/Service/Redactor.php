<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Service;

/**
 * Removes credentials and secrets from data written to logs and reports.
 */
final class Redactor {

  private const SENSITIVE_KEY = '/(pass(word)?|secret|token|api[_-]?key|authori[sz]ation|credential|cookie|private[_-]?key|signature|session)/i';

  /**
   * Redacts sensitive keys recursively and secret-looking substrings.
   */
  public static function redact(mixed $data): mixed {
    if (is_array($data)) {
      $out = [];
      foreach ($data as $key => $value) {
        $out[$key] = (is_string($key) && preg_match(self::SENSITIVE_KEY, $key)) ? '[REDACTED]' : self::redact($value);
      }
      return $out;
    }
    if (is_string($data)) {
      $data = preg_replace('/(Bearer|Basic)\s+[A-Za-z0-9._~+\/=-]+/i', '$1 [REDACTED]', $data) ?? $data;
      $data = preg_replace('/([?&](api_key|apikey|key|token|access_token|client_secret|sig|signature|X-Amz-Signature|X-Amz-Credential)=)[^&\s]+/i', '$1[REDACTED]', $data) ?? $data;
      return preg_replace('#(://)[^/\s:@]+:[^/\s@]+@#', '$1[REDACTED]@', $data) ?? $data;
    }
    return $data;
  }

  /**
   * Encodes redacted data as size-limited JSON for storage.
   */
  public static function toJson(mixed $data, int $maxBytes = 65536): string {
    $json = json_encode(self::redact($data), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE) ?: '{}';
    return strlen($json) > $maxBytes ? substr($json, 0, $maxBytes) . '…[truncated]' : $json;
  }

}
