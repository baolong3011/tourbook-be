<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 8 — Semantic Embedding cho Tour.
 *
 * Lưu vector embedding (768 chiều, sinh từ Gemini text-embedding-004) vào
 * cột JSON trong bảng tours. Recommender Python sẽ load thẳng từ DB,
 * không cần re-call Gemini mỗi lần restart.
 *
 * 3 cột:
 *   - embedding              JSON   — array float 768 chiều
 *   - embedding_model        VARCHAR — tên model đã dùng (vd "text-embedding-004")
 *   - embedding_updated_at   TIMESTAMP — lần sinh gần nhất
 *
 * Workflow:
 *   1. Khi admin tạo/sửa tour → trigger script generate_embeddings.py
 *      hoặc Laravel call POST :8001/embed/tour/{id}
 *   2. Script idempotent — skip tour đã có embedding cùng model
 *   3. Recommender startup load tất cả tours có embedding != NULL
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tours', function (Blueprint $table) {
            $table->json('embedding')->nullable()->after('itinerary');
            $table->string('embedding_model', 64)->nullable()->after('embedding');
            $table->timestamp('embedding_updated_at')->nullable()->after('embedding_model');

            // Index để query nhanh: "tour nào chưa có embedding"
            $table->index('embedding_updated_at');
        });
    }

    public function down(): void
    {
        Schema::table('tours', function (Blueprint $table) {
            $table->dropIndex(['embedding_updated_at']);
            $table->dropColumn(['embedding', 'embedding_model', 'embedding_updated_at']);
        });
    }
};
