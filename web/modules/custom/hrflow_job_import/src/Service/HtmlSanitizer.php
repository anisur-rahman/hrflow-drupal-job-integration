<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Service;

use Drupal\Component\Utility\Html;
use Drupal\Component\Utility\Xss;

/**
 * Sanitizes untrusted provider HTML before it is stored.
 *
 * This is the first of two layers: stored values are additionally rendered
 * through the "job_restricted_html" text format. Scripts, styles, event
 * handlers, iframes and javascript: URLs are removed here.
 */
final class HtmlSanitizer {

  public const ALLOWED_TAGS = ['a', 'em', 'strong', 'b', 'i', 'cite', 'code', 'ul', 'ol', 'li', 'dl', 'dt', 'dd', 'h3', 'h4', 'h5', 'p', 'br'];

  /**
   * Sanitizes HTML.
   *
   * @param string|null $html
   *   Untrusted HTML.
   * @param bool $entityEncoded
   *   TRUE when the provider HTML-escapes its HTML (Greenhouse style).
   * @param int $maxLength
   *   Maximum length of the sanitized HTML.
   */
  public function sanitize(?string $html, bool $entityEncoded = FALSE, int $maxLength = 60000): string {
    if ($html === NULL || trim($html) === '') {
      return '';
    }
    if ($entityEncoded) {
      $html = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
    // Drop dangerous elements together with their content.
    $html = preg_replace('#<(script|style|iframe|object|embed|svg|math|template|noscript)\b[^>]*>.*?</\1\s*>#is', '', $html) ?? '';
    $html = preg_replace('#<(script|style|iframe|object|embed|svg|math|template|noscript)\b[^>]*/?>#is', '', $html) ?? '';
    // Promote headings above h3 so the page outline stays valid.
    $html = preg_replace('#<(/?)h[12](\s[^>]*)?>#i', '<$1h3>', $html) ?? $html;
    $clean = Xss::filter($html, self::ALLOWED_TAGS);
    $clean = Html::normalize($clean);
    $clean = trim(preg_replace('/\n{3,}/', "\n\n", $clean) ?? $clean);
    return mb_strlen($clean) > $maxLength ? Html::normalize(mb_substr($clean, 0, $maxLength)) : $clean;
  }

  /**
   * Converts a list of strings into a sanitized HTML list.
   *
   * @param string[]|string|null $items
   *   Items or an HTML/text string.
   */
  public function listToHtml(array|string|null $items): string {
    if ($items === NULL || $items === [] || $items === '') {
      return '';
    }
    if (is_string($items)) {
      return str_contains($items, '<') ? $this->sanitize($items) : $this->sanitize('<p>' . Html::escape($items) . '</p>');
    }
    $lis = '';
    foreach ($items as $item) {
      if (is_string($item) && trim($item) !== '') {
        $lis .= '<li>' . (str_contains($item, '<') ? $item : Html::escape(trim($item))) . '</li>';
      }
    }
    return $lis === '' ? '' : $this->sanitize('<ul>' . $lis . '</ul>');
  }

  /**
   * Plain text version (for summaries, JSON-LD and search snippets).
   */
  public function toPlainText(string $html, int $maxLength = 0): string {
    $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace(['</p>', '<br>', '</li>'], [' ', ' ', '; '], $html)), ENT_QUOTES | ENT_HTML5)) ?? '');
    return $maxLength && mb_strlen($text) > $maxLength ? rtrim(mb_substr($text, 0, $maxLength - 1)) . '…' : $text;
  }

}
