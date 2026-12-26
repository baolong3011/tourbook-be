<?php

// Only provision this additive table on the validated production TiDB connection.
require __DIR__.'/preflight.php';
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
try {
    $migration = require __DIR__.'/../database/migrations/2026_12_28_000001_create_booking_admin_events.php';
    $migration->up();
    Illuminate\Support\Facades\DB::table('booking_admin_events')->select('id', 'admin_id', 'action')->limit(1)->get();
    fwrite(STDERR, "TourBook booking history ready\n");
} catch (Throwable $e) {
    fwrite(STDERR, "TourBook booking history unavailable\n");
    exit(1);
}
