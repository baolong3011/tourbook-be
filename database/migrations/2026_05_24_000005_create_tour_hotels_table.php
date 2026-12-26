<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tour_hotels', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tour_id');
            $table->unsignedBigInteger('hotel_id');
            $table->boolean('is_default')->default(false);
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['tour_id', 'hotel_id'], 'unique_tour_hotel');
            $table->index('hotel_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tour_hotels');
    }
};
