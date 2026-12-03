<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_alert\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Drupal\hrflow_job_alert\AlertRepository;
use Drupal\hrflow_job_alert\Form\AlertForm;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Job alerts page, pause/resume and delete.
 */
final class AlertController extends ControllerBase {

  public function __construct(private readonly AlertRepository $repository) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('hrflow_job_alert.repository'));
  }

  /**
   * Lists alerts and shows the create form.
   */
  public function page(Request $request): array {
    $account = $this->currentUser();
    if ($account->isAnonymous() || !$account->hasPermission('manage own hrflow job alerts')) {
      return [
        '#markup' => '<p class="usa-intro">' . $this->t('Get an email when new jobs match your search.') . '</p><p>' . $this->t('<a href=":login">Sign in</a> or <a href=":register">create a free account</a> to set up job alerts.', [
          ':login' => Url::fromRoute('user.login', [], ['query' => ['destination' => '/careers/job-alerts']])->toString(),
          ':register' => Url::fromRoute('user.register')->toString(),
        ]) . '</p>',
        '#cache' => ['contexts' => ['user.roles:anonymous']],
      ];
    }
    $rows = [];
    foreach ($this->repository->forUser((int) $account->id()) as $alert) {
      $criteria = [];
      foreach ($alert['criteria'] as $key => $value) {
        $criteria[] = in_array($key, ['category', 'state', 'work_arrangement'], TRUE)
          ? ($this->entityTypeManager()->getStorage('taxonomy_term')->load($value)?->label() ?? $value)
          : ($key === 'salary_min' ? '$' . number_format((float) $value) . '+' : '"' . $value . '"');
      }
      $link = fn(string $route, string $title) => ['data' => ['#type' => 'link', '#title' => $title, '#url' => Url::fromRoute($route, ['id' => $alert['id']]), '#attributes' => ['class' => ['usa-button', 'usa-button--outline', 'usa-button--small']]]];
      $rows[] = [
        $alert['label'],
        implode(', ', $criteria) ?: $this->t('All new jobs'),
        $alert['frequency'] === 'weekly' ? $this->t('Weekly') : $this->t('Daily'),
        ucfirst($alert['status']),
        [
          'data' => [
            'toggle' => $link('hrflow_job_alert.toggle', $alert['status'] === 'active' ? (string) $this->t('Pause') : (string) $this->t('Resume'))['data'],
            'delete' => $link('hrflow_job_alert.delete', (string) $this->t('Delete'))['data'],
          ],
        ],
      ];
    }
    return [
      '#prefix' => '<div class="hrflow-alerts">',
      '#suffix' => '</div>',
      'intro' => ['#markup' => '<p class="usa-intro">' . $this->t('Alerts are sent to @mail. Every email includes an unsubscribe link.', ['@mail' => $account->getEmail()]) . '</p>'],
      'table' => [
        '#type' => 'table',
        '#attributes' => ['class' => ['usa-table', 'usa-table--borderless', 'usa-table--stacked']],
        '#caption' => $this->t('Your job alerts'),
        '#header' => [$this->t('Name'), $this->t('Criteria'), $this->t('Frequency'), $this->t('Status'), $this->t('Actions')],
        '#rows' => $rows,
        '#empty' => $this->t('You have no job alerts yet.'),
      ],
      'create' => ['#type' => 'details', '#title' => $this->t('Create a job alert'), '#open' => !$rows || $request->query->has('keywords'), 'form' => $this->formBuilder()->getForm(AlertForm::class)],
      '#cache' => ['contexts' => ['user', 'url.query_args'], 'max-age' => 0],
    ];
  }

  /**
   * Pauses or resumes an alert.
   */
  public function toggle(int $id): RedirectResponse {
    $alert = $this->own($id);
    $this->repository->update($id, ['status' => $alert['status'] === 'active' ? 'paused' : 'active']);
    $this->messenger()->addStatus($alert['status'] === 'active' ? $this->t('Alert paused.') : $this->t('Alert resumed.'));
    return new RedirectResponse(Url::fromRoute('hrflow_job_alert.page')->toString());
  }

  /**
   * Deletes an alert.
   */
  public function delete(int $id): RedirectResponse {
    $this->own($id);
    $this->repository->delete($id);
    $this->messenger()->addStatus($this->t('Alert deleted.'));
    return new RedirectResponse(Url::fromRoute('hrflow_job_alert.page')->toString());
  }

  /**
   * Loads an alert owned by the current user.
   */
  private function own(int $id): array {
    $alert = $this->repository->load($id);
    if (!$alert || (int) $alert['uid'] !== (int) $this->currentUser()->id()) {
      throw new AccessDeniedHttpException();
    }
    return $alert;
  }

}
