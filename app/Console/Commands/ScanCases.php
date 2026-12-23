<?php

namespace App\Console\Commands;

use App\Cases\CaseDetector;
use App\Enums\CaseStatus;
use App\Enums\CodStatus;
use App\Enums\ReturnStatus;
use App\Enums\ShipmentStatus;
use App\Models\Shipment;
use App\Models\Shop;
use App\Tenancy\ShopContext;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** L1 và L4 phụ thuộc thời gian: không có tin nào tới thì vẫn phải kiểm tra mỗi ngày. */
#[Signature('cases:scan')]
#[Description('Kiểm tra các đơn quá hạn và mở vụ việc')]
class ScanCases extends Command
{
    public function handle(ShopContext $context, CaseDetector $detector): int
    {
        foreach (Shop::query()->lazyById() as $shop) {
            $ids = $context->run($shop, fn () => Shipment::query()
                ->where(fn ($query) => $query
                    ->where(fn ($unpaid) => $unpaid
                        ->where('status', ShipmentStatus::Delivered)
                        ->whereNotIn('cod_status', [CodStatus::None, CodStatus::Reconciled]))
                    ->orWhere(fn ($returned) => $returned
                        ->where('status', ShipmentStatus::Returned)
                        ->where('return_status', ReturnStatus::Awaiting))
                    ->orWhereHas('cases', fn ($cases) => $cases->whereIn('status', CaseStatus::active())))
                ->pluck('id'));

            // Chia nhỏ transaction, để một shop nhiều đơn không giữ khóa quá lâu.
            foreach ($ids->chunk(100) as $chunk) {
                $context->run($shop, fn () => Shipment::query()->whereKey($chunk)->orderBy('id')->get()
                    ->each(fn (Shipment $shipment) => $detector->checkShipment($shipment)));
            }
        }

        $this->info('Đã kiểm tra xong.');

        return self::SUCCESS;
    }
}
