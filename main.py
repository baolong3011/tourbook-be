import os, secrets
from contextlib import asynccontextmanager
from fastapi import FastAPI, Request
from fastapi.responses import JSONResponse
from loguru import logger
from routers.recommend import router, recommend
from db import get_engine
from sqlalchemy import text

logger.remove()
token = os.environ["RECOMMENDER_TOKEN"]
if len(token)<32 or not os.environ["DB_HOST"].endswith(".tidbcloud.com"):
    raise RuntimeError("Invalid service configuration")

@asynccontextmanager
async def lifespan(app):
    if not os.getenv("DB_USER") or not os.getenv("DB_PASSWORD"):
        raise RuntimeError("Set DB_USER and DB_PASSWORD in Render")
    stage="connect"
    try:
        if not os.getenv("DB_USER").strip().count("."):
            raise RuntimeError("UsernamePrefixMissing")
        with get_engine().connect() as conn:
            stage="read"
            uid=conn.scalar(text("SELECT user_id FROM user_interactions GROUP BY user_id ORDER BY COUNT(*) DESC LIMIT 1"))
        for method in ("cbf","cf","hybrid","semantic","hybrid_semantic"):
            stage=method
            result=recommend(uid,5,method,"switch",None)
            if not result.get("success") or len(result["data"])!=5:
                raise ValueError(method)
            print("Verified",method,len(result["data"]))
    except Exception as exc:
        args=getattr(exc,"orig",exc).args
        code=args[0] if args and isinstance(args[0],int) else 0
        tags=[t for t in ("access denied","ip address","allowlist","blocked","not allowed","cluster","not found","prefix","username","password","tls","ssl","disabled","connection","quota","invalid","unsupported","database","permission","proxy","limit","expired","user","authentication","denied","secure","timeout","branch","not exist","endpoint","unavailable","network","refused","tenant","whitelist","certificate") if t in str(exc).lower()]
        raise RuntimeError(f"Startup {stage} {type(exc).__name__} code {code} {tags}") from None
    yield
    get_engine().dispose()

app=FastAPI(lifespan=lifespan,docs_url=None,redoc_url=None,openapi_url=None)

@app.middleware("http")
async def protect(req:Request, call_next):
    if req.url.path!="/health" and not secrets.compare_digest(
            req.headers.get("authorization","").encode(), ("Bearer "+token).encode()):
        return JSONResponse({"detail":"Unauthorized"},401)
    if req.method!="GET":
        return JSONResponse({"detail":"Read only"},405)
    res=await call_next(req)
    if res.status_code>=500:
        return JSONResponse({"detail":"Service unavailable"},503)
    res.headers["Cache-Control"]="private, no-store"
    return res

@app.get("/health")
def health():
    return {"status":"ok"}

app.include_router(router)
