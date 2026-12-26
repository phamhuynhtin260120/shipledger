<?php

namespace App\Shipments;

use App\Carriers\CarrierException;
use App\Carriers\CarrierGateway;
use App\Carriers\CarrierUpdate;
use App\Carriers\NewShipment;
use App\Enums\ShipmentRequestStatus;
use App\Models\Shipment;
use App\Models\ShipmentRequest;
use App\Models\Shop;
use App\Models\User;
use App\Tenancy\ShopContext;
use Illuminate\Validation\ValidationException;

/**
 * Tạo đơn bên hãng mà không bao giờ tạo hai lần. Ba bước, mỗi bước một transaction riêng:
 * lưu yêu cầu → gọi hãng (không giữ transaction) → ghi kết quả.
 * Phải gọi bên ngoài ShopContext.
 */
class ShipmentCreator
{
    public function __construct(
        private ShopContext $context,
        private CarrierGateway $gateway,
        private ShipmentRecorder $recorder,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @return int mã của vận đơn trong ShipLedger
     */
    public function create(Shop $shop, User $actor, array $data): int
    {
        $request = $this->context->run($shop, fn () => $this->reserve($shop, $actor, $data));

        return $request->shipment_id ?? $this->finish($shop, $request, function () use ($request): CarrierUpdate {
            $existing = $this->gateway->findOrderCode($request->carrierAccount, $request->code);

            // Đơn này không phải do ta tạo. Nếu cứ gửi, GHN sẽ trả về đơn cũ đó như thể vừa tạo xong.
            if ($existing !== null) {
                throw new CarrierException(
                    "GHN đã có đơn {$existing} mang mã này. Hãy đổi mã đơn, hoặc dùng \"Nhập đơn bằng mã\".",
                );
            }

            return $this->gateway->createShipment($request->carrierAccount, NewShipment::fromArray($request->payload));
        });
    }

    /** Gửi lại một yêu cầu chưa rõ kết quả, đúng nội dung và đúng mã cũ. */
    public function retry(Shop $shop, int $requestId): int
    {
        $request = $this->context->run($shop, fn () => $this->reopen($shop, $requestId));

        return $request->shipment_id ?? $this->finish($shop, $request, function () use ($request): CarrierUpdate {
            try {
                $existing = $this->gateway->findOrderCode($request->carrierAccount, $request->code);

                if ($existing !== null) {
                    return $this->gateway->fetchShipment($request->carrierAccount, $existing);
                }
            } catch (CarrierException $e) {
                // Chưa hỏi được thì vẫn chưa biết gì hơn lần trước.
                throw new CarrierException($e->getMessage(), $e->tokenRejected, outcomeUnknown: true);
            }

            return $this->gateway->createShipment($request->carrierAccount, NewShipment::fromArray($request->payload));
        });
    }

    /** @param  array<string, mixed>  $data */
    private function reserve(Shop $shop, User $actor, array $data): ShipmentRequest
    {
        $account = $shop->ghnAccount ?? $this->fail('Shop chưa kết nối GHN.');
        $attempt = [
            'carrier_account_id' => $account->id,
            'environment' => $account->environment,
            'carrier_shop_id' => $account->carrier_shop_id,
            'payload' => $data,
            'status' => ShipmentRequestStatus::Sending,
            'error' => null,
            'sent_at' => now(),
        ];

        // Hai lần bấm cùng lúc: khóa UNIQUE chỉ cho một lần tạo được dòng này.
        $request = $shop->shipmentRequests()->createOrFirst(
            ['code' => $data['code']], [...$attempt, 'created_by' => $actor->id],
        );

        if ($request->wasRecentlyCreated) {
            $isUsed = $shop->shipments()->whereHas('order', fn ($order) => $order->where('code', $data['code']))->exists();

            // Nạp sẵn tài khoản: ra khỏi ShopContext thì RLS không cho đọc nữa.
            return $isUsed
                ? $this->fail('Shop đã có đơn mang mã này.')
                : $request->setRelation('carrierAccount', $account);
        }

        $request = $shop->shipmentRequests()->lockForUpdate()->findOrFail($request->id);

        if ($request->status === ShipmentRequestStatus::Created) {
            // Dùng ==, vì PostgreSQL không giữ thứ tự các khóa trong jsonb.
            return $request->shipment_id !== null && $request->payload == $data
                ? $request
                : $this->fail('Shop đã có đơn mang mã này.');
        }

        if ($request->status !== ShipmentRequestStatus::Rejected) {
            throw new UnfinishedShipmentException('Đơn mang mã này đã được gửi và chưa rõ kết quả.', $request->id);
        }

        $request->update($attempt);

        return $request->setRelation('carrierAccount', $account);
    }

    private function reopen(Shop $shop, int $requestId): ShipmentRequest
    {
        $request = $shop->shipmentRequests()->with('carrierAccount')->lockForUpdate()->findOrFail($requestId);

        if ($request->status === ShipmentRequestStatus::Created && $request->shipment_id !== null) {
            return $request;
        }

        if (! $request->canRetry()) {
            $request->status === ShipmentRequestStatus::Sending
                ? throw new UnfinishedShipmentException('Đơn đang được gửi. Hãy đợi một phút rồi thử lại.', $request->id)
                : $this->fail('Đơn này không còn chờ thử lại.');
        }

        $account = $request->carrierAccount;

        if ([$account->environment, $account->carrier_shop_id] !== [$request->environment, $request->carrier_shop_id]) {
            $this->fail('Kết nối GHN đã đổi từ lúc gửi đơn này. Hãy đổi lại như cũ trong Cài đặt rồi thử lại.');
        }

        $request->update(['status' => ShipmentRequestStatus::Sending, 'error' => null, 'sent_at' => now()]);

        return $request;
    }

    /** @param  callable(): CarrierUpdate  $callCarrier */
    private function finish(Shop $shop, ShipmentRequest $request, callable $callCarrier): int
    {
        try {
            $update = $callCarrier();
        } catch (CarrierException $e) {
            $this->context->run($shop, fn () => $request->update([
                'status' => $e->outcomeUnknown ? ShipmentRequestStatus::Unknown : ShipmentRequestStatus::Rejected,
                'error' => $e->getMessage(),
            ]));

            $e->outcomeUnknown
                ? throw new UnfinishedShipmentException($e->getMessage(), $request->id)
                : $this->fail($e->getMessage());
        }

        return $this->context->run($shop, function () use ($request, $update): int {
            $shipment = $this->recorder->apply($request->carrierAccount, $update, 'user');
            $this->saveGoodsCost($shipment, $request->payload['goods_cost'] ?? null);
            $request->update(['status' => ShipmentRequestStatus::Created, 'shipment_id' => $shipment->id]);

            return $shipment->id;
        });
    }

    private function saveGoodsCost(Shipment $shipment, ?int $goodsCost): void
    {
        if ($goodsCost !== null) {
            $shipment->order->update(['goods_cost' => $goodsCost]);
        }
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['shipment' => $message]);
    }
}
