<?php

namespace App\Carriers;

use App\Enums\ShipmentStatus;

/** 23 mã trạng thái của GHN gom về 9 nhóm. */
class GhnStatus
{
    public const array GROUPS = [
        'ready_to_pick' => ShipmentStatus::WaitingPickup,
        'picking' => ShipmentStatus::WaitingPickup,
        'money_collect_picking' => ShipmentStatus::WaitingPickup,
        'picked' => ShipmentStatus::InTransit,
        'storing' => ShipmentStatus::InTransit,
        'sorting' => ShipmentStatus::InTransit,
        'transporting' => ShipmentStatus::InTransit,
        'delivering' => ShipmentStatus::Delivering,
        'money_collect_delivering' => ShipmentStatus::Delivering,
        'delivery_fail' => ShipmentStatus::DeliveryFailed,
        'delivered' => ShipmentStatus::Delivered,
        'waiting_to_return' => ShipmentStatus::Returning,
        'return' => ShipmentStatus::Returning,
        'return_transporting' => ShipmentStatus::Returning,
        'return_sorting' => ShipmentStatus::Returning,
        'returning' => ShipmentStatus::Returning,
        'return_fail' => ShipmentStatus::Returning,
        'returned' => ShipmentStatus::Returned,
        'cancel' => ShipmentStatus::Cancelled,
        'exception' => ShipmentStatus::Incident,
        'lost' => ShipmentStatus::Incident,
        'damage' => ShipmentStatus::Incident,
        'scrap' => ShipmentStatus::Incident,
    ];

    /** null: mã lạ, GHN mới thêm hoặc ta chưa biết. */
    public static function group(string $code): ?ShipmentStatus
    {
        return self::GROUPS[$code] ?? null;
    }
}
