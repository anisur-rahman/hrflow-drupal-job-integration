<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_saved;

use Drupal\Core\Access\CsrfTokenGenerator;
use Drupal\Core\Security\TrustedCallbackInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Url;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Lazy builder for the per-user "Save job" button.
 *
 * Rendered as a placeholder so job pages stay cacheable for everyone while
 * each user sees their own saved state.
 */
final class SaveButtonBuilder implements TrustedCallbackInterface {

  use StringTranslationTrait;

  public function __construct(
    private readonly SavedJobRepository $repository,
    private readonly AccountInterface $currentUser,
    private readonly CsrfTokenGenerator $csrfToken,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function trustedCallbacks(): array {
    return ['renderButton'];
  }

  /**
   * Builds the button.
   */
  public function renderButton(int $nid): array {
    if ($this->currentUser->isAnonymous()) {
      return [
        '#type' => 'link',
        '#title' => $this->t('Sign in to save this job'),
        '#url' => Url::fromRoute('user.login', [], ['query' => ['destination' => Url::fromRoute('entity.node.canonical', ['node' => $nid])->toString()]]),
        '#attributes' => ['class' => ['usa-button', 'usa-button--outline', 'hrflow-save-job']],
        '#cache' => ['contexts' => ['user.roles:anonymous']],
      ];
    }
    $saved = $this->repository->isSaved((int) $this->currentUser->id(), $nid);
    $url = Url::fromRoute('hrflow_job_saved.toggle', ['node' => $nid], ['query' => ['destination' => Url::fromRoute('entity.node.canonical', ['node' => $nid])->toString()]]);
    return [
      '#type' => 'link',
      '#title' => $saved ? $this->t('Saved – remove from saved jobs') : $this->t('Save job'),
      '#url' => $url,
      '#attributes' => [
        'class' => array_filter(['usa-button', $saved ? 'usa-button--secondary' : 'usa-button--outline', 'hrflow-save-job']),
        'aria-pressed' => $saved ? 'true' : 'false',
        'rel' => 'nofollow',
      ],
      '#cache' => ['contexts' => ['user'], 'tags' => ['hrflow_saved_job:' . $this->currentUser->id()]],
    ];
  }

}
