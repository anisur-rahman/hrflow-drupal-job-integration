# Performance

All numbers below are **measured** on a MacBook Pro (Apple Silicon) running DDEV
(PHP 8.3 FPM, MySQL 8.0, Redis 8) on an APFS disk image on an external SSD, 2026-12-03.
They are not production capacity claims. Raw output: `docs/benchmarks/`.

## Import throughput (`scripts/benchmark/benchmark.php`)
Synthetic USAJOBS-format files from `scripts/generate_jobs.py`.

| Records | Phase | Time | Throughput | Peak PHP memory |
| --- | --- | --- | --- | --- |
| 1,000 | stream + normalize + validate + queue | 0.43 s | 2,326 rec/s | 24 MB |
| 1,000 | import (1 worker) | 12.9 s | 78 rec/s | 58 MB |
| 1,000 | re-import, unchanged (1 worker) | 2.0 s | 503 rec/s | 58 MB |
| 10,000 | stream + queue | 4.2 s | 2,398 rec/s | 22 MB |
| 10,000 | import (1 worker) | 143.1 s | 70 rec/s | 62 MB |
| 10,000 | re-import, unchanged | 25.6 s | 390 rec/s | 64 MB |
| 100,000 (59 MB file) | stream + normalize + validate only | 30.0 s | 3,339 rec/s | 31.5 MB |
| 100,000 | stream + queue | 44.3 s | 2,259 rec/s | 29.5 MB |
| 100,000 | import with **4 concurrent workers** | 801 s | ≈125 rec/s | – |

Results: 0 duplicates in every run (100,000 queued → 100,000 created, 0 failed, 0 retries;
111,000 identities = 111,000 distinct IDs after the 1k/10k/100k runs). Memory stays flat with file
size because JSON is streamed (json-machine) and workers reset entity caches every 500 items.
50,000 was generated but not run separately (bracketed by the 10k and 100k runs).

## Page response times
Measured with `curl` against DDEV (116 jobs; 4 consecutive requests).

| Request | Anonymous, page cache hit | Page cache miss (unique query string) |
| --- | --- | --- |
| `/` (Layout Builder homepage) | 14–25 ms | – |
| `/careers/jobs` | 8–11 ms | 40–89 ms |
| `/careers/jobs?keywords=…` | 7–8 ms | 43–45 ms |
| `/api/v1/jobs` | 7–41 ms | 23–25 ms |
| `/careers/search` (Solr) | 8 ms (150 ms first) | 38–51 ms |

The < 500 ms cached-listing target is met in this environment. Listing response times with
100,000 jobs were **not** measured (the large dataset was removed by the fresh-install check);
re-run `scripts/benchmark/concurrent-workers.sh` and curl the listing to measure it.

## Techniques
Views tag caching + page cache + dynamic page cache; Redis for cache, locks and flood; cache tags
(`node_list:job_listing`, `hrflow_job_stats`) invalidated by pipeline events; indexes on identity,
run and quarantine tables; Search API/Solr for full-text; incremental sync + ETag/Last-Modified;
unchanged records skip node saves (checksum); `last_seen` node writes at most daily.
