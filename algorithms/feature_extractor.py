"""
Build feature matrix cho 100 tours — đầu vào của Content-Based Filtering.

Mỗi tour → 1 vector ~460 chiều gồm:
- Text TF-IDF (~400 chiều): title + description + highlights + destination + category_name
- Category one-hot (~7 chiều)
- Destination one-hot (~25 chiều cho top destinations)
- Numeric normalized (~3 chiều): price, duration, max_participants
"""
import json
from typing import Tuple

import numpy as np
import pandas as pd
from scipy.sparse import csr_matrix, hstack
from sklearn.feature_extraction.text import TfidfVectorizer
from sklearn.preprocessing import MinMaxScaler

from utils.text_cleaner import clean_text


def _build_text_corpus(tours_df: pd.DataFrame) -> list[str]:
    """
    Gộp các text fields của 1 tour thành 1 document cho TF-IDF.

    Weighting nhẹ: title × 2 (vì title quan trọng nhất),
    highlights × 2 (vì highlight thường là điểm độc đáo).
    """
    docs = []
    for _, row in tours_df.iterrows():
        parts = []

        # Title (×2 weight bằng cách lặp lại)
        title = row.get("title") or ""
        parts.append(title)
        parts.append(title)

        # Description
        parts.append(row.get("description") or "")

        # Destination (×2)
        dest = row.get("destination") or ""
        parts.append(dest)
        parts.append(dest)

        # Category name
        parts.append(row.get("category_name") or "")

        # Highlights (parse JSON nếu là string)
        hl = row.get("highlights")
        if isinstance(hl, str):
            try:
                hl_list = json.loads(hl)
            except json.JSONDecodeError:
                hl_list = []
        elif isinstance(hl, list):
            hl_list = hl
        else:
            hl_list = []
        # ×2 weight
        hl_text = " ".join(str(x) for x in hl_list)
        parts.append(hl_text)
        parts.append(hl_text)

        # Clean and join
        full_doc = " ".join(p for p in parts if p)
        docs.append(clean_text(full_doc))

    return docs


def build_features(tours_df: pd.DataFrame) -> Tuple[csr_matrix, dict]:
    """
    Build feature matrix cho danh sách tours.

    Args:
        tours_df: DataFrame với các cột id, title, description, destination,
                  duration, base_price, max_participants, highlights, category_id, category_name

    Returns:
        (feature_matrix, metadata):
            - feature_matrix: scipy sparse matrix shape (n_tours, n_features)
            - metadata: dict chứa info để debug (n_features_text, n_categories, ...)
    """
    n_tours = len(tours_df)
    if n_tours == 0:
        raise ValueError("tours_df is empty")

    # ─── 1. Text features (TF-IDF) ───
    text_corpus = _build_text_corpus(tours_df)
    tfidf = TfidfVectorizer(
        max_features=400,
        ngram_range=(1, 2),     # uni + bi-gram (vd: "phú quốc", "ngày đêm")
        min_df=2,                # term phải xuất hiện ≥2 tours
        max_df=0.85,             # bỏ term xuất hiện trong >85% tours (quá phổ biến)
        sublinear_tf=True,       # log-scale TF (giảm impact của term lặp nhiều)
    )
    text_matrix = tfidf.fit_transform(text_corpus)

    # ─── 2. Category one-hot ───
    cat_dummies = pd.get_dummies(tours_df["category_id"].fillna(0), prefix="cat")
    cat_matrix = csr_matrix(cat_dummies.values.astype(float))

    # ─── 3. Destination one-hot (chỉ top destinations để tránh sparse quá) ───
    # Lấy 20 destinations phổ biến nhất
    top_dests = tours_df["destination"].value_counts().head(20).index.tolist()
    dest_features = pd.DataFrame(index=tours_df.index)
    for d in top_dests:
        dest_features[f"dest_{d}"] = (tours_df["destination"] == d).astype(float)
    dest_matrix = csr_matrix(dest_features.values)

    # ─── 4. Numeric features (normalized) ───
    numeric_cols = ["base_price", "duration", "max_participants"]
    num_df = tours_df[numeric_cols].fillna(0).astype(float)
    scaler = MinMaxScaler()
    num_normalized = scaler.fit_transform(num_df)
    num_matrix = csr_matrix(num_normalized)

    # ─── 5. Concatenate horizontally ───
    feature_matrix = hstack([text_matrix, cat_matrix, dest_matrix, num_matrix], format="csr")

    metadata = {
        "n_tours": n_tours,
        "n_features_total": feature_matrix.shape[1],
        "n_features_text": text_matrix.shape[1],
        "n_features_category": cat_matrix.shape[1],
        "n_features_destination": dest_matrix.shape[1],
        "n_features_numeric": num_matrix.shape[1],
        "top_destinations": top_dests,
    }

    return feature_matrix, metadata
