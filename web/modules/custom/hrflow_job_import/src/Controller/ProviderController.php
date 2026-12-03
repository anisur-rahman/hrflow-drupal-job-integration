<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\hrflow_job_import\Entity\JobProviderConfigInterface;
use Drupal\hrflow_job_import\Service\AuditLogger;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;

/**
 * Enable/disable operations (CSRF protected routes).
 */
final class ProviderController extends ControllerBase {

  public function __construct(private readonly AuditLogger $audit) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('hrflow_job_import.audit'));
  }

  /**
   * Enables a provider.
   */
  public function enable(JobProviderConfigInterface $hrflow_job_provider): RedirectResponse {
    return $this->toggle($hrflow_job_provider, TRUE);
  }

  /**
   * Disables a provider.
   */
  public function disable(JobProviderConfigInterface $hrflow_job_provider): RedirectResponse {
    return $this->toggle($hrflow_job_provider, FALSE);
  }

  /**
   * Sets the status and redirects to the collection.
   */
  private function toggle(JobProviderConfigInterface $provider, bool $status): RedirectResponse {
    $provider->setStatus($status)->save();
    $this->audit->log($status ? 'provider_enabled' : 'provider_disabled', sprintf('Provider %s %s.', $provider->id(), $status ? 'enabled' : 'disabled'), [], (string) $provider->id());
    $this->messenger()->addStatus($status ? $this->t('Enabled %label.', ['%label' => $provider->label()]) : $this->t('Disabled %label. Existing jobs remain published until they expire or are reconciled.', ['%label' => $provider->label()]));
    return new RedirectResponse($provider->toUrl('collection')->toString());
  }

}
