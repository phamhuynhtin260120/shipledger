<?php

namespace Database\Seeders;

use App\Carriers\CarrierUpdate;
use App\Carriers\GhnStatus;
use App\Enums\Role;
use App\Models\CarrierAccount;
use App\Models\Shop;
use App\Models\User;
use App\Shipments\ShipmentRecorder;
use App\Tenancy\ShopContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use RuntimeException;

/** Dữ liệu mẫu để thử trên máy: ba đơn A, B, C trong bản thiết kế, và một đơn bình thường D. */
class DatabaseSeeder extends Seeder
{
    public function run(ShopContext $context, ShipmentRecorder $recorder): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Dữ liệu mẫu chỉ dùng trên máy cá nhân.');
        }

        if (User::where('email', 'owner@example.com')->exists()) {
            $this->command?->info('Dữ liệu mẫu đã có sẵn.');

            return;
        }

        $shop = Shop::create(['name' => 'Tiệm Mẫu']);

        foreach (Role::cases() as $role) {
            $user = User::factory()->create(['name' => "Mẫu {$role->value}", 'email' => "{$role->value}@example.com"]);
            $shop->members()->create(['user_id' => $user->id, 'role' => $role]);
        }

        $context->run($shop, function () use ($shop, $recorder): void {
            $account = $shop->ghnAccount()->create([
                'environment' => 'staging',
                'carrier_shop_id' => '1',
                'token' => 'token-mau-khong-goi-duoc-ghn',
                'webhook_key_hash' => hash('sha256', Str::random(40)),
                'webhook_secret_hash' => hash('sha256', Str::random(40)),
                'default_goods_cost' => 180000,
            ]);

            $this->shipment($recorder, $account, 'A', 6, [['delivering', 1, 42000]]);
            $this->shipment($recorder, $account, 'B', 9, [['delivered', 5, null]]);
            $this->shipment($recorder, $account, 'C', 9, [['returned', 3, null]]);
            $this->shipment($recorder, $account, 'D', 2, [['transporting', 1, null]]);
        });

        Artisan::call('cases:scan');
    }

    /** @param  list<array{string, int, int|null}>  $changes  trạng thái, số ngày trước, phí mới */
    private function shipment(ShipmentRecorder $recorder, CarrierAccount $account, string $code, int $daysAgo, array $changes): void
    {
        $base = ['orderCode' => "GHN-{$code}", 'clientOrderCode' => "DON-{$code}"];

        $recorder->apply($account, new CarrierUpdate(
            ...$base,
            occurredAt: CarbonImmutable::now()->subDays($daysAgo),
            isCreation: true,
            carrierStatus: 'ready_to_pick',
            status: GhnStatus::group('ready_to_pick'),
            cod: 330000,
            fee: 30000,
            weight: 500,
            buyerName: "Khách {$code}",
            buyerPhone: '0900000000',
        ), 'webhook');

        foreach ($changes as [$status, $changedDaysAgo, $fee]) {
            $recorder->apply($account, new CarrierUpdate(
                ...$base,
                occurredAt: CarbonImmutable::now()->subDays($changedDaysAgo),
                carrierStatus: $status,
                status: GhnStatus::group($status),
                fee: $fee,
            ), 'webhook');
        }
    }
}
