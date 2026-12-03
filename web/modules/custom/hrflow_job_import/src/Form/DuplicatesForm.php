<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Form;

use Drupal\Core\Database\Statement\FetchAs;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Pager\PagerManagerInterface;
use Drupal\hrflow_job_core\Enum\JobStatus;
use Drupal\hrflow_job_import\Service\AuditLogger;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Administrative review of potential cross-provider duplicates.
 *
 * "Not a duplicate" dismisses the pair. "Confirm duplicate" archives the
 * second listing (unpublished, kept for audit) so applicants see one job.
 * Nothing is merged automatically.
 */
final class DuplicatesForm extends FormBase {

  /**
   * Entity type manager.
   */
  protected EntityTypeManagerInterface $entityTypeManager;

  public function __construct(
    protected Connection $database,
    protected PagerManagerInterface $pagerManager,
    protected TimeInterface $time,
    protected AuditLogger $audit,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    $instance = new static($container->get('database'), $container->get('pager.manager'), $container->get('datetime.time'), $container->get('hrflow_job_import.audit'));
    $instance->entityTypeManager = $container->get('entity_type.manager');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'hrflow_job_import_duplicates';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $status = $this->getRequest()->query->get('status', 'pending');
    $query = $this->database->select('hrflow_job_duplicate', 'd')->fields('d')->orderBy('score', 'DESC')->orderBy('id', 'DESC');
    if ($status) {
      $query->condition('status', $status);
    }
    $total = (int) (clone $query)->countQuery()->execute()->fetchField();
    $page = $this->pagerManager->createPager($total, 50)->getCurrentPage();
    $rows = $query->range($page * 50, 50)->execute()->fetchAll(FetchAs::Associative);
    $nids = array_unique(array_merge(array_column($rows, 'nid'), array_column($rows, 'duplicate_nid')));
    $nodes = $nids ? $this->entityTypeManager->getStorage('node')->loadMultiple($nids) : [];
    $describe = function (int $nid) use ($nodes): array {
      $node = $nodes[$nid] ?? NULL;
      if (!$node) {
        return ['data' => ['#markup' => $this->t('Deleted (@nid)', ['@nid' => $nid])]];
      }
      return [
        'data' => [
          '#type' => 'inline_template',
          '#template' => '<a href="{{ url }}">{{ title }}</a><br><small>{{ provider }} · {{ ext }} · {{ status }}</small>',
          '#context' => [
            'url' => $node->toUrl()->toString(),
            'title' => $node->label(),
            'provider' => $node->get('field_provider_id')->value,
            'ext' => $node->get('field_external_id')->value,
            'status' => $node->get('field_job_status')->value,
          ],
        ],
      ];
    };
    $options = [];
    foreach ($rows as $row) {
      $options[$row['id']] = [
        'job' => $describe((int) $row['nid']),
        'duplicate' => $describe((int) $row['duplicate_nid']),
        'reason' => match (TRUE) {
          str_starts_with($row['reason'], 'apply_url') => $this->t('Same canonical application URL'),
          default => $this->t('Same organization and requisition number'),
        } . (str_ends_with($row['reason'], '_same_feed') ? ' ' . $this->t('(same feed)') : ''),
        'score' => $row['score'] . '%',
        'status' => $row['status'],
      ];
    }
    $form['status_filter'] = ['#markup' => '<p>' . $this->t('Showing @status pairs. Matching is never based on similar titles alone.', ['@status' => $status ?: $this->t('all')]) . '</p>'];
    $form['table'] = [
      '#type' => 'tableselect',
      '#header' => ['job' => $this->t('Job'), 'duplicate' => $this->t('Potential duplicate'), 'reason' => $this->t('Reason'), 'score' => $this->t('Confidence'), 'status' => $this->t('Status')],
      '#options' => $options,
      '#empty' => $this->t('No potential duplicates to review.'),
    ];
    $form['pager'] = ['#type' => 'pager'];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['confirm'] = ['#type' => 'submit', '#value' => $this->t('Confirm duplicate (archive second listing)'), '#name' => 'confirm'];
    $form['actions']['dismiss'] = ['#type' => 'submit', '#value' => $this->t('Not a duplicate'), '#name' => 'dismiss'];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $ids = array_map('intval', array_keys(array_filter((array) $form_state->getValue('table'))));
    if (!$ids) {
      $this->messenger()->addWarning($this->t('Select at least one pair.'));
      return;
    }
    $action = $form_state->getTriggeringElement()['#name'];
    $storage = $this->entityTypeManager->getStorage('node');
    foreach ($this->database->select('hrflow_job_duplicate', 'd')->fields('d')->condition('id', $ids, 'IN')->execute()->fetchAll(FetchAs::Associative) as $row) {
      if ($action === 'confirm' && ($node = $storage->load($row['duplicate_nid']))) {
        /** @var \Drupal\node\NodeInterface $node */
        $node->set('field_job_status', JobStatus::Archived->value);
        $node->setUnpublished();
        $node->setNewRevision(TRUE);
        $node->setRevisionLogMessage(sprintf('Archived as duplicate of node %d.', $row['nid']));
        $node->save();
      }
      $this->database->update('hrflow_job_duplicate')->fields([
        'status' => $action === 'confirm' ? 'confirmed' : 'dismissed',
        'resolved' => $this->time->getCurrentTime(),
        'resolved_by' => (int) $this->currentUser()->id(),
      ])->condition('id', $row['id'])->execute();
    }
    $this->audit->log('duplicates_' . $action, sprintf('%d duplicate pair(s) %s.', count($ids), $action === 'confirm' ? 'confirmed' : 'dismissed'), ['ids' => $ids]);
    $this->messenger()->addStatus($this->t('Updated @count pair(s).', ['@count' => count($ids)]));
  }

}
