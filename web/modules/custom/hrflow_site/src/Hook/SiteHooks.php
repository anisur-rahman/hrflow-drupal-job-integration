<?php

declare(strict_types=1);

namespace Drupal\hrflow_site\Hook;

use Drupal\block\BlockInterface;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\node\NodeInterface;

/**
 * Site-building hooks.
 */
final class SiteHooks {

  public function __construct(private readonly RouteMatchInterface $routeMatch) {}

  /**
   * Hides the page title block where templates render their own H1.
   *
   * Job detail and landing page templates output the title themselves; a
   * block condition on node bundle would hide the title on every non-node
   * page (missing context), so this is decided here instead.
   */
  #[Hook('block_access')]
  public function blockAccess(BlockInterface $block, string $operation, AccountInterface $account): AccessResultInterface {
    if ($operation !== 'view' || $block->getPluginId() !== 'page_title_block') {
      return AccessResult::neutral();
    }
    $node = $this->routeMatch->getRouteName() === 'entity.node.canonical' ? $this->routeMatch->getParameter('node') : NULL;
    return AccessResult::forbiddenIf($node instanceof NodeInterface && in_array($node->bundle(), ['job_listing', 'landing_page'], TRUE))
      ->addCacheContexts(['route']);
  }

}
