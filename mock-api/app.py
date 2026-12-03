from fastapi import FastAPI, HTTPException
from pathlib import Path
import json
app = FastAPI(title="HRFlow mock recruitment API")
@app.get("/api/jobs/{source}")
def jobs(source: str):
    if source not in {"usajobs", "workday", "greenhouse"}:
        raise HTTPException(404)
    return json.loads((Path(__file__).resolve().parents[1]/"data"/f"{source}.json").read_text())
