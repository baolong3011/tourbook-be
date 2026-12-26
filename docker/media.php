<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Render only. Never run application migrations or touch existing business tables.
require __DIR__.'/preflight.php';
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!Schema::hasTable('tourbook_media')) {
    DB::statement('CREATE TABLE IF NOT EXISTS tourbook_media (
        path VARCHAR(100) PRIMARY KEY, content MEDIUMBLOB NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )');
    // Check binary round-trip without leaving a fixture in the database.
    DB::beginTransaction();
    try {
        $sample = random_bytes(4096);
        $key = 'probe/'.bin2hex(random_bytes(16));
        DB::table('tourbook_media')->insert(['path' => $key, 'content' => $sample]);
        if (DB::table('tourbook_media')->where('path', $key)->value('content') !== $sample) {
            throw new RuntimeException('Media storage check failed');
        }
    } finally {
        DB::rollBack();
    }
}
