<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tours', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('description');
            $table->string('destination');
            $table->integer('duration')->comment('Số ngày');
            $table->decimal('base_price', 12, 2);
            $table->integer('max_participants');
            $table->integer('available_slots');
            $table->json('images')->nullable();
            $table->json('highlights')->nullable();
            $table->json('itinerary')->nullable();
            $table->date('departure_date');
            $table->date('return_date');
            $table->unsignedBigInteger('vehicle_id');
            $table->unsignedBigInteger('category_id');
            $table->boolean('featured')->default(false);
            $table->enum('status', ['active', 'inactive', 'cancelled', 'full'])->default('active');
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->index('vehicle_id');
            $table->index('category_id');
            $table->index('created_by');
            $table->index('status');
            $table->index('featured');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tours');
    }
};
