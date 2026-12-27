<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('ai_usage_limits')) {
            Schema::create('ai_usage_limits', function (Blueprint $table) {
                $table->id();
                $table->date('day');
                // Salted hash of an account, a browser or an address. "site" is the whole website.
                $table->string('subject', 64);
                $table->unsignedInteger('day_count')->default(0);
                $table->unsignedInteger('minute')->default(0);
                $table->unsignedInteger('minute_count')->default(0);
                $table->unique(['day', 'subject']);
            });
        }
        if (!Schema::hasTable('ai_usage_logs')) {
            Schema::create('ai_usage_logs', function (Blueprint $table) {
                $table->id();
                $table->dateTime('created_at')->index();
                $table->string('audience', 8);
                $table->string('subject', 64);
                // pending, answered, canned, refused, limited, failed
                $table->string('outcome', 12);
                // The function Gemini picked, or the reason for a limit or a failure. Never the question.
                $table->string('detail', 40)->nullable();
                $table->unsignedTinyInteger('calls')->default(0);
                $table->unsignedInteger('tokens_in')->default(0);
                $table->unsignedInteger('tokens_out')->default(0);
            });
        }
    }

    // Keep the statistics if application code is rolled back.
    public function down(): void {}
};
