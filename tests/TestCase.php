<?php

namespace Tests;

use App\Enums\Role;
use App\Models\CarrierAccount;
use App\Models\Shipment;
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

    protected function connectGhn(Shop $shop): CarrierAccount
    {
        return $this->inShop($shop, fn () => $shop->ghnAccount()->create([
            'carrier_shop_id' => '12345',
            'environment' => 'staging',
            'token' => 'token-mau',
            'webhook_key_hash' => hash('sha256', "key-{$shop->id}"),
            'webhook_secret_hash' => hash('sha256', 'secret'),
        ]));
    }

    /** @param  array<string, mixed>  $attributes */
    protected function createShipment(Shop $shop, array $attributes = [], ?int $goodsCost = 180000): Shipment
    {
        return $this->inShop($shop, function () use ($shop, $attributes, $goodsCost): Shipment {
            $code = $attributes['carrier_order_code'] ?? 'GHN001';

            return $shop->shipments()->create([
                'order_id' => $shop->orders()->create(['code' => $code, 'goods_cost' => $goodsCost])->id,
                'carrier_account_id' => $shop->ghnAccount()->value('id'),
                'carrier_order_code' => $code,
                'expected_cod' => 330000,
                'cod_due' => 330000,
                'cod_status' => 'pending',
                'expected_fee' => 30000,
                'posted_at' => now()->subDays(10),
                ...$attributes,
            ]);
        });
    }
}
