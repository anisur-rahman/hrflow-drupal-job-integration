<?php

declare(strict_types=1);

namespace Drupal\hrflow_site\Drush\Commands;

use Drupal\hrflow_site\DemoContent;
use Drush\Attributes as CLI;
use Drush\Commands\DrushCommands;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Demo content commands.
 */
final class SiteCommands extends DrushCommands {

  public function __construct(private readonly DemoContent $demoContent) {
    parent::__construct();
  }

  /**
   * Factory.
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('hrflow_site.demo_content'));
  }

  /**
   * Create demonstration pages, homepage layout, menus and demo accounts.
   */
  #[CLI\Command(name: 'hrflow:site:seed')]
  #[CLI\Option(name: 'users', description: 'Also create one demo account per role (refused outside HRFLOW_ENV=local).')]
  #[CLI\Usage(name: 'drush hrflow:site:seed --users', description: 'Seed a local development site.')]
  public function seed(array $options = ['users' => FALSE]): void {
    $users = (bool) $options['users'];
    if ($users && getenv('HRFLOW_ENV') !== 'local') {
      throw new \RuntimeException('Demo accounts with known passwords are only created when HRFLOW_ENV=local.');
    }
    foreach ($this->demoContent->seed($users) as $line) {
      $this->logger()->notice($line);
    }
  }

}
