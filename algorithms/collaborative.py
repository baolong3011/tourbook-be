"""
Collaborative Filtering (CF) — Truncated SVD Matrix Factorization.

Workflow:
1. Build User-Item matrix M (n_users × n_tours)
2. Apply Truncated SVD: M ≈ U × Σ × V^T
3. Reconstruct: predicted = U × Σ × V^T (cùng dim với M)
4. Cho user X: lấy row X từ predicted, sort desc, bỏ booked → top K

Ưu/nhược điểm:
+ Học được "user clusters" — recommend tour mà user khác giống mình đã đặt
+ Không cần tour features (chỉ cần interaction history)
- Cold-start: user mới không có history → không predict được
- Cần "đám đông" — nếu ít user thì matrix quá rỗng, SVD học kém
"""
import time
from typing import Optional

import numpy as np
import pandas as pd
from loguru import logger
from sklearn.decomposition import TruncatedSVD

from algorithms.matrix_builder import build_user_item_matrix, matrix_stats
from db import load_interactions, load_tours


class CollaborativeRecommender:
    """SVD-based Collaborative Filtering."""

    # Số latent factors — rule of thumb: 10-50 cho dataset nhỏ-trung bình
    N_COMPONENTS = 20

    # User cần ≥ MIN_INTERACTIONS để CF predict
    MIN_INTERACTIONS = 3

    def __init__(self, n_components: int = None):
        self.n_components = n_components or self.N_COMPONENTS
        self.tours_df: Optional[pd.DataFrame] = None
        self.user_item_matrix = None             # sparse (n_users, n_tours)
        self.predicted_matrix = None             # dense (n_users, n_tours) — reconstructed
        self.user_id_to_idx: dict = {}
        self.tour_id_to_idx: dict = {}
        self.tour_idx_to_id: dict = {}
        self.metadata: dict = {}
        self._trained_at: Optional[float] = None

    @property
    def is_trained(self) -> bool:
        return self.predicted_matrix is not None

    def train(self) -> dict:
        """Build matrix → SVD → reconstruct predicted matrix."""
        start = time.time()
        logger.info("CF: Loading data...")

        interactions = load_interactions()
        self.tours_df = load_tours()

        if interactions.empty:
            raise ValueError("CF: No interactions in DB")

        logger.info(f"CF: Loaded {len(interactions)} interactions")

        # Build User-Item matrix
        # Filter users có ≥ MIN_INTERACTIONS để tránh noise
        self.user_item_matrix, self.user_id_to_idx, self.tour_id_to_idx = (
            build_user_item_matrix(interactions, min_interactions_per_user=self.MIN_INTERACTIONS)
        )
        # Reverse map
        self.tour_idx_to_id = {idx: tid for tid, idx in self.tour_id_to_idx.items()}

        m_stats = matrix_stats(self.user_item_matrix)
        logger.info(f"CF: Matrix {m_stats}")

        # Apply Truncated SVD
        # n_components không được lớn hơn min(n_users, n_tours)
        actual_components = min(
            self.n_components,
            min(self.user_item_matrix.shape) - 1,  # -1 cho safety
        )
        if actual_components < 2:
            raise ValueError(
                f"CF: Matrix too small for SVD (shape={self.user_item_matrix.shape}). "
                f"Cần ít nhất 3 users + 3 tours sau filter."
            )

        logger.info(f"CF: Applying Truncated SVD (n_components={actual_components})...")
        svd = TruncatedSVD(n_components=actual_components, random_state=42)
        user_factors = svd.fit_transform(self.user_item_matrix)   # (n_users, k)
        # components_ = sigma * V^T  → reconstruction = user_factors @ components_
        self.predicted_matrix = user_factors @ svd.components_     # (n_users, n_tours)

        self._trained_at = time.time()
        elapsed = self._trained_at - start

        # Explained variance — health metric của SVD
        explained_var = float(svd.explained_variance_ratio_.sum())

        self.metadata = {
            **m_stats,
            "n_components": int(actual_components),
            "explained_variance_ratio": round(explained_var, 4),
            "trained_at": self._trained_at,
        }

        result = {
            "trained": True,
            "elapsed_seconds": round(elapsed, 3),
            **self.metadata,
        }
        logger.info(f"CF: Training done in {elapsed:.2f}s — explained_var={explained_var:.3f}")
        return result

    def recommend_for_user(self, user_id: int, k: int = 10) -> dict:
        """Top K tours cho user dựa trên SVD prediction."""
        if not self.is_trained:
            self.train()

        # Cold-start check
        user_idx = self.user_id_to_idx.get(int(user_id))
        if user_idx is None:
            return {
                "success": True,
                "data": self._cold_start_recommendations(k),
                "method": "cf",
                "user_id": user_id,
                "user_profile": {
                    "is_cold_start": True,
                    "interactions_count": 0,
                    "reason": f"User {user_id} không có trong training matrix (cần ≥{self.MIN_INTERACTIONS} interactions)",
                },
            }

        # Lấy predicted scores cho user này
        scores = self.predicted_matrix[user_idx]  # (n_tours_in_matrix,)

        # Tours user đã book → exclude
        interactions = load_interactions()
        user_interactions = interactions[interactions["user_id"] == int(user_id)]
        booked_tour_ids = set(
            user_interactions[user_interactions["interaction_type"] == "booking"][
                "tour_id"
            ].astype(int).tolist()
        )
        interacted_tour_ids = set(user_interactions["tour_id"].astype(int).tolist())

        # Build ranking
        ranking = []
        for tour_idx, score in enumerate(scores):
            tour_id = self.tour_idx_to_id.get(tour_idx)
            if tour_id is None or tour_id in booked_tour_ids:
                continue
            ranking.append((tour_id, float(score)))

        # Sort desc
        ranking.sort(key=lambda x: x[1], reverse=True)
        top = ranking[:k]

        # Build result
        # Lookup tour info từ tours_df
        tour_id_to_info = {int(r["id"]): r for _, r in self.tours_df.iterrows()}

        result = []
        for tour_id, score in top:
            info = tour_id_to_info.get(tour_id)
            if info is None:
                continue
            result.append({
                "tour_id": tour_id,
                "title": info["title"],
                "destination": info["destination"],
                "base_price": float(info["base_price"]),
                "duration": int(info["duration"]),
                "category": info.get("category_name") or None,
                "score": round(score, 4),
                "already_seen": tour_id in interacted_tour_ids,
                "reason": "Người dùng giống bạn cũng quan tâm tour này",
            })

        return {
            "success": True,
            "data": result,
            "method": "cf",
            "user_id": user_id,
            "k": k,
            "user_profile": {
                "is_cold_start": False,
                "interactions_count": int(len(user_interactions)),
                "unique_tours_interacted": int(len(interacted_tour_ids)),
                "in_training_matrix": True,
            },
        }

    def _cold_start_recommendations(self, k: int) -> list[dict]:
        """Fallback: featured + popular tours."""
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
                "reason": "Tour nổi bật (cold-start)",
            }
            for _, r in sorted_tours.iterrows()
        ]


# ─── Singleton ───
_recommender: Optional[CollaborativeRecommender] = None


def get_cf_recommender() -> CollaborativeRecommender:
    global _recommender
    if _recommender is None:
        _recommender = CollaborativeRecommender()
        _recommender.train()
    return _recommender


def force_retrain_cf() -> dict:
    global _recommender
    _recommender = CollaborativeRecommender()
    return _recommender.train()
