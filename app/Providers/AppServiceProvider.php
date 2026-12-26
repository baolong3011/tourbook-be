<?php

namespace App\Providers;

use Carbon\Carbon;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        \Illuminate\Support\Facades\Mail::extend('gmail_api',
            static fn (array $config) => new \App\Services\GmailTransport($config)
        );
        // Web requests share the Next.js server's IP. Give each account its own limit.
        RateLimiter::for('account', function (Request $request) {
            $login = $request->is('api/v1/auth/login');
            $email = $request->input('email');
            $key = $request->path().':'.$request->ip();
            return [
                Limit::perMinute($login ? 60 : 30)->by($key),
                Limit::perMinute($login ? 10 : 6)->by($key.':'.strtolower(is_string($email) ? $email : '')),
            ];
        });

        // Serialize datetime kèm timezone offset (+07:00) thay vì UTC (Z).
        // → Frontend đọc raw API thấy đúng giờ Việt Nam.
        // new Date(...) ở browser vẫn parse đúng cả 2 format.
        Carbon::serializeUsing(function ($date) {
            return $date->format('Y-m-d\TH:i:sP'); // vd: 2026-06-01T15:46:06+07:00
        });
    }
}
