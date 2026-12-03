<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_saved\Hook;

use Drupal\Core\Entity\Display\EntityViewDisplayInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\hrflow_job_saved\SavedJobRepository;
use Drupal\node\NodeInterface;
use Drupal\user\UserInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Hooks for saved jobs.
 */
final class SavedJobHooks {

  use StringTranslationTrait;

  public function __construct(
    #[Autowire(service: 'hrflow_job_saved.repository')]
    private readonly SavedJobRepository $repository,
  ) {}

  /**
   * Implements hook_entity_extra_field_info().
   */
  #[Hook('entity_extra_field_info')]
  public function extraFieldInfo(): array {
    $extra['node']['job_listing']['display']['hrflow_save_job'] = [
      'label' => $this->t('Save job button'),
      'description' => $this->t('Per-user save/remove button (lazy built).'),
      'weight' => 100,
      'visible' => TRUE,
    ];
    return $extra;
  }

  /**
   * Implements hook_node_view().
   */
  #[Hook('node_view')]
  public function nodeView(array &$build, NodeInterface $node, EntityViewDisplayInterface $display, string $view_mode): void {
    if ($node->bundle() === 'job_listing' && $view_mode === 'full' && $display->getComponent('hrflow_save_job')) {
      $build['hrflow_save_job'] = [
        '#lazy_builder' => ['hrflow_job_saved.lazy_builder:renderButton', [(int) $node->id()]],
        '#create_placeholder' => TRUE,
      ];
    }
  }

  /**
   * Implements hook_node_delete().
   */
  #[Hook('node_delete')]
  public function nodeDelete(NodeInterface $node): void {
    $this->repository->deleteBy('nid', (int) $node->id());
  }

  /**
   * Implements hook_user_delete().
   */
  #[Hook('user_delete')]
  public function userDelete(UserInterface $account): void {
    $this->repository->deleteBy('uid', (int) $account->id());
  }

}
