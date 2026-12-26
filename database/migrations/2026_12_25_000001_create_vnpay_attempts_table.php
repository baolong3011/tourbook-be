<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vnpay_attempts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('booking_id')->index();
            $table->string('reference', 40)->unique();
            $table->unsignedBigInteger('amount');
            $table->string('state', 20)->default('pending');
            $table->string('transaction_no', 20)->nullable()->unique();
            $table->string('response_code', 2)->nullable();
            $table->string('transaction_status', 2)->nullable();
            $table->ipAddress('client_ip');
            $table->dateTime('expires_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vnpay_attempts');
    }
};
