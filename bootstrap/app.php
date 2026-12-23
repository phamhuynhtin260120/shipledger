<?php

use App\Http\Middleware\AddRequestId;
use App\Http\Middleware\EnterShop;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // Webhook không dùng phiên đăng nhập hay CSRF, nên nằm riêng.
        then: fn () => Route::group([], __DIR__.'/../routes/webhooks.php'),
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(AddRequestId::class);

        // Trên Cloud Run, ứng dụng đứng sau máy chủ của Google. Cần đọc đúng IP người dùng và https.
        $middleware->trustProxies(
            at: '*',
            headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO,
        );

        // Trang React đăng nhập bằng cookie phiên, có chống CSRF.
        $middleware->statefulApi();

        // Phải chọn shop trước khi Laravel tìm {case}, {shipment}... trong database.
        $middleware->prependToPriorityList(SubstituteBindings::class, EnterShop::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*', 'webhooks/*') || $request->expectsJson(),
        );

        // Lỗi SQL mặc định in cả giá trị, có thể là số điện thoại người mua. Chỉ ghi câu SQL.
        $exceptions->report(function (QueryException $e): false {
            Log::error('Database error', [
                'sqlstate' => $e->getCode(),
                'sql' => $e->getSql(),
                'at' => $e->getFile().':'.$e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]);

            return false;
        });
    })->create();
