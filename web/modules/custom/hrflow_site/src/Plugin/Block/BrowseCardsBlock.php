<?php

declare(strict_types=1);

namespace Drupal\hrflow_site\Plugin\Block;

use Drupal\Core\Url;
use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Department or organization cards with counts.
 */
#[Block(id: 'hrflow_browse_cards', admin_label: new TranslatableMarkup('HRFlow browse cards'), category: new TranslatableMarkup('HRFlow'))]
final class BrowseCardsBlock extends HrflowBlockBase {

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration(): array {
    return ['type' => 'department', 'limit' => 6];
  }

  /**
   * {@inheritdoc}
   */
  public function blockForm($form, FormStateInterface $form_state): array {
    $form['type'] = ['#type' => 'radios', '#title' => $this->t('Cards'), '#options' => ['department' => $this->t('Departments'), 'organization' => $this->t('Organizations')], '#default_value' => $this->configuration['type']];
    $form['limit'] = ['#type' => 'number', '#title' => $this->t('Number of cards'), '#min' => 1, '#max' => 24, '#default_value' => $this->configuration['limit']];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function blockSubmit($form, FormStateInterface $form_state): void {
    $this->configuration['type'] = $form_state->getValue('type');
    $this->configuration['limit'] = (int) $form_state->getValue('limit');
  }

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    $organization = $this->configuration['type'] === 'organization';
    $items = [];
    foreach ($this->stats->topTerms($organization ? 'field_organization' : 'field_department', (int) $this->configuration['limit']) as $row) {
      $items[] = [
        '#type' => 'component',
        '#component' => $organization ? 'hrflow_uswds:organization-card' : 'hrflow_uswds:department-card',
        '#props' => ['label' => $row['name'], 'count' => $row['count'], 'url' => ($organization ? '/careers/organization/' : '/careers/department/') . self::slug($row['name'])],
        '#prefix' => '<li>',
        '#suffix' => '</li>',
      ];
    }
    return [
      'list' => ['#prefix' => '<ul class="hrflow-category-grid">', '#suffix' => '</ul>'] + $items,
      'more' => [
        '#type' => 'link',
        '#title' => $organization ? $this->t('All organizations') : $this->t('All departments'),
        '#url' => Url::fromUserInput($organization ? '/careers/organizations' : '/careers/departments'),
        '#prefix' => '<p class="hrflow-more">',
        '#suffix' => '</p>',
      ],
    ];
  }

}
