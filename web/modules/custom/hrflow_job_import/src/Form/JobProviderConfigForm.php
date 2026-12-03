<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Form;

use Drupal\Core\Site\Settings;
use Drupal\Core\Entity\EntityForm;
use Drupal\Core\Form\FormStateInterface;
use Drupal\hrflow_job_import\Provider\JobProviderManager;
use Drupal\hrflow_job_import\Service\AuditLogger;
use Drupal\hrflow_job_import\Service\CredentialResolver;
use Drupal\hrflow_job_import\Service\UrlPolicy;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Add/edit form for recruitment providers.
 *
 * Secrets are never entered here: only references such as
 * env:HRFLOW_WORKDAY_CLIENT_SECRET or key:workday_secret.
 */
final class JobProviderConfigForm extends EntityForm {

  public function __construct(
    private readonly JobProviderManager $providerManager,
    private readonly UrlPolicy $urlPolicy,
    private readonly CredentialResolver $credentials,
    private readonly AuditLogger $audit,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('plugin.manager.hrflow_job_provider'),
      $container->get('hrflow_job_import.url_policy'),
      $container->get('hrflow_job_import.credentials'),
      $container->get('hrflow_job_import.audit'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function form(array $form, FormStateInterface $form_state): array {
    $form = parent::form($form, $form_state);
    /** @var \Drupal\hrflow_job_import\Entity\JobProviderConfigInterface $provider */
    $provider = $this->entity;
    $auth = $provider->getAuth();

    $form['label'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Provider label'),
      '#default_value' => $provider->label(),
      '#required' => TRUE,
      '#maxlength' => 128,
    ];
    $form['id'] = [
      '#type' => 'machine_name',
      '#title' => $this->t('Provider ID'),
      '#description' => $this->t('Feed identity. Two accounts on the same platform need two provider IDs. Cannot be changed later because job identities reference it.'),
      '#default_value' => $provider->id(),
      '#machine_name' => ['exists' => [$this->entityTypeManager->getStorage('hrflow_job_provider'), 'load']],
      '#disabled' => !$provider->isNew(),
      '#maxlength' => 64,
    ];
    $form['plugin'] = [
      '#type' => 'select',
      '#title' => $this->t('Provider adapter'),
      '#options' => $this->providerManager->getOptions(),
      '#default_value' => $provider->getPluginId(),
      '#required' => TRUE,
    ];
    $form['description'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Description'),
      '#rows' => 2,
      '#default_value' => $provider->get('description'),
    ];
    $form['status'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enabled'),
      '#description' => $this->t('Disabled providers are never synchronized automatically.'),
      '#default_value' => $provider->status(),
    ];

    $form['connection'] = ['#type' => 'details', '#title' => $this->t('Connection'), '#open' => TRUE];
    $form['connection']['base_url'] = [
      '#type' => 'url',
      '#title' => $this->t('Base URL'),
      '#description' => $this->t('Must match the approved host allowlist (HRFLOW_ALLOWED_PROVIDER_HOSTS). HTTPS is required outside local development. For SFTP use sftp://host:22.'),
      '#default_value' => $provider->getBaseUrl(),
      '#maxlength' => 2048,
    ];
    $form['connection']['endpoint'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Endpoint path, object key or remote glob'),
      '#default_value' => $provider->getEndpoint(),
      '#maxlength' => 1024,
    ];
    $form['connection']['file_location'] = [
      '#type' => 'textfield',
      '#title' => $this->t('File location'),
      '#description' => $this->t('File providers: private://hrflow/inbox/&lt;provider&gt;/*.json. S3: s3://bucket.'),
      '#default_value' => $provider->getFileLocation(),
      '#maxlength' => 1024,
    ];
    $form['connection']['timeout'] = [
      '#type' => 'number',
      '#title' => $this->t('Request timeout (seconds)'),
      '#min' => 1,
      '#max' => 120,
      '#default_value' => $provider->getTimeout(),
    ];
    $form['connection']['rate_limit'] = [
      '#type' => 'number',
      '#title' => $this->t('Rate limit (requests per minute)'),
      '#min' => 1,
      '#max' => 6000,
      '#default_value' => $provider->getRateLimit(),
    ];
    $form['connection']['page_size'] = [
      '#type' => 'number',
      '#title' => $this->t('Page size'),
      '#description' => $this->t('0 uses the adapter default.'),
      '#min' => 0,
      '#max' => 500,
      '#default_value' => $provider->getPageSize(),
    ];
    $form['connection']['max_pages'] = [
      '#type' => 'number',
      '#title' => $this->t('Maximum pages per run'),
      '#description' => $this->t('If more pages exist, the run is treated as incomplete and never reconciled.'),
      '#min' => 1,
      '#max' => 10000,
      '#default_value' => $provider->getMaxPages(),
    ];

    $form['auth'] = ['#type' => 'details', '#title' => $this->t('Authentication'), '#open' => TRUE, '#tree' => TRUE];
    $form['auth']['#description'] = $this->t('Enter <strong>references</strong> to secrets (env:NAME or key:key_id), never the secrets themselves. References are exported with configuration; values stay in the environment, the Key module or AWS Secrets Manager.');
    $form['auth']['method'] = [
      '#type' => 'select',
      '#title' => $this->t('Method'),
      '#options' => [
        'none' => $this->t('None (public feed)'),
        'api_key' => $this->t('API key header'),
        'bearer' => $this->t('Static bearer token'),
        'basic' => $this->t('HTTP Basic'),
        'oauth2_client_credentials' => $this->t('OAuth 2.0 client credentials'),
        'aws' => $this->t('AWS default credential chain (IAM role)'),
        'sftp_password' => $this->t('SFTP password'),
        'sftp_key' => $this->t('SFTP private key'),
      ],
      '#default_value' => $auth['method'],
    ];
    $visible = fn(array $methods) => ['visible' => [':input[name="auth[method]"]' => array_map(fn($m) => ['value' => $m], $methods)]];
    $form['auth']['header_name'] = ['#type' => 'textfield', '#title' => $this->t('Header name'), '#default_value' => $auth['header_name'] ?? 'X-API-Key', '#states' => $visible(['api_key'])];
    $form['auth']['username'] = ['#type' => 'textfield', '#title' => $this->t('Username'), '#default_value' => $auth['username'] ?? '', '#states' => $visible(['basic', 'sftp_password', 'sftp_key'])];
    $form['auth']['credential_ref'] = ['#type' => 'textfield', '#title' => $this->t('Credential reference'), '#placeholder' => 'env:HRFLOW_PROVIDER_API_KEY', '#default_value' => $auth['credential_ref'] ?? '', '#states' => $visible(['api_key', 'bearer', 'basic', 'sftp_password', 'sftp_key'])];
    $form['auth']['client_id_ref'] = ['#type' => 'textfield', '#title' => $this->t('Client ID reference'), '#default_value' => $auth['client_id_ref'] ?? '', '#states' => $visible(['oauth2_client_credentials'])];
    $form['auth']['client_secret_ref'] = ['#type' => 'textfield', '#title' => $this->t('Client secret reference'), '#default_value' => $auth['client_secret_ref'] ?? '', '#states' => $visible(['oauth2_client_credentials'])];
    $form['auth']['token_url'] = ['#type' => 'url', '#title' => $this->t('Token URL'), '#default_value' => $auth['token_url'] ?? '', '#states' => $visible(['oauth2_client_credentials'])];
    $form['auth']['scope'] = ['#type' => 'textfield', '#title' => $this->t('Scope'), '#default_value' => $auth['scope'] ?? '', '#states' => $visible(['oauth2_client_credentials'])];
    $form['auth']['host_key_fingerprint'] = ['#type' => 'textfield', '#title' => $this->t('SFTP host key fingerprint'), '#placeholder' => 'SHA256:...', '#description' => $this->t('Required. Connections to hosts whose key does not match are refused.'), '#default_value' => $auth['host_key_fingerprint'] ?? '', '#states' => $visible(['sftp_password', 'sftp_key'])];

    $form['schedule'] = ['#type' => 'details', '#title' => $this->t('Synchronization'), '#open' => TRUE];
    $form['schedule']['sync_interval'] = ['#type' => 'number', '#title' => $this->t('Interval (minutes)'), '#min' => 5, '#max' => 10080, '#default_value' => $provider->getSyncInterval()];
    $form['schedule']['import_mode'] = [
      '#type' => 'radios',
      '#title' => $this->t('Import mode'),
      '#options' => [
        'full' => $this->t('Full snapshot (authoritative; enables reconciliation of missing jobs)'),
        'incremental' => $this->t('Incremental (changed since last successful run; a full snapshot is still taken every 6 hours)'),
      ],
      '#default_value' => $provider->getImportMode(),
    ];
    $form['schedule']['timezone'] = [
      '#type' => 'select',
      '#title' => $this->t('Provider time zone'),
      '#description' => $this->t('Used for dates without an offset. Closing dates end at 23:59:59 in this zone.'),
      '#options' => array_combine(\DateTimeZone::listIdentifiers(), \DateTimeZone::listIdentifiers()),
      '#default_value' => $provider->getTimezone(),
    ];
    $form['schedule']['grace_period_hours'] = ['#type' => 'number', '#title' => $this->t('Reconciliation grace period (hours)'), '#min' => 0, '#max' => 720, '#default_value' => $provider->getGracePeriodHours()];

    $form['governance'] = ['#type' => 'details', '#title' => $this->t('Governance and mapping'), '#open' => FALSE];
    $form['governance']['contract_verified'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('The provider API contract has been verified for this adapter'),
      '#description' => $this->t('Required before enabling a provider outside the local mock API. Adapters ship tested against simulated fixtures only.'),
      '#default_value' => $provider->isContractVerified(),
    ];
    $form['governance']['allowed_apply_domains'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Allowed application URL domains'),
      '#description' => $this->t('One per line. Empty allows any public HTTPS domain.'),
      '#rows' => 3,
      '#default_value' => implode("\n", $provider->getAllowedApplyDomains()),
    ];
    $form['governance']['field_mapping'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Field mapping overrides'),
      '#description' => $this->t('One per line as canonical_field|source.path, for example <code>title|fields.JobTitle</code>. Supported keys: external_id, title, organization, description, apply_url.'),
      '#rows' => 4,
      '#default_value' => implode("\n", array_map(fn($k, $v) => "$k|$v", array_keys($provider->getFieldMapping()), $provider->getFieldMapping())),
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    parent::validateForm($form, $form_state);
    $base = trim((string) $form_state->getValue('base_url'));
    if ($base !== '' && !str_starts_with($base, 'sftp://')) {
      try {
        $this->urlPolicy->assertProviderUrl($base);
      }
      catch (\Exception $e) {
        $form_state->setErrorByName('base_url', $e->getMessage());
      }
    }
    $auth = (array) $form_state->getValue('auth');
    foreach (['credential_ref', 'client_id_ref', 'client_secret_ref'] as $key) {
      if (!CredentialResolver::isValidReference(trim((string) ($auth[$key] ?? '')))) {
        $form_state->setErrorByName("auth][$key", $this->t('Use a reference such as env:HRFLOW_API_KEY or key:provider_key. Never paste secret values.'));
      }
    }
    if (!empty($auth['token_url'])) {
      try {
        $this->urlPolicy->assertProviderUrl($auth['token_url']);
      }
      catch (\Exception $e) {
        $form_state->setErrorByName('auth][token_url', $e->getMessage());
      }
    }
    $location = trim((string) $form_state->getValue('file_location'));
    if ($location !== '' && !preg_match('#^(private://|s3://)#', $location)) {
      $form_state->setErrorByName('file_location', $this->t('File locations must be private:// paths or s3:// buckets.'));
    }
    $insecureHosts = Settings::get('hrflow_allow_insecure_http_hosts', []);
    $host = (string) parse_url($base, PHP_URL_HOST);
    if ($form_state->getValue('status') && $base !== '' && !in_array($host, $insecureHosts, TRUE) && !$form_state->getValue('contract_verified')) {
      $form_state->setErrorByName('contract_verified', $this->t('Confirm that the live provider API contract was verified before enabling a non-local provider.'));
    }
    foreach (array_filter(array_map('trim', explode("\n", (string) $form_state->getValue('field_mapping')))) as $line) {
      if (!preg_match('/^[a-z_]+\|[A-Za-z0-9_.@-]+$/', $line)) {
        $form_state->setErrorByName('field_mapping', $this->t('Invalid mapping line "@line".', ['@line' => $line]));
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function save(array $form, FormStateInterface $form_state): int {
    /** @var \Drupal\hrflow_job_import\Entity\JobProviderConfig $provider */
    $provider = $this->entity;
    $provider->set('pagination', ['page_size' => (int) $form_state->getValue('page_size'), 'max_pages' => (int) $form_state->getValue('max_pages')]);
    $provider->set('auth', array_map('trim', array_map('strval', (array) $form_state->getValue('auth'))));
    $provider->set('allowed_apply_domains', array_values(array_filter(array_map('trim', explode("\n", strtolower((string) $form_state->getValue('allowed_apply_domains')))))));
    $mapping = [];
    foreach (array_filter(array_map('trim', explode("\n", (string) $form_state->getValue('field_mapping')))) as $line) {
      [$key, $path] = explode('|', $line, 2);
      $mapping[$key] = $path;
    }
    $provider->set('field_mapping', $mapping);
    foreach (['timeout', 'rate_limit', 'sync_interval', 'grace_period_hours'] as $int) {
      $provider->set($int, (int) $form_state->getValue($int));
    }
    $provider->set('contract_verified', (bool) $form_state->getValue('contract_verified'));
    $result = parent::save($form, $form_state);
    $this->audit->log('provider_saved', sprintf('Provider %s %s.', $provider->id(), $result === SAVED_NEW ? 'created' : 'updated'), ['status' => $provider->status(), 'plugin' => $provider->getPluginId(), 'auth_method' => $provider->getAuth()['method']], (string) $provider->id());
    $this->messenger()->addStatus($this->t('Saved provider %label.', ['%label' => $provider->label()]));
    $form_state->setRedirectUrl($provider->toUrl('collection'));
    return $result;
  }

}
