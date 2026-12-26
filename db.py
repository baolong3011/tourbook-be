"""SQLAlchemy engine + helpers truy vấn data từ MySQL của Laravel."""
from typing import Optional

import pandas as pd
from sqlalchemy import create_engine, text, URL
import ssl
from sqlalchemy.engine import Engine

from config import settings

# Singleton engine
_engine: Optional[Engine] = None


def get_engine() -> Engine:
    """Trả về SQLAlchemy engine (singleton)."""
    global _engine
    if _engine is None:
        _engine = create_engine(
            URL.create("mysql+pymysql", username=settings.DB_USER.strip(), password=settings.DB_PASSWORD.strip(),
                       host=settings.DB_HOST, port=settings.DB_PORT, database=settings.DB_NAME),
            connect_args={"ssl":ssl.create_default_context(), "charset":"utf8mb4",
                          "connect_timeout":12, "read_timeout":20},
            pool_size=3, max_overflow=1, hide_parameters=True,
            pool_pre_ping=True,   # auto reconnect nếu connection dropped
            pool_recycle=3600,    # recycle sau 1 giờ
            echo=False,
        )
        from sqlalchemy import event
        @event.listens_for(_engine, "before_cursor_execute")
        def select_only(conn, cursor, statement, parameters, context, executemany):
            if not statement.lstrip().upper().startswith(("SELECT ", "SELECT\n", "SHOW ", "DESCRIBE ", "DESCRIBE\t")):
                raise RuntimeError("Read-only queries")
    return _engine


def test_connection() -> dict:
    """Test connection, return info."""
    try:
        with get_engine().connect() as conn:
            result = conn.execute(text("SELECT VERSION() as ver, DATABASE() as db")).first()
            return {
                "status": "ok",
                "mysql_version": result.ver if result else None,
                "database": result.db if result else None,
            }
    except Exception as e:
        return {"status": "error", "error": str(e)}


# ───────── Data loaders ─────────

def load_tours() -> pd.DataFrame:
    """Load tất cả tours active từ DB."""
    sql = """
        SELECT
            t.id, t.title, t.description, t.destination, t.duration,
            t.base_price, t.max_participants, t.available_slots,
            t.highlights, t.featured, t.status,
            t.category_id, c.name as category_name, c.slug as category_slug
        FROM tours t
        LEFT JOIN categories c ON c.id = t.category_id
        WHERE t.status = 'active'
        ORDER BY t.id
    """
    return pd.read_sql(sql, get_engine())


def load_interactions() -> pd.DataFrame:
    """Load tất cả user interactions (cho CF + CBF user profile)."""
    sql = """
        SELECT
            id, user_id, tour_id, interaction_type, weight, created_at
        FROM user_interactions
        ORDER BY created_at DESC
    """
    return pd.read_sql(sql, get_engine())


def load_tours_with_embedding() -> pd.DataFrame:
    """Load tours có embedding != NULL (Phase 8 — Semantic CBF).

    Trả về DataFrame có thêm cột `embedding` (JSON string — parse bên caller).
    """
    sql = """
        SELECT
            t.id, t.title, t.description, t.destination, t.duration,
            t.base_price, t.max_participants, t.available_slots,
            t.highlights, t.featured, t.status,
            t.category_id, c.name as category_name, c.slug as category_slug,
            t.embedding, t.embedding_model
        FROM tours t
        LEFT JOIN categories c ON c.id = t.category_id
        WHERE t.status = 'active' AND t.embedding IS NOT NULL
        ORDER BY t.id
    """
    return pd.read_sql(sql, get_engine())


def load_categories() -> pd.DataFrame:
    sql = "SELECT id, name, slug, color FROM categories WHERE status = 'active'"
    return pd.read_sql(sql, get_engine())


def get_stats() -> dict:
    """Tổng quan data cho /stats endpoint."""
    with get_engine().connect() as conn:
        tours_n = conn.execute(text("SELECT COUNT(*) FROM tours WHERE status='active'")).scalar()
        interactions_n = conn.execute(text("SELECT COUNT(*) FROM user_interactions")).scalar()
        users_n = conn.execute(
            text("SELECT COUNT(DISTINCT user_id) FROM user_interactions")
        ).scalar()
        return {
            "active_tours": tours_n or 0,
            "total_interactions": interactions_n or 0,
            "users_with_interactions": users_n or 0,
        }
