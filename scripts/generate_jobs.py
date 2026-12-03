#!/usr/bin/env python3
"""Generate large synthetic job feeds for performance testing.

The output uses the USAJOBS fixture structure ({"jobs": [...]}) and is written
incrementally, so generating 100,000 records needs only constant memory.

Examples:
    python3 scripts/generate_jobs.py --count 1000
    python3 scripts/generate_jobs.py --count 100000 --out private/perf/usajobs-100000.json
    python3 scripts/generate_jobs.py --preset all          # 1k, 10k, 50k and 100k files
"""
from __future__ import annotations

import argparse
import json
import random
import sys
from datetime import date, timedelta
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
PRESETS = (1000, 10000, 50000, 100000)
TITLES = ["Drupal Developer", "Data Scientist", "DevOps Engineer", "Security Analyst", "Software Engineer",
          "Machine Learning Engineer", "Program Analyst", "IT Specialist", "Cloud Architect", "Web Designer"]
LEVELS = ["Junior", "", "Senior", "Lead", "Principal"]
ORGS = ["National Energy Research Administration", "Federal Commerce Data Office", "HRFlow Technologies",
        "Enterprise Technology Group", "Fabrikam Cloud Labs", "Tailspin Analytics"]
CITIES = [("Washington", "DC"), ("Arlington", "VA"), ("Bethesda", "MD"), ("New York", "NY"), ("Austin", "TX"),
          ("Denver", "CO"), ("Seattle", "WA"), ("Raleigh", "NC"), ("Newark", "NJ"), ("Boston", "MA")]
SKILLS = ["Drupal", "PHP", "Python", "AWS", "Kubernetes", "Terraform", "React", "SQL", "Java", "Go"]


def record(i: int, rng: random.Random, prefix: str) -> dict:
    city, state = CITIES[i % len(CITIES)]
    lo = rng.randrange(60, 180) * 1000
    posted = date(2026, 12, 1) - timedelta(days=i % 60)
    return {
        "job_id": f"{prefix}-{i:07d}",
        "title": f"{LEVELS[i % len(LEVELS)]} {TITLES[i % len(TITLES)]}".strip(),
        "agency": ORGS[i % len(ORGS)],
        "department": "Information Technology",
        "description": f"<p>Synthetic performance-test posting {i}.</p>",
        "location": {"city": city, "state": state, "country": "USA"},
        "salary": {"minimum": lo, "maximum": lo + 25000, "currency": "USD", "period": "year"},
        "employment_type": "Full Time",
        "work_arrangement": ["Remote", "Hybrid", "Onsite"][i % 3],
        "security_clearance": "None",
        "posted_date": posted.isoformat(),
        "closing_date": (posted + timedelta(days=90)).isoformat(),
        "updated_at": f"{posted.isoformat()}T12:00:00Z",
        "skills": rng.sample(SKILLS, 3),
        "apply_url": f"https://perf.example.com/job/{prefix}-{i:07d}",
        "status": "open",
    }


def write_feed(count: int, out: Path, seed: int, prefix: str) -> None:
    rng = random.Random(seed)
    out.parent.mkdir(parents=True, exist_ok=True)
    with out.open("w", encoding="utf-8") as fh:
        fh.write('{"source": "usajobs", "generated_at": "2026-12-01T08:00:00Z", ')
        fh.write(f'"total_jobs": {count}, "jobs": [\n')
        for i in range(count):
            if i:
                fh.write(",\n")
            fh.write(json.dumps(record(i, rng, prefix), separators=(",", ":")))
        fh.write("\n]}\n")
    print(f"wrote {count:>7,} records -> {out} ({out.stat().st_size / 1_048_576:.1f} MiB)")


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    parser.add_argument("--count", type=int, choices=PRESETS + (100,), help="number of records")
    parser.add_argument("--preset", choices=["all"], help="generate every preset size")
    parser.add_argument("--out", type=Path, help="output file (default private/perf/usajobs-<count>.json)")
    parser.add_argument("--seed", type=int, default=42)
    parser.add_argument("--prefix", default="PERF", help="external ID prefix")
    args = parser.parse_args()
    counts = PRESETS if args.preset == "all" else ([args.count] if args.count else [])
    if not counts:
        parser.error("use --count or --preset all")
    for count in counts:
        out = args.out if args.out and len(counts) == 1 else ROOT / "private" / "perf" / f"usajobs-{count}.json"
        write_feed(count, out, args.seed, args.prefix)
    return 0


if __name__ == "__main__":
    sys.exit(main())
