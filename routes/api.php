<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\HealthController;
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
    Route::post('/shops', [ShopController::class, 'store']);

    // scopeBindings: {member} phải thuộc {shop}, nếu không thì 404.
    Route::prefix('shops/{shop}')->middleware(EnterShop::class)->scopeBindings()->group(function () {
        Route::get('/', [ShopController::class, 'show']);

        Route::middleware('can:manage-shop,shop')->group(function () {
            Route::patch('/', [ShopController::class, 'update']);
            Route::get('/members', [ShopMemberController::class, 'index']);
            Route::post('/members', [ShopMemberController::class, 'store']);
            Route::delete('/members/{member}', [ShopMemberController::class, 'destroy']);
        });
    });
});
