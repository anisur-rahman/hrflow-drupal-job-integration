"""Contract tests for the mock recruitment API."""
import importlib
import json
import sys
from pathlib import Path

import pytest
from fastapi.testclient import TestClient

sys.path.insert(0, str(Path(__file__).resolve().parent.parent))


@pytest.fixture()
def client(monkeypatch):
    monkeypatch.setenv("MOCK_RATE_LIMIT_PER_MINUTE", "5")
    import app as app_module
    module = importlib.reload(app_module)
    return TestClient(module.app)


API = {"X-API-Key": "dev-mock-api-key"}


def token(client):
    resp = client.post("/oauth/token", data={"grant_type": "client_credentials", "client_id": "hrflow-dev",
                                             "client_secret": "dev-client-secret"})
    assert resp.status_code == 200
    return {"Authorization": "Bearer " + resp.json()["access_token"]}


def test_health(client):
    assert client.get("/health").json()["status"] == "ok"


def test_api_key_required(client):
    assert client.get("/api/jobs/usajobs").status_code == 401
    assert client.get("/api/jobs/usajobs", headers={"X-API-Key": "wrong"}).status_code == 401
    assert client.get("/api/jobs/usajobs", headers={"X-API-Key": "forbidden-key"}).status_code == 403
    assert client.get("/api/jobs/usajobs", headers=API).status_code == 200


def test_oauth_flow(client):
    assert client.get("/api/jobs/workday").status_code == 401
    bad = client.post("/oauth/token", data={"grant_type": "client_credentials", "client_id": "hrflow-dev",
                                            "client_secret": "nope"})
    assert bad.status_code == 401
    resp = client.get("/api/jobs/workday?limit=5", headers=token(client))
    assert resp.status_code == 200
    body = resp.json()
    assert len(body["jobPostings"]) == 5 and body["total"] == 14


def test_basic_auth(client):
    assert client.get("/api/jobs/taleo").status_code == 401
    assert client.get("/api/jobs/taleo", auth=("hrflow", "dev-basic-password")).status_code == 200


def test_page_pagination(client):
    first = client.get("/api/jobs/usajobs?per_page=10", headers=API).json()
    second = client.get("/api/jobs/usajobs?per_page=10&page=2", headers=API).json()
    assert first["total_pages"] == 2 and len(first["jobs"]) == 10 and len(second["jobs"]) == 7


def test_cursor_and_odata_pagination(client):
    h = token(client)
    page = client.get("/api/jobs/internal?limit=5", headers=h).json()
    assert page["paging"]["next_cursor"]
    nxt = client.get(f"/api/jobs/internal?limit=5&cursor={page['paging']['next_cursor']}", headers=h).json()
    assert nxt["data"]["items"][0]["id"] != page["data"]["items"][0]["id"]
    sp = client.get("/api/jobs/sharepoint", headers=h).json()
    assert "@odata.nextLink" in sp and len(sp["value"]) == 5


def test_incremental_filter(client):
    all_jobs = client.get("/api/jobs/usajobs?per_page=100", headers=API).json()["jobs"]
    since = sorted(j["updated_at"] for j in all_jobs)[len(all_jobs) // 2]
    inc = client.get(f"/api/jobs/usajobs?per_page=100&updated_since={since}", headers=API).json()
    assert inc["snapshot"] == "incremental"
    assert 0 < len(inc["jobs"]) < len(all_jobs)


def test_etag_conditional(client):
    resp = client.get("/api/jobs/greenhouse")
    etag = resp.headers["etag"]
    assert resp.headers["last-modified"]
    assert client.get("/api/jobs/greenhouse", headers={"If-None-Match": etag}).status_code == 304


def test_rate_limit(client):
    codes = [client.get("/api/jobs/lever").status_code for _ in range(7)]
    assert codes.count(429) == 2
    assert client.get("/api/jobs/lever").headers["retry-after"]


@pytest.mark.parametrize("scenario,status", [("outage", 503), ("error", 500), ("rate_limit", 429)])
def test_failure_scenarios(client, scenario, status):
    assert client.get(f"/api/jobs/greenhouse?scenario={scenario}").status_code == status


def test_invalid_json_and_empty(client):
    resp = client.get("/api/jobs/greenhouse?scenario=invalid_json")
    with pytest.raises(json.JSONDecodeError):
        json.loads(resp.content)
    assert client.get("/api/jobs/greenhouse?scenario=empty").json()["jobs"] == []


def test_admin_scenarios(client):
    assert client.post("/admin/scenarios/lever?scenario=outage").status_code == 401
    ok = client.post("/admin/scenarios/lever?scenario=outage", headers={"X-Admin-Key": "dev-admin-key"})
    assert ok.status_code == 200
    assert client.get("/api/jobs/lever").status_code == 503
    client.post("/admin/reset", headers={"X-Admin-Key": "dev-admin-key"})
    assert client.get("/api/jobs/lever").status_code == 200


def test_v2_snapshot(client):
    v2 = client.get("/api/jobs/usajobs?scenario=v2&per_page=100", headers=API).json()
    assert v2["jobs"][0]["title"] == "Lead Drupal Developer"
    assert "_removed_job_ids" not in v2


def test_single_job_and_files(client):
    assert client.get("/api/jobs/usajobs/USA-10001", headers=API).json()["job_id"] == "USA-10001"
    assert client.get("/api/jobs/usajobs/NOPE", headers=API).status_code == 404
    assert client.get("/s3/hrflow-feeds/fabrikam-export.json").json()["Records"]
    assert client.get("/s3/hrflow-feeds/../usajobs.json").status_code == 404
    assert client.get("/s3/other/fabrikam-export.json").status_code == 404
    assert client.get("/files/legacy-jobs.csv").text.startswith("JOB_NO")
    assert client.get("/files/legacy-jobs.json").json()["count"] == 10
