<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_alert\Hook;

use Drupal\Core\Url;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\hrflow_job_alert\AlertRepository;
use Drupal\hrflow_job_alert\AlertSender;
use Drupal\user\UserInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Cron, mail and user hooks for job alerts.
 */
final class AlertHooks {

  use StringTranslationTrait;

  public function __construct(
    #[Autowire(service: 'hrflow_job_alert.sender')]
    private readonly AlertSender $sender,
    #[Autowire(service: 'hrflow_job_alert.repository')]
    private readonly AlertRepository $repository,
  ) {}

  /**
   * Implements hook_cron().
   */
  #[Hook('cron')]
  public function cron(): void {
    $this->sender->sendDue();
  }

  /**
   * Implements hook_mail().
   */
  #[Hook('mail')]
  public function mail(string $key, array &$message, array $params): void {
    if ($key !== 'digest') {
      return;
    }
    $count = count($params['jobs']);
    $message['subject'] = (string) $this->formatPlural($count, '1 new job for "@label"', '@count new jobs for "@label"', ['@label' => $params['alert']['label']]);
    $message['body'][] = (string) $this->t('New jobs matching your HRFlow Career Connect alert "@label":', ['@label' => $params['alert']['label']]);
    foreach ($params['jobs'] as $job) {
      $message['body'][] = sprintf("- %s%s\n  %s", $job['title'], $job['organization'] ? ' – ' . $job['organization'] : '', $job['url']);
    }
    $message['body'][] = (string) $this->t('Manage your alerts: @url', ['@url' => Url::fromRoute('hrflow_job_alert.page', [], ['absolute' => TRUE])->toString()]);
    $message['body'][] = (string) $this->t('Unsubscribe from this alert: @url', ['@url' => $params['unsubscribe']]);
    $message['headers']['List-Unsubscribe'] = '<' . $params['unsubscribe'] . '>';
  }

  /**
   * Implements hook_user_delete().
   */
  #[Hook('user_delete')]
  public function userDelete(UserInterface $account): void {
    $this->repository->deleteForUser((int) $account->id());
  }

}
