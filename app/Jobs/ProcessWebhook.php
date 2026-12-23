<?php

namespace App\Jobs;

use App\Carriers\CarrierGateway;
use App\Models\Shop;
use App\Models\WebhookMessage;
use App\Shipments\ShipmentRecorder;
use App\Tenancy\ShopContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class ProcessWebhook implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public function __construct(public int $shopId, public int $messageId) {}

    public function handle(ShopContext $context, CarrierGateway $gateway, ShipmentRecorder $recorder): void
    {
        $context->run(Shop::findOrFail($this->shopId), function () use ($gateway, $recorder): void {
            $message = WebhookMessage::query()->lockForUpdate()->findOrFail($this->messageId);

            if ($message->processed_at !== null) {
                return;
            }

            $recorder->apply($message->carrierAccount, $gateway->parseWebhook($message->payload), 'webhook');

            $message->update([
                'processed_at' => now(),
                'attempts' => $this->attempts(),
                'error' => null,
            ]);
        });
    }

    /** Hết số lần thử. Chỉ lưu loại lỗi, vì nội dung lỗi có thể chứa dữ liệu người mua. */
    public function failed(?Throwable $exception): void
    {
        $shop = Shop::findOrFail($this->shopId);

        app(ShopContext::class)->run($shop, fn () => WebhookMessage::whereKey($this->messageId)->update([
            'attempts' => $this->tries,
            'error' => $exception === null ? 'unknown' : class_basename($exception),
        ]));
    }
}
