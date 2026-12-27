<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AiUsageController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\TourController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\HotelController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\VehicleController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\UploadController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\DestinationController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InteractionController;
use App\Http\Controllers\RecommendationController;
use App\Http\Controllers\VnpayIpnController;
use App\Http\Controllers\VnpayCheckoutController;
use App\Http\Controllers\SepayController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

// Public routes
Route::prefix('v1')->group(function () {
    // User-triggered readiness probe. Render's own /up stays independent of TiDB.
    Route::get('/ready', static function () {
        // Laravel connects at most twice here, so this answers within about four seconds.
        ini_set('mysqlnd.net_read_timeout', '2');
        try {
            \Illuminate\Support\Facades\DB::connection()->getPdo();
            \Illuminate\Support\Facades\DB::selectOne('SELECT 1');
        } catch (\PDOException) {
            return response()->json(['ready' => false], 503, ['Cache-Control' => 'no-store']);
        }
        return response()->json(['ready' => true], 200, ['Cache-Control' => 'no-store']);
    });

    Route::get('/payments/vnpay/ipn', VnpayIpnController::class);
    Route::post('/payments/sepay/webhook', [SepayController::class, 'webhook']);
    
    // Authentication routes
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:account');
    Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:account');
    
    // Chatbot limits. Only the web server on Vercel may call these.
    Route::prefix('chat/usage')->middleware('vercel')->group(function () {
        Route::post('/', [AiUsageController::class, 'reserve']);
        Route::post('/canned', [AiUsageController::class, 'canned']);
        Route::post('/{id}', [AiUsageController::class, 'finish'])->where('id', '[0-9]{1,18}');
    });

    // Public tour routes
    Route::get('/tours', [TourController::class, 'index']);
    Route::get('/tours/featured', [TourController::class, 'featured']);
    Route::get('/tours/search/suggestions', [TourController::class, 'suggestions']);
    Route::get('/tours/{id}', [TourController::class, 'show']);
    Route::get('/tours/{id}/availability', [TourController::class, 'availability']);
    Route::get('/tours/{id}/related', [TourController::class, 'related']);

    Route::get('/tours/{id}/similar', [RecommendationController::class, 'similar']);

    // Public destinations + home bundle
    Route::get('/destinations', [DestinationController::class, 'index']);
    Route::get('/home', [HomeController::class, 'index']);
    
    // Public hotel routes
    Route::get('/hotels', [HotelController::class, 'index']);
    Route::get('/hotels/{id}', [HotelController::class, 'show']);
    
    // Public category routes
    Route::get('/categories', [CategoryController::class, 'index']);
    Route::get('/categories/{id}', [CategoryController::class, 'show']);
    
    // Public vehicle routes
    Route::get('/vehicles', [VehicleController::class, 'index']);
    Route::get('/vehicles/{id}', [VehicleController::class, 'show']);
    
    // Public review routes
    Route::get('/reviews', [ReviewController::class, 'index']);
    Route::get('/tours/{tourId}/reviews', [ReviewController::class, 'tourReviews'])->whereNumber('tourId');
    
    // Contact routes
    Route::post('/contact', [ContactController::class, 'sendContact']);
    
});

// Authenticated accounts
Route::prefix('v1')->middleware(['auth:sanctum', 'active'])->group(function () {
    
    // Authentication routes
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::put('/auth/profile', [AuthController::class, 'updateProfile']);
    
    // User booking routes
    Route::get('/bookings/my', [BookingController::class, 'myBookings']);
    Route::get('/bookings/sepay-options', [SepayController::class, 'options']);
    Route::get('/bookings/sepay-updates', [SepayController::class, 'updates']);
    Route::get('/bookings/{id}/sepay', [SepayController::class, 'status'])->whereNumber('id');
    Route::get('/bookings/{id}/sepay/qr', [SepayController::class, 'qr'])->whereNumber('id');
    Route::post('/bookings/{id}/vnpay', [VnpayCheckoutController::class, 'retry'])->whereNumber('id');
    Route::get('/bookings/vnpay/{reference}', [VnpayCheckoutController::class, 'result'])->whereAlphaNumeric('reference');
    Route::post('/bookings', [BookingController::class, 'store']);
    Route::post('/bookings/with-passengers', [BookingController::class, 'store'])->name('bookings.passengers');
    Route::post('/bookings/{id}/cancel', [BookingController::class, 'cancel'])->whereNumber('id');
    Route::get('/bookings/{id}', [BookingController::class, 'show']);
    
    // User review routes
    Route::get('/reviews/my', [ReviewController::class, 'myReviews']);
    Route::post('/reviews', [ReviewController::class, 'store']);
    Route::put('/reviews/{id}', [ReviewController::class, 'update']);
    Route::delete('/reviews/{id}', [ReviewController::class, 'destroy']);

    // Interaction tracking (cho Recommendation System)
    Route::post('/interactions/track', [InteractionController::class, 'track']);
    Route::get('/interactions/user/{userId}', [InteractionController::class, 'userHistory']);
    Route::get('/interactions/stats', [InteractionController::class, 'stats'])->middleware('admin');

    // Recommendation (proxy → Python service)
    Route::get('/recommendations/me', [RecommendationController::class, 'forMe']);

});

// Administration
Route::prefix('v1/admin')->middleware(['auth:sanctum', 'active', 'admin'])->group(function () {

    // File upload
    Route::post('/upload/image', [UploadController::class, 'image']);

    // Tour management
    Route::apiResource('tours', TourController::class);
    
    // Hotel management
    Route::apiResource('hotels', HotelController::class);
    
    // Category management
    Route::apiResource('categories', CategoryController::class);
    
    // Vehicle management
    Route::apiResource('vehicles', VehicleController::class);

    // User management
    Route::apiResource('users', UserController::class)->except('store');
    
    // Booking management
    Route::get('/bookings/statistics', [BookingController::class, 'statistics']);
    Route::get('/bookings/passengers', [BookingController::class, 'passengers']);
    Route::get('/bookings/reconciliation', [BookingController::class, 'reconciliation']);
    Route::post('/bookings/{id}/sepay-recheck', [SepayController::class, 'recheck'])->whereNumber('id');
    Route::apiResource('bookings', BookingController::class);
    
    // Review management
    Route::put('/reviews/{id}/status', [ReviewController::class, 'moderate'])->whereNumber('id');
    Route::apiResource('reviews', ReviewController::class)->only(['index', 'show', 'destroy']);
    
    // Chatbot statistics
    Route::get('/ai-usage', [AiUsageController::class, 'summary']);

    // Dashboard
    Route::get('/dashboard', [DashboardController::class, 'index']);
    Route::get('/dashboard/statistics', [DashboardController::class, 'statistics']);
    
});

// Fallback route
Route::fallback(function () {
    return response()->json([
        'success' => false,
        'message' => 'API endpoint not found'
    ], 404);
});
