<?php

use App\Http\Controllers\Api\V1\Admin\AdminBackupController;
use App\Http\Controllers\Api\V1\Admin\AdminCodeController;
use App\Http\Controllers\Api\V1\Admin\AdminPlanController;
use App\Http\Controllers\Api\V1\Admin\AdminReportController;
use App\Http\Controllers\Api\V1\Admin\AdminUserController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CatalogController;
use App\Http\Controllers\Api\V1\CodeController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\DeviceController;
use App\Http\Controllers\Api\V1\MembershipController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\PlanController;
use App\Http\Controllers\Api\V1\PublicationController;
use App\Http\Controllers\Api\V1\ReaderController;
use App\Http\Controllers\Api\V1\SessionController;
use App\Http\Controllers\Api\V1\WebhookController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Headway Publications API Routes (Base prefix: /api)
|--------------------------------------------------------------------------
| Organized into two separate sections (100% same URLs & middleware):
|   PART 1: Public & Member APIs
|   PART 2: Admin & Master Admin (Super Admin) APIs
*/

/*
|--------------------------------------------------------------------------
| PART 1: PUBLIC & MEMBER APIs
|--------------------------------------------------------------------------
*/

// Razorpay Webhook (HMAC-SHA256 verified; exempt from CSRF)
Route::post('/webhook', [WebhookController::class, 'handle']);

// Public GET endpoints (No auth required)
Route::get('/health', function () {
    $dbOk = true;
    try {
        DB::select('SELECT 1');
    } catch (Throwable) {
        $dbOk = false;
    }

    return response()->json([
        'status' => $dbOk ? 'ok' : 'error',
        'app' => config('app.name'),
        'database' => $dbOk ? 'connected' : 'disconnected',
        'timestamp' => now()->toIso8601String(),
    ], $dbOk ? 200 : 503);
});
Route::get('/session', [SessionController::class, 'show']);
Route::get('/plans', [PlanController::class, 'index']);
Route::get('/catalog', [CatalogController::class, 'index']);
Route::get('/publications', [PublicationController::class, 'index']);
Route::get('/publications/groups', [PublicationController::class, 'groups']);
Route::get('/publications/{id}', [PublicationController::class, 'show']);

// Authenticated Member GET endpoints
Route::get('/dashboard', [DashboardController::class, 'show']);
Route::get('/membership', [MembershipController::class, 'show']);

// Protected watermarked book page image (signed token + active device + book grant)
Route::middleware(['headway.device'])->get('/page', [ReaderController::class, 'page']);

// Member state-changing POST endpoints (Origin + X-CSRF-Token enforced in cookie mode)
Route::middleware(['headway.csrf'])->group(function () {
    // Authentication
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:30,15');
    Route::post('/verify-email', [AuthController::class, 'verifyEmail']);
    Route::post('/resend-verification', [AuthController::class, 'resendVerification']);
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword']);
    Route::post('/reset-password', [AuthController::class, 'resetPassword']);
    Route::post('/change-password', [AuthController::class, 'changePassword']);

    // Verified Member endpoints
    Route::middleware(['headway.verified'])->group(function () {
        // Promo & Gift Codes
        Route::post('/codes/quote', [CodeController::class, 'quote']);
        Route::post('/codes/redeem', [CodeController::class, 'redeem']);

        // Payments
        Route::post('/order', [PaymentController::class, 'createOrder']);
        Route::post('/payment/resume', [PaymentController::class, 'resume']);
        Route::post('/payment/verify', [PaymentController::class, 'verify']);
        Route::post('/payment/reconcile', [PaymentController::class, 'reconcile']);

        // Single-device binding
        Route::post('/activation-code', [DeviceController::class, 'generateCode']);
        Route::post('/activate', [DeviceController::class, 'activate']);
    });

    // Active-Device Reader endpoints
    Route::middleware(['headway.device'])->group(function () {
        Route::post('/page-token', [ReaderController::class, 'pageToken']);
        Route::post('/progress', [ReaderController::class, 'progress']);
        Route::post('/bookmark', [ReaderController::class, 'bookmark']);
    });
});

/*
|--------------------------------------------------------------------------
| PART 2: ADMIN & MASTER ADMIN (SUPER ADMIN) APIs
|--------------------------------------------------------------------------
*/

Route::prefix('admin')->group(function () {
    // Admin GET endpoints
    Route::middleware(['headway.admin'])->group(function () {
        Route::get('/summary', [AdminReportController::class, 'summary']);
        Route::get('/users', [AdminReportController::class, 'users']);
        Route::get('/orders', [AdminReportController::class, 'orders']);
        Route::get('/audit', [AdminReportController::class, 'audit']);
        Route::get('/report', [AdminReportController::class, 'report']); // Legacy combined report
    });

    // Master Admin (Super Admin) GET endpoints
    Route::middleware(['headway.master'])->group(function () {
        Route::get('/codes', [AdminCodeController::class, 'index']);
    });

    // Admin & Master Admin state-changing POST endpoints (CSRF enforced in cookie mode)
    Route::middleware(['headway.csrf'])->group(function () {
        // Admin endpoints
        Route::middleware(['headway.admin'])->group(function () {
            Route::post('/plan', [AdminPlanController::class, 'update']);
            Route::post('/user', [AdminUserController::class, 'action']);
            Route::post('/backup', [AdminBackupController::class, 'download']);
        });

        // Master Admin (Super Admin) Promo/Gift Code endpoints
        Route::middleware(['headway.master'])->group(function () {
            Route::get('/codes/list', [AdminCodeController::class, 'index']);
            Route::post('/codes', [AdminCodeController::class, 'store']);
            Route::post('/codes/toggle', [AdminCodeController::class, 'toggle']);
            Route::post('/codes/update', [AdminCodeController::class, 'update']);
        });
    });
});
