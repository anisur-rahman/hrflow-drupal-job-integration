#!/usr/bin/env python3
"""Generate deterministic, fictional provider fixtures for HRFlow Career Connect.

Every provider gets a deliberately different JSON (or CSV) structure so the
Drupal provider adapters have to normalize nested objects, arrays, multiple
locations, different date and salary formats, HTML descriptions, nulls and
missing optional fields.

All organizations, people and URLs are fictional. Application URLs use the
reserved example.com / example.org / example.net domains.

Usage:
    python3 scripts/generate_fixtures.py            # writes data/*.json
    python3 scripts/generate_fixtures.py --check    # verify committed files are current
"""
from __future__ import annotations

import argparse
import csv
import io
import json
import random
import sys
from dataclasses import dataclass, field
from datetime import date, datetime, timedelta, timezone
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
DATA = ROOT / "data"
# Fixtures are anchored to a fixed reference date so they are reproducible.
REFERENCE = date(2026, 12, 1)

FEDERAL_ORGS = [
    ("National Energy Research Administration", "Information Technology"),
    ("Federal Commerce Data Office", "Artificial Intelligence"),
    ("Office of Digital Citizen Services", "Digital Services"),
    ("Federal Cyber Defense Agency", "Cybersecurity"),
    ("Department of Veterans Benefits Administration", "Engineering"),
    ("National Weather Analytics Service", "Data Science"),
]
COMMERCIAL_ORGS = [
    ("HRFlow Technologies", "Engineering"),
    ("Enterprise Technology Group", "Engineering"),
    ("Federal Digital Solutions", "Professional Services"),
    ("Northwind Health Systems", "Information Technology"),
    ("Contoso Financial Services", "Finance"),
    ("Fabrikam Cloud Labs", "DevOps"),
    ("Tailspin Analytics", "Data Science"),
    ("Woodgrove Public Sector", "Consulting"),
]
LOCATIONS = [
    ("Washington", "DC", "District of Columbia", "USA", "20001"),
    ("Arlington", "VA", "Virginia", "USA", "22201"),
    ("Bethesda", "MD", "Maryland", "USA", "20814"),
    ("New York", "NY", "New York", "USA", "10001"),
    ("Newark", "NJ", "New Jersey", "USA", "07102"),
    ("Austin", "TX", "Texas", "USA", "73301"),
    ("Denver", "CO", "Colorado", "USA", "80202"),
    ("Seattle", "WA", "Washington", "USA", "98101"),
    ("Raleigh", "NC", "North Carolina", "USA", "27601"),
    ("Toronto", "ON", "Ontario", "Canada", "M5H 2N2"),
    ("London", None, "England", "United Kingdom", "EC1A 1BB"),
    ("Berlin", None, "Berlin", "Germany", "10115"),
]
ROLES = [
    # title, category, skills, experience
    ("Senior Drupal Developer", "Drupal", ["Drupal", "PHP", "MySQL", "Twig", "AWS"], "Senior"),
    ("Drupal Solutions Architect", "Drupal", ["Drupal", "PHP", "Solr", "AWS", "Kubernetes"], "Lead"),
    ("Drupal Site Builder", "Drupal", ["Drupal", "Views", "Accessibility"], "Mid"),
    ("AI Machine Learning Engineer", "AI and Machine Learning", ["Python", "PyTorch", "MLOps", "AWS"], "Senior"),
    ("Machine Learning Data Scientist", "AI and Machine Learning", ["Python", "TensorFlow", "SQL"], "Mid"),
    ("Generative AI Platform Engineer", "AI and Machine Learning", ["Python", "LLM", "Kubernetes"], "Senior"),
    ("Cybersecurity Analyst", "Cybersecurity", ["SIEM", "Incident Response", "NIST 800-53"], "Mid"),
    ("Cloud Security Engineer", "Cybersecurity", ["AWS", "Zero Trust", "Terraform"], "Senior"),
    ("AWS DevOps Engineer", "DevOps", ["AWS", "Terraform", "Kubernetes", "GitHub Actions"], "Senior"),
    ("Site Reliability Engineer", "DevOps", ["Kubernetes", "Prometheus", "Go"], "Mid"),
    ("Senior Software Engineer", "Information Technology", ["Java", "Spring", "PostgreSQL"], "Senior"),
    ("Python Full Stack Developer", "Information Technology", ["Python", "React", "PostgreSQL"], "Mid"),
    ("IT Specialist (Systems Administration)", "Information Technology", ["Linux", "Windows Server", "Ansible"], "Mid"),
    ("Frontend Accessibility Engineer", "Information Technology", ["JavaScript", "USWDS", "WCAG"], "Mid"),
    ("Junior Web Developer", "Information Technology", ["HTML", "CSS", "JavaScript"], "Entry"),
    ("Human Resources Specialist", "Human Resources", ["HRIS", "Recruitment"], "Mid"),
    ("Financial Analyst", "Finance", ["Excel", "Budget Formulation"], "Mid"),
    ("Program Manager, Digital Modernization", "Program Management", ["Agile", "PMP"], "Senior"),
]
CLEARANCES = ["None", "Public Trust", "Secret", "Top Secret", "TS/SCI"]
ARRANGEMENTS = ["Remote", "Hybrid", "Onsite"]

DESCRIPTION_HTML = (
    "<p>{org} is hiring a <strong>{title}</strong> to support mission-critical "
    "digital services. This is a fictional demonstration posting.</p>"
    "<ul><li>Collaborate with cross-functional product teams.</li>"
    "<li>Deliver secure, accessible and well-tested software.</li></ul>"
)
RESPONSIBILITIES = [
    "Design, build and maintain production services",
    "Participate in code reviews and architecture discussions",
    "Document systems and mentor team members",
    "Support Section 508 and WCAG 2.2 AA requirements",
]


@dataclass
class Job:
    """Provider-agnostic seed record used only by this generator."""

    idx: int
    title: str
    category: str
    skills: list[str]
    experience: str
    org: str
    department: str
    locations: list[tuple]
    arrangement: str
    employment: str
    clearance: str
    salary_min: float | None
    salary_max: float | None
    currency: str
    period: str
    posted: date
    closing: date | None
    status: str = "open"
    featured: bool = False
    extra: dict = field(default_factory=dict)


def seeded_jobs(rng: random.Random, n: int, orgs, employment_types, currencies=("USD",), hourly_ratio=0.15):
    jobs = []
    for i in range(n):
        title, category, skills, exp = ROLES[(i * 7 + rng.randrange(len(ROLES))) % len(ROLES)]
        org, dept = orgs[rng.randrange(len(orgs))]
        loc_count = 1 if rng.random() < 0.8 else 2 + rng.randrange(2)
        locs = rng.sample(LOCATIONS[:9], loc_count) if currencies == ("USD",) else rng.sample(LOCATIONS, loc_count)
        currency = currencies[rng.randrange(len(currencies))]
        hourly = rng.random() < hourly_ratio
        if hourly:
            lo = rng.randrange(35, 80)
            hi = lo + rng.randrange(10, 40)
            period = "hour"
        else:
            lo = rng.randrange(70, 170) * 1000
            hi = lo + rng.randrange(15, 60) * 1000
            period = "year"
        posted = REFERENCE - timedelta(days=rng.randrange(0, 45))
        closing = REFERENCE + timedelta(days=rng.randrange(10, 120))
        jobs.append(Job(
            idx=i, title=title, category=category, skills=list(skills), experience=exp,
            org=org, department=dept, locations=locs, arrangement=ARRANGEMENTS[rng.randrange(3)],
            employment=employment_types[rng.randrange(len(employment_types))],
            clearance=CLEARANCES[rng.randrange(len(CLEARANCES))], salary_min=lo, salary_max=hi,
            currency=currency, period=period, posted=posted, closing=closing,
            featured=rng.random() < 0.15,
        ))
    return jobs


def describe(job: Job) -> str:
    return DESCRIPTION_HTML.format(org=job.org, title=job.title)


# ---------------------------------------------------------------------------
# Provider specific serializers. Each returns the full fixture document.
# ---------------------------------------------------------------------------

def build_usajobs(rng):
    jobs = seeded_jobs(rng, 16, FEDERAL_ORGS, ["Full Time", "Full-time", "FULL_TIME", "Part Time"])
    items = []
    for j in jobs:
        city, st, _, country, zipc = j.locations[0]
        item = {
            "job_id": f"USA-{10001 + j.idx}",
            "title": j.title,
            "agency": j.org,
            "department": j.department,
            "job_category": j.category,
            "description": describe(j),
            "responsibilities": RESPONSIBILITIES[: 2 + j.idx % 3],
            "qualifications": {
                "required": "U.S. citizenship required. One year of specialized experience equivalent to the next lower grade.",
                "preferred": "Experience supporting federal digital services.",
                "education": "Bachelor's degree or equivalent experience",
            },
            "experience_level": j.experience,
            "location": {"city": city, "state": st, "country": country, "zip": zipc},
            "salary": {"minimum": j.salary_min, "maximum": j.salary_max, "currency": "USD",
                       "period": "hour" if j.period == "hour" else "year"},
            "employment_type": j.employment,
            "work_arrangement": j.arrangement,
            "security_clearance": j.clearance,
            "posted_date": j.posted.isoformat(),
            "closing_date": j.closing.isoformat(),
            "updated_at": f"{j.posted.isoformat()}T13:00:00Z",
            "skills": j.skills,
            "apply_url": f"https://usajobs.example.com/job/USA-{10001 + j.idx}",
            "status": "open",
            "featured": j.featured,
        }
        if len(j.locations) > 1:
            item["additional_locations"] = [
                {"city": c, "state": s, "country": co, "zip": z} for c, s, _, co, z in j.locations[1:]
            ]
        items.append(item)
    # Edge cases ----------------------------------------------------------
    items[2]["closing_date"] = (REFERENCE - timedelta(days=3)).isoformat()  # expired
    items[3]["status"] = "closed"  # closed
    items[4]["security_clearance"] = None  # null value
    del items[5]["skills"]  # missing optional field
    items.append(dict(items[0]))  # exact duplicate record inside the same feed
    return {
        "source": "usajobs",
        "generated_at": f"{REFERENCE.isoformat()}T08:00:00Z",
        "total_jobs": len(items),
        "jobs": items,
    }


def build_workday(rng):
    jobs = seeded_jobs(rng, 14, COMMERCIAL_ORGS, ["Full_Time", "Part_Time", "Contract"], hourly_ratio=0.2)
    items = []
    for j in jobs:
        city, _, state_name, _, _ = j.locations[0]
        item = {
            "requisitionId": f"WD-{20001 + j.idx}",
            "jobTitle": j.title,
            "companyName": j.org,
            "jobFamily": j.department,
            "jobFamilyGroup": j.category,
            "locationName": f"{city}, {state_name}",
            "additionalLocations": [f"{c}, {sn}" for c, _, sn, _, _ in j.locations[1:]],
            "timeType": j.employment,
            "remoteType": {"Remote": "Fully Remote", "Hybrid": "Hybrid", "Onsite": "On-Site"}[j.arrangement],
            "compensation": {
                "min": j.salary_min,
                "max": j.salary_max,
                "currency": "USD",
                "frequency": "Hourly" if j.period == "hour" else "Annual",
            },
            "jobDescription": describe(j) + "<p>Responsibilities:</p><ul>" + "".join(
                f"<li>{r}</li>" for r in RESPONSIBILITIES[:3]) + "</ul>",
            "skills": [{"name": s} for s in j.skills],
            "managementLevel": j.experience,
            "datePosted": j.posted.isoformat(),
            "applicationDeadline": j.closing.strftime("%m/%d/%Y"),
            "lastUpdated": f"{j.posted.isoformat()}T09:30:00.000-05:00",
            "externalPath": f"/job/{city.replace(' ', '-')}/{j.title.replace(' ', '-').replace('(', '').replace(')', '').replace(',', '')}_WD-{20001 + j.idx}",
            "postingStatus": "Open",
        }
        items.append(item)
    items[1]["postingStatus"] = "Filled"  # closed
    items[2]["compensation"] = None  # no salary published
    items[6]["applicationDeadline"] = (REFERENCE - timedelta(days=10)).strftime("%m/%d/%Y")  # expired
    return {
        "careerSiteUrl": "https://careers.hrflow-technologies.example.com",
        "total": len(items),
        "jobPostings": items,
    }


def build_greenhouse(rng):
    jobs = seeded_jobs(rng, 14, COMMERCIAL_ORGS, ["Full-time", "Part-time", "Contractor", "Intern"],
                       currencies=("USD", "CAD"), hourly_ratio=0.1)
    items = []
    for j in jobs:
        city, st, _, country, _ = j.locations[0]
        sym = "$" if j.currency in ("USD", "CAD") else ""
        salary = (f"{sym}{j.salary_min:,.0f} - {sym}{j.salary_max:,.0f} {j.currency}"
                  + (" per hour" if j.period == "hour" else " per year"))
        content = describe(j).replace("&", "&amp;").replace("<", "&lt;").replace(">", "&gt;")
        items.append({
            "id": 4030001 + j.idx,
            "internal_job_id": 900100 + j.idx,
            "requisition_id": f"REQ-{3000 + j.idx}",
            "title": j.title,
            "company_name": j.org,
            "updated_at": f"{j.posted.isoformat()}T10:00:00-05:00",
            "first_published": f"{j.posted.isoformat()}T09:00:00-05:00",
            "location": {"name": f"{city}, {st}" if st else f"{city}, {country}"},
            "offices": [{"id": 70 + k, "name": f"{c} Office", "location": f"{c}, {s or co}"}
                        for k, (c, s, _, co, _) in enumerate(j.locations)],
            "departments": [{"id": 40 + j.idx % 5, "name": j.department, "child_ids": [], "parent_id": None}],
            "content": content,
            "absolute_url": f"https://boards.greenhouse.example.com/enterprisetech/jobs/{4030001 + j.idx}",
            "metadata": [
                {"id": 1, "name": "Employment Type", "value": j.employment, "value_type": "single_select"},
                {"id": 2, "name": "Salary Range", "value": salary, "value_type": "short_text"},
                {"id": 3, "name": "Workplace Type", "value": j.arrangement, "value_type": "single_select"},
                {"id": 4, "name": "Skills", "value": j.skills, "value_type": "multi_select"},
                {"id": 5, "name": "Experience Level", "value": j.experience, "value_type": "single_select"},
                {"id": 6, "name": "Application Deadline",
                 "value": j.closing.isoformat() if j.idx % 4 else None, "value_type": "date"},
            ],
        })
    # Cross-provider duplicate: same canonical apply URL also published by the SFTP agency.
    items[0]["absolute_url"] = "https://boards.greenhouse.example.com/enterprisetech/jobs/4030001?gh_src=agency"
    # Malicious HTML that must be sanitized (escaped like the real Greenhouse "content" field).
    items[5]["content"] = ("&lt;p&gt;Great role&lt;/p&gt;&lt;script&gt;alert('xss')&lt;/script&gt;"
                           "&lt;img src=x onerror=alert(1)&gt;&lt;a href=\"javascript:alert(2)\"&gt;click&lt;/a&gt;")
    return {"jobs": items, "meta": {"total": len(items)}}


def build_lever(rng):
    jobs = seeded_jobs(rng, 12, COMMERCIAL_ORGS, ["Full-time", "Part-time", "Contract", "Temporary"],
                       currencies=("USD", "GBP", "EUR"))
    items = []
    for j in jobs:
        city, st, _, country, _ = j.locations[0]
        created = datetime.combine(j.posted, datetime.min.time(), tzinfo=timezone.utc) + timedelta(hours=15)
        interval = "per-hour-wage" if j.period == "hour" else "per-year-salary"
        items.append({
            "id": f"5b3c1a2e-{j.idx:04d}-4f6e-9a7b-lever{j.idx:07d}",
            "text": j.title,
            "categories": {
                "team": j.department,
                "department": j.category,
                "location": f"{city}, {st or country}",
                "allLocations": [f"{c}, {s or co}" for c, s, _, co, _ in j.locations],
                "commitment": j.employment,
                "level": j.experience,
            },
            "country": {"USA": "US", "Canada": "CA", "United Kingdom": "GB", "Germany": "DE"}[country],
            "workplaceType": j.arrangement.lower().replace("onsite", "on-site"),
            "description": describe(j),
            "descriptionPlain": f"{j.org} is hiring a {j.title}.",
            "lists": [
                {"text": "Responsibilities", "content": "".join(f"<li>{r}</li>" for r in RESPONSIBILITIES[:3])},
                {"text": "Requirements", "content": "".join(f"<li>{s} experience</li>" for s in j.skills)},
            ],
            "additional": "<p>Benefits include health insurance and learning budget.</p>",
            "salaryRange": {"min": j.salary_min, "max": j.salary_max, "currency": j.currency, "interval": interval},
            "createdAt": int(created.timestamp() * 1000),
            "updatedAt": int(created.timestamp() * 1000),
            "hostedUrl": f"https://jobs.lever.example.com/fabrikam/{j.idx:04d}",
            "applyUrl": f"https://jobs.lever.example.com/fabrikam/{j.idx:04d}/apply",
            "tags": j.skills,
            "company": j.org,
        })
    items[3]["salaryRange"] = None
    items[7]["applyUrl"] = "http://insecure.example.com/apply"  # invalid: not HTTPS
    return {"data": items, "hasNext": False}


def build_taleo(rng):
    jobs = seeded_jobs(rng, 12, FEDERAL_ORGS + COMMERCIAL_ORGS[:2], ["Full-time Regular", "Part-time", "Temporary"])
    reqs = []
    for j in jobs:
        city, st, _, _, _ = j.locations[0]
        opened = datetime.combine(j.posted, datetime.min.time()) + timedelta(hours=9)
        reqs.append({
            "contestNumber": f"TAL-{2026}{j.idx:05d}",
            "title": j.title,
            "organization": {"name": j.org, "number": f"ORG{j.idx % 4}"},
            "jobField": {"name": j.category},
            "department": j.department,
            "primaryLocation": f"US-{st}-{city}",
            "otherLocations": [f"US-{s}-{c}" for c, s, _, _, _ in j.locations[1:]],
            "jobSchedule": j.employment,
            "workplace": j.arrangement,
            "minSalary": f"{j.salary_min:,.2f}",
            "maxSalary": f"{j.salary_max:,.2f}",
            "currency": "USD",
            "salaryBasis": "Hourly" if j.period == "hour" else "Yearly",
            "openDate": opened.strftime("%Y-%m-%dT%H:%M:%S") + "-05:00",
            # Taleo style: unposting at local midnight in the requisition's time zone.
            "unpostingDate": j.closing.strftime("%Y-%m-%dT23:59:00") + "-05:00",
            "timeZone": "America/New_York",
            "description": describe(j),
            "qualifications": "<ul>" + "".join(f"<li>{s}</li>" for s in j.skills) + "</ul>",
            "clearance": j.clearance,
            "url": f"https://taleo.example.net/careersection/jobdetail.ftl?job=TAL-{2026}{j.idx:05d}",
            "status": "Posted",
        })
    reqs[2]["status"] = "Unposted"
    reqs[4]["minSalary"] = "250,000.00"  # invalid: min > max
    reqs[4]["maxSalary"] = "120,000.00"
    reqs[6]["openDate"] = "not-a-date"  # invalid date
    return {"requisitionList": {"totalCount": len(reqs), "requisition": reqs}}


def build_internal(rng):
    jobs = seeded_jobs(rng, 12, [("HRFlow Career Connect Corporate", "Human Resources"),
                                 ("HRFlow Career Connect Corporate", "Engineering"),
                                 ("HRFlow Career Connect Corporate", "Finance")],
                       ["FULLTIME", "PARTTIME", "CONTRACT"], currencies=("USD", "EUR"), hourly_ratio=0.25)
    items = []
    for j in jobs:
        city, st, _, country, zipc = j.locations[0]
        items.append({
            "id": 5000 + j.idx,
            "ref": f"HR-2026-{j.idx:04d}",
            "position": {"title": j.title, "level": j.experience, "category": j.category},
            "org": {"name": j.org, "division": j.department},
            "place": {"city": city, "region": st, "country_code": {"USA": "US", "Canada": "CA",
                      "United Kingdom": "GB", "Germany": "DE"}[country], "postal": zipc},
            "remote_policy": {"Remote": "REMOTE_FIRST", "Hybrid": "HYBRID_3_DAYS", "Onsite": "OFFICE"}[j.arrangement],
            "pay": {"amount_from": j.salary_min, "amount_to": j.salary_max,
                    "unit": "HOUR" if j.period == "hour" else "YEAR", "ccy": j.currency},
            "dates": {"opened": j.posted.strftime("%d-%m-%Y"), "closes": j.closing.strftime("%d-%m-%Y")},
            "text": {
                "summary": describe(j),
                "duties": RESPONSIBILITIES[:3],
                "must_have": [f"{s} experience" for s in j.skills],
                "nice_to_have": ["Public sector experience"],
                "education": "Bachelor's degree",
            },
            "clearance": None,
            "link": f"https://careers.hrflow.example.org/openings/HR-2026-{j.idx:04d}",
            "state": "ACTIVE",
            "modified": f"{j.posted.isoformat()}T12:00:00+00:00",
            "featured": j.featured,
        })
    items[1]["state"] = "ARCHIVED"
    del items[2]["ref"]  # invalid: missing external identifier
    return {"data": {"items": items}, "paging": {"next_cursor": None}, "sync": {"mode": "full"}}


def build_sftp(rng):
    jobs = seeded_jobs(rng, 10, COMMERCIAL_ORGS, ["Contract", "Contract-to-hire", "Temp"], hourly_ratio=0.6)
    positions = []
    for j in jobs:
        rate = (f"${j.salary_min:.0f}-${j.salary_max:.0f}/hr" if j.period == "hour"
                else f"${j.salary_min / 1000:.0f}K-${j.salary_max / 1000:.0f}K")
        positions.append({
            "reference": f"TB-{7700 + j.idx}",
            "role": j.title,
            "client": j.org,
            "sector": j.department,
            "where": [{"city": c, "state": s, "country": co} for c, s, _, co, _ in j.locations],
            "contract_type": j.employment,
            "remote": j.arrangement,
            "rate": rate,
            "summary": describe(j),
            "requirements": j.skills,
            "clearance_required": j.clearance,
            "posted": j.posted.strftime("%B %d, %Y"),
            "expires": j.closing.strftime("%B %d, %Y"),
            "apply": f"https://talentbridge.example.com/apply/TB-{7700 + j.idx}",
        })
    # Cross-provider duplicate of the first Greenhouse job (same canonical URL, different query string).
    positions[0]["apply"] = "https://boards.greenhouse.example.com/enterprisetech/jobs/4030001"
    positions[0]["client"] = "Enterprise Technology Group"
    return {
        "agency": "TalentBridge Staffing (fictional)",
        "feed_type": "full_snapshot",
        "exported": f"{REFERENCE.isoformat()}T05:00:00Z",
        "positions": positions,
    }


def build_s3(rng):
    jobs = seeded_jobs(rng, 10, COMMERCIAL_ORGS, ["permanent", "fixed-term", "contract"],
                       currencies=("USD", "GBP", "EUR", "CAD"), hourly_ratio=0.1)
    records = []
    for j in jobs:
        city, st, _, country, zipc = j.locations[0]
        word = "per hour" if j.period == "hour" else "per annum"
        records.append({
            "JobKey": f"S3-{j.idx:05d}",
            "Title": j.title,
            "Employer": j.org,
            "Division": j.department,
            "Location": {"Locality": city, "AdminArea": st, "CountryCode": {"USA": "US", "Canada": "CA",
                         "United Kingdom": "GB", "Germany": "DE"}[country], "PostCode": zipc},
            "WorkModel": j.arrangement.upper(),
            "ContractType": j.employment,
            "Pay": f"{j.currency} {j.salary_min:.0f}-{j.salary_max:.0f} {word}",
            "PostedUtc": int(datetime.combine(j.posted, datetime.min.time(), tzinfo=timezone.utc).timestamp()),
            "ExpiresUtc": int(datetime.combine(j.closing, datetime.min.time(), tzinfo=timezone.utc).timestamp()),
            "BodyHtml": describe(j),
            "Tags": ";".join(j.skills),
            "Url": f"https://jobs.fabrikam.example.org/requisitions/S3-{j.idx:05d}",
        })
    return {"ExportFormat": "hrflow-s3-v1", "GeneratedUtc": int(datetime(2026, 12, 1, tzinfo=timezone.utc).timestamp()),
            "Records": records}


def build_csv(rng):
    jobs = seeded_jobs(rng, 10, FEDERAL_ORGS, ["FT", "PT", "TEMP"], hourly_ratio=0.3)
    out = io.StringIO()
    writer = csv.writer(out, lineterminator="\n")
    writer.writerow(["JOB_NO", "JOB_TITLE", "ORG", "DEPT", "CITY", "STATE", "ZIP", "TYPE", "WORK_MODE",
                     "SAL_LOW", "SAL_HIGH", "SAL_UNIT", "POSTED", "CLOSES", "URL", "SKILLS", "STATUS", "DESCRIPTION"])
    for j in jobs:
        city, st, _, _, zipc = j.locations[0]
        writer.writerow([
            f"LEG-{600 + j.idx}", j.title, j.org, j.department, city, st, zipc, j.employment, j.arrangement,
            f"{j.salary_min:.2f}", f"{j.salary_max:.2f}", "H" if j.period == "hour" else "A",
            j.posted.strftime("%m/%d/%Y"), j.closing.strftime("%m/%d/%Y"),
            f"https://legacy-hr.example.net/postings/LEG-{600 + j.idx}", "|".join(j.skills),
            "A" if j.idx != 3 else "C", f"{j.title} supporting {j.org}. Fictional posting.",
        ])
    return out.getvalue()


def build_sharepoint(rng):
    jobs = seeded_jobs(rng, 10, FEDERAL_ORGS, ["Full-time", "Part-time"])
    values = []
    for j in jobs:
        city, st, _, _, _ = j.locations[0]
        values.append({
            "@odata.etag": f"\"{j.idx + 1:08x}-0000-0000-0000-sharepoint00,{j.idx + 3}\"",
            "id": str(j.idx + 1),
            "createdDateTime": f"{j.posted.isoformat()}T14:00:00Z",
            "lastModifiedDateTime": f"{j.posted.isoformat()}T16:30:00Z",
            "webUrl": f"https://contoso.sharepoint.example.com/sites/hr/Lists/Openings/{j.idx + 1}_.000",
            "fields": {
                "Title": j.title,
                "JobCode": f"SP-{j.idx + 100}",
                "Agency": j.org,
                "Department": j.department,
                "Category": j.category,
                "Location": f"{city}, {st}",
                "EmploymentType": j.employment,
                "Remote": j.arrangement == "Remote",
                "Hybrid": j.arrangement == "Hybrid",
                "SalaryMin": j.salary_min,
                "SalaryMax": j.salary_max,
                "SalaryPeriod": "Hourly" if j.period == "hour" else "Annual",
                "Currency": "USD",
                "PostingDate": f"{j.posted.isoformat()}T05:00:00Z",
                "ExpiryDate": f"{j.closing.isoformat()}T05:00:00Z",
                "Clearance": j.clearance,
                "Skills": "; ".join(j.skills),
                "Body": describe(j),
                "ApplyLink": {"Url": f"https://apply.contoso.example.com/openings/SP-{j.idx + 100}",
                              "Description": "Apply on the agency site"},
                "Status": "Open",
            },
        })
    values[4]["fields"]["Status"] = "Cancelled"
    return {"@odata.context": "https://graph.microsoft.example.com/v1.0/$metadata#sites('hr')/lists('openings')/items",
            "value": values}


def build_invalid():
    """Records that must be rejected or quarantined (USAJOBS fixture shape)."""
    base = {
        "title": "Invalid Record", "agency": "Federal Cyber Defense Agency", "department": "Cybersecurity",
        "description": "<p>Invalid</p>", "location": {"city": "Washington", "state": "DC", "country": "USA"},
        "salary": {"minimum": 100000, "maximum": 120000, "currency": "USD", "period": "year"},
        "employment_type": "Full Time", "posted_date": "2026-11-20", "closing_date": "2027-01-31",
        "status": "open",
    }
    cases = [
        ("missing job id", {"job_id": None}),
        ("javascript url", {"job_id": "BAD-1", "apply_url": "javascript:alert(1)"}),
        ("internal network url", {"job_id": "BAD-2", "apply_url": "https://169.254.169.254/latest/meta-data"}),
        ("negative salary", {"job_id": "BAD-3", "apply_url": "https://usajobs.example.com/job/BAD-3",
                             "salary": {"minimum": -5, "maximum": 10, "currency": "USD", "period": "year"}}),
        ("unknown currency", {"job_id": "BAD-4", "apply_url": "https://usajobs.example.com/job/BAD-4",
                              "salary": {"minimum": 5, "maximum": 10, "currency": "XYZ", "period": "year"}}),
        ("invalid date", {"job_id": "BAD-5", "apply_url": "https://usajobs.example.com/job/BAD-5",
                          "closing_date": "2026-02-30"}),
        ("overlong title", {"job_id": "BAD-6", "apply_url": "https://usajobs.example.com/job/BAD-6",
                            "title": "A" * 400}),
        ("missing title", {"job_id": "BAD-7", "apply_url": "https://usajobs.example.com/job/BAD-7", "title": ""}),
    ]
    jobs = []
    for label, override in cases:
        rec = dict(base)
        rec.update(override)
        rec["_test_case"] = label
        jobs.append(rec)
    return {"source": "usajobs", "generated_at": "2026-12-01T08:00:00Z", "total_jobs": len(jobs), "jobs": jobs}


def build_usajobs_v2(doc):
    """Second snapshot: updates, closures and removals used for reconciliation tests."""
    jobs = [dict(j) for j in doc["jobs"][:-1]]  # drop the in-feed duplicate
    jobs[0] = dict(jobs[0], title="Lead Drupal Developer", updated_at="2026-12-02T09:00:00Z")
    jobs[1] = dict(jobs[1], salary={"minimum": 150000, "maximum": 199000, "currency": "USD", "period": "year"},
                   updated_at="2026-12-02T09:00:00Z")
    jobs[6] = dict(jobs[6], status="closed", updated_at="2026-12-02T09:00:00Z")
    removed = jobs[-2:]
    jobs = jobs[:-2]
    return {
        "source": "usajobs", "generated_at": "2026-12-02T08:00:00Z", "total_jobs": len(jobs), "jobs": jobs,
        "_removed_job_ids": [r["job_id"] for r in removed],
    }


def build_duplicates(usajobs):
    """Feed containing the same job several times with cosmetic differences."""
    first = usajobs["jobs"][0]
    variants = [dict(first), dict(first, title=first["title"] + " "), dict(first, employment_type="FULL_TIME")]
    return {"source": "usajobs", "generated_at": "2026-12-01T08:00:00Z", "total_jobs": 3, "jobs": variants}


def count_records(doc) -> int:
    if isinstance(doc, str):
        return len(doc.splitlines()) - 1
    if isinstance(doc.get("data"), dict):
        return len(doc["data"]["items"])
    for key in ("jobs", "jobPostings", "data", "positions", "Records", "value"):
        if isinstance(doc.get(key), list):
            return len(doc[key])
    return len(doc["requisitionList"]["requisition"])


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    parser.add_argument("--check", action="store_true", help="fail if generated output differs from disk")
    args = parser.parse_args()

    outputs: dict[str, str] = {}

    def put(name: str, doc) -> None:
        outputs[name] = doc if isinstance(doc, str) else json.dumps(doc, indent=2, ensure_ascii=False) + "\n"

    builders = {
        "usajobs.json": build_usajobs, "workday.json": build_workday, "greenhouse.json": build_greenhouse,
        "lever.json": build_lever, "taleo.json": build_taleo, "internal.json": build_internal,
        "sftp/talentbridge-jobs.json": build_sftp, "s3/fabrikam-export.json": build_s3,
        "legacy-jobs.csv": build_csv, "sharepoint.json": build_sharepoint,
    }
    docs = {}
    for i, (name, fn) in enumerate(builders.items()):
        docs[name] = fn(random.Random(1000 + i))
        put(name, docs[name])
    put("invalid-jobs.json", build_invalid())
    put("duplicate-jobs.json", build_duplicates(docs["usajobs.json"]))
    put("updates/usajobs-v2.json", build_usajobs_v2(docs["usajobs.json"]))

    stale = []
    for name, content in outputs.items():
        path = DATA / name
        if args.check:
            if not path.exists() or path.read_text(encoding="utf-8") != content:
                stale.append(name)
            continue
        path.parent.mkdir(parents=True, exist_ok=True)
        path.write_text(content, encoding="utf-8")
    if stale:
        print("Out-of-date fixtures: " + ", ".join(stale), file=sys.stderr)
        return 1
    total = 0
    for name, doc in docs.items():
        n = count_records(doc)
        total += n
        print(f"{name:32} {n:4d} records")
    print(f"{'total':32} {total:4d} records")
    return 0


if __name__ == "__main__":
    sys.exit(main())
