"""
Build User-Item interaction matrix cho Collaborative Filtering.

Input:  DataFrame interactions từ DB
Output: scipy sparse matrix (n_users, n_tours) + mappings id ↔ index
"""
from typing import Tuple

import numpy as np
import pandas as pd
from scipy.sparse import csr_matrix

# Weight cho mỗi loại interaction
INTERACTION_WEIGHTS = {
    "view": 1.0,
    "search_click": 1.5,
    "favorite": 3.0,
    "unfavorite": -3.0,
    "booking": 5.0,
}


def build_user_item_matrix(
    interactions_df: pd.DataFrame,
    min_interactions_per_user: int = 1,
) -> Tuple[csr_matrix, dict, dict]:
    """
    Build sparse User-Item matrix từ interactions.

    Args:
        interactions_df: DataFrame có columns: user_id, tour_id, interaction_type
        min_interactions_per_user: bỏ users có ít hơn N interactions (filter noise)

    Returns:
        (matrix, user_id_to_idx, tour_id_to_idx)
        - matrix: scipy.sparse.csr_matrix shape (n_users, n_tours)
        - user_id_to_idx: dict {user_id: row_index}
        - tour_id_to_idx: dict {tour_id: col_index}
    """
    if interactions_df.empty:
        raise ValueError("interactions_df is empty")

    # Map interaction type → weight
    df = interactions_df.copy()
    df["weight"] = df["interaction_type"].map(INTERACTION_WEIGHTS).fillna(1.0)

    # Aggregate weights for each (user_id, tour_id) pair
    # (cùng user xem 1 tour 3 lần + favorite → cộng dồn weight)
    agg = (
        df.groupby(["user_id", "tour_id"])["weight"]
        .sum()
        .reset_index()
    )

    # Clip negative weights (unfavorite > favorite) to 0
    agg["weight"] = agg["weight"].clip(lower=0)
    # Bỏ rows có weight = 0
    agg = agg[agg["weight"] > 0]

    # Filter users có ít interactions
    if min_interactions_per_user > 1:
        user_counts = agg.groupby("user_id").size()
        valid_users = user_counts[user_counts >= min_interactions_per_user].index
        agg = agg[agg["user_id"].isin(valid_users)]

    if agg.empty:
        raise ValueError("No valid (user, tour) pairs after filtering")

    # Build id → index mappings
    unique_users = sorted(agg["user_id"].unique())
    unique_tours = sorted(agg["tour_id"].unique())
    user_id_to_idx = {int(uid): i for i, uid in enumerate(unique_users)}
    tour_id_to_idx = {int(tid): i for i, tid in enumerate(unique_tours)}

    # Build sparse matrix
    rows = agg["user_id"].map(user_id_to_idx).values
    cols = agg["tour_id"].map(tour_id_to_idx).values
    data = agg["weight"].values.astype(float)
    matrix = csr_matrix(
        (data, (rows, cols)),
        shape=(len(unique_users), len(unique_tours)),
    )

    return matrix, user_id_to_idx, tour_id_to_idx


def matrix_stats(matrix: csr_matrix) -> dict:
    """Tính số liệu sparsity cho matrix."""
    n_users, n_tours = matrix.shape
    nnz = matrix.nnz
    total = n_users * n_tours
    return {
        "n_users": n_users,
        "n_tours": n_tours,
        "non_zero_cells": nnz,
        "sparsity": round(1 - nnz / total, 4) if total > 0 else 0,
        "density_pct": round(nnz / total * 100, 2) if total > 0 else 0,
    }
