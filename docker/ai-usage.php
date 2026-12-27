<?php

// Only provision these additive tables on the validated production TiDB connection.
require __DIR__.'/preflight.php';
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
try {
    $migration = require __DIR__.'/../database/migrations/2026_12_29_000001_create_ai_usage_tables.php';
    $migration->up();
    Illuminate\Support\Facades\DB::table('ai_usage_limits')->select('id', 'minute_count')->limit(1)->get();
    Illuminate\Support\Facades\DB::table('ai_usage_logs')->select('id', 'tokens_out')->limit(1)->get();
    fwrite(STDERR, "TourBook AI usage ready\n");
} catch (Throwable $e) {
    fwrite(STDERR, "TourBook AI usage unavailable\n");
    exit(1);
}
