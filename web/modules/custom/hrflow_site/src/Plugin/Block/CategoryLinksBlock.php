<?php

declare(strict_types=1);

namespace Drupal\hrflow_site\Plugin\Block;

use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * "Browse by category" links with active job counts.
 */
#[Block(id: 'hrflow_category_links', admin_label: new TranslatableMarkup('HRFlow category links'), category: new TranslatableMarkup('HRFlow'))]
final class CategoryLinksBlock extends HrflowBlockBase {

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    $categories = $this->stats->countsByKey('field_job_category');
    $arrangements = $this->stats->countsByKey('field_work_arrangement');
    $links = [
      ['/careers/government-jobs', $this->t('Federal government'), $categories['government'] ?? 0],
      ['/careers/it-jobs', $this->t('Information technology'), $categories['information_technology'] ?? 0],
      ['/careers/drupal-jobs', $this->t('Drupal'), $categories['drupal'] ?? 0],
      ['/careers/ai-jobs', $this->t('AI and machine learning'), $categories['ai_ml'] ?? 0],
      ['/careers/cybersecurity-jobs', $this->t('Cybersecurity'), $categories['cybersecurity'] ?? 0],
      ['/careers/devops-jobs', $this->t('DevOps'), $categories['devops'] ?? 0],
      ['/careers/remote-jobs', $this->t('Remote'), $arrangements['remote'] ?? 0],
      ['/careers/hybrid-jobs', $this->t('Hybrid'), $arrangements['hybrid'] ?? 0],
    ];
    return [
      '#type' => 'inline_template',
      '#template' => '<ul class="hrflow-category-grid">{% for l in links %}<li><a href="{{ l.0 }}">{{ l.1 }}<span>{{ l.2 }} {{ l.2 == 1 ? "open position"|t : "open positions"|t }}</span></a></li>{% endfor %}</ul>',
      '#context' => ['links' => $links],
    ];
  }

}
