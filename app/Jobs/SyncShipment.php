<?php

namespace App\Jobs;

use App\Carriers\CarrierException;
use App\Carriers\CarrierGateway;
use App\Models\Shipment;
use App\Models\Shop;
use App\Shipments\ShipmentRecorder;
use App\Tenancy\ShopContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Hỏi lại GHN về một đơn, phòng khi có tin bị lạc. */
class SyncShipment implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 600];

    public function __construct(public int $shopId, public int $shipmentId) {}

    public function handle(ShopContext $context, CarrierGateway $gateway, ShipmentRecorder $recorder): void
    {
        $shop = Shop::findOrFail($this->shopId);

        $shipment = $context->run($shop, fn () => Shipment::with('carrierAccount.shop')->findOrFail($this->shipmentId));
        $account = $shipment->carrierAccount;

        try {
            // Gọi mạng ở ngoài transaction, để không giữ khóa database trong lúc chờ GHN.
            $update = $gateway->fetchShipment($account, $shipment->carrier_order_code);
        } catch (CarrierException $e) {
            if ($e->tokenRejected) {
                $context->run($shop, fn () => $account->update(['token_rejected_at' => now()]));
                $this->fail($e);

                return;
            }

            throw $e;
        }

        $context->run($shop, fn () => $recorder->apply($account, $update, 'sync'));
    }
}
