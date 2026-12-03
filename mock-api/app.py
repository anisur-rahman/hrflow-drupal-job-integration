"""HRFlow mock recruitment API.

Simulates ten fictional third-party recruitment systems for local development
and automated tests. Nothing here reflects a real provider's API contract; the
endpoint shapes only mirror the committed fixtures in ../data.

Features: per-provider pagination styles, filtering, incremental sync
(updated_since), API-key / OAuth client-credentials / HTTP Basic auth
simulation, 401/403/429/500/503 responses, configurable delays, invalid JSON,
outages, ETag + Last-Modified conditional requests and Swagger docs (/docs).
"""
from __future__ import annotations

import asyncio
import base64
import csv
import hashlib
import io
import json
import os
import secrets
import threading
import time
from collections import defaultdict, deque
from dataclasses import dataclass
from datetime import datetime, timezone
from email.utils import format_datetime, parsedate_to_datetime
from pathlib import Path
from typing import Any, Callable

from fastapi import Depends, FastAPI, Form, Header, HTTPException, Query, Request, Response
from fastapi.responses import JSONResponse, PlainTextResponse

DATA_DIR = Path(os.environ.get("MOCK_DATA_DIR", Path(__file__).resolve().parent.parent / "data"))
API_KEYS = {k for k in os.environ.get("MOCK_API_KEYS", "dev-mock-api-key").split(",") if k}
FORBIDDEN_KEYS = {k for k in os.environ.get("MOCK_FORBIDDEN_KEYS", "forbidden-key").split(",") if k}
OAUTH_CLIENTS = dict(
    pair.split(":", 1) for pair in os.environ.get("MOCK_OAUTH_CLIENTS", "hrflow-dev:dev-client-secret").split(",") if ":" in pair
)
BASIC_USERS = dict(
    pair.split(":", 1) for pair in os.environ.get("MOCK_BASIC_USERS", "hrflow:dev-basic-password").split(",") if ":" in pair
)
ADMIN_KEY = os.environ.get("MOCK_ADMIN_KEY", "dev-admin-key")
RATE_LIMIT = int(os.environ.get("MOCK_RATE_LIMIT_PER_MINUTE", "300"))
TOKEN_TTL = int(os.environ.get("MOCK_TOKEN_TTL", "3600"))
DEFAULT_DELAY_MS = int(os.environ.get("MOCK_DELAY_MS", "0"))
ALLOW_QUERY_SCENARIOS = os.environ.get("MOCK_ALLOW_QUERY_SCENARIOS", "1") == "1"
SCENARIOS = {"normal", "outage", "error", "rate_limit", "invalid_json", "slow", "empty", "partial", "v2",
             "unauthorized", "forbidden"}

app = FastAPI(
    title="HRFlow Recruitment Mock API",
    version="2.0.0",
    description=(
        "Simulated third-party recruitment systems for HRFlow Career Connect. All data is fictional. "
        "Use `X-API-Key: dev-mock-api-key` for API-key providers or POST /oauth/token with the "
        "development client credentials for OAuth providers."
    ),
)


# ---------------------------------------------------------------------------
# Provider registry
# ---------------------------------------------------------------------------

def _records_path(doc: Any, path: tuple[str, ...]) -> list:
    cur = doc
    for key in path:
        cur = cur[key]
    return cur


@dataclass(frozen=True)
class Provider:
    name: str
    fixture: str
    records: tuple[str, ...]
    auth: str  # none | api_key | oauth | basic
    pagination: str  # page | offset | skip | start | cursor | odata
    id_of: Callable[[dict], Any]
    updated_of: Callable[[dict], str | None]


def _lever_updated(r: dict) -> str | None:
    if "updatedAt" not in r:
        return None
    return datetime.fromtimestamp(r["updatedAt"] / 1000, tz=timezone.utc).isoformat()


PROVIDERS: dict[str, Provider] = {
    p.name: p for p in [
        Provider("usajobs", "usajobs.json", ("jobs",), "api_key", "page", lambda r: r.get("job_id"),
                 lambda r: r.get("updated_at")),
        Provider("workday", "workday.json", ("jobPostings",), "oauth", "offset", lambda r: r.get("requisitionId"),
                 lambda r: r.get("lastUpdated")),
        Provider("greenhouse", "greenhouse.json", ("jobs",), "none", "page", lambda r: r.get("id"),
                 lambda r: r.get("updated_at")),
        Provider("lever", "lever.json", ("data",), "none", "skip", lambda r: r.get("id"), _lever_updated),
        Provider("taleo", "taleo.json", ("requisitionList", "requisition"), "basic", "start",
                 lambda r: r.get("contestNumber"), lambda r: r.get("openDate")),
        Provider("internal", "internal.json", ("data", "items"), "oauth", "cursor", lambda r: r.get("ref") or r.get("id"),
                 lambda r: r.get("modified")),
        Provider("sharepoint", "sharepoint.json", ("value",), "oauth", "odata", lambda r: r.get("id"),
                 lambda r: r.get("lastModifiedDateTime")),
    ]
}


class State:
    """Mutable in-memory server state (scenarios, tokens, rate-limit windows)."""

    def __init__(self) -> None:
        self.lock = threading.Lock()
        self.scenarios: dict[str, str] = {}
        self.delays: dict[str, int] = {}
        self.tokens: dict[str, float] = {}
        self.hits: dict[str, deque] = defaultdict(deque)
        self.requests: dict[str, int] = defaultdict(int)

    def reset(self) -> None:
        with self.lock:
            self.scenarios.clear()
            self.delays.clear()
            self.tokens.clear()
            self.hits.clear()
            self.requests.clear()


STATE = State()


def load_document(provider: Provider, scenario: str) -> tuple[Any, Path]:
    path = DATA_DIR / provider.fixture
    if scenario == "v2":
        candidate = DATA_DIR / "updates" / f"{provider.name}-v2.json"
        if candidate.exists():
            path = candidate
    return json.loads(path.read_text(encoding="utf-8")), path


def parse_iso(value: str | None) -> datetime | None:
    if not value:
        return None
    try:
        parsed = datetime.fromisoformat(value.replace("Z", "+00:00"))
    except ValueError:
        return None
    return parsed if parsed.tzinfo else parsed.replace(tzinfo=timezone.utc)


# ---------------------------------------------------------------------------
# Authentication & throttling
# ---------------------------------------------------------------------------

def client_identity(request: Request) -> str:
    return (request.headers.get("x-api-key") or request.headers.get("authorization")
            or (request.client.host if request.client else "anonymous"))


def authenticate(provider: Provider, request: Request) -> None:
    if provider.auth == "none":
        return
    if provider.auth == "api_key":
        key = request.headers.get("x-api-key")
        if not key:
            raise HTTPException(401, "Missing X-API-Key header", headers={"WWW-Authenticate": "ApiKey"})
        if key in FORBIDDEN_KEYS:
            raise HTTPException(403, "API key is not authorized for this feed")
        if key not in API_KEYS:
            raise HTTPException(401, "Invalid API key", headers={"WWW-Authenticate": "ApiKey"})
        return
    header = request.headers.get("authorization", "")
    if provider.auth == "basic":
        if not header.lower().startswith("basic "):
            raise HTTPException(401, "Basic authentication required", headers={"WWW-Authenticate": "Basic"})
        try:
            user, _, password = base64.b64decode(header[6:]).decode().partition(":")
        except Exception as exc:  # noqa: BLE001 - malformed header
            raise HTTPException(401, "Malformed credentials") from exc
        if BASIC_USERS.get(user) is None or not secrets.compare_digest(BASIC_USERS[user], password):
            raise HTTPException(401, "Invalid credentials", headers={"WWW-Authenticate": "Basic"})
        return
    if not header.lower().startswith("bearer "):
        raise HTTPException(401, "Bearer token required", headers={"WWW-Authenticate": "Bearer"})
    expires = STATE.tokens.get(header[7:])
    if expires is None or expires < time.time():
        raise HTTPException(401, "Invalid or expired token",
                            headers={"WWW-Authenticate": 'Bearer error="invalid_token"'})


def throttle(request: Request, bucket: str) -> None:
    identity = f"{bucket}:{client_identity(request)}"
    now = time.time()
    with STATE.lock:
        window = STATE.hits[identity]
        while window and window[0] < now - 60:
            window.popleft()
        if len(window) >= RATE_LIMIT:
            retry = max(1, int(60 - (now - window[0])))
            raise HTTPException(429, "Rate limit exceeded", headers={"Retry-After": str(retry)})
        window.append(now)


async def apply_scenario(provider: str, request: Request, page_index: int) -> str:
    scenario = STATE.scenarios.get(provider, STATE.scenarios.get("*", "normal"))
    if ALLOW_QUERY_SCENARIOS and request.query_params.get("scenario") in SCENARIOS:
        scenario = request.query_params["scenario"]
    delay = int(request.query_params.get("delay_ms", 0)) if ALLOW_QUERY_SCENARIOS else 0
    delay = delay or STATE.delays.get(provider, DEFAULT_DELAY_MS)
    if scenario == "slow":
        delay = max(delay, 3000)
    if delay:
        await asyncio.sleep(min(delay, 30000) / 1000)
    if scenario == "outage":
        raise HTTPException(503, "Provider temporarily unavailable", headers={"Retry-After": "30"})
    if scenario == "error":
        raise HTTPException(500, "Internal provider error")
    if scenario == "rate_limit":
        raise HTTPException(429, "Rate limit exceeded", headers={"Retry-After": "5"})
    if scenario == "unauthorized":
        raise HTTPException(401, "Credentials revoked")
    if scenario == "forbidden":
        raise HTTPException(403, "Access to this feed has been withdrawn")
    if scenario == "partial" and page_index > 0:
        raise HTTPException(500, "Failure while reading page")
    return scenario


# ---------------------------------------------------------------------------
# Conditional responses
# ---------------------------------------------------------------------------

def conditional_json(request: Request, payload: Any, last_modified: datetime, extra_headers: dict | None = None,
                     invalid: bool = False) -> Response:
    body = json.dumps(payload, ensure_ascii=False, separators=(",", ":")).encode()
    if invalid:
        body = body[: max(1, len(body) // 2)]  # truncated, syntactically invalid JSON
    etag = '"' + hashlib.sha256(body).hexdigest()[:32] + '"'
    lm = format_datetime(last_modified.astimezone(timezone.utc).replace(microsecond=0), usegmt=True)
    headers = {"ETag": etag, "Last-Modified": lm, "Cache-Control": "no-cache", **(extra_headers or {})}
    inm = request.headers.get("if-none-match")
    if inm and etag in [t.strip() for t in inm.split(",")]:
        return Response(status_code=304, headers=headers)
    ims = request.headers.get("if-modified-since")
    if ims and not inm:
        try:
            if parsedate_to_datetime(ims) >= last_modified.replace(microsecond=0):
                return Response(status_code=304, headers=headers)
        except (TypeError, ValueError):
            pass
    return Response(content=body, media_type="application/json", headers=headers)


def file_mtime(path: Path) -> datetime:
    return datetime.fromtimestamp(path.stat().st_mtime, tz=timezone.utc)


# ---------------------------------------------------------------------------
# Envelopes (each provider paginates differently)
# ---------------------------------------------------------------------------

def build_page(provider: Provider, doc: Any, records: list, request: Request) -> tuple[Any, dict]:
    qp = request.query_params
    total = len(records)
    headers: dict[str, str] = {"X-Total-Count": str(total)}
    base = str(request.url).split("?")[0]

    if provider.pagination == "page":
        per_page = min(int(qp.get("per_page", 25)), 500)
        page = max(int(qp.get("page", 1)), 1)
        chunk = records[(page - 1) * per_page: page * per_page]
        pages = max(1, -(-total // per_page))
        if provider.name == "greenhouse":
            out = {"jobs": chunk, "meta": {"total": total, "page": page, "per_page": per_page}}
            if page < pages:
                headers["Link"] = f'<{base}?page={page + 1}&per_page={per_page}>; rel="next"'
        else:
            out = {k: v for k, v in doc.items() if k not in ("jobs", "_removed_job_ids")}
            out.update({"total_jobs": total, "page": page, "per_page": per_page, "total_pages": pages,
                        "snapshot": "incremental" if qp.get("updated_since") else "full", "jobs": chunk})
        return out, headers
    if provider.pagination == "offset":
        limit = min(int(qp.get("limit", 20)), 500)
        offset = max(int(qp.get("offset", 0)), 0)
        out = {k: v for k, v in doc.items() if k != "jobPostings"}
        out.update({"total": total, "offset": offset, "limit": limit, "jobPostings": records[offset:offset + limit]})
        return out, headers
    if provider.pagination == "skip":
        limit = min(int(qp.get("limit", 100)), 500)
        skip = max(int(qp.get("skip", 0)), 0)
        has_next = skip + limit < total
        return {"data": records[skip:skip + limit], "hasNext": has_next,
                "next": str(skip + limit) if has_next else None}, headers
    if provider.pagination == "start":
        size = min(int(qp.get("pageSize", 25)), 500)
        start = max(int(qp.get("start", 1)), 1)
        return {"requisitionList": {"totalCount": total, "start": start, "pageSize": size,
                                    "requisition": records[start - 1:start - 1 + size]}}, headers
    if provider.pagination == "cursor":
        limit = min(int(qp.get("limit", 25)), 500)
        cursor = qp.get("cursor")
        try:
            offset = int(base64.urlsafe_b64decode(cursor.encode()).decode()) if cursor else 0
        except ValueError as exc:
            raise HTTPException(400, "Invalid cursor") from exc
        nxt = offset + limit
        next_cursor = base64.urlsafe_b64encode(str(nxt).encode()).decode() if nxt < total else None
        mode = "incremental" if qp.get("updated_since") else "full"
        return {"data": {"items": records[offset:nxt]}, "paging": {"next_cursor": next_cursor, "total": total},
                "sync": {"mode": mode, "since": qp.get("updated_since")}}, headers
    # Microsoft Graph style OData paging.
    top = min(int(qp.get("$top", 5)), 999)
    skiptoken = int(qp.get("$skiptoken", 0))
    out = {"@odata.context": doc.get("@odata.context"), "value": records[skiptoken:skiptoken + top]}
    if skiptoken + top < total:
        out["@odata.nextLink"] = f"{base}?$top={top}&$skiptoken={skiptoken + top}"
    return out, headers


# ---------------------------------------------------------------------------
# Routes
# ---------------------------------------------------------------------------

@app.get("/health", tags=["system"])
def health() -> dict:
    return {"status": "ok", "providers": sorted(PROVIDERS) + ["legacy_csv", "s3"],
            "time": datetime.now(timezone.utc).isoformat()}


@app.post("/oauth/token", tags=["auth"])
def oauth_token(grant_type: str = Form(...), client_id: str = Form(...), client_secret: str = Form(...),
                scope: str | None = Form(None)) -> dict:
    """OAuth 2.0 client-credentials token endpoint (simulated)."""
    if grant_type != "client_credentials":
        raise HTTPException(400, "unsupported_grant_type")
    if OAUTH_CLIENTS.get(client_id) is None or not secrets.compare_digest(OAUTH_CLIENTS[client_id], client_secret):
        raise HTTPException(401, "invalid_client")
    token = secrets.token_urlsafe(32)
    STATE.tokens[token] = time.time() + TOKEN_TTL
    return {"access_token": token, "token_type": "Bearer", "expires_in": TOKEN_TTL, "scope": scope or "jobs.read"}


def require_admin(x_admin_key: str | None = Header(None)) -> None:
    if not x_admin_key or not secrets.compare_digest(x_admin_key, ADMIN_KEY):
        raise HTTPException(401, "Admin key required")


@app.get("/admin/scenarios", tags=["admin"], dependencies=[Depends(require_admin)])
def list_scenarios() -> dict:
    return {"scenarios": STATE.scenarios, "delays": STATE.delays, "available": sorted(SCENARIOS),
            "requests": dict(STATE.requests)}


@app.post("/admin/scenarios/{provider}", tags=["admin"], dependencies=[Depends(require_admin)])
def set_scenario(provider: str, scenario: str = Query(...), delay_ms: int = Query(0, ge=0, le=30000)) -> dict:
    """Set a failure scenario for a provider, or `*` for every provider."""
    if provider != "*" and provider not in PROVIDERS and provider not in ("s3", "legacy_csv"):
        raise HTTPException(404, "Unknown provider")
    if scenario not in SCENARIOS:
        raise HTTPException(422, f"Unknown scenario; choose one of {sorted(SCENARIOS)}")
    STATE.scenarios[provider] = scenario
    STATE.delays[provider] = delay_ms
    return {"provider": provider, "scenario": scenario, "delay_ms": delay_ms}


@app.post("/admin/reset", tags=["admin"], dependencies=[Depends(require_admin)])
def reset() -> dict:
    STATE.reset()
    return {"status": "reset"}


def filtered_records(provider: Provider, records: list, request: Request) -> list:
    qp = request.query_params
    since = parse_iso(qp.get("updated_since"))
    keyword = (qp.get("q") or "").lower()
    out = []
    for rec in records:
        if since:
            updated = parse_iso(provider.updated_of(rec))
            if updated is None or updated <= since:
                continue
        if keyword and keyword not in json.dumps(rec).lower():
            continue
        out.append(rec)
    return out


def page_index(request: Request) -> int:
    qp = request.query_params
    for key, first in (("page", "1"), ("offset", "0"), ("skip", "0"), ("start", "1"), ("cursor", ""),
                       ("$skiptoken", "0")):
        if key in qp and qp[key] != first:
            return 1
    return 0


@app.get("/api/jobs/{provider}", tags=["jobs"])
async def list_jobs(provider: str, request: Request,
                    updated_since: str | None = Query(None, description="ISO-8601 timestamp for incremental sync"),
                    q: str | None = Query(None, description="Case-insensitive keyword filter")) -> Response:
    """List jobs for a provider using that provider's native envelope and pagination style."""
    prov = PROVIDERS.get(provider)
    if prov is None:
        raise HTTPException(404, "Unknown provider")
    STATE.requests[provider] += 1
    authenticate(prov, request)
    throttle(request, provider)
    scenario = await apply_scenario(provider, request, page_index(request))
    doc, path = load_document(prov, scenario)
    records = [] if scenario == "empty" else filtered_records(prov, _records_path(doc, prov.records), request)
    payload, headers = build_page(prov, doc, records, request)
    return conditional_json(request, payload, file_mtime(path), headers, invalid=scenario == "invalid_json")


@app.get("/api/jobs/{provider}/{job_id}", tags=["jobs"])
async def get_job(provider: str, job_id: str, request: Request) -> Response:
    prov = PROVIDERS.get(provider)
    if prov is None:
        raise HTTPException(404, "Unknown provider")
    authenticate(prov, request)
    throttle(request, provider)
    scenario = await apply_scenario(provider, request, 0)
    doc, path = load_document(prov, scenario)
    for rec in _records_path(doc, prov.records):
        if str(prov.id_of(rec)) == job_id:
            return conditional_json(request, rec, file_mtime(path))
    raise HTTPException(404, "Job not found")


def _safe_data_file(relative: str) -> Path:
    target = (DATA_DIR / relative).resolve()
    if DATA_DIR.resolve() not in target.parents or not target.is_file():
        raise HTTPException(404, "Object not found")
    return target


@app.api_route("/s3/{bucket}/{key:path}", methods=["GET", "HEAD"], tags=["files"])
async def s3_object(bucket: str, key: str, request: Request) -> Response:
    """Path-style S3 GetObject/HeadObject emulation. Signatures are not verified (local only)."""
    if bucket != "hrflow-feeds":
        return PlainTextResponse("<Error><Code>NoSuchBucket</Code></Error>", status_code=404,
                                 media_type="application/xml")
    await apply_scenario("s3", request, 0)
    throttle(request, "s3")
    path = _safe_data_file(f"s3/{key}")
    body = path.read_bytes()
    etag = '"' + hashlib.md5(body, usedforsecurity=False).hexdigest() + '"'
    headers = {"ETag": etag, "Last-Modified": format_datetime(file_mtime(path).replace(microsecond=0), usegmt=True),
               "Content-Length": str(len(body))}
    if request.headers.get("if-none-match") == etag:
        return Response(status_code=304, headers=headers)
    if request.method == "HEAD":
        return Response(status_code=200, headers=headers, media_type="application/json")
    return Response(content=body, media_type="application/json", headers=headers)


@app.get("/files/legacy-jobs.csv", tags=["files"])
async def legacy_csv(request: Request) -> Response:
    """Legacy recruitment system nightly CSV export."""
    await apply_scenario("legacy_csv", request, 0)
    throttle(request, "legacy_csv")
    body = _safe_data_file("legacy-jobs.csv").read_bytes()
    etag = '"' + hashlib.sha256(body).hexdigest()[:32] + '"'
    if request.headers.get("if-none-match") == etag:
        return Response(status_code=304, headers={"ETag": etag})
    return Response(content=body, media_type="text/csv", headers={"ETag": etag})


@app.get("/files/legacy-jobs.json", tags=["files"])
async def legacy_csv_as_json(request: Request) -> JSONResponse:
    """CSV-to-JSON transformation of the legacy export (one object per row)."""
    await apply_scenario("legacy_csv", request, 0)
    rows = list(csv.DictReader(io.StringIO(_safe_data_file("legacy-jobs.csv").read_text(encoding="utf-8"))))
    return JSONResponse({"rows": rows, "count": len(rows)})


@app.api_route("/hrflow-feeds/{key:path}", methods=["GET", "HEAD"], tags=["files"], include_in_schema=False)
async def s3_path_style(key: str, request: Request) -> Response:
    """Path-style alias used by AWS SDK clients configured with endpoint=http://mockapi:8000."""
    return await s3_object("hrflow-feeds", key, request)
