"""
Hybrid Recommender — combine CBF + CF.

3 strategies:
  - 'weighted': α × CBF + (1-α) × CF với α cố định
  - 'switch':   α tự động theo user maturity (mới: α cao, lâu: α thấp)
  - 'rerank':   Hybrid weighted + post-rerank cho diversity

Default: 'switch' (thông minh nhất, đúng spirit production).
"""
from typing import Optional

import numpy as np
import pandas as pd
from loguru import logger

from algorithms.collaborative import get_cf_recommender
from algorithms.content_based import get_recommender as get_cbf_recommender
from algorithms.semantic_cbf import get_semantic_recommender
from db import load_interactions


# Threshold cho 'switch' strategy
MATURITY_THRESHOLDS = {
    "new":    (0, 10),    # < 10 interactions → α=0.85 (90% CBF)
    "medium": (10, 30),   # 10-30 → α=0.60 (60% CBF)
    "power":  (30, 9999), # ≥ 30 → α=0.30 (30% CBF, 70% CF — CF mạnh hơn cho power user)
}
ALPHA_BY_MATURITY = {
    "new":    0.85,
    "medium": 0.60,
    "power":  0.30,
}
DEFAULT_ALPHA = 0.6


class HybridRecommender:
    """Hybrid = α × CBF + (1-α) × CF (sau khi normalize scores)."""

    method = "hybrid"

    def __init__(self):
        self.cbf = None
        self.cf = None

    def _ensure_models(self):
        """Lazy load 2 sub-models."""
        if self.cbf is None:
            self.cbf = get_cbf_recommender()
        if self.cf is None:
            self.cf = get_cf_recommender()

    def _user_maturity(self, user_id: int) -> tuple[str, float]:
        """Phân loại user theo số interactions → trả về (level, alpha)."""
        interactions = load_interactions()
        n = len(interactions[interactions["user_id"] == int(user_id)])
        for level, (lo, hi) in MATURITY_THRESHOLDS.items():
            if lo <= n < hi:
                return level, ALPHA_BY_MATURITY[level]
        return "new", ALPHA_BY_MATURITY["new"]

    def _normalize_scores(self, items: list[dict]) -> dict[int, float]:
        """
        Normalize score → 0-1 (min-max).

        Args:
            items: list of {tour_id, score, ...}

        Returns:
            dict {tour_id: normalized_score}
        """
        if not items:
            return {}
        scores = np.array([float(x["score"]) for x in items])
        s_min, s_max = scores.min(), scores.max()
        denom = (s_max - s_min) if s_max > s_min else 1.0
        return {
            int(items[i]["tour_id"]): float((scores[i] - s_min) / denom)
            for i in range(len(items))
        }

    def recommend_for_user(
        self,
        user_id: int,
        k: int = 10,
        strategy: str = "switch",
        alpha: Optional[float] = None,
    ) -> dict:
        """
        Hybrid recommendation.

        Args:
            user_id: user cần gợi ý
            k: số tours trả về
            strategy: 'weighted' | 'switch' | 'rerank'
            alpha: nếu None thì auto theo strategy. Nếu set thì override.
        """
        self._ensure_models()

        # Determine alpha
        if alpha is not None:
            alpha_value = float(np.clip(alpha, 0, 1))
            maturity = "manual"
        elif strategy == "weighted":
            alpha_value = DEFAULT_ALPHA
            maturity = "fixed"
        elif strategy == "switch":
            maturity, alpha_value = self._user_maturity(user_id)
        elif strategy == "rerank":
            maturity, alpha_value = self._user_maturity(user_id)
        else:
            raise ValueError(f"Unknown strategy: {strategy}")

        # Get top-N candidates từ cả 2 models (lấy nhiều hơn k để mix)
        n_candidates = min(50, k * 5)
        cbf_result = self.cbf.recommend_for_user(user_id, k=n_candidates)
        cf_result = self.cf.recommend_for_user(user_id, k=n_candidates)

        # Cold-start check: nếu cả 2 đều cold-start → trả về cbf result
        cbf_cold = cbf_result.get("user_profile", {}).get("is_cold_start")
        cf_cold = cf_result.get("user_profile", {}).get("is_cold_start")

        if cbf_cold and cf_cold:
            # Cả 2 cold-start → trả featured tours với reason rõ ràng
            return {
                "success": True,
                "method": self.method,
                "data": cbf_result.get("data", [])[:k],
                "user_id": user_id,
                "k": k,
                "user_profile": {
                    "is_cold_start": True,
                    "strategy": strategy,
                    "alpha_applied": alpha_value,
                    "maturity_level": maturity,
                    "reason": "Cả CBF và CF đều cold-start → fallback featured tours",
                },
            }

        # Normalize scores của cả 2
        cbf_scores = self._normalize_scores(cbf_result.get("data", []))
        cf_scores = self._normalize_scores(cf_result.get("data", []))

        # Auto-adjust alpha nếu 1 trong 2 cold-start
        effective_alpha = alpha_value
        if cbf_cold and not cf_cold:
            effective_alpha = 0.0  # 100% CF
        elif cf_cold and not cbf_cold:
            effective_alpha = 1.0  # 100% CBF

        # Combine: tất cả tours xuất hiện ở 1 trong 2
        all_tour_ids = set(cbf_scores.keys()) | set(cf_scores.keys())
        hybrid_scores = []
        for tid in all_tour_ids:
            cbf_s = cbf_scores.get(tid, 0.0)
            cf_s = cf_scores.get(tid, 0.0)
            combined = effective_alpha * cbf_s + (1 - effective_alpha) * cf_s
            hybrid_scores.append({
                "tour_id": tid,
                "score": combined,
                "cbf_score": cbf_s,
                "cf_score": cf_s,
            })

        # Sort desc
        hybrid_scores.sort(key=lambda x: x["score"], reverse=True)

        # Strategy 'rerank': boost diversity (avoid >60% same category)
        if strategy == "rerank":
            hybrid_scores = self._rerank_for_diversity(hybrid_scores, k)
        else:
            hybrid_scores = hybrid_scores[:k]

        # Lookup tour info từ CBF tours_df
        tour_info_lookup = {
            int(r["id"]): r for _, r in self.cbf.tours_df.iterrows()
        }

        # Build result
        result_data = []
        for item in hybrid_scores:
            tid = item["tour_id"]
            info = tour_info_lookup.get(tid)
            if info is None:
                continue

            reason = self._build_reason(item, cbf_cold, cf_cold)

            result_data.append({
                "tour_id": tid,
                "title": info["title"],
                "destination": info["destination"],
                "base_price": float(info["base_price"]),
                "duration": int(info["duration"]),
                "category": info.get("category_name"),
                "score": round(item["score"], 4),
                "score_components": {
                    "cbf": round(item["cbf_score"], 4),
                    "cf": round(item["cf_score"], 4),
                },
                "reason": reason,
            })

        return {
            "success": True,
            "method": self.method,
            "data": result_data,
            "user_id": user_id,
            "k": k,
            "user_profile": {
                "is_cold_start": False,
                "strategy": strategy,
                "alpha_applied": round(effective_alpha, 2),
                "maturity_level": maturity,
                "cbf_cold_start": cbf_cold,
                "cf_cold_start": cf_cold,
            },
        }

    def _rerank_for_diversity(self, items: list[dict], k: int) -> list[dict]:
        """Re-rank để top K có ít nhất 3 categories khác nhau."""
        tour_info_lookup = {int(r["id"]): r for _, r in self.cbf.tours_df.iterrows()}

        selected = []
        category_count = {}
        max_per_category = max(2, k // 3)  # ~33% mỗi category

        for item in items:
            tid = item["tour_id"]
            info = tour_info_lookup.get(tid)
            if info is None:
                continue
            cat = info.get("category_name") or "Other"
            if category_count.get(cat, 0) >= max_per_category:
                # Skip — đã đủ category này
                continue
            selected.append(item)
            category_count[cat] = category_count.get(cat, 0) + 1
            if len(selected) >= k:
                break

        # Nếu sau filter chưa đủ K, append remaining từ original
        if len(selected) < k:
            selected_ids = {x["tour_id"] for x in selected}
            for item in items:
                if item["tour_id"] not in selected_ids:
                    selected.append(item)
                    if len(selected) >= k:
                        break

        return selected[:k]

    def _build_reason(self, item: dict, cbf_cold: bool, cf_cold: bool) -> str:
        """Generate reason text dựa trên scores."""
        cbf_s = item["cbf_score"]
        cf_s = item["cf_score"]
        if cbf_cold:
            return "Người dùng giống bạn cũng quan tâm tour này (CF)"
        if cf_cold:
            return "Phù hợp với sở thích của bạn (CBF)"
        if cbf_s > 0.7 and cf_s > 0.7:
            return "Vừa phù hợp đặc tính vừa phổ biến trong nhóm — high confidence"
        if cbf_s > cf_s + 0.2:
            return "Phù hợp với đặc tính bạn thường xem"
        if cf_s > cbf_s + 0.2:
            return "Người dùng tương tự cũng đặt tour này"
        return "Gợi ý kết hợp đặc tính + hành vi nhóm"


class HybridSemanticRecommender(HybridRecommender):
    """Phase 8 — Hybrid dùng Semantic CBF (Gemini embedding) thay cho TF-IDF CBF.

    Chỉ override _ensure_models. Logic combine, normalize, rerank, reason
    đều dùng lại từ HybridRecommender → tránh duplicate code.
    """

    method = "hybrid_semantic"

    def _ensure_models(self):
        if self.cbf is None:
            self.cbf = get_semantic_recommender()
        if self.cf is None:
            self.cf = get_cf_recommender()


# ─── Singletons ───
_hybrid: Optional[HybridRecommender] = None
_hybrid_semantic: Optional[HybridSemanticRecommender] = None


def get_hybrid_recommender() -> HybridRecommender:
    global _hybrid
    if _hybrid is None:
        _hybrid = HybridRecommender()
    return _hybrid


def get_hybrid_semantic_recommender() -> HybridSemanticRecommender:
    """Phase 8 — Hybrid với Semantic CBF (LLM embedding)."""
    global _hybrid_semantic
    if _hybrid_semantic is None:
        _hybrid_semantic = HybridSemanticRecommender()
    return _hybrid_semantic
