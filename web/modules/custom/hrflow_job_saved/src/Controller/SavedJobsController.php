<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_saved\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Url;
use Drupal\hrflow_job_saved\SavedJobRepository;
use Drupal\node\NodeInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Saved jobs page and toggle endpoint.
 */
final class SavedJobsController extends ControllerBase {

  public function __construct(
    private readonly SavedJobRepository $repository,
    private readonly DateFormatterInterface $dateFormatter,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('hrflow_job_saved.repository'), $container->get('date.formatter'));
  }

  /**
   * Lists the current user's saved jobs.
   */
  public function list(): array {
    $account = $this->currentUser();
    if ($account->isAnonymous()) {
      return [
        '#markup' => '<p>' . $this->t('<a href=":login">Sign in</a> or <a href=":register">create an account</a> to save jobs and come back to them later.', [
          ':login' => Url::fromRoute('user.login', [], ['query' => ['destination' => '/careers/saved-jobs']])->toString(),
          ':register' => Url::fromRoute('user.register')->toString(),
        ]) . '</p>',
        '#cache' => ['contexts' => ['user.roles:anonymous']],
      ];
    }
    $saved = $this->repository->forUser((int) $account->id());
    $nodes = $saved ? $this->entityTypeManager()->getStorage('node')->loadMultiple(array_keys($saved)) : [];
    $rows = [];
    foreach ($saved as $nid => $created) {
      $node = $nodes[$nid] ?? NULL;
      if (!$node instanceof NodeInterface || !$node->access('view')) {
        continue;
      }
      $status = (string) $node->get('field_job_status')->value;
      $active = in_array($status, ['published', 'updated'], TRUE);
      $rows[] = [
        ['data' => ['#type' => 'link', '#title' => $node->label(), '#url' => $node->toUrl()]],
        $node->get('field_organization')->entity?->label() ?? '',
        $active ? $this->t('Accepting applications') : $this->t('No longer accepting applications'),
        $this->dateFormatter->format((int) $created, 'custom', 'M j, Y'),
        [
          'data' => [
            '#type' => 'link',
            '#title' => $this->t('Remove <span class="usa-sr-only">@title</span>', ['@title' => $node->label()]),
            '#url' => Url::fromRoute('hrflow_job_saved.toggle', ['node' => $nid], ['query' => ['destination' => '/careers/saved-jobs']]),
            '#attributes' => ['class' => ['usa-button', 'usa-button--outline', 'usa-button--small']],
          ],
        ],
      ];
    }
    return [
      '#prefix' => '<div class="hrflow-saved-jobs">',
      '#suffix' => '</div>',
      'table' => [
        '#type' => 'table',
        '#attributes' => ['class' => ['usa-table', 'usa-table--borderless', 'usa-table--stacked']],
        '#caption' => $this->t('Jobs you saved (@n)', ['@n' => count($rows)]),
        '#header' => [$this->t('Job'), $this->t('Organization'), $this->t('Status'), $this->t('Saved'), $this->t('Actions')],
        '#rows' => $rows,
        '#empty' => $this->t('You have not saved any jobs yet. <a href=":url">Search jobs</a> and use “Save job” on any listing.', [':url' => '/careers/jobs']),
      ],
      '#cache' => ['contexts' => ['user'], 'tags' => ['hrflow_saved_job:' . $account->id(), 'node_list:job_listing']],
    ];
  }

  /**
   * Saves or removes a job (CSRF-protected link).
   */
  public function toggle(NodeInterface $node): RedirectResponse {
    if ($node->bundle() !== 'job_listing' || !$node->access('view')) {
      throw new NotFoundHttpException();
    }
    $saved = $this->repository->toggle((int) $this->currentUser()->id(), (int) $node->id());
    $this->messenger()->addStatus($saved ? $this->t('Saved %title to your saved jobs.', ['%title' => $node->label()]) : $this->t('Removed %title from your saved jobs.', ['%title' => $node->label()]));
    return new RedirectResponse($this->getRedirectDestination()->get() ?: $node->toUrl()->toString());
  }

}
