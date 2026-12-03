<?php

declare(strict_types=1);

namespace Drupal\hrflow_site\Plugin\Block;

use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Call to action for job alerts and saved jobs.
 */
#[Block(id: 'hrflow_alerts_cta', admin_label: new TranslatableMarkup('HRFlow job alerts call to action'), category: new TranslatableMarkup('HRFlow'))]
final class AlertsCtaBlock extends BlockBase {

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    return [
      '#type' => 'inline_template',
      '#template' => '<div class="hrflow-cta"><h2>{{ heading }}</h2><p>{{ body }}</p><a class="usa-button usa-button--inverse" href="/careers/job-alerts">{{ cta }}</a> <a href="/careers/saved-jobs">{{ saved }}</a></div>',
      '#context' => [
        'heading' => $this->t('Never miss a matching job'),
        'body' => $this->t('Create a free account to save jobs and receive daily or weekly email alerts for new positions that match your search.'),
        'cta' => $this->t('Create a job alert'),
        'saved' => $this->t('View saved jobs'),
      ],
    ];
  }

}
