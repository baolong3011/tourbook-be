"""
Recommendation endpoints.

Methods hiện hỗ trợ:
  - cbf              → Content-Based (TF-IDF, Phase 4)
  - cf               → Collaborative Filtering (SVD, Phase 5)
  - hybrid           → Hybrid (TF-IDF CBF + CF, Phase 6)
  - semantic         → Semantic Content-Based (Gemini embedding, Phase 8) ⭐
  - hybrid_semantic  → Hybrid (Semantic CBF + CF, Phase 8) ⭐

`/similar/{tour_id}` mặc định dùng TF-IDF CBF. Thêm `?engine=semantic` để
dùng Semantic CBF (chất lượng tốt hơn nhưng yêu cầu tour đã có embedding).
"""
from typing import Optional

from fastapi import APIRouter, HTTPException, Query

from algorithms.collaborative import force_retrain_cf, get_cf_recommender
from algorithms.content_based import force_retrain, get_recommender
from algorithms.hybrid import get_hybrid_recommender, get_hybrid_semantic_recommender
from algorithms.semantic_cbf import force_retrain_semantic, get_semantic_recommender
from config import settings

router = APIRouter()


@router.get("/recommend")
def recommend(
    user_id: int = Query(..., description="ID user cần gợi ý"),
    k: int = Query(None, description="Số tour trả về (default từ env)"),
    method: str = Query(
        None,
        description="Thuật toán: cbf | cf | hybrid | semantic | hybrid_semantic",
        regex="^(cbf|cf|hybrid|semantic|hybrid_semantic)$",
    ),
    strategy: str = Query(
        "switch",
        description="Hybrid strategy: weighted | switch | rerank",
        regex="^(weighted|switch|rerank)$",
    ),
    alpha: Optional[float] = Query(
        None,
        description="Override alpha cho hybrid (0=100% CF, 1=100% CBF). None=auto theo strategy.",
        ge=0.0,
        le=1.0,
    ),
):
    """Gợi ý K tour cho user."""
    k = k or settings.DEFAULT_K
    # Default method từ env (Phase 8 cho phép A/B test runtime)
    method = method or settings.RECOMMENDER_DEFAULT_METHOD
    if k < 1 or k > 50:
        raise HTTPException(status_code=400, detail="k phải nằm trong [1, 50]")

    try:
        if method == "cbf":
            return get_recommender().recommend_for_user(user_id, k)

        if method == "cf":
            return get_cf_recommender().recommend_for_user(user_id, k)

        if method == "hybrid":
            return get_hybrid_recommender().recommend_for_user(
                user_id, k=k, strategy=strategy, alpha=alpha
            )

        if method == "semantic":
            return get_semantic_recommender().recommend_for_user(user_id, k)

        if method == "hybrid_semantic":
            return get_hybrid_semantic_recommender().recommend_for_user(
                user_id, k=k, strategy=strategy, alpha=alpha
            )
    except Exception as e:
        raise HTTPException(status_code=500, detail=f"{method.upper()} error: {e}")

    raise HTTPException(status_code=400, detail=f"Unknown method: {method}")


@router.get("/similar/{tour_id}")
def similar(
    tour_id: int,
    k: int = Query(5, description="Số tour tương tự"),
    engine: str = Query(
        "tfidf",
        description="Thuật toán similarity: tfidf (CBF cũ) | semantic (LLM embedding)",
        regex="^(tfidf|semantic)$",
    ),
):
    """K tour tương tự với tour_id.

    `engine=tfidf` (mặc định): cosine similarity của TF-IDF (Phase 4).
    `engine=semantic`: cosine similarity của Gemini embedding (Phase 8).
    """
    if k < 1 or k > 20:
        raise HTTPException(status_code=400, detail="k phải nằm trong [1, 20]")

    try:
        if engine == "semantic":
            result = get_semantic_recommender().similar_tours(tour_id, k)
        else:
            result = get_recommender().similar_tours(tour_id, k)
        if not result.get("success"):
            raise HTTPException(status_code=404, detail=result.get("error", "Not found"))
        return result
    except HTTPException:
        raise
    except Exception as e:
        raise HTTPException(status_code=500, detail=f"Error: {e}")


@router.post("/retrain")
def retrain():
    """Force re-train tất cả models: CBF (TF-IDF) + CF + Semantic CBF."""
    info = {}
    try:
        info["cbf"] = force_retrain()
    except Exception as e:
        info["cbf"] = {"error": str(e)}

    try:
        info["cf"] = force_retrain_cf()
    except Exception as e:
        info["cf"] = {"error": str(e)}

    try:
        info["semantic"] = force_retrain_semantic()
    except Exception as e:
        info["semantic"] = {"error": str(e)}

    success = all("error" not in v for v in info.values())
    return {
        "success": success,
        "message": "Re-trained CBF + CF + Semantic CBF",
        "data": info,
    }
