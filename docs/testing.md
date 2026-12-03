# Testing

| Suite | Location | Command | Latest result (local, 2026-12-03) |
| --- | --- | --- | --- |
| Mock API (pytest) | `mock-api/tests` | `.venv/bin/python -m pytest mock-api/tests` | 16 passed |
| PHPUnit unit | `*/tests/src/Unit` | `ddev exec vendor/bin/phpunit -c phpunit.xml.dist --testsuite unit` | 62 passed |
| PHPUnit kernel | `*/tests/src/Kernel` | `--testsuite kernel` | 9 passed |
| PHPUnit functional | `*/tests/src/Functional` | `--testsuite functional` | 4 passed |
| PHPUnit total | | `ddev exec vendor/bin/phpunit -c phpunit.xml.dist` | 75 tests, 473 assertions, OK |
| Playwright (desktop + mobile) | `tests/playwright` | `npx playwright test --project=chromium-desktop --project=chromium-mobile` | 75 passed, 9 skipped (screenshot capture is opt-in; one mobile-only test) |
| Coding standards | `phpcs.xml.dist` | `ddev exec vendor/bin/phpcs` | 0 errors, 14 warnings |
| Static analysis | `phpstan.neon.dist` | `ddev exec vendor/bin/phpstan analyse` | level 5, no errors (45 type-inference notes baselined) |
| ESLint | theme | `npm run lint:js` | clean |
| Screenshots | `tests/playwright/tests/screenshots.spec.ts` | `SCREENSHOTS=1 ADMIN_LOGIN_URL="$(ddev drush uli --no-browser)" npx playwright test tests/screenshots.spec.ts` | 58 screenshots in `docs/screenshots/` |

## Coverage by requirement
| Scenario | Test |
| --- | --- |
| Initial import, idempotent re-import, changed jobs | `ImportPipelineTest::testInitialImportAndIdempotency` |
| Invalid JSON records, missing fields, malicious URLs, bad currency/date | `testInvalidRecordsAreQuarantined`, `SecurityPolicyTest`, `SalaryNormalizerTest`, `DateNormalizerTest` |
| Malicious HTML | `SecurityPolicyTest::testHtmlSanitizer`, Playwright `job-details.spec.ts` |
| Auth failure, rate limiting, outage, invalid JSON response, partial pages, empty snapshot | `testOutageAndEmptyResponsesAreSafe`, mock API pytest |
| Pagination | mock API pytest, kernel partial-page test, Playwright search pagination |
| Incremental sync | mock API `test_incremental_filter`; checkpoint logic in `JobSyncManager` |
| Concurrent imports | `testConcurrentInsertRace` (simulated second worker), 100k run with 4 workers |
| Queue retries / dead letters | `testRetryAndDeadLetter` |
| Reconciliation + grace period | `testReconciliationAndGracePeriod` |
| Expiration, taxonomy dedupe | `testTaxonomyDedupAndExpiration`, `TaxonomyNormalizationTest` |
| Cross-provider duplicates | `testCrossProviderDuplicateFlagged` |
| Views filters, keyword search, pagination, sorting, empty state | `search.spec.ts`, `PortalFunctionalTest::testPublicPagesAndApi` |
| Job details, JSON-LD | `job-details.spec.ts` |
| REST/API | `api.spec.ts`, `testPublicPagesAndApi` |
| Admin permissions | `testAdminAccessMatrix`, `account.spec.ts` |
| Saved jobs, job alerts (mail collector, no real email) | `testSavedJobs`, `testJobAlerts`, `account.spec.ts` |
| Accessibility, responsive | `accessibility.spec.ts`, `responsive.spec.ts` |

Mocked services only: Guzzle `MockHandler` in kernel tests, the FastAPI mock elsewhere, Drupal's
test mail collector in functional tests and Mailpit locally.
