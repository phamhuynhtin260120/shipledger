<?php

namespace Tests;

use App\Enums\Role;
use App\Models\Shop;
use App\Models\User;
use App\Tenancy\ShopContext;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Test không bao giờ được gọi ra Internet thật.
        Http::preventStrayRequests();
    }

    /** Chủ bảng tạo bảng, còn bản thân test chạy bằng tài khoản ứng dụng. */
    protected function migrateFreshUsing(): array
    {
        return ['--database' => 'pgsql_owner'];
    }

    protected function createMember(Shop $shop, Role $role = Role::Owner): User
    {
        $user = User::factory()->create();
        $shop->members()->create(['user_id' => $user->id, 'role' => $role]);

        return $user;
    }

    protected function inShop(Shop $shop, Closure $callback): mixed
    {
        return app(ShopContext::class)->run($shop, $callback);
    }
}
