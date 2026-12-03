<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_reporting\Form;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * GET filter form (date range + provider) shared by dashboard and reports.
 */
final class ReportFilterForm extends FormBase {

  public function __construct(private readonly EntityTypeManagerInterface $entityTypeManager) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('entity_type.manager'));
  }

  /**
   * Parses the shared ?days= and ?provider= query parameters.
   *
   * @return array{0: int, 1: ?string, 2: int}
   *   Window start, provider ID and number of days.
   */
  public static function parse(Request $request, int $now): array {
    $days = (int) $request->query->get('days', 7);
    $days = in_array($days, [1, 7, 30, 90, 365], TRUE) ? $days : 7;
    $provider = (string) $request->query->get('provider', '');
    $provider = preg_match('/^[a-z0-9_]{1,64}$/', $provider) ? $provider : NULL;
    return [$now - $days * 86400, $provider, $days];
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'hrflow_job_report_filter';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, int $days = 7, ?string $provider = NULL): array {
    $options = ['' => $this->t('All providers')];
    foreach ($this->entityTypeManager->getStorage('hrflow_job_provider')->loadMultiple() as $id => $entity) {
      $options[$id] = $entity->label();
    }
    $form['#method'] = 'get';
    $form['#token'] = FALSE;
    $form['#after_build'][] = [static::class, 'removeInternalFields'];
    $form['#attributes']['class'][] = 'container-inline';
    $form['days'] = ['#type' => 'select', '#title' => $this->t('Date range'), '#options' => [1 => $this->t('Last 24 hours'), 7 => $this->t('Last 7 days'), 30 => $this->t('Last 30 days'), 90 => $this->t('Last 90 days'), 365 => $this->t('Last year')], '#default_value' => $days];
    $form['provider'] = ['#type' => 'select', '#title' => $this->t('Provider'), '#options' => $options, '#default_value' => $provider ?? ''];
    $form['submit'] = ['#type' => 'submit', '#value' => $this->t('Apply'), '#name' => ''];
    return $form;
  }

  /**
   * Removes form_build_id etc. from the GET query string.
   */
  public static function removeInternalFields(array $form): array {
    unset($form['form_build_id'], $form['form_id'], $form['form_token']);
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $form_state->setRedirectUrl(Url::fromRoute('<current>', [], ['query' => array_filter(['days' => $form_state->getValue('days'), 'provider' => $form_state->getValue('provider')])]));
  }

}
