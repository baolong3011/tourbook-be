"""
Tiền xử lý text tiếng Việt cho TF-IDF.

Bao gồm:
- Lowercase
- Bỏ punctuation, số, special chars
- Loại Vietnamese stopwords (vd: "và", "của", "là", "có"...)
- Trim multiple whitespaces
"""
import re
import string
import unicodedata

# Stopwords tiếng Việt phổ biến — chọn lọc cho domain du lịch (giữ lại từ có nghĩa)
VIETNAMESE_STOPWORDS = {
    # Connectors
    "và", "hoặc", "nhưng", "vì", "do", "nên", "rồi", "thì", "mà", "với",
    "của", "bằng", "qua", "trong", "ngoài", "trên", "dưới", "giữa", "sau", "trước",
    # Articles / particles
    "là", "có", "không", "được", "phải", "đã", "đang", "sẽ", "vừa", "mới",
    "rất", "khá", "hơi", "quá", "lắm", "thật", "chỉ", "cũng", "đều", "vẫn",
    # Pronouns
    "tôi", "bạn", "chúng", "ta", "ấy", "đó", "này", "kia", "đây", "đấy",
    "mình", "anh", "chị", "em", "ông", "bà",
    # Numbers / quantity (giữ lại "ngày", "đêm" vì có nghĩa du lịch)
    "một", "hai", "ba", "bốn", "năm", "sáu", "bảy", "tám", "chín", "mười",
    "vài", "nhiều", "ít", "mọi", "tất", "cả",
    # Time / aux
    "khi", "lúc", "giờ", "ngay", "bây", "chiếc", "cái", "con", "người",
    "ai", "gì", "nào", "đâu", "sao", "thế",
    # Common verbs (vague)
    "đi", "đến", "về", "ra", "vào", "lên", "xuống", "qua", "lại",
    "cho", "lấy", "thấy", "biết", "muốn", "cần", "nên",
    # Misc
    "thường", "luôn", "hay", "bao", "giờ", "lần", "lúc", "lượt",
}


def remove_accents(text: str) -> str:
    """Bỏ dấu tiếng Việt (vd: 'phú quốc' → 'phu quoc')."""
    nfkd = unicodedata.normalize("NFKD", text)
    return "".join(c for c in nfkd if not unicodedata.combining(c)).replace("đ", "d").replace("Đ", "D")


def clean_text(text: str, remove_stopwords: bool = True, keep_accents: bool = True) -> str:
    """
    Pipeline xử lý 1 text:
    1. Lowercase
    2. Bỏ punctuation + digits
    3. Optional: bỏ accents (mặc định giữ vì tiếng Việt cần dấu)
    4. Split → loại stopwords → join

    Args:
        text: chuỗi input
        remove_stopwords: True để loại stopwords
        keep_accents: True để giữ dấu tiếng Việt

    Returns:
        Chuỗi đã xử lý (các token cách nhau bằng space)
    """
    if not text or not isinstance(text, str):
        return ""

    # 1. Lowercase
    text = text.lower()

    # 2. Replace digits, punctuation với space
    text = re.sub(r"[\d]+", " ", text)
    text = text.translate(str.maketrans(string.punctuation, " " * len(string.punctuation)))
    # Vietnamese-specific punctuation
    text = re.sub(r"[…«»""''•·–—]", " ", text)

    # 3. Optional: bỏ accents
    if not keep_accents:
        text = remove_accents(text)

    # 4. Split, filter stopwords + short tokens
    tokens = text.split()
    if remove_stopwords:
        tokens = [t for t in tokens if t not in VIETNAMESE_STOPWORDS and len(t) > 1]
    else:
        tokens = [t for t in tokens if len(t) > 1]

    return " ".join(tokens)


def clean_corpus(texts: list[str]) -> list[str]:
    """Apply clean_text cho cả list."""
    return [clean_text(t) for t in texts]
