<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sepay_transfers', function (Blueprint $table) {
            // SePay keeps the same transaction id across deliveries and retries.
            $table->unsignedBigInteger('sepay_id')->primary();
            $table->unsignedBigInteger('booking_id')->index();
            $table->unsignedBigInteger('amount_vnd');
            $table->string('bank_reference', 128)->nullable();
            $table->dateTime('transferred_at');
            $table->string('outcome', 32);
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sepay_transfers');
    }
};
