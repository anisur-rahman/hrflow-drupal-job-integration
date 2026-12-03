<?php

declare(strict_types=1);

namespace Drupal\hrflow_site;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityDisplayRepositoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\layout_builder\Entity\LayoutBuilderEntityViewDisplay;
use Drupal\user\PermissionHandlerInterface;

/**
 * Creates the site-building structure through the Entity API.
 *
 * Runs once on a fresh install; the result is exported to config/sync,
 * which is the canonical, version-controlled definition used by
 * "drush site:install --existing-config" and config deployments.
 */
final class StructureInstaller {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly EntityDisplayRepositoryInterface $displayRepository,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly PermissionHandlerInterface $permissionHandler,
  ) {}

  /**
   * Creates everything (idempotent).
   */
  public function install(): void {
    $this->nodeTypes();
    $this->paragraphTypes();
    $this->pageFields();
    $this->layoutBuilder();
    $this->pathautoPatterns();
    $this->permissions();
    $this->siteSettings();
  }

  /**
   * Basic page and landing page content types.
   */
  private function nodeTypes(): void {
    foreach ([
      'page' => ['Basic page', 'Static content such as About, FAQ, Accessibility and Privacy pages, built from Paragraphs.'],
      'landing_page' => ['Landing page', 'Layout Builder pages such as the homepage.'],
    ] as $type => [$name, $description]) {
      if (!$this->entityTypeManager->getStorage('node_type')->load($type)) {
        $this->entityTypeManager->getStorage('node_type')->create(['type' => $type, 'name' => $name, 'description' => $description, 'new_revision' => TRUE, 'display_submitted' => FALSE, 'preview_mode' => 0])->save();
      }
    }
    $this->field('node', 'page', 'field_summary', 'string_long', 'Summary', [], 1, ['type' => 'string_textarea'], ['type' => 'basic_string', 'label' => 'hidden']);
    $this->field('node', 'landing_page', 'field_summary', 'string_long', 'Summary', [], 1, ['type' => 'string_textarea'], NULL);
  }

  /**
   * Paragraph types used by basic pages.
   */
  private function paragraphTypes(): void {
    $storage = $this->entityTypeManager->getStorage('paragraphs_type');
    $types = [
      'text_section' => ['Text section', 'Heading and rich text.'],
      'faq_item' => ['FAQ item', 'Question and answer rendered as an accessible accordion.'],
      'resource_link' => ['Resource link', 'Link to a career resource with a short description.'],
      'call_to_action' => ['Call to action', 'Highlighted message with a button.'],
    ];
    foreach ($types as $id => [$label, $description]) {
      if (!$storage->load($id)) {
        $storage->create(['id' => $id, 'label' => $label, 'description' => $description])->save();
      }
    }
    $this->field('paragraph', 'text_section', 'field_heading', 'string', 'Heading', [], 1, ['type' => 'string_textfield'], ['type' => 'string', 'label' => 'hidden']);
    $this->field('paragraph', 'text_section', 'field_text', 'text_long', 'Text', [], 1, ['type' => 'text_textarea'], ['type' => 'text_default', 'label' => 'hidden']);
    $this->field('paragraph', 'faq_item', 'field_heading', 'string', 'Question', [], 1, ['type' => 'string_textfield'], ['type' => 'string', 'label' => 'hidden']);
    $this->field('paragraph', 'faq_item', 'field_text', 'text_long', 'Answer', [], 1, ['type' => 'text_textarea'], ['type' => 'text_default', 'label' => 'hidden']);
    $this->field('paragraph', 'resource_link', 'field_heading', 'string', 'Title', [], 1, ['type' => 'string_textfield'], ['type' => 'string', 'label' => 'hidden']);
    $this->field('paragraph', 'resource_link', 'field_text', 'text_long', 'Description', [], 1, ['type' => 'text_textarea'], ['type' => 'text_default', 'label' => 'hidden']);
    $this->field('paragraph', 'resource_link', 'field_link', 'link', 'Link', ['link_type' => 17, 'title' => 1], 1, ['type' => 'link_default'], ['type' => 'link', 'label' => 'hidden']);
    $this->field('paragraph', 'call_to_action', 'field_heading', 'string', 'Heading', [], 1, ['type' => 'string_textfield'], ['type' => 'string', 'label' => 'hidden']);
    $this->field('paragraph', 'call_to_action', 'field_text', 'text_long', 'Text', [], 1, ['type' => 'text_textarea'], ['type' => 'text_default', 'label' => 'hidden']);
    $this->field('paragraph', 'call_to_action', 'field_link', 'link', 'Button', ['link_type' => 17, 'title' => 1], 1, ['type' => 'link_default'], ['type' => 'link', 'label' => 'hidden']);
  }

  /**
   * Paragraph sections field on basic pages.
   */
  private function pageFields(): void {
    $this->field('node', 'page', 'field_sections', 'entity_reference_revisions', 'Sections', [
      'handler' => 'default:paragraph',
      'handler_settings' => ['target_bundles' => NULL, 'negate' => 0],
    ], -1, ['type' => 'paragraphs'], ['type' => 'entity_reference_revisions_entity_view', 'label' => 'hidden', 'settings' => ['view_mode' => 'default']], ['target_type' => 'paragraph']);
  }

  /**
   * Enables Layout Builder (with per-node overrides) for landing pages.
   */
  private function layoutBuilder(): void {
    $display = $this->displayRepository->getViewDisplay('node', 'landing_page');
    if ($display instanceof LayoutBuilderEntityViewDisplay && !$display->isLayoutBuilderEnabled()) {
      $display->enableLayoutBuilder()->setOverridable()->save();
    }
  }

  /**
   * Pathauto patterns for job listings.
   */
  private function pathautoPatterns(): void {
    $storage = $this->entityTypeManager->getStorage('pathauto_pattern');
    if (!$storage->load('job_listing')) {
      $pattern = $storage->create([
        'id' => 'job_listing',
        'label' => 'Job listing',
        'type' => 'canonical_entities:node',
        'pattern' => 'careers/job/[node:title]-[node:nid]',
        'weight' => 0,
      ]);
      $pattern->addSelectionCondition([
        'id' => 'entity_bundle:node',
        'bundles' => ['job_listing' => 'job_listing'],
        'negate' => FALSE,
        'context_mapping' => ['node' => 'node'],
      ]);
      $pattern->save();
    }
  }

  /**
   * Least-privilege content permissions per role.
   */
  private function permissions(): void {
    $grants = [
      'anonymous' => ['access content', 'access site-wide contact form'],
      'authenticated' => ['access content', 'access site-wide contact form'],
      'job_seeker' => ['access content'],
      'content_editor' => [
        'access content overview', 'view own unpublished content', 'access toolbar', 'access contextual links',
        'create page content', 'edit any page content', 'delete own page content', 'view page revisions',
        'create landing_page content', 'edit any landing_page content', 'configure editable landing_page node layout overrides',
        'edit any job_listing content', 'view job_listing revisions', 'access media overview', 'create media', 'update any media',
        'use text format basic_html', 'use text format job_restricted_html', 'create url aliases',
      ],
      'hr_manager' => [
        'access content overview', 'access toolbar', 'edit any job_listing content', 'view job_listing revisions',
        'revert job_listing revisions', 'use text format job_restricted_html',
      ],
      'auditor' => ['access content overview', 'view job_listing revisions', 'access site reports'],
      'integration_administrator' => ['access site reports'],
    ];
    foreach ($grants as $role => $permissions) {
      if ($this->entityTypeManager->getStorage('user_role')->load($role)) {
        $available = array_keys($this->permissionHandler->getPermissions());
        user_role_grant_permissions($role, array_values(array_intersect($permissions, $available)));
      }
    }
  }

  /**
   * Site name, time zone and contact form defaults.
   */
  private function siteSettings(): void {
    $contactStorage = $this->entityTypeManager->getStorage('contact_form');
    if (!$contactStorage->load('feedback')) {
      $contactStorage->create([
        'id' => 'feedback',
        'label' => 'Contact HRFlow Career Connect',
        'recipients' => ['support@hrflow.example.com'],
        'message' => 'Thank you. We usually reply within two business days.',
        'reply' => '',
        'weight' => 0,
      ])->save();
      $this->configFactory->getEditable('contact.settings')->set('default_form', 'feedback')->save();
    }
    $this->configFactory->getEditable('system.date')->set('timezone.default', 'America/New_York')->set('timezone.user.configurable', FALSE)->save();
    $this->configFactory->getEditable('system.site')
      ->set('name', 'HRFlow Career Connect')
      ->set('slogan', 'Search jobs from many recruitment systems in one place')
      ->save();
  }

  /**
   * Creates a field (storage + instance + displays) if missing.
   */
  private function field(string $entityType, string $bundle, string $name, string $type, string $label, array $settings, int $cardinality, array $widget, ?array $formatter, array $storageSettings = []): void {
    if (!FieldStorageConfig::loadByName($entityType, $name)) {
      FieldStorageConfig::create([
        'field_name' => $name,
        'entity_type' => $entityType,
        'type' => $type,
        'cardinality' => $cardinality,
        'settings' => $storageSettings,
      ])->save();
    }
    if (!FieldConfig::loadByName($entityType, $bundle, $name)) {
      FieldConfig::create([
        'field_name' => $name,
        'entity_type' => $entityType,
        'bundle' => $bundle,
        'label' => $label,
        'settings' => $settings,
      ])->save();
      $this->displayRepository->getFormDisplay($entityType, $bundle)->setComponent($name, $widget)->save();
      $view = $this->displayRepository->getViewDisplay($entityType, $bundle);
      $formatter ? $view->setComponent($name, $formatter)->save() : $view->removeComponent($name)->save();
    }
  }

}
