"""Load config từ .env."""
import os
from pathlib import Path

from dotenv import load_dotenv

# Load .env từ root của project (cùng folder với file này)
_env_path = Path(__file__).parent / ".env"
load_dotenv(_env_path)


class Settings:
    # DB
    DB_HOST: str = os.getenv("DB_HOST", "127.0.0.1")
    DB_PORT: int = int(os.getenv("DB_PORT", "3306"))
    DB_NAME: str = os.getenv("DB_NAME", "tourbook_db")
    DB_USER: str = os.getenv("DB_USER", "root")
    DB_PASSWORD: str = os.getenv("DB_PASSWORD", "")

    # Service
    SERVICE_PORT: int = int(os.getenv("SERVICE_PORT", "8001"))
    SERVICE_HOST: str = os.getenv("SERVICE_HOST", "0.0.0.0")

    # Model defaults
    DEFAULT_K: int = int(os.getenv("DEFAULT_K", "10"))
    CACHE_TTL_SECONDS: int = int(os.getenv("CACHE_TTL_SECONDS", "300"))

    # Logging
    LOG_LEVEL: str = os.getenv("LOG_LEVEL", "INFO")

    # ─── Phase 8: Gemini Embedding (Semantic CBF) ───
    # Lấy key từ Google AI Studio: https://aistudio.google.com/apikey
    GEMINI_API_KEY: str = os.getenv("GEMINI_API_KEY", "")
    GEMINI_EMBEDDING_MODEL: str = os.getenv("GEMINI_EMBEDDING_MODEL", "text-embedding-004")
    GEMINI_EMBEDDING_DIM: int = int(os.getenv("GEMINI_EMBEDDING_DIM", "768"))
    # Default thuật toán cho /recommend khi client không chỉ định
    RECOMMENDER_DEFAULT_METHOD: str = os.getenv("RECOMMENDER_DEFAULT_METHOD", "hybrid")

    @property
    def db_url(self) -> str:
        """SQLAlchemy connection string (sync, pymysql driver)."""
        return (
            f"mysql+pymysql://{self.DB_USER}:{self.DB_PASSWORD}"
            f"@{self.DB_HOST}:{self.DB_PORT}/{self.DB_NAME}?charset=utf8mb4"
        )


settings = Settings()
