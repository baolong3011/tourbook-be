<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hotels', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->tinyInteger('rating')->nullable();
            $table->decimal('price_per_night', 12, 2);
            $table->string('image', 500)->nullable();
            $table->text('description')->nullable();
            $table->string('location');
            $table->text('address')->nullable();
            $table->json('amenities')->nullable();
            $table->string('contact_phone', 20)->nullable();
            $table->string('contact_email', 191)->nullable();
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hotels');
    }
};
