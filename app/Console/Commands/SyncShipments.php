<?php

namespace App\Console\Commands;

use App\Enums\CodStatus;
use App\Enums\ShipmentStatus;
use App\Jobs\SyncShipment;
use App\Models\Shipment;
use App\Models\Shop;
use App\Tenancy\ShopContext;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('shipments:sync')]
#[Description('Hỏi lại GHN về các đơn chưa xong hoặc chưa nhận đủ tiền')]
class SyncShipments extends Command
{
    public function handle(ShopContext $context): int
    {
        $count = 0;

        foreach (Shop::query()->lazyById() as $shop) {
            $context->run($shop, function () use ($shop, &$count): void {
                $ids = Shipment::query()
                    ->whereHas('carrierAccount', fn ($account) => $account->whereNull('token_rejected_at'))
                    ->where(fn ($query) => $query
                        ->whereNotIn('status', [
                            ShipmentStatus::Delivered, ShipmentStatus::Returned, ShipmentStatus::Cancelled,
                        ])
                        ->orWhere(fn ($delivered) => $delivered
                            ->where('status', ShipmentStatus::Delivered)
                            ->whereNotIn('cod_status', [CodStatus::None, CodStatus::Reconciled])))
                    ->pluck('id');

                $ids->each(fn (int $id) => SyncShipment::dispatch($shop->id, $id));
                $count += $ids->count();
            });
        }

        $this->info("Đã xếp {$count} đơn vào hàng đợi.");

        return self::SUCCESS;
    }
}
