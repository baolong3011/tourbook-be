<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * user_interactions — track hành vi người dùng cho Recommendation System.
 *
 * Loại tương tác + weight (implicit feedback cho CF):
 *   - view          → 1.0
 *   - search_click  → 1.5
 *   - favorite      → 3.0
 *   - booking       → 5.0  (mạnh nhất)
 *
 * Lưu nhiều rows cho cùng cặp (user, tour) — KHÔNG UNIQUE để giữ history.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_interactions', function (Blueprint $table) {
            $table->id();

            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete();

            $table->foreignId('tour_id')
                ->constrained('tours')
                ->cascadeOnDelete();

            $table->enum('interaction_type', [
                'view',
                'search_click',
                'favorite',
                'unfavorite',
                'booking',
            ]);

            // Weight dùng cho thuật toán RecSys
            $table->decimal('weight', 4, 2)->default(1.0);

            // Metadata phụ (vd: search keyword, source page) — JSON nhẹ
            $table->json('meta')->nullable();

            $table->timestamps();

            // Index cho query nhanh khi train model
            $table->index(['user_id', 'tour_id']);
            $table->index(['user_id', 'created_at']);
            $table->index('interaction_type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_interactions');
    }
};
