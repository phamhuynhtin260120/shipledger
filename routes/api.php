<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CarrierAccountController;
use App\Http\Controllers\CaseController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\PayoutController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ReturnController;
use App\Http\Controllers\ShipmentController;
use App\Http\Controllers\ShopController;
use App\Http\Controllers\ShopMemberController;
use App\Http\Middleware\EnterShop;
use Illuminate\Support\Facades\Route;

Route::get('/health/ready', [HealthController::class, 'ready']);

Route::middleware('throttle:20,1')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
});

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::get('/payout-template', [PayoutController::class, 'template']);
    Route::post('/shops', [ShopController::class, 'store']);

    // scopeBindings: {member} phải thuộc {shop}, nếu không thì 404.
    Route::prefix('shops/{shop}')->middleware(EnterShop::class)->scopeBindings()->group(function () {
        Route::get('/', [ShopController::class, 'show']);

        Route::middleware('can:confirm-returns,shop')->group(function () {
            Route::get('/returns', [ReturnController::class, 'index']);
            Route::post('/returns', [ReturnController::class, 'store']);
        });

        Route::middleware('can:handle-cases,shop')->group(function () {
            Route::get('/cases', [CaseController::class, 'index']);
            Route::get('/cases/{case}', [CaseController::class, 'show']);
            Route::patch('/cases/{case}', [CaseController::class, 'update']);
            Route::post('/cases/{case}/close', [CaseController::class, 'close']);
            Route::get('/shipments', [ShipmentController::class, 'index']);
            Route::post('/shipments/import', [ShipmentController::class, 'import']);
            Route::get('/shipments/{shipment}', [ShipmentController::class, 'show']);
            Route::patch('/shipments/{shipment}', [ShipmentController::class, 'update']);
        });

        Route::middleware('can:record-payouts,shop')->group(function () {
            Route::get('/payouts', [PayoutController::class, 'index']);
            Route::post('/payouts', [PayoutController::class, 'store']);
            Route::get('/payouts/{payout}', [PayoutController::class, 'show']);
            Route::patch('/payouts/{payout}', [PayoutController::class, 'update']);
        });

        Route::get('/report', ReportController::class)->middleware('can:view-report,shop');

        Route::middleware('can:manage-shop,shop')->group(function () {
            Route::get('/carrier-accounts/ghn', [CarrierAccountController::class, 'show']);
            Route::put('/carrier-accounts/ghn', [CarrierAccountController::class, 'update']);
            Route::patch('/', [ShopController::class, 'update']);
            Route::get('/members', [ShopMemberController::class, 'index']);
            Route::post('/members', [ShopMemberController::class, 'store']);
            Route::delete('/members/{member}', [ShopMemberController::class, 'destroy']);
        });
    });
});
