<?php

declare(strict_types=1);

namespace Drupal\hrflow_site\Plugin\Block;

use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Homepage hero with quick job search and live statistics.
 */
#[Block(id: 'hrflow_hero_search', admin_label: new TranslatableMarkup('HRFlow hero search'), category: new TranslatableMarkup('HRFlow'))]
final class HeroSearchBlock extends HrflowBlockBase {

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    $stats = [
      ['label' => $this->t('Open positions'), 'value' => number_format($this->stats->activeJobs())],
      ['label' => $this->t('Hiring organizations'), 'value' => number_format($this->stats->distinct('field_organization'))],
      ['label' => $this->t('Recruitment sources'), 'value' => number_format($this->stats->distinct('field_job_source'))],
    ];
    return [
      '#type' => 'component',
      '#component' => 'hrflow_uswds:hero',
      '#props' => [
        'heading' => (string) $this->t('Find your next opportunity'),
        'lead' => (string) $this->t('Search open positions from federal agencies and private employers across ten recruitment systems. Apply directly on each employer’s website.'),
      ],
      '#slots' => [
        'content' => [
          'search' => [
            '#type' => 'component',
            '#component' => 'hrflow_uswds:job-search-form',
            '#props' => ['action' => '/careers/jobs', 'locations' => $this->stats->stateOptions()],
          ],
          'stats' => [
            '#type' => 'inline_template',
            '#template' => '<dl class="hrflow-stats">{% for s in stats %}<div><dt>{{ s.label }}</dt><dd>{{ s.value }}</dd></div>{% endfor %}</dl>',
            '#context' => ['stats' => $stats],
          ],
        ],
      ],
    ];
  }

}
