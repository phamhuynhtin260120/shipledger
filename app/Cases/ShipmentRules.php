<?php

namespace App\Cases;

use App\Enums\CaseRule;
use App\Enums\CodStatus;
use App\Enums\ReturnStatus;
use App\Enums\ShipmentStatus;
use App\Models\Shipment;
use Carbon\CarbonInterface;

/** Các luật cho một vận đơn. Mỗi luật chỉ tính toán, không ghi gì vào database. */
class ShipmentRules
{
    /** @return array<string, Finding|null> mã luật => có lệch hay không */
    public function check(Shipment $shipment): array
    {
        return [
            CaseRule::CodNotReceived->value => $this->codNotReceived($shipment),
            CaseRule::CodDiffers->value => $this->codDiffers($shipment),
            CaseRule::FeeIncreased->value => $this->feeIncreased($shipment),
            CaseRule::ReturnNotReceived->value => $this->returnNotReceived($shipment),
        ];
    }

    /** L1: đã giao quá 3 ngày mà tiền chưa vào ngân hàng. */
    private function codNotReceived(Shipment $shipment): ?Finding
    {
        $isLate = $shipment->status === ShipmentStatus::Delivered
            && $this->daysSince($shipment->delivered_at, $shipment) > $shipment->shop->rule('l1_days');

        if (! $isLate || $shipment->cod_due === 0 || $shipment->cod_status === CodStatus::Reconciled) {
            return null;
        }

        return new Finding("cod:{$shipment->cod_due}", $shipment->cod_due);
    }

    /** L2: hãng trả COD khác số phải thu. Chưa trả đồng nào là việc của L1. */
    private function codDiffers(Shipment $shipment): ?Finding
    {
        $received = $shipment->actual_cod ?? 0;
        $owed = $shipment->codOwed();

        if ($received === 0 || $received === $owed) {
            return null;
        }

        return new Finding("cod:{$received}/{$owed}", abs($owed - $received));
    }

    /** L3: phí thực tế cao hơn dự kiến quá mức cho phép. */
    private function feeIncreased(Shipment $shipment): ?Finding
    {
        if ($shipment->expected_fee === null || $shipment->actual_fee === null) {
            return null;
        }

        $increase = $shipment->actual_fee - $shipment->expected_fee;

        if ($increase <= $shipment->shop->rule('l3_tolerance')) {
            return null;
        }

        return new Finding(
            "fee:{$shipment->actual_fee}",
            $increase,
            $shipment->posted_at?->copy()->addMonthNoOverflow(),
        );
    }

    /** L4: hãng báo đã hoàn quá 2 ngày mà kho chưa nhận, hoặc kho báo hàng hỏng, không thấy hàng. */
    private function returnNotReceived(Shipment $shipment): ?Finding
    {
        $isLate = $shipment->status === ShipmentStatus::Returned
            && $shipment->return_status === ReturnStatus::Awaiting
            && $this->daysSince($shipment->returned_at, $shipment) > $shipment->shop->rule('l4_days');

        $isLost = in_array($shipment->return_status, [ReturnStatus::Damaged, ReturnStatus::Missing], true);

        if (! $isLate && ! $isLost) {
            return null;
        }

        return new Finding(
            'returned',
            $shipment->goodsCost() ?? 0,
            $shipment->posted_at?->copy()->addMonthsNoOverflow(6),
        );
    }

    /** Đếm theo ngày trên lịch của shop: giao 23h hôm qua thì hôm nay đã là 1 ngày. */
    public static function daysSince(?CarbonInterface $time, Shipment $shipment): int
    {
        if ($time === null) {
            return 0;
        }

        $timezone = $shipment->shop->timezone;

        return (int) $time->copy()->setTimezone($timezone)->startOfDay()
            ->diffInDays(now($timezone)->startOfDay());
    }
}
