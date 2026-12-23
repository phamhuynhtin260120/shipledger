<?php

namespace App\Events;

use App\Models\Shipment;
use Illuminate\Foundation\Events\Dispatchable;

/** Phần Shipments chỉ báo "đơn này vừa đổi". Ai quan tâm thì tự nghe. */
class ShipmentChanged
{
    use Dispatchable;

    public function __construct(public readonly Shipment $shipment) {}
}
