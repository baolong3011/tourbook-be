<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: static function () {
            // Public media must not start sessions or write session cookies.
            \Illuminate\Support\Facades\Route::get('/storage/{folder}/{file}',
                [\App\Http\Controllers\UploadController::class, 'show'])
                ->where('folder', 'tours|hotels|users|reviews')
                ->where('file', '[a-f0-9-]{36}\.(jpg|png|webp|gif)');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo(fn ($request) => $request->is('api/*') ? null : '/');
        $middleware->alias([
            'active' => \App\Http\Middleware\ActiveAccount::class,
            'admin' => \App\Http\Middleware\AdminMiddleware::class,
            'vercel' => \App\Http\Middleware\VercelOnly::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn ($request) => $request->is('api/*') || $request->expectsJson());
        $exceptions->render(function (\Illuminate\Auth\AuthenticationException $exception, $request) {
            if ($request->is('api/*')) {
                return response()->json(['success' => false, 'message' => 'Vui lòng đăng nhập lại.'], 401);
            }
        });
    })->create();
