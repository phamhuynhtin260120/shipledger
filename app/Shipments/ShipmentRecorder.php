<?php

namespace App\Shipments;

use App\Carriers\CarrierUpdate;
use App\Enums\CodStatus;
use App\Enums\ReturnStatus;
use App\Enums\ShipmentStatus;
use App\Events\ShipmentChanged;
use App\Models\CarrierAccount;
use App\Models\Shipment;
use Illuminate\Support\Facades\Log;

/** Ghi tin của hãng vào vận đơn. Phải gọi bên trong ShopContext. */
class ShipmentRecorder
{
    private const string STALE_NOTE = 'Tin đến muộn, chỉ lưu lại, không áp dụng';

    /** @param  'webhook'|'sync'|'import'|'user'  $source */
    public function apply(CarrierAccount $account, CarrierUpdate $update, string $source): Shipment
    {
        $shipment = $this->findOrCreate($account, $update);

        $this->fillExpectedValues($shipment, $update, $source);
        $this->applyStatus($shipment, $update, $source);

        // Tin "create" mô tả lúc tạo đơn, nên chỉ dùng cho số dự kiến ở trên.
        if (! $update->isCreation) {
            $this->applyCod($shipment, $update, $source);
            $this->applyFee($shipment, $update, $source);
            $this->applyWeight($shipment, $update, $source);
        }

        $shipment->cod_status = $this->codStatus($shipment, $update);
        $shipment->save();

        ShipmentChanged::dispatch($shipment);

        return $shipment;
    }

    private function findOrCreate(CarrierAccount $account, CarrierUpdate $update): Shipment
    {
        $order = $account->shop->orders()->createOrFirst(['code' => $update->clientOrderCode ?? $update->orderCode]);
        $order->fill(array_filter([
            'buyer_name' => $update->buyerName,
            'buyer_phone' => $update->buyerPhone,
        ]))->save();

        $shipment = Shipment::createOrFirst(
            ['carrier_account_id' => $account->id, 'carrier_order_code' => $update->orderCode],
            ['shop_id' => $account->shop_id, 'order_id' => $order->id],
        );

        // Khóa dòng này lại: hai worker cùng xử lý một đơn thì phải lần lượt.
        return Shipment::query()->lockForUpdate()->findOrFail($shipment->id);
    }

    /** Số dự kiến chỉ ghi một lần. Tin "create" là nguồn tốt nhất; đơn nhập tay thì lấy lần đọc đầu. */
    private function fillExpectedValues(Shipment $shipment, CarrierUpdate $update, string $source): void
    {
        if (! $update->isCreation && $source === 'webhook') {
            return;
        }

        if ($shipment->expected_cod === null) {
            $shipment->expected_cod = $update->cod ?? 0;
            $shipment->posted_at = $update->occurredAt;
            $shipment->recordEvent('created', null, $shipment->expected_cod, $source, $update->occurredAt);

            // Nếu đã có tin đổi COD tới trước thì giữ số mới hơn đó.
            if ($shipment->cod_at === null) {
                $shipment->cod_due = $shipment->expected_cod;
                $shipment->cod_at = $update->occurredAt;
            }
        }

        $shipment->expected_fee ??= $update->fee;
        $shipment->expected_weight ??= $update->weight;
    }

    private function applyStatus(Shipment $shipment, CarrierUpdate $update, string $source): void
    {
        if ($update->carrierStatus === null || $update->carrierStatus === $shipment->carrier_status) {
            return;
        }

        $occurredAt = $update->statusAt ?? $update->occurredAt;
        $isStale = $shipment->status_at !== null && $occurredAt->lt($shipment->status_at);

        $shipment->recordEvent(
            $update->status === null ? 'unknown_status' : 'status',
            $shipment->carrier_status,
            $update->carrierStatus,
            $source,
            $occurredAt,
            $isStale ? self::STALE_NOTE : $update->reason,
        );

        if ($update->status === null) {
            Log::warning('Unknown carrier status', ['shipment_id' => $shipment->id, 'status' => $update->carrierStatus]);
        }

        if ($isStale || $update->status === null) {
            return;
        }

        $shipment->status = $update->status;
        $shipment->carrier_status = $update->carrierStatus;
        $shipment->status_at = $occurredAt;

        if ($update->status === ShipmentStatus::Delivered) {
            $shipment->delivered_at = $occurredAt;
        }

        if ($update->status === ShipmentStatus::Returned) {
            $shipment->returned_at = $occurredAt;
        }

        $isGoingBack = in_array($update->status, [ShipmentStatus::Returning, ShipmentStatus::Returned], true);

        if ($isGoingBack && $shipment->return_status === ReturnStatus::None) {
            $shipment->return_status = ReturnStatus::Awaiting;
        }
    }

    private function applyCod(Shipment $shipment, CarrierUpdate $update, string $source): void
    {
        if ($update->codTransferredAt !== null && $shipment->cod_transferred_at === null) {
            $shipment->cod_transferred_at = $update->codTransferredAt;
            $shipment->recordEvent('cod_transferred', null, null, $source, $update->codTransferredAt);
        }

        if ($update->cod === null || $update->cod === $shipment->cod_due) {
            return;
        }

        $isStale = $shipment->cod_at !== null && $update->occurredAt->lt($shipment->cod_at);

        $shipment->recordEvent(
            'cod', $shipment->cod_due, $update->cod, $source, $update->occurredAt, $isStale ? self::STALE_NOTE : null,
        );

        if (! $isStale) {
            $shipment->cod_due = $update->cod;
            $shipment->cod_at = $update->occurredAt;
        }
    }

    private function applyFee(Shipment $shipment, CarrierUpdate $update, string $source): void
    {
        $current = $shipment->actual_fee ?? $shipment->expected_fee;

        if ($update->fee === null || $update->fee === $current) {
            return;
        }

        $isStale = $shipment->fee_at !== null && $update->occurredAt->lt($shipment->fee_at);

        $shipment->recordEvent(
            'fee', $current, $update->fee, $source, $update->occurredAt, $isStale ? self::STALE_NOTE : null,
        );

        if (! $isStale) {
            $shipment->actual_fee = $update->fee;
            $shipment->fee_at = $update->occurredAt;
        }
    }

    private function applyWeight(Shipment $shipment, CarrierUpdate $update, string $source): void
    {
        $current = $shipment->actual_weight ?? $shipment->expected_weight;

        if ($update->weight === null || $update->weight === $current) {
            return;
        }

        $isStale = $shipment->weight_at !== null && $update->occurredAt->lt($shipment->weight_at);

        $shipment->recordEvent(
            'weight', $current, $update->weight, $source, $update->occurredAt, $isStale ? self::STALE_NOTE : null,
        );

        if (! $isStale) {
            $shipment->actual_weight = $update->weight;
            $shipment->weight_at = $update->occurredAt;
        }
    }

    private function codStatus(Shipment $shipment, CarrierUpdate $update): CodStatus
    {
        $isCollected = $shipment->status === ShipmentStatus::Delivered
            || $update->codCollected
            || $shipment->cod_status === CodStatus::Collected;

        return match (true) {
            $shipment->cod_status === CodStatus::Reconciled => CodStatus::Reconciled,
            $shipment->cod_due === 0 => CodStatus::None,
            $shipment->cod_transferred_at !== null => CodStatus::Transferred,
            $isCollected => CodStatus::Collected,
            default => CodStatus::Pending,
        };
    }
}
