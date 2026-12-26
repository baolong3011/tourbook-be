"""
Content-Based Filtering (CBF) Recommender.

Workflow:
1. train()      → load 100 tours, vectorize, compute similarity matrix
2. recommend_for_user(user_id, k) → build user profile từ history → top K tours
3. similar_tours(tour_id, k)      → lookup similarity matrix → top K similar
"""
import time
from typing import Optional

import numpy as np
import pandas as pd
from loguru import logger
from sklearn.metrics.pairwise import cosine_similarity

from algorithms.feature_extractor import build_features
from db import load_interactions, load_tours


class ContentBasedRecommender:
    """
    Recommender dùng feature similarity (text TF-IDF + category + destination + numeric).

    Hot data (tours, vectors, similarity matrix) cache trong memory.
    Re-train sau TTL hoặc khi gọi /retrain.
    """

    # Weight cho mỗi loại interaction (đồng bộ với Laravel Interaction model)
    INTERACTION_WEIGHTS = {
        "view": 1.0,
        "search_click": 1.5,
        "favorite": 3.0,
        "unfavorite": -3.0,    # cancel — pull profile away
        "booking": 5.0,
    }
    # User cần ≥ MIN_INTERACTIONS để CBF predict; nếu ít hơn → cold-start
    MIN_INTERACTIONS = 3

    def __init__(self):
        self.tours_df: Optional[pd.DataFrame] = None
        self.feature_matrix = None              # scipy sparse (n_tours, n_features)
        self.similarity_matrix = None           # np.ndarray (n_tours, n_tours)
        self.tour_id_to_idx: dict[int, int] = {}
        self.metadata: dict = {}
        self._trained_at: Optional[float] = None

    @property
    def is_trained(self) -> bool:
        return self.feature_matrix is not None

    def train(self) -> dict:
        """
        Load tours từ DB, build features, compute similarity matrix.
        Cache tất cả trong memory.
        """
        start = time.time()
        logger.info("CBF: Loading tours from DB...")

        self.tours_df = load_tours()
        if self.tours_df.empty:
            raise ValueError("CBF: No tours found in DB")

        logger.info(f"CBF: Loaded {len(self.tours_df)} tours. Building features...")
        self.feature_matrix, self.metadata = build_features(self.tours_df)

        logger.info("CBF: Computing cosine similarity matrix...")
        # Convert to dense if small enough (100 tours OK), else keep sparse
        self.similarity_matrix = cosine_similarity(self.feature_matrix, dense_output=True)

        # Build tour_id → row index lookup
        self.tour_id_to_idx = {
            int(tid): idx for idx, tid in enumerate(self.tours_df["id"].values)
        }

        self._trained_at = time.time()
        elapsed = self._trained_at - start

        result = {
            "trained": True,
            "n_tours": len(self.tours_df),
            "n_features": self.metadata.get("n_features_total"),
            "elapsed_seconds": round(elapsed, 3),
        }
        logger.info(f"CBF: Training done in {elapsed:.2f}s — {result}")
        return result

    def _build_user_profile(self, user_id: int) -> tuple[Optional[np.ndarray], dict]:
        """
        Build user profile vector từ interaction history.

        Returns:
            (profile_vector, info_dict)
            profile_vector = None nếu user không đủ data (cold-start)
        """
        interactions = load_interactions()
        user_interactions = interactions[interactions["user_id"] == user_id]

        if len(user_interactions) < self.MIN_INTERACTIONS:
            return None, {
                "is_cold_start": True,
                "interactions_count": len(user_interactions),
                "reason": f"User has only {len(user_interactions)} interactions (need ≥{self.MIN_INTERACTIONS})",
            }

        # Aggregate weights per tour (nếu user view + favorite + book cùng tour → cộng dồn)
        # Cộng weight từ DB (vd: view=1.0, favorite=3.0, booking=5.0) — đã được seed đúng
        # nhưng vẫn override bằng INTERACTION_WEIGHTS để đảm bảo consistency
        user_interactions = user_interactions.copy()
        user_interactions["effective_weight"] = user_interactions["interaction_type"].map(
            self.INTERACTION_WEIGHTS
        ).fillna(1.0)

        agg = user_interactions.groupby("tour_id")["effective_weight"].sum().reset_index()
        agg.columns = ["tour_id", "score"]

        # Build profile: weighted mean of tour vectors
        rows = []
        weights = []
        for _, r in agg.iterrows():
            idx = self.tour_id_to_idx.get(int(r["tour_id"]))
            if idx is None:
                continue
            rows.append(idx)
            weights.append(r["score"])

        if not rows:
            return None, {
                "is_cold_start": True,
                "interactions_count": len(user_interactions),
                "reason": "All interacted tours not found in current tour set",
            }

        weights = np.array(weights)
        # Skip nếu tất cả weight ≤ 0
        if weights.sum() <= 0:
            return None, {
                "is_cold_start": True,
                "interactions_count": len(user_interactions),
                "reason": "Net negative weights (unfavorite > favorite)",
            }
        # Clip negative weights to 0 (chỉ accumulate positive signals)
        weights = np.clip(weights, 0, None)

        # Sparse matrix slicing
        tour_vectors = self.feature_matrix[rows]  # (n_interacted, n_features)
        # Weighted mean
        weights_norm = weights / weights.sum()
        profile = tour_vectors.multiply(weights_norm[:, None]).sum(axis=0)
        profile = np.asarray(profile).flatten()

        # Top categories (cho debug + UI)
        if "category_name" in self.tours_df.columns:
            interacted_tour_ids = agg["tour_id"].tolist()
            interacted_tours = self.tours_df[self.tours_df["id"].isin(interacted_tour_ids)]
            top_cats = (
                interacted_tours["category_name"]
                .value_counts()
                .head(3)
                .to_dict()
            )
        else:
            top_cats = {}

        return profile, {
            "is_cold_start": False,
            "interactions_count": int(len(user_interactions)),
            "unique_tours_interacted": int(len(agg)),
            "top_categories": top_cats,
        }

    def recommend_for_user(self, user_id: int, k: int = 10) -> dict:
        """
        Top K tours cho user.

        Returns:
            dict với keys: success, data (list), method, user_profile
        """
        if not self.is_trained:
            self.train()

        profile, info = self._build_user_profile(user_id)

        # Cold-start: trả về featured + popular tours
        if profile is None:
            cold = self._cold_start_recommendations(k)
            return {
                "success": True,
                "data": cold,
                "method": "cbf",
                "user_id": user_id,
                "user_profile": info,
            }

        # Score tất cả tours
        # profile shape: (n_features,) — feature_matrix shape: (n_tours, n_features)
        scores = self.feature_matrix.dot(profile)  # dot product → (n_tours,)
        # Normalize bằng norms
        feature_norms = np.sqrt(np.asarray(self.feature_matrix.multiply(self.feature_matrix).sum(axis=1)).flatten())
        profile_norm = np.linalg.norm(profile)
        if profile_norm > 0:
            scores = scores / (feature_norms * profile_norm + 1e-10)

        # Filter: bỏ tours user đã có booking (đã đặt rồi)
        interactions = load_interactions()
        booked_tour_ids = set(
            interactions[
                (interactions["user_id"] == user_id)
                & (interactions["interaction_type"] == "booking")
            ]["tour_id"].astype(int).tolist()
        )

        # Build ranking
        ranking = []
        interacted_tour_ids = set(
            interactions[interactions["user_id"] == user_id]["tour_id"].astype(int).tolist()
        )
        for idx, score in enumerate(scores):
            tour_id = int(self.tours_df.iloc[idx]["id"])
            if tour_id in booked_tour_ids:
                continue  # đã đặt → bỏ qua
            ranking.append((tour_id, float(score), idx))

        # Sort desc by score
        ranking.sort(key=lambda x: x[1], reverse=True)
        top = ranking[:k]

        # Build result với reason
        result = []
        for tour_id, score, idx in top:
            row = self.tours_df.iloc[idx]
            already_seen = tour_id in interacted_tour_ids
            result.append({
                "tour_id": tour_id,
                "title": row["title"],
                "destination": row["destination"],
                "base_price": float(row["base_price"]),
                "duration": int(row["duration"]),
                "category": row.get("category_name") or None,
                "score": round(score, 4),
                "already_seen": already_seen,
                "reason": self._build_reason(row, info),
            })

        return {
            "success": True,
            "data": result,
            "method": "cbf",
            "user_id": user_id,
            "k": k,
            "user_profile": info,
        }

    def similar_tours(self, tour_id: int, k: int = 5) -> dict:
        """Top K tours tương tự với tour_id."""
        if not self.is_trained:
            self.train()

        idx = self.tour_id_to_idx.get(tour_id)
        if idx is None:
            return {"success": False, "error": f"Tour {tour_id} not found", "data": []}

        sim_row = self.similarity_matrix[idx]
        # Sort desc, exclude self (index = idx)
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
                "score": round(score, 4),
            })

        return {
            "success": True,
            "data": result,
            "tour_id": tour_id,
            "k": k,
        }

    def _cold_start_recommendations(self, k: int) -> list[dict]:
        """Fallback cho user mới: featured + popular tours."""
        # Sort: featured trước, rồi theo available_slots cao (popular)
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
                "score": 0.5,
                "reason": "Tour nổi bật (cold-start: user mới chưa đủ data)",
            }
            for _, r in sorted_tours.iterrows()
        ]

    def _build_reason(self, tour_row: pd.Series, user_info: dict) -> str:
        """Generate reason text dựa trên user profile + tour."""
        top_cats = user_info.get("top_categories", {})
        cat = tour_row.get("category_name") or ""
        if cat and cat in top_cats:
            return f"Tour {cat} — phù hợp với sở thích của bạn"
        if top_cats:
            top_cat = list(top_cats.keys())[0]
            return f"Bạn thường quan tâm tour {top_cat}"
        return "Gợi ý dựa trên đặc tính tour bạn từng xem"


# ─── Singleton instance (module-level) ───
_recommender: Optional[ContentBasedRecommender] = None


def get_recommender() -> ContentBasedRecommender:
    """Trả về singleton instance, auto-train nếu chưa."""
    global _recommender
    if _recommender is None:
        _recommender = ContentBasedRecommender()
        _recommender.train()
    return _recommender


def force_retrain() -> dict:
    """Force re-build features + similarity. Gọi từ /retrain endpoint."""
    global _recommender
    _recommender = ContentBasedRecommender()
    return _recommender.train()
