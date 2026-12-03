<?php

declare(strict_types=1);

namespace Drupal\hrflow_site;

use Drupal\Component\Uuid\UuidInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\layout_builder\Plugin\SectionStorage\OverridesSectionStorage;
use Drupal\layout_builder\Section;
use Drupal\layout_builder\SectionComponent;
use Drupal\node\NodeInterface;

/**
 * Creates fictional demonstration content.
 *
 * Pages, homepage layout, menus, editorially featured jobs and local demo
 * accounts.
 *
 * Idempotent: existing pages (matched by alias) are left untouched.
 */
final class DemoContent {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly StructureInstaller $structure,
    private readonly UuidInterface $uuid,
  ) {}

  /**
   * Seeds everything.
   *
   * @return string[]
   *   Log lines.
   */
  public function seed(bool $withUsers): array {
    $log = [];
    $this->configFactory->getEditable('system.site')->set('mail', 'noreply@hrflow.example.com')->save();
    foreach ($this->pages() as $alias => $page) {
      $log[] = $this->page($alias, $page['title'], $page['summary'], $page['sections']) ? "Created page $alias" : "Page $alias exists";
    }
    $home = $this->homepage();
    $this->configFactory->getEditable('system.site')->set('page.front', '/node/' . $home->id())->save();
    $log[] = 'Homepage: /node/' . $home->id();
    $log[] = sprintf('Menu links created: %d', $this->menus());
    $log[] = sprintf('Featured jobs: %d', $this->featureJobs());
    $contact = $this->entityTypeManager->getStorage('contact_form')->load('feedback');
    if ($contact) {
      $contact->set('label', 'Contact HRFlow Career Connect')->set('recipients', ['support@hrflow.example.com'])->set('message', 'Thank you. We usually reply within two business days.')->save();
    }
    if ($withUsers) {
      foreach ($this->users() as $line) {
        $log[] = $line;
      }
    }
    return $log;
  }

  /**
   * Static page definitions (fictional content).
   */
  private function pages(): array {
    $text = fn(string $heading, string $html) => ['type' => 'text_section', 'field_heading' => $heading, 'field_text' => $html];
    $faq = fn(string $q, string $a) => ['type' => 'faq_item', 'field_heading' => $q, 'field_text' => "<p>$a</p>"];
    $resource = fn(string $title, string $desc, string $url, string $label) => ['type' => 'resource_link', 'field_heading' => $title, 'field_text' => "<p>$desc</p>", 'field_link' => ['uri' => $url, 'title' => $label]];
    $cta = fn(string $heading, string $body, string $url, string $label) => ['type' => 'call_to_action', 'field_heading' => $heading, 'field_text' => "<p>$body</p>", 'field_link' => ['uri' => $url, 'title' => $label]];
    return [
      '/about' => [
        'title' => 'About HRFlow Career Connect',
        'summary' => 'Why we bring job listings from many recruitment systems into one accessible portal.',
        'sections' => [
          $text('Our mission', '<p>HRFlow Career Connect is a fictional demonstration portal. It shows how a large organization can publish open positions from many recruitment systems—federal hiring platforms, commercial applicant tracking systems, agency file drops and legacy exports—in one searchable, accessible place.</p>'),
          $text('How it works', '<ol><li>Job listings are retrieved on a schedule from each approved recruitment system.</li><li>Every record is validated, normalized and checked for duplicates before it is published.</li><li>Closed and expired positions are removed from search automatically.</li><li>When you choose <strong>Apply now</strong>, you complete your application on the employer’s original website. We never collect applications.</li></ol>'),
          $text('Data sources', '<p>Listings in this demonstration come from simulated USAJOBS, Workday, Greenhouse, Lever, Oracle Taleo, SharePoint Online and internal HR feeds, plus agency SFTP files, an Amazon S3 export and a legacy CSV export. All organizations and jobs are fictional.</p>'),
          $cta('Start searching', 'Browse every open position, filter by location, salary, clearance and more.', 'internal:/careers/jobs', 'Search jobs'),
        ],
      ],
      '/career-resources' => [
        'title' => 'Career resources',
        'summary' => 'Guides for writing resumes, preparing for interviews and understanding federal hiring.',
        'sections' => [
          $text('Prepare your application', '<p>Strong applications are specific. Match your experience to the qualifications in each listing and quantify your results wherever you can.</p>'),
          $resource('Writing a federal resume', 'Federal resumes are usually longer than private-sector resumes and must show how you meet specialized experience requirements.', 'internal:/faq', 'Read the FAQ'),
          $resource('Understanding security clearances', 'Public Trust, Secret, Top Secret and TS/SCI positions require background investigations. Listings show the required level.', 'internal:/careers/government-jobs', 'Browse federal jobs'),
          $resource('Remote and hybrid work', 'Filter for remote or hybrid roles and check each listing for location restrictions.', 'internal:/careers/remote-jobs', 'Browse remote jobs'),
          $resource('Technology careers', 'Explore Drupal, AI and machine learning, cybersecurity and DevOps openings.', 'internal:/careers/it-jobs', 'Browse IT jobs'),
          $cta('Get alerts for new jobs', 'Create a job alert and receive a daily or weekly email when new positions match your search.', 'internal:/careers/job-alerts', 'Create a job alert'),
        ],
      ],
      '/faq' => [
        'title' => 'Frequently asked questions',
        'summary' => 'Answers about searching, applying, saved jobs and job alerts.',
        'sections' => [
          $faq('Do I apply on this website?', 'No. HRFlow Career Connect only lists jobs. Select “Apply now” on a job page to complete your application on the employer’s original recruitment website.'),
          $faq('How current are the listings?', 'Listings are synchronized from each recruitment system every 15 minutes. Jobs are removed from search when they close, expire or are withdrawn by the employer.'),
          $faq('Why can’t I find a job I saw yesterday?', 'The employer may have closed the position or reached its closing date. Closed jobs are no longer shown in search results.'),
          $faq('How is salary filtering calculated?', 'Employers publish salaries per hour, month or year and in different currencies. To compare them fairly, the salary filter converts each range to an approximate annual amount in U.S. dollars. Job pages always show the salary exactly as published.'),
          $faq('Do I need an account?', 'No account is needed to search. A free account lets you save jobs and receive job alerts.'),
          $faq('How do I stop job alert emails?', 'Every alert email has an unsubscribe link. You can also pause or delete alerts on the Job alerts page.'),
          $faq('Is this an official government website?', 'No. This is a demonstration portal with fictional organizations and job listings.'),
        ],
      ],
      '/accessibility' => [
        'title' => 'Accessibility statement',
        'summary' => 'Our commitment to Section 508 and WCAG 2.2 AA.',
        'sections' => [
          $text('Our commitment', '<p>We aim to meet Section 508 of the Rehabilitation Act and the Web Content Accessibility Guidelines (WCAG) 2.2 at level AA. The portal is built on the U.S. Web Design System and is tested with automated tools (axe-core) and manual keyboard and screen reader checks.</p>'),
          $text('Known limitations', '<p>Job descriptions come from external recruitment systems. We remove unsafe markup and keep headings and lists, but we cannot guarantee that every employer’s content is fully accessible. Automated test results alone do not demonstrate full conformance.</p>'),
          $text('Feedback', '<p>If you have trouble using any part of this site, please <a href="/contact">contact us</a> and describe the page and the problem. We will respond within two business days.</p>'),
        ],
      ],
      '/privacy' => [
        'title' => 'Privacy policy',
        'summary' => 'What information we collect and how we use it.',
        'sections' => [
          $text('Information we collect', '<p>You can search without an account. If you create an account we store your email address, the jobs you save and the job alerts you create. We do not collect job applications, resumes or other applicant information—applications are completed on employers’ websites.</p>'),
          $text('How we use it', '<p>We use your email address only to send the job alerts you request and account messages. You can unsubscribe from alerts at any time.</p>'),
          $text('Third-party websites', '<p>“Apply now” links take you to the employer’s recruitment website, which has its own privacy policy.</p>'),
          $text('Retention', '<p>Integration logs and synchronization history are retained according to configurable retention policies and are not publicly accessible.</p>'),
        ],
      ],
    ];
  }

  /**
   * Creates a basic page with paragraphs.
   */
  private function page(string $alias, string $title, string $summary, array $sections): bool {
    if ($this->entityTypeManager->getStorage('path_alias')->loadByProperties(['alias' => $alias])) {
      return FALSE;
    }
    $paragraphs = [];
    foreach ($sections as $values) {
      foreach (['field_text'] as $field) {
        if (isset($values[$field])) {
          $values[$field] = ['value' => $values[$field], 'format' => 'basic_html'];
        }
      }
      $paragraph = $this->entityTypeManager->getStorage('paragraph')->create($values);
      $paragraph->save();
      $paragraphs[] = ['target_id' => $paragraph->id(), 'target_revision_id' => $paragraph->getRevisionId()];
    }
    $this->entityTypeManager->getStorage('node')->create([
      'type' => 'page',
      'title' => $title,
      'field_summary' => $summary,
      'field_sections' => $paragraphs,
      'path' => ['alias' => $alias, 'pathauto' => 0],
      'status' => 1,
      'uid' => 1,
    ])->save();
    return TRUE;
  }

  /**
   * Creates the Layout Builder homepage.
   */
  private function homepage(): NodeInterface {
    $storage = $this->entityTypeManager->getStorage('node');
    $existing = $storage->loadByProperties(['type' => 'landing_page', 'title' => 'Home']);
    $node = $existing ? reset($existing) : $storage->create(['type' => 'landing_page', 'title' => 'Home', 'uid' => 1, 'status' => 1, 'path' => ['alias' => '/home', 'pathauto' => 0]]);
    $uuid = $this->uuid;
    $block = static fn(string $plugin, array $config = []) => new SectionComponent($uuid->generate(), 'content', $config + ['id' => $plugin, 'label' => '', 'label_display' => '0', 'provider' => 'hrflow_site']);
    $views = static fn(string $display, string $label) => new SectionComponent($uuid->generate(), 'content', ['id' => "views_block:hrflow_job_listings-$display", 'label' => $label, 'label_display' => 'visible', 'provider' => 'views', 'views_label' => '', 'items_per_page' => 'none']);
    $sections = [];
    $sections[] = new Section('layout_onecol', ['label' => 'Hero'], [$block('hrflow_hero_search')]);
    $sections[] = new Section('layout_onecol', ['label' => 'Categories'], [$block('hrflow_category_links', ['label' => 'Browse by category', 'label_display' => 'visible'])]);
    $sections[] = new Section('layout_onecol', ['label' => 'Featured'], [$views('block_featured', 'Featured jobs')]);
    $latest = $views('block_latest', 'Latest jobs');
    $departments = $block('hrflow_browse_cards', ['label' => 'Popular departments', 'label_display' => 'visible', 'type' => 'department', 'limit' => 6]);
    $departments->setRegion('second');
    $latest->setRegion('first');
    $sections[] = new Section('layout_twocol_section', ['label' => 'Latest and departments', 'column_widths' => '67-33'], [$latest, $departments]);
    $sections[] = new Section('layout_onecol', ['label' => 'Organizations'], [$block('hrflow_browse_cards', ['label' => 'Hiring organizations', 'label_display' => 'visible', 'type' => 'organization', 'limit' => 6])]);
    $sections[] = new Section('layout_onecol', ['label' => 'Alerts'], [$block('hrflow_alerts_cta')]);
    $node->set(OverridesSectionStorage::FIELD_NAME, $sections);
    $node->set('field_summary', 'Search jobs from many recruitment systems in one place.');
    $node->save();
    return $node;
  }

  /**
   * Main and footer menu links.
   */
  private function menus(): int {
    $storage = $this->entityTypeManager->getStorage('menu_link_content');
    if ($storage->loadByProperties(['menu_name' => 'main'])) {
      return 0;
    }
    $count = 0;
    $add = function (string $menu, string $title, string $uri, int $weight, ?string $parent = NULL) use ($storage, &$count): string {
      $link = $storage->create(['menu_name' => $menu, 'title' => $title, 'link' => ['uri' => $uri], 'weight' => $weight, 'expanded' => TRUE, 'parent' => $parent]);
      $link->save();
      $count++;
      return 'menu_link_content:' . $link->uuid();
    };
    $find = $add('main', 'Find jobs', 'internal:/careers/jobs', 0);
    foreach ([['Search all jobs', '/careers/jobs'], ['Featured jobs', '/careers/featured-jobs'], ['Latest jobs', '/careers/latest-jobs'], ['Remote jobs', '/careers/remote-jobs'], ['Hybrid jobs', '/careers/hybrid-jobs'], ['Federal government jobs', '/careers/government-jobs']] as $i => [$title, $path]) {
      $add('main', $title, "internal:$path", $i, $find);
    }
    $fields = $add('main', 'Career fields', 'internal:/careers/it-jobs', 1);
    foreach ([['IT jobs', '/careers/it-jobs'], ['Drupal jobs', '/careers/drupal-jobs'], ['AI and machine learning', '/careers/ai-jobs'], ['Cybersecurity', '/careers/cybersecurity-jobs'], ['DevOps', '/careers/devops-jobs']] as $i => [$title, $path]) {
      $add('main', $title, "internal:$path", $i, $fields);
    }
    $browse = $add('main', 'Browse', 'internal:/careers/departments', 2);
    foreach ([['By department', '/careers/departments'], ['By organization', '/careers/organizations'], ['By location', '/careers/locations']] as $i => [$title, $path]) {
      $add('main', $title, "internal:$path", $i, $browse);
    }
    $add('main', 'Career resources', 'internal:/career-resources', 3);
    $add('main', 'Job alerts', 'internal:/careers/job-alerts', 4);
    $about = $add('main', 'About', 'internal:/about', 5);
    foreach ([['About us', '/about'], ['FAQ', '/faq'], ['Contact us', '/contact'], ['API documentation', '/api/docs']] as $i => [$title, $path]) {
      $add('main', $title, "internal:$path", $i, $about);
    }
    foreach ([['About us', '/about'], ['Frequently asked questions', '/faq'], ['Contact us', '/contact'], ['Accessibility statement', '/accessibility'], ['Privacy policy', '/privacy'], ['API documentation', '/api/docs']] as $i => [$title, $path]) {
      $add('footer', $title, "internal:$path", $i);
    }
    return $count;
  }

  /**
   * Editorially features eight active, well-paid jobs from different sources.
   */
  private function featureJobs(): int {
    $storage = $this->entityTypeManager->getStorage('node');
    $ids = $storage->getQuery()->accessCheck(FALSE)
      ->condition('type', 'job_listing')->condition('status', 1)
      ->condition('field_job_status', ['published', 'updated'], 'IN')
      ->sort('field_salary_annual_max', 'DESC')->range(0, 40)->execute();
    $sources = [];
    $count = 0;
    foreach ($storage->loadMultiple($ids) as $node) {
      $source = (string) $node->get('field_provider_id')->value;
      if (($sources[$source] ?? 0) >= 1 || $count >= 8) {
        continue;
      }
      $sources[$source] = 1;
      if (!$node->get('field_featured')->value) {
        $node->set('field_featured', TRUE)->setNewRevision(TRUE);
        $node->setRevisionLogMessage('Featured by editor (demo content).');
        $node->save();
      }
      $count++;
    }
    return $count;
  }

  /**
   * Local-only demo accounts, one per role.
   *
   * @return string[]
   *   Log lines.
   */
  private function users(): array {
    $accounts = [
      'jobseeker' => 'job_seeker',
      'editor' => 'content_editor',
      'hrmanager' => 'hr_manager',
      'operator' => 'integration_operator',
      'integrationadmin' => 'integration_administrator',
      'auditor' => 'auditor',
    ];
    $storage = $this->entityTypeManager->getStorage('user');
    $log = [];
    foreach ($accounts as $name => $role) {
      if ($storage->loadByProperties(['name' => $name])) {
        continue;
      }
      $user = $storage->create(['name' => $name, 'mail' => "$name@hrflow.example.com", 'pass' => "demo-$name", 'status' => 1, 'roles' => [$role]]);
      $user->save();
      $log[] = "User $name / demo-$name ($role)";
    }
    return $log;
  }

}
