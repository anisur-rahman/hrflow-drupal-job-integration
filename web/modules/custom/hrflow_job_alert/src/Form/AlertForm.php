<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_alert\Form;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\hrflow_job_alert\AlertRepository;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Creates a job alert. Values can be pre-filled from search query parameters.
 */
final class AlertForm extends FormBase {

  public function __construct(
    private readonly AlertRepository $repository,
    private readonly EntityTypeManagerInterface $etm,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('hrflow_job_alert.repository'), $container->get('entity_type.manager'));
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'hrflow_job_alert_form';
  }

  /**
   * Term options for a vocabulary.
   */
  private function terms(string $vid): array {
    $options = ['' => $this->t('- Any -')];
    foreach ($this->etm->getStorage('taxonomy_term')->loadTree($vid) as $term) {
      $options[$term->tid] = $term->name;
    }
    return $options;
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $query = $this->getRequest()->query;
    $form['#attributes']['class'][] = 'usa-form';
    $form['label'] = ['#type' => 'textfield', '#title' => $this->t('Alert name'), '#required' => TRUE, '#maxlength' => 128, '#default_value' => $query->get('keywords') ? $this->t('Jobs matching "@k"', ['@k' => mb_substr((string) $query->get('keywords'), 0, 60)]) : ''];
    $form['keywords'] = ['#type' => 'textfield', '#title' => $this->t('Keywords'), '#maxlength' => 128, '#default_value' => (string) $query->get('keywords', '')];
    $form['category'] = ['#type' => 'select', '#title' => $this->t('Job category'), '#options' => $this->terms('job_categories')];
    $form['state'] = ['#type' => 'select', '#title' => $this->t('State'), '#options' => $this->terms('states')];
    $form['work_arrangement'] = ['#type' => 'select', '#title' => $this->t('Work arrangement'), '#options' => $this->terms('work_arrangements')];
    $form['salary_min'] = ['#type' => 'select', '#title' => $this->t('Minimum annual salary (USD equivalent)'), '#options' => ['' => $this->t('Any')] + array_map(fn($amount) => $this->t('$@amount', ['@amount' => number_format($amount)]), [60000 => 60000, 80000 => 80000, 100000 => 100000, 120000 => 120000, 150000 => 150000])];
    $form['frequency'] = ['#type' => 'radios', '#title' => $this->t('How often'), '#options' => ['daily' => $this->t('Daily'), 'weekly' => $this->t('Weekly')], '#default_value' => 'daily', '#required' => TRUE];
    $form['actions'] = ['#type' => 'actions', 'submit' => ['#type' => 'submit', '#value' => $this->t('Create job alert')]];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    if (count($this->repository->forUser((int) $this->currentUser()->id())) >= 20) {
      $form_state->setErrorByName('label', $this->t('You can have up to 20 job alerts. Delete one to create another.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $this->repository->create((int) $this->currentUser()->id(), (string) $form_state->getValue('label'), $form_state->getValues(), (string) $form_state->getValue('frequency'));
    $this->messenger()->addStatus($this->t('Job alert created. We will email @mail when new matching jobs are posted.', ['@mail' => $this->currentUser()->getEmail()]));
  }

}
