<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_alert\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\hrflow_job_alert\AlertRepository;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * One-click (confirmed) unsubscribe from an email link, without signing in.
 *
 * A POST confirmation is required so link scanners in email clients cannot
 * unsubscribe users by merely fetching the URL.
 */
final class UnsubscribeForm extends FormBase {

  public function __construct(private readonly AlertRepository $repository) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('hrflow_job_alert.repository'));
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'hrflow_job_alert_unsubscribe';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?string $id = NULL, ?string $token = NULL): array {
    $alert = $this->repository->load((int) $id);
    if (!$alert || !hash_equals($alert['token'], (string) $token)) {
      throw new NotFoundHttpException();
    }
    $form_state->set('alert_id', (int) $alert['id']);
    $form['#cache']['max-age'] = 0;
    $form['message'] = [
      '#markup' => '<p>' . ($alert['status'] === 'unsubscribed'
      ? $this->t('You are already unsubscribed from %label.', ['%label' => $alert['label']])
      : $this->t('Stop receiving emails for the job alert %label?', ['%label' => $alert['label']])) . '</p>',
    ];
    $form['actions'] = ['#type' => 'actions', '#access' => $alert['status'] !== 'unsubscribed'];
    $form['actions']['submit'] = ['#type' => 'submit', '#value' => $this->t('Unsubscribe')];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $this->repository->update((int) $form_state->get('alert_id'), ['status' => 'unsubscribed']);
    $this->messenger()->addStatus($this->t('You have been unsubscribed. No more emails will be sent for this alert.'));
  }

}
