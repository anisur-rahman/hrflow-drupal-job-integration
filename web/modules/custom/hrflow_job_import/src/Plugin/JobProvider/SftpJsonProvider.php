<?php

declare(strict_types=1);

namespace Drupal\hrflow_job_import\Plugin\JobProvider;

use Drupal\Core\File\FileExists;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\hrflow_job_import\Attribute\JobProvider;
use Drupal\hrflow_job_import\Exception\InvalidPayloadException;
use Drupal\hrflow_job_import\Exception\ProviderException;
use Drupal\hrflow_job_import\Provider\AbstractJobProvider;
use Drupal\hrflow_job_import\Provider\ConnectionTestResult;
use Drupal\hrflow_job_import\Provider\FetchContext;
use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Net\SFTP;

/**
 * Recruitment agency JSON files delivered over SFTP.
 *
 * Remote mode (base_url = sftp://host:port, endpoint = remote glob such as
 * /outbound/*.json) downloads files with phpseclib after verifying the
 * server's SHA-256 host key fingerprint, which is mandatory. Local mode
 * (no base_url) reads files already dropped into the private inbox
 * (file_location, e.g. private://hrflow/inbox/agency/*.json). Processed
 * files are moved to private://hrflow/archive after a successful run.
 */
#[JobProvider(
  id: 'sftp_json',
  label: new TranslatableMarkup('SFTP JSON file'),
  description: new TranslatableMarkup('Agency JSON files via SFTP (host key verified) or a private inbox directory.'),
  transport: 'sftp',
  auth_methods: ['sftp_password', 'sftp_key', 'none'],
  source: 'sftp_agency',
)]
final class SftpJsonProvider extends AbstractJobProvider {

  /**
   * File pointer.
   */
  protected string $filePointer = '/positions';

  /**
   * {@inheritdoc}
   */
  public function fetch(FetchContext $context): \Generator {
    $files = $this->getProvider()->getBaseUrl() !== '' ? $this->downloadRemote($context) : $this->localFiles();
    if (!$files) {
      $context->notes[] = 'No files waiting in the inbox.';
      // Nothing delivered is not an empty snapshot: never reconcile.
      return;
    }
    $snapshot = TRUE;
    foreach ($files as $file) {
      $feedType = $this->fileReader->value($file, '/feed_type');
      $snapshot = $snapshot && $feedType !== 'incremental';
      yield from $this->fileReader->iterate($file, $this->filePointer);
      $context->files[] = $file;
      $context->pages++;
    }
    $context->complete = $snapshot;
  }

  /**
   * Moves processed inbox files to the archive.
   */
  public function archive(FetchContext $context): void {
    $archive = 'private://hrflow/archive/' . $this->getProvider()->id();
    $this->fileSystem->prepareDirectory($archive, FileSystemInterface::CREATE_DIRECTORY | FileSystemInterface::MODIFY_PERMISSIONS);
    foreach ($context->files as $file) {
      $this->fileSystem->move($file, $archive . '/' . date('Ymd-His') . '-' . basename($file), FileExists::Rename);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function testConnection(): ConnectionTestResult {
    try {
      if ($this->getProvider()->getBaseUrl() === '') {
        $files = $this->localFiles();
        return new ConnectionTestResult(TRUE, sprintf('Inbox is readable; %d file(s) waiting.', count($files)), 0, 0, count($files));
      }
      $started = hrtime(TRUE);
      $sftp = $this->connect();
      $list = $sftp->nlist(dirname($this->getProvider()->getEndpoint() ?: '/')) ?: [];
      return new ConnectionTestResult(TRUE, sprintf('Connected; host key verified; %d entries in the remote directory.', count($list)), 0, (int) ((hrtime(TRUE) - $started) / 1e6));
    }
    catch (ProviderException $e) {
      return new ConnectionTestResult(FALSE, $e->getMessage());
    }
  }

  /**
   * {@inheritdoc}
   */
  public function mapRecord(array $raw): array {
    return [
      'external_id' => $this->value($raw, 'external_id', 'reference'),
      'requisition_number' => $raw['reference'] ?? NULL,
      'title' => $this->value($raw, 'title', 'role'),
      'organization' => $raw['client'] ?? NULL,
      'department' => $raw['sector'] ?? NULL,
      'description' => $raw['summary'] ?? NULL,
      'skills' => $raw['requirements'] ?? [],
      'locations' => $raw['where'] ?? [],
      'salary' => isset($raw['rate']) ? (string) $raw['rate'] : NULL,
      'employment_type' => $raw['contract_type'] ?? NULL,
      'work_arrangement' => $raw['remote'] ?? NULL,
      'security_clearance' => $raw['clearance_required'] ?? NULL,
      'posted' => $raw['posted'] ?? NULL,
      'closing' => $raw['expires'] ?? NULL,
      'apply_url' => $raw['apply'] ?? NULL,
      'status' => 'open',
    ];
  }

  /**
   * Files waiting in the local inbox.
   *
   * @return string[]
   *   Real paths, oldest first.
   */
  private function localFiles(): array {
    $location = $this->getProvider()->getFileLocation();
    if (!str_starts_with($location, 'private://')) {
      throw new ProviderException('Local file providers may only read from private://.');
    }
    $directory = dirname($location);
    $this->fileSystem->prepareDirectory($directory, FileSystemInterface::CREATE_DIRECTORY);
    $real = $this->fileSystem->realpath($directory);
    $files = $real ? (glob($real . '/' . basename($location)) ?: []) : [];
    usort($files, static fn($a, $b) => filemtime($a) <=> filemtime($b));
    return $files;
  }

  /**
   * Downloads remote files into the inbox.
   *
   * @return string[]
   *   Local paths.
   */
  private function downloadRemote(FetchContext $context): array {
    $sftp = $this->connect();
    $pattern = $this->getProvider()->getEndpoint() ?: '/*.json';
    $remoteDir = dirname($pattern);
    $local = [];
    foreach ($sftp->nlist($remoteDir) ?: [] as $name) {
      if (!fnmatch(basename($pattern), $name)) {
        continue;
      }
      $size = (int) $sftp->filesize($remoteDir . '/' . $name);
      if ($size > 104857600) {
        throw new InvalidPayloadException(sprintf('Remote file %s is larger than 100 MB.', $name));
      }
      $target = $this->tempFile('json');
      if (!$sftp->get($remoteDir . '/' . $name, $target)) {
        throw new ProviderException(sprintf('Could not download %s.', $name), 0, TRUE);
      }
      $local[] = $target;
    }
    return $local;
  }

  /**
   * Connects and verifies the host key before authenticating.
   */
  private function connect(): SFTP {
    $parts = parse_url($this->getProvider()->getBaseUrl());
    if (($parts['scheme'] ?? '') !== 'sftp' || empty($parts['host'])) {
      throw new ProviderException('SFTP base URL must look like sftp://host:22.');
    }
    if (!$this->urlPolicy->hostAllowed($parts['host'])) {
      throw new ProviderException(sprintf('SFTP host "%s" is not in the approved allowlist.', $parts['host']));
    }
    $auth = $this->getProvider()->getAuth();
    $expected = trim((string) ($auth['host_key_fingerprint'] ?? ''));
    if ($expected === '') {
      throw new ProviderException('An SFTP host key fingerprint (SHA256:...) is required; unverified hosts are refused.');
    }
    $sftp = new SFTP($parts['host'], (int) ($parts['port'] ?? 22), $this->getProvider()->getTimeout());
    $serverKey = $sftp->getServerPublicHostKey();
    if (!$serverKey) {
      throw new ProviderException('Could not read the SFTP server host key.', 0, TRUE);
    }
    $actual = 'SHA256:' . rtrim(base64_encode(hash('sha256', base64_decode(explode(' ', $serverKey)[1] ?? ''), TRUE)), '=');
    if (!hash_equals($expected, $actual)) {
      throw new ProviderException('SFTP host key fingerprint mismatch; connection refused (possible man-in-the-middle).');
    }
    $secret = $this->credentials->resolve($auth['credential_ref'] ?? '');
    $credential = ($auth['method'] ?? '') === 'sftp_key' ? PublicKeyLoader::load($secret) : $secret;
    if (!$sftp->login((string) ($auth['username'] ?? ''), $credential)) {
      throw ProviderException::fromStatus(401, 'SFTP login failed.');
    }
    return $sftp;
  }

}
