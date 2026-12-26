<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('booking_admin_events')) {
            return;
        }
        Schema::create('booking_admin_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('booking_id');
            $table->unsignedBigInteger('admin_id');
            $table->string('action', 24);
            $table->string('from_status', 24);
            $table->string('to_status', 24);
            $table->string('from_payment', 24);
            $table->string('to_payment', 24);
            $table->decimal('order_total', 12, 2);
            $table->string('reason', 500)->nullable();
            $table->dateTime('created_at');
            $table->index(['booking_id', 'id']);
        });
    }

    // Keep the audit trail if application code is rolled back.
    public function down(): void {}
};
