<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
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
    
    // Authentication routes
    Route::post('/auth/login', [AuthController::class, 'login']);
    Route::post('/auth/register', [AuthController::class, 'register']);
    
    // Public tour routes
    Route::get('/tours', [TourController::class, 'index']);
    Route::get('/tours/featured', [TourController::class, 'featured']);
    Route::get('/tours/{id}', [TourController::class, 'show']);
    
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
    Route::get('/tours/{tourId}/reviews', [ReviewController::class, 'tourReviews']);
    
    // Contact routes
    Route::post('/contact', [ContactController::class, 'sendContact']);
    
});

// User routes (no authentication required)
Route::prefix('v1')->group(function () {
    
    // Authentication routes
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::put('/auth/profile', [AuthController::class, 'updateProfile']);
    
    // User booking routes
    Route::get('/bookings/my', [BookingController::class, 'myBookings']);
    Route::post('/bookings', [BookingController::class, 'store']);
    Route::get('/bookings/{id}', [BookingController::class, 'show']);
    
    // User review routes
    Route::get('/reviews/my', [ReviewController::class, 'myReviews']);
    Route::post('/reviews', [ReviewController::class, 'store']);
    Route::put('/reviews/{id}', [ReviewController::class, 'update']);
    Route::delete('/reviews/{id}', [ReviewController::class, 'destroy']);
    
});

// Admin routes (no authentication required)
Route::prefix('v1/admin')->group(function () {

    // File upload
    Route::post('/upload/image', [UploadController::class, 'image']);

    // Dashboard
    Route::get('/dashboard', [DashboardController::class, 'index']);
    
    // Tour management
    Route::apiResource('tours', TourController::class);
    
    // Hotel management
    Route::apiResource('hotels', HotelController::class);
    
    // Category management
    Route::apiResource('categories', CategoryController::class);
    
    // Vehicle management
    Route::apiResource('vehicles', VehicleController::class);

    // User management
    Route::apiResource('users', UserController::class);
    
    // Booking management
    Route::apiResource('bookings', BookingController::class);
    Route::get('/bookings/statistics', [BookingController::class, 'statistics']);
    
    // Review management
    Route::apiResource('reviews', ReviewController::class);
    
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
