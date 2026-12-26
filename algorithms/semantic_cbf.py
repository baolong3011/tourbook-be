"""
Phase 8 — Semantic Content-Based Filtering.

Mirror cấu trúc `content_based.py` (ContentBasedRecommender) nhưng dùng
embedding sinh từ Gemini (text-embedding-004, 768 dim) thay cho TF-IDF.

Workflow:
  1. train() → load tours có embedding != NULL, build matrix (n_tours, 768),
     compute cosine similarity matrix.
  2. recommend_for_user() → weighted average vector profile từ history,
     score cosine với tất cả tour, top-K.
  3. similar_tours() → lookup similarity matrix.

So với CBF (TF-IDF) cũ:
  + Hiểu ngữ nghĩa thay vì từ khoá ("trekking" ≈ "leo núi mạo hiểm")
  + Multi-lingual robust hơn
  - Phụ thuộc Gemini API (nhưng đã cache vào DB → recommender boot offline OK)
"""
import json
import time
from typing import Optional

import numpy as np
import pandas as pd
from loguru import logger
from sklearn.metrics.pairwise import cosine_similarity

from db import load_interactions, load_tours_with_embedding


class SemanticCBFRecommender:
    """Semantic CBF — dùng embedding sinh từ LLM (Gemini)."""

    # Đồng bộ với ContentBasedRecommender + Laravel Interaction model
    INTERACTION_WEIGHTS = {
        "view": 1.0,
        "search_click": 1.5,
        "favorite": 3.0,
        "unfavorite": -3.0,
        "booking": 5.0,
    }
    MIN_INTERACTIONS = 3

    def __init__(self):
        self.tours_df: Optional[pd.DataFrame] = None
        self.embedding_matrix: Optional[np.ndarray] = None      # (n_tours, dim)
        self.similarity_matrix: Optional[np.ndarray] = None     # (n_tours, n_tours)
        self.tour_id_to_idx: dict[int, int] = {}
        self.metadata: dict = {}
        self._trained_at: Optional[float] = None

    @property
    def is_trained(self) -> bool:
        return self.embedding_matrix is not None

    def train(self) -> dict:
        """Load tours có embedding, parse JSON → numpy, compute similarity."""
        start = time.time()
        logger.info("Semantic CBF: Loading tours with embeddings from DB...")

        df = load_tours_with_embedding()
        if df.empty:
            raise ValueError(
                "Semantic CBF: No tours with embedding. "
                "Chạy `python scripts/generate_embeddings.py` trước."
            )

        # Parse embedding JSON → np.ndarray
        try:
            embeddings = []
            for emb in df["embedding"].values:
                if isinstance(emb, str):
                    vec = json.loads(emb)
                elif isinstance(emb, (list, tuple)):
                    vec = list(emb)
                else:
                    raise ValueError(f"Embedding type không hỗ trợ: {type(emb)}")
                embeddings.append(np.asarray(vec, dtype=np.float32))
            self.embedding_matrix = np.stack(embeddings)
        except Exception as e:
            raise ValueError(f"Lỗi parse embedding JSON: {e}")

        # Verify dims đồng nhất
        if len(set(v.shape[0] for v in embeddings)) > 1:
            raise ValueError("Các embedding có kích thước khác nhau — chạy lại script với --force")

        self.tours_df = df
        self.similarity_matrix = cosine_similarity(self.embedding_matrix, dense_output=True)
        self.tour_id_to_idx = {
            int(tid): idx for idx, tid in enumerate(df["id"].values)
        }

        self._trained_at = time.time()
        elapsed = self._trained_at - start
        self.metadata = {
            "n_tours": len(df),
            "embedding_dim": int(self.embedding_matrix.shape[1]),
            "embedding_model": str(df["embedding_model"].iloc[0]) if not df.empty else None,
            "elapsed_seconds": round(elapsed, 3),
        }

        logger.info(f"Semantic CBF: Trained in {elapsed:.2f}s — {self.metadata}")
        return {"trained": True, **self.metadata}

    def _build_user_profile(self, user_id: int) -> tuple[Optional[np.ndarray], dict]:
        """Build profile vector = weighted mean của embedding các tour user đã tương tác."""
        interactions = load_interactions()
        user_int = interactions[interactions["user_id"] == user_id]

        if len(user_int) < self.MIN_INTERACTIONS:
            return None, {
                "is_cold_start": True,
                "interactions_count": len(user_int),
                "reason": f"User có {len(user_int)} interactions (cần ≥ {self.MIN_INTERACTIONS})",
            }

        # Aggregate weights per tour
        user_int = user_int.copy()
        user_int["effective_weight"] = user_int["interaction_type"].map(
            self.INTERACTION_WEIGHTS
        ).fillna(1.0)
        agg = user_int.groupby("tour_id")["effective_weight"].sum().reset_index()
        agg.columns = ["tour_id", "score"]

        rows, weights = [], []
        for _, r in agg.iterrows():
            idx = self.tour_id_to_idx.get(int(r["tour_id"]))
            if idx is None:
                continue
            rows.append(idx)
            weights.append(r["score"])

        if not rows:
            return None, {
                "is_cold_start": True,
                "interactions_count": len(user_int),
                "reason": "Tour đã tương tác không có trong tập tour có embedding",
            }

        weights = np.array(weights, dtype=np.float32)
        if weights.sum() <= 0:
            return None, {
                "is_cold_start": True,
                "interactions_count": len(user_int),
                "reason": "Net negative weights (unfavorite > favorite)",
            }
        weights = np.clip(weights, 0, None)
        weights_norm = weights / weights.sum()

        # Weighted mean của các embedding tour user đã tương tác
        tour_vectors = self.embedding_matrix[rows]   # (n_interacted, dim)
        profile = (tour_vectors * weights_norm[:, None]).sum(axis=0)

        # Top categories cho reason
        top_cats = {}
        if "category_name" in self.tours_df.columns:
            interacted_ids = agg["tour_id"].tolist()
            it = self.tours_df[self.tours_df["id"].isin(interacted_ids)]
            top_cats = it["category_name"].value_counts().head(3).to_dict()

        return profile, {
            "is_cold_start": False,
            "interactions_count": int(len(user_int)),
            "unique_tours_interacted": int(len(agg)),
            "top_categories": top_cats,
        }

    def recommend_for_user(self, user_id: int, k: int = 10) -> dict:
        if not self.is_trained:
            self.train()

        profile, info = self._build_user_profile(user_id)

        # Cold-start: trả về featured + popular
        if profile is None:
            cold = self._cold_start_recommendations(k)
            return {
                "success": True,
                "data": cold,
                "method": "semantic",
                "user_id": user_id,
                "user_profile": info,
            }

        # Cosine similarity giữa profile và tất cả tour embedding
        prof_norm = np.linalg.norm(profile)
        if prof_norm == 0:
            cold = self._cold_start_recommendations(k)
            return {
                "success": True,
                "data": cold,
                "method": "semantic",
                "user_id": user_id,
                "user_profile": {**info, "reason": "Profile vector zero"},
            }

        # scores = cosine(profile, each tour)
        emb_norms = np.linalg.norm(self.embedding_matrix, axis=1)
        scores = self.embedding_matrix.dot(profile) / (emb_norms * prof_norm + 1e-10)

        # Filter tour user đã book
        interactions = load_interactions()
        booked = set(
            interactions[
                (interactions["user_id"] == user_id)
                & (interactions["interaction_type"] == "booking")
            ]["tour_id"].astype(int).tolist()
        )
        interacted = set(
            interactions[interactions["user_id"] == user_id]["tour_id"].astype(int).tolist()
        )

        ranking = []
        for idx, score in enumerate(scores):
            tid = int(self.tours_df.iloc[idx]["id"])
            if tid in booked:
                continue
            ranking.append((tid, float(score), idx))

        ranking.sort(key=lambda x: x[1], reverse=True)
        top = ranking[:k]

        result = []
        for tid, score, idx in top:
            row = self.tours_df.iloc[idx]
            result.append({
                "tour_id": tid,
                "title": row["title"],
                "destination": row["destination"],
                "base_price": float(row["base_price"]),
                "duration": int(row["duration"]),
                "category": row.get("category_name") or None,
                "images": _parse_images(row),
                "score": round(score, 4),
                "already_seen": tid in interacted,
                "reason": self._build_reason(row, info),
            })

        return {
            "success": True,
            "data": result,
            "method": "semantic",
            "user_id": user_id,
            "k": k,
            "user_profile": info,
        }

    def similar_tours(self, tour_id: int, k: int = 5) -> dict:
        """K tour tương tự — dùng similarity matrix (cosine của embeddings)."""
        if not self.is_trained:
            self.train()

        idx = self.tour_id_to_idx.get(tour_id)
        if idx is None:
            return {"success": False, "error": f"Tour {tour_id} không có embedding", "data": []}

        sim_row = self.similarity_matrix[idx]
        candidates = [
            (int(self.tours_df.iloc[i]["id"]), float(sim_row[i]), i)
            for i in range(len(sim_row))
            if i != idx
        ]
        candidates.sort(key=lambda x: x[1], reverse=True)
        top = candidates[:k]

        result = []
        for tid, score, i in top:
            row = self.tours_df.iloc[i]
            result.append({
                "tour_id": tid,
                "title": row["title"],
                "destination": row["destination"],
                "base_price": float(row["base_price"]),
                "duration": int(row["duration"]),
                "category": row.get("category_name") or None,
                "images": _parse_images(row),
                "score": round(score, 4),
            })

        return {"success": True, "data": result, "tour_id": tour_id, "k": k, "method": "semantic"}

    def _cold_start_recommendations(self, k: int) -> list[dict]:
        sorted_tours = self.tours_df.sort_values(
            by=["featured", "available_slots"], ascending=[False, False]
        ).head(k)
        return [
            {
                "tour_id": int(r["id"]),
                "title": r["title"],
                "destination": r["destination"],
                "base_price": float(r["base_price"]),
                "duration": int(r["duration"]),
                "category": r.get("category_name") or None,
                "images": _parse_images(r),
                "score": 0.5,
                "reason": "Tour nổi bật (cold-start)",
            }
            for _, r in sorted_tours.iterrows()
        ]

    def _build_reason(self, tour_row: pd.Series, user_info: dict) -> str:
        top_cats = user_info.get("top_categories", {})
        cat = tour_row.get("category_name") or ""
        if cat and cat in top_cats:
            return f"Tour {cat} — AI nhận diện cùng chủ đề bạn quan tâm"
        if top_cats:
            return f"AI gợi ý dựa trên sở thích tour {list(top_cats.keys())[0]} của bạn"
        return "Tour có ngữ nghĩa tương đồng tour bạn từng xem"


def _parse_images(row) -> list:
    """tours.images là JSON string trong DB → parse về list URL."""
    raw = row.get("images") if isinstance(row, (dict, pd.Series)) else None
    if not raw:
        return []
    try:
        if isinstance(raw, str):
            return json.loads(raw)
        if isinstance(raw, list):
            return raw
    except Exception:
        pass
    return []


# ─── Singleton ───
_recommender: Optional[SemanticCBFRecommender] = None


def get_semantic_recommender() -> SemanticCBFRecommender:
    global _recommender
    if _recommender is None:
        _recommender = SemanticCBFRecommender()
        _recommender.train()
    return _recommender


def force_retrain_semantic() -> dict:
    global _recommender
    _recommender = SemanticCBFRecommender()
    return _recommender.train()
