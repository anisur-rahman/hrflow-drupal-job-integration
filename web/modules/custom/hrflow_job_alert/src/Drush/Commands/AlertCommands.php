<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_alert\Drush\Commands;

use Drupal\hrflow_job_alert\AlertSender;
use Drush\Attributes as CLI;
use Drush\Commands\DrushCommands;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Job alert commands.
 */
final class AlertCommands extends DrushCommands {

  public function __construct(private readonly AlertSender $sender) {
    parent::__construct();
  }

  /**
   * Factory.
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('hrflow_job_alert.sender'));
  }

  /**
   * Send due job alert emails now.
   */
  #[CLI\Command(name: 'hrflow:alerts:send')]
  #[CLI\Option(name: 'dry-run', description: 'Count matches without sending.')]
  #[CLI\Usage(name: 'drush hrflow:alerts:send', description: 'Send due daily/weekly alerts (DDEV captures mail in Mailpit).')]
  public function send(array $options = ['dry-run' => FALSE]): void {
    $totals = $this->sender->sendDue((bool) $options['dry-run']);
    $this->logger()->success(dt('@checked alert(s) checked, @sent email(s) sent, @jobs job(s) matched.', ['@checked' => $totals['checked'], '@sent' => $totals['sent'], '@jobs' => $totals['jobs']]));
  }

}
